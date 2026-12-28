<?php
declare(strict_types=1);

/** The text in the visitor's language. */
function t(string $english, string|int ...$values): string
{
    return $values === [] ? $english : sprintf($english, ...$values);
}
