<?php
// Web: read only. CLI: run daily at 03:00 Europe/Berlin.
// Private directory outside public_html, owned by PHP/cron user, mode 0700.
$dir = dirname(__DIR__) . '/private-7erink';
$file = $dir . '/rating.json';
if (PHP_SAPI !== 'cli') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (is_file($file) && filemtime($file) > time() - 172800) {
        readfile($file);
    } else {
        http_response_code(503);
        echo '{"error":"unavailable"}';
    }
    exit;
}
umask(0077);
$lock = fopen($dir . '/sync.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit(1);
date_default_timezone_set('Europe/Berlin');
if (is_file($file)) {
    if (date('Y-m-d', filemtime($file)) === date('Y-m-d')) exit;
    if (filemtime($file) <= time() - 172800) unlink($file);
}
function requestGoogle($url, $options) {
    $ch = curl_init($url);
    curl_setopt_array($ch, $options + [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20
    ]);
    $body = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($status !== 200 || !$body) {
        fwrite(STDERR, "Google HTTP $status\n");
        exit(1);
    }
    return json_decode($body, true);
}
$config = json_decode(file_get_contents($dir . '/oauth.json'), true);
foreach (['client_id','client_secret','refresh_token','location'] as $name) {
    if (empty($config[$name])) exit(1);
}
$location = $config['location'];
if (!preg_match('~^accounts/[0-9]+/locations/[0-9]+$~D', $location)) exit(1);
$auth = requestGoogle('https://oauth2.googleapis.com/token', [
    CURLOPT_POSTFIELDS => http_build_query([
        'grant_type'=>'refresh_token', 'refresh_token'=>$config['refresh_token'],
        'client_id'=>$config['client_id'], 'client_secret'=>$config['client_secret']
    ])
]);
if (empty($auth['access_token'])) exit(1);
$data = requestGoogle('https://mybusiness.googleapis.com/v4/' . $location .
    '/reviews?pageSize=1&fields=averageRating,totalReviewCount', [
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $auth['access_token']]
]);
$n = $data['totalReviewCount'] ?? null;
$r = $data['averageRating'] ?? null;
if (!is_int($n) || $n < 1 || !is_numeric($r) || $r < 1 || $r > 5) exit(1);
$json = json_encode(['count'=>$n, 'rating'=>(float)$r]);
if (file_put_contents($file . '.tmp', $json) !== strlen($json) ||
    !rename($file . '.tmp', $file)) exit(1);
