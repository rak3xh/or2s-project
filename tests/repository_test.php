<?php
declare(strict_types=1);

/** @return array<string, string> path => contents, for text files, leaving out the ignored local .env */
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
        if ($path === '.env' || preg_match('/\.(jpe?g|png|gif|webp|ico|svg|woff2)$/i', $path) === 1) {
            continue;
        }
        $files[$path] = file_get_contents($entry->getPathname());
    }
    return $files;
}

/**
 * Personal values from the private copy of the original dump. The dump is not in the repository,
 * so these checks run only where PRIVATE_DUMP gives its location.
 */
function private_values(): array
{
    $dump = file_get_contents(env_value('PRIVATE_DUMP'));
    $private = [];
    foreach (['users', 'admin_profile'] as $table) {
        check(preg_match("/INSERT INTO `$table` .*?VALUES\s*\((.*?)\);/s", $dump, $match) === 1, "No $table row in the dump");
        preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $match[1], $values);
        array_push($private, ...$values[1]);
    }
    return $private;
}

test('no keys, tokens, private keys or passwords in the files', function () {
    $patterns = [
        'Google key' => '/6L[\w-]{38}|AIza[\w-]{35}/',
        'private key' => '/-----BEGIN [A-Z ]*PRIVATE KEY/',
        'GitHub token' => '/\bgh[pousr]_\w{30,}|github_pat_\w{20,}/',
        'AWS key' => '/\bAKIA[0-9A-Z]{16}\b/',
        'payment key' => '/\b(?:sk|pk|rk)_(?:live|test)_\w{10,}|\brzp_(?:live|test)_\w{8,}/',
        'Slack or mail token' => '/xox[abprs]-[\w-]{10,}|SG\.[\w-]{16,}\.[\w-]{16,}/',
        'address with a password' => '/\w+:\/\/[^\s:\/@"\']{2,}:[^\s:\/@"\'$\[]{3,}@[\w.-]+/',
        'password hash' => '/\$2y\$\d\d\$[.\/\w]{53}|\'[0-9a-f]{32}\'/',
        'payment address' => '/\b[\w.-]{3,}@(?:ybl|okaxis|oksbi|okhdfcbank|okicici|paytm|upi|apl|ibl|axl)\b/',
        'fixed password' => '/\$(?:db)?pass(?:word|wd)?\s*=\s*["\'][^"\']+["\']/i',
    ];
    foreach (repository_text_files() as $path => $text) {
        foreach ($patterns as $what => $pattern) {
            check(preg_match($pattern, $text) === 0, "Possible $what in $path");
        }
    }
});

test('no private files in the repository', function () {
    foreach (array_keys(repository_text_files()) as $path) {
        check(preg_match('/(^|\/)\.env(?!\.example$)|\.(pem|key|p12|bak|dump)$/i', $path) === 0, "Private file: $path");
        check(!str_ends_with($path, '.sql') || str_starts_with($path, 'database/migrations/'), "SQL outside migrations: $path");
    }
});

test('no services that need an account or key', function () {
    foreach (repository_text_files() as $path => $text) {
        if (!str_ends_with($path, '.md') && !str_starts_with($path, 'tests/')) {
            check(preg_match('/recaptcha|hcaptcha|chart\.googleapis|kit\.fontawesome|responsivevoice|smtp:/i', $text) === 0, "External service in $path");
        }
    }
});

test('.env.example has names and safe defaults only', function () {
    foreach (read_env_file(ROOT . '/.env.example') as $name => $value) {
        check(in_array($value, ['', '3306', 'Asia/Kolkata'], true), "$name should not have a value");
    }
});

if (env_value('PRIVATE_DUMP') === null) {
    echo "SKIP  personal data comparison (PRIVATE_DUMP is not set)\n";
} else {
    test('nothing personal from the original dump is in the files', function () {
        // Contact details, identifiers and password hashes: anything with a digit or an @ sign.
        $private = array_filter(private_values(), fn ($value) => strlen($value) >= 8
            && preg_match('/[@\d]/', $value) === 1 && preg_match('/^\d{4}-\d\d-\d\d/', $value) === 0);
        check(count($private) >= 4, 'The dump should contain private values to look for');
        foreach (repository_text_files() as $path => $text) {
            foreach ($private as $value) {
                check(stripos($text, $value) === false, "A private value from the dump appears in $path");
            }
        }
    });
}
