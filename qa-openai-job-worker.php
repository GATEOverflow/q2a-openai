<?php
/**
 * CLI worker for one queued "Generate AI Answer" job.
 * usage: php qa-openai-job-worker.php <site base dir> <job id>
 * Started in the background by qa-openai-ajax.php so the browser request never waits on the model.
 */
if (PHP_SAPI !== 'cli' || $argc < 3)
	exit(1);

$base = rtrim(realpath($argv[1]) ?: '', '/') . '/';
if (!preg_match('#^/var/www/html/[a-z0-9_-]+/$#i', $base) || !is_file($base . 'qa-include/qa-base.php'))
	exit(1);
define('QA_BASE_DIR', $base);
require QA_BASE_DIR . 'qa-include/qa-base.php';
require_once __DIR__ . '/qa-openai-core.php';
set_time_limit(330);

$jobid = (int)$argv[2];
$job = qa_db_read_one_assoc(qa_db_query_sub("SELECT * FROM ^openai_jobs WHERE id=# AND status='pending'", $jobid), true);
if (!$job)
	exit(0);
$payload = json_decode($job['payload'], true);

$result = openai_call($payload['message'], (int)$payload['config_id'], $payload['image_urls'] ?? []);
$failed = preg_match('/^(Error:|cURL error:|OpenAI API error:|Gemini API error:|Gemini: unexpected)/', (string)$result) || trim((string)$result) === '';
qa_db_query_sub('UPDATE ^openai_jobs SET status=$, result=$, finished=NOW() WHERE id=#', $failed ? 'error' : 'done', (string)$result, $jobid);
