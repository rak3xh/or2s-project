<?php
declare(strict_types=1);

/** Languages of the passenger pages. The admin portal is in English. */
const LANGUAGES = ['en' => 'English', 'hi' => 'हिन्दी', 'bn' => 'বাংলা'];

/** Text that or2s.js shows. */
const SCRIPT_TEXTS = ['Show password', 'Show passwords', 'Choose %s more', 'Your seat: %s', 'Your seats: %s', 'Listening. Say, for example: Adra to Kharagpur tomorrow',
    'Heard: %s', 'No station was recognised. Try again, or type the names.', 'The microphone is not available. Type the station names instead.', 'Check the journey, then choose Find trains.'];

/** The visitor's language. Pages that exist in one language only pass it as $fixed. */
function language(?string $fixed = null): string
{
    static $language = null;
    $chosen = $_COOKIE['or2s_language'] ?? '';
    return $language = $fixed ?? $language ?? (is_string($chosen) && isset(LANGUAGES[$chosen]) ? $chosen : 'en');
}

/** @return array<string, string> English text => translation */
function dictionary(string $language): array
{
    static $loaded = [];
    return $loaded[$language] ??= $language === 'en' ? [] : require __DIR__ . "/lang/$language.php";
}

/** English text in the visitor's language, with values filled in as sprintf() does. Escape the result when a value came from a person. */
function t(string $english, string|int ...$values): string
{
    $text = dictionary(language())[$english] ?? $english;
    return $values === [] ? $text : sprintf($text, ...$values);
}

/** A date in the visitor's language. Names of days and months are in the dictionaries. */
function date_text(DateTimeInterface $date, string $format): string
{
    $text = $date->format($format);
    return language() === 'en' ? $text : preg_replace_callback('/[A-Z][a-z]+/', fn ($word) => t($word[0]), $text);
}
