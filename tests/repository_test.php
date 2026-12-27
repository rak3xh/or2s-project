<?php
declare(strict_types=1);

/** @return array<string, string> path => contents, for text files Git tracks or would track */
function repository_text_files(): array
{
    static $files = null;
    if ($files !== null) {
        return $files;
    }
    $files = [];
    $walker = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator(ROOT, FilesystemIterator::SKIP_DOTS),
        fn ($entry) => $entry->getFilename() !== '.git'
    ));
    foreach ($walker as $entry) {
        $path = str_replace('\\', '/', substr($entry->getPathname(), strlen(ROOT) + 1));
        if (preg_match('/\.(jpe?g|png|gif|webp|ico|svg|woff2)$/i', $path) === 1) {
            continue;
        }
        $files[$path] = file_get_contents($entry->getPathname());
    }
    return $files;
}

/** The quoted text values of one seeded row in the original dump. */
function dump_row(string $table): array
{
    $dump = file_get_contents(ROOT . '/User/db/or2s.sql');
    check(preg_match("/INSERT INTO `$table` .*?VALUES\s*\((.*?)\);/s", $dump, $match) === 1, "No $table row in the dump");
    preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $match[1], $values);
    return $values[1];
}

test('original dump is unchanged', function () {
    $dump = str_replace("\r\n", "\n", file_get_contents(ROOT . '/User/db/or2s.sql'));
    same('d19b29b0fffddb46f0498dcad87e009a0baf239c7faa911ae8aed180291b05ee', hash('sha256', $dump), 'Checksum of User/db/or2s.sql');
});

test('no reCAPTCHA keys, private keys or access tokens in the files', function () {
    foreach (repository_text_files() as $path => $text) {
        foreach (['/6L[\w-]{38}/', '/-----BEGIN [A-Z ]*PRIVATE KEY/', '/\bgh[pousr]_\w{30,}/', '/\bAKIA[0-9A-Z]{16}\b/', '/mysql:\/\/[^\s:]+:[^\s@]+@/'] as $pattern) {
            check(preg_match($pattern, $text) === 0, "Possible secret in $path");
        }
    }
});

test('values from the seeded person and admin appear only in the original dump', function () {
    // Contact details, identifiers and password hashes: anything with a digit or an @ sign.
    $private = array_filter(
        [...dump_row('users'), ...dump_row('admin_profile')],
        fn ($value) => strlen($value) >= 8 && preg_match('/[@\d]/', $value) === 1 && preg_match('/^\d{4}-\d\d-\d\d/', $value) === 0
    );
    check(count($private) >= 4, 'The dump should contain private values to look for');
    foreach (repository_text_files() as $path => $text) {
        if ($path === 'User/db/or2s.sql') {
            continue;
        }
        foreach ($private as $value) {
            check(stripos($text, $value) === false, "A private value from the dump appears in $path");
        }
    }
});
