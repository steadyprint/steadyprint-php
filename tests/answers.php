<?php

/**
 * The server of the tests: gives the answers of the file `ANSWERS` in turn, the last one again and again,
 * and writes each request to the file `REQUESTS`.
 */

$log = getenv('REQUESTS');
$parts = array_map(static fn (array $file): string => file_get_contents($file['tmp_name']), $_FILES);
file_put_contents($log, json_encode([
    'url' => $_SERVER['REQUEST_URI'],
    'key' => $_SERVER['HTTP_X_API_KEY'] ?? null,
    'body' => file_get_contents('php://input'),
    'parts' => $parts,
]) . "\n", FILE_APPEND);
$answers = json_decode(file_get_contents(getenv('ANSWERS')), true);
[$status, $headers, $body] = $answers[min(count(file($log)), count($answers)) - 1];
http_response_code($status);
foreach ($headers as $name => $value) {
    header("$name: $value");
}
echo $body;
