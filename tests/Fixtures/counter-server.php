<?php

// Router for PHP's built-in web server: counts every request it receives.
$file = sys_get_temp_dir().'/transaction-guard-hits-'.$_SERVER['SERVER_PORT'].'.txt';

$handle = fopen($file, 'c+');
flock($handle, LOCK_EX);
$hits = (int) stream_get_contents($handle) + 1;
ftruncate($handle, 0);
rewind($handle);
fwrite($handle, (string) $hits);
flock($handle, LOCK_UN);
fclose($handle);

header('Content-Type: application/json');
echo json_encode(['ok' => true, 'hits' => $hits]);
