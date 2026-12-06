<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function failCounter($handle, string $reason): void
{
    if (is_resource($handle)) {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
    error_log($reason);
    http_response_code(500);
    echo json_encode(['error' => 'Counter unavailable']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$counterFile = __DIR__ . '/counter-data/page-views.txt';
$handle = @fopen($counterFile, 'c+');
if ($handle === false) {
    failCounter(null, 'Page-view counter file could not be opened.');
}

// Keep the read, increment, and write together so simultaneous visits aren't lost.
if (!flock($handle, LOCK_EX)) {
    failCounter($handle, 'Page-view counter file could not be locked.');
}

$contents = stream_get_contents($handle);
$currentCount = is_string($contents) ? filter_var(trim($contents), FILTER_VALIDATE_INT) : false;
if ($currentCount === false || $currentCount < 0 || $currentCount === PHP_INT_MAX) {
    failCounter($handle, 'Page-view counter file contains an invalid count.');
}

$nextCount = $currentCount + 1;
$nextValue = $nextCount . PHP_EOL;
if (
    !ftruncate($handle, 0)
    || !rewind($handle)
    || fwrite($handle, $nextValue) !== strlen($nextValue)
    || !fflush($handle)
) {
    failCounter($handle, 'Page-view counter file could not be updated.');
}

flock($handle, LOCK_UN);
fclose($handle);
echo json_encode(['count' => $nextCount]);
