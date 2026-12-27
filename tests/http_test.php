<?php
declare(strict_types=1);

/**
 * Checks a running copy of the website, when HTTP_BASE names one.
 * @return array{int, string, string} status, headers, body
 */
function fetch(string $path): array
{
    $curl = curl_init(env_value('HTTP_BASE') . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 20, CURLOPT_PATH_AS_IS => true]);
    $response = curl_exec($curl);
    check($response !== false, 'No answer: ' . curl_error($curl));
    $size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), strtolower(substr($response, 0, $size)), substr($response, $size)];
}

if (env_value('HTTP_BASE') === null) {
    echo "SKIP  website checks (HTTP_BASE is not set)\n";
    return;
}

test('health check reports a working database without details', function () {
    [$status, , $body] = fetch('/health.php');
    same(200, $status, 'Status');
    same(['status' => 'ok', 'php' => 'ok', 'database' => 'ok'], json_decode($body, true), 'Body');
});

test('the design system page loads with live demonstration data and its label', function () {
    [$status, , $body] = fetch('/design-system.php');
    same(200, $status, 'Status');
    check(str_contains($body, 'Fictional demonstration data'), 'Demonstration label');
    check(str_contains($body, 'Samarsata SF Express'), 'A train from the database');
    check(!str_contains($body, '<b>Warning') && !str_contains($body, 'Fatal error'), 'PHP errors on the page');
    preg_match_all('~(?:href|src)="(/assets/[^"#]+)~', $body, $assets);
    check(count($assets[1]) >= 3, 'Linked assets');
    foreach (array_unique($assets[1]) as $asset) {
        same(200, fetch($asset)[0], "Status of $asset");
    }
});

test('private files cannot be requested', function () {
    foreach (['/.env', '/../.env.example', '/app/config.php', '/bin/migrate.php', '/database/migrations/001_baseline.sql',
        '/User/db/or2s.sql', '/User/index.php', '/Admin/index.php', '/Dockerfile', '/.git/config'] as $path) {
        check(in_array(fetch($path)[0], [400, 403, 404], true), "$path should not be served");
    }
    check(in_array(fetch('/assets/')[0], [403, 404], true), 'Folder listings should be off');
});

test('responses carry security headers and hide versions', function () {
    [, $headers] = fetch('/design-system.php');
    foreach (['content-security-policy:', 'x-content-type-options: nosniff', 'referrer-policy:'] as $expected) {
        check(str_contains($headers, $expected), "Missing header $expected");
    }
    check(!str_contains($headers, 'x-powered-by'), 'PHP version is hidden');
    check(preg_match('~server: apache/\d~', $headers) === 0, 'Apache version is hidden');
});
