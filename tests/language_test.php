<?php
declare(strict_types=1);

/** Places for values in a text, such as %s and %1$d, in alphabetical order. */
function places(string $text): array
{
    preg_match_all('/%(?:\d\$)?[\d]*[sd]/', $text, $found);
    sort($found[0]);
    return $found[0];
}

test('Hindi and Bengali cover the same texts and keep every value', function () {
    $hindi = dictionary('hi');
    $bengali = dictionary('bn');
    same([], array_keys(array_diff_key($hindi, $bengali) + array_diff_key($bengali, $hindi)), 'Texts in only one language');
    foreach ([$hindi, $bengali] as $texts) {
        foreach ($texts as $english => $text) {
            check($text !== '' && places($english) === places($text), "Values in: $english");
        }
    }
});

test('every text a passenger can see has a translation', function () {
    $needed = [...SCRIPT_TEXTS, 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun', ...GENDERS, ...array_values(PAYMENT_METHODS), ...array_column(BERTHS, 0),
        ...array_column(rows(migrated(), 'SELECT class_name FROM train_class UNION SELECT quota_name FROM train_quota'), 'class_name')];
    for ($i = 0; $i < 12; $i++) {
        $needed[] = date('F', gmmktime(12, 0, 0, $i + 1, 5, 2027));
        $needed[] = date('M', gmmktime(12, 0, 0, $i + 1, 5, 2027));
    }
    foreach ([...glob(ROOT . '/app/*.php'), ...glob(ROOT . '/public/*.php')] as $file) {
        $tokens = array_values(array_filter(token_get_all(file_get_contents($file)), fn ($token) => !is_array($token) || $token[0] !== T_WHITESPACE));
        foreach ($tokens as $i => $token) {
            if (is_array($token) && $token[1] === 't' && ($tokens[$i + 1] ?? '') === '(' && ($tokens[$i + 2][0] ?? null) === T_CONSTANT_ENCAPSED_STRING) {
                $needed[] = stripslashes(substr($tokens[$i + 2][1], 1, -1));
            }
        }
    }
    same([], array_values(array_diff(array_unique($needed), array_keys(dictionary('hi')))), 'Texts without a translation');
});
