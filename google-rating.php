<?php
// Configure GOOGLE_PLACES_API_KEY outside the document root.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function unavailable($reason) {
    error_log('7erInk Places: ' . $reason);
    http_response_code(503);
    echo '{"error":"unavailable"}';
    exit;
}
$key = getenv('GOOGLE_PLACES_API_KEY');
if (!$key || !function_exists('curl_init')) unavailable('configuration');
$cache = fopen(sys_get_temp_dir() . '/ink-' . hash_hmac('sha256', __DIR__, $key), 'c+');
if (!$cache || !flock($cache, LOCK_EX)) unavailable('cache');
$state = json_decode(stream_get_contents($cache), true);
if (($state['until'] ?? 0) > time()) {
    if (empty($state['result'])) unavailable('retry later');
    echo json_encode($state['result']);
    exit;
}
$ch = curl_init('https://places.googleapis.com/v1/places/ChIJvVhyau4fnEcRnKEvaeQv9tY');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 6,
    CURLOPT_HTTPHEADER => ['X-Goog-Api-Key: ' . $key, 'X-Goog-FieldMask: rating,userRatingCount']
]);
$data = json_decode((string)curl_exec($ch), true);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$n = $data['userRatingCount'] ?? null;
$r = $data['rating'] ?? null;
$valid = $status === 200 && is_int($n) && $n > 0 && is_numeric($r) && $r >= 1 && $r <= 5;
$result = $valid ? ['count' => $n, 'rating' => (float)$r] : null;
rewind($cache);
ftruncate($cache, 0);
fwrite($cache, json_encode(['until' => time() + ($valid ? 21600 : 1800), 'result' => $result]));
fclose($cache);
if (!$valid) unavailable('HTTP ' . $status);
echo json_encode($result);
