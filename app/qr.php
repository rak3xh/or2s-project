<?php
declare(strict_types=1);

/**
 * Makes QR codes without any outside service, following ISO/IEC 18004.
 * Supports up to 106 bytes of text with medium error correction, which is ample for a ticket.
 */
final class QrCode
{
    /** Version => [error correction bytes per block, blocks, data bytes, alignment mark position] */
    private const VERSIONS = [1 => [10, 1, 16, 0], 2 => [16, 1, 28, 18], 3 => [26, 1, 44, 22], 4 => [18, 2, 64, 26], 5 => [24, 2, 86, 30], 6 => [16, 4, 108, 34]];

    /** @return list<list<bool>> rows of modules; true is dark */
    public static function modules(string $text): array
    {
        foreach (self::VERSIONS as $version => [$ecBytes, $blocks, $dataBytes, $alignment]) {
            if (strlen($text) <= $dataBytes - 2) {
                $codewords = self::codewords($text, $ecBytes, $blocks, $dataBytes);
                return self::draw($version, $alignment, $codewords);
            }
        }
        throw new InvalidArgumentException('Too much text for a ticket QR code.');
    }

    public static function svg(string $text, string $label): string
    {
        $modules = self::modules($text);
        $size = count($modules) + 8; // four light modules on every side
        $path = '';
        foreach ($modules as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
                }
            }
        }
        return '<svg class="qr" viewBox="0 0 ' . $size . ' ' . $size . '" role="img" aria-label="' . htmlspecialchars($label, ENT_QUOTES)
            . '" shape-rendering="crispEdges"><path fill="#fff" d="M0 0h' . $size . 'v' . $size . 'H0z"/><path d="' . $path . '"/></svg>';
    }

    /** @return list<int> data and error correction bytes in the order they are drawn */
    private static function codewords(string $text, int $ecBytes, int $blocks, int $dataBytes): array
    {
        $bits = '0100' . sprintf('%08b', strlen($text));
        foreach (str_split($text) as $character) {
            $bits .= sprintf('%08b', ord($character));
        }
        $bits .= str_repeat('0', min(4, $dataBytes * 8 - strlen($bits)));
        $bits = str_pad($bits, (int) ceil(strlen($bits) / 8) * 8, '0');
        $data = array_map('bindec', str_split($bits, 8));
        for ($pad = 0xEC; count($data) < $dataBytes; $pad ^= 0xEC ^ 0x11) {
            $data[] = $pad;
        }
        $dataBlocks = array_chunk($data, intdiv($dataBytes, $blocks));
        $ecBlocks = array_map(fn ($block) => self::errorCorrection($block, $ecBytes), $dataBlocks);
        $result = [];
        foreach ([$dataBlocks, $ecBlocks] as $group) {
            for ($i = 0; $i < count($group[0]); $i++) {
                foreach ($group as $block) {
                    $result[] = $block[$i];
                }
            }
        }
        return $result;
    }

    private static function multiply(int $a, int $b): int
    {
        for ($product = 0; $b > 0; $b >>= 1) {
            if ($b & 1) {
                $product ^= $a;
            }
            $a = $a << 1 ^ ($a & 0x80 ? 0x11D : 0);
        }
        return $product;
    }

    /** Reed-Solomon remainder */
    private static function errorCorrection(array $data, int $count): array
    {
        $generator = [1];
        for ($i = 0, $root = 1; $i < $count; $i++, $root = self::multiply($root, 2)) {
            $next = [...$generator, 0];
            foreach ($generator as $j => $value) {
                $next[$j + 1] ^= self::multiply($value, $root);
            }
            $generator = $next;
        }
        $remainder = [...$data, ...array_fill(0, $count, 0)];
        for ($i = 0; $i < count($data); $i++) {
            $factor = $remainder[$i];
            foreach ($generator as $j => $value) {
                $remainder[$i + $j] ^= self::multiply($value, $factor);
            }
        }
        return array_slice($remainder, count($data));
    }

    private static function draw(int $version, int $alignment, array $codewords): array
    {
        $size = 17 + 4 * $version;
        $grid = array_fill(0, $size, array_fill(0, $size, null)); // null: not a fixed mark
        // Position marks with their light borders
        foreach ([[0, 0], [$size - 7, 0], [0, $size - 7]] as [$left, $top]) {
            for ($y = -1; $y <= 7; $y++) {
                for ($x = -1; $x <= 7; $x++) {
                    if (isset($grid[$top + $y]) && $left + $x >= 0 && $left + $x < $size) {
                        $ring = max(abs($x - 3), abs($y - 3));
                        $grid[$top + $y][$left + $x] = $ring !== 2 && $ring !== 4;
                    }
                }
            }
        }
        for ($i = 8; $i < $size - 8; $i++) {
            $grid[6][$i] = $grid[$i][6] = $i % 2 === 0;
        }
        if ($alignment > 0) {
            for ($y = -2; $y <= 2; $y++) {
                for ($x = -2; $x <= 2; $x++) {
                    $grid[$alignment + $y][$alignment + $x] = max(abs($x), abs($y)) !== 1;
                }
            }
        }
        self::formatMarks($grid, 0); // reserves the space
        $fixed = array_map(fn ($row) => array_map(fn ($module) => $module !== null, $row), $grid);

        $bits = implode('', array_map(fn ($byte) => sprintf('%08b', $byte), $codewords));
        $position = 0;
        for ($right = $size - 1, $up = true; $right > 0; $right -= 2, $up = !$up) {
            if ($right === 6) {
                $right--;
            }
            for ($step = 0; $step < $size; $step++) {
                $y = $up ? $size - 1 - $step : $step;
                foreach ([$right, $right - 1] as $x) {
                    if (!$fixed[$y][$x]) {
                        $grid[$y][$x] = ($bits[$position++] ?? '0') === '1';
                    }
                }
            }
        }

        $best = null;
        $lowest = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $grid;
            for ($y = 0; $y < $size; $y++) {
                for ($x = 0; $x < $size; $x++) {
                    if (!$fixed[$y][$x] && self::masked($mask, $x, $y)) {
                        $candidate[$y][$x] = !$candidate[$y][$x];
                    }
                }
            }
            self::formatMarks($candidate, $mask);
            $penalty = self::penalty($candidate);
            if ($penalty < $lowest) {
                [$best, $lowest] = [$candidate, $penalty];
            }
        }
        return $best;
    }

    private static function masked(int $mask, int $x, int $y): bool
    {
        return 0 === match ($mask) {
            0 => ($x + $y) % 2,
            1 => $y % 2,
            2 => $x % 3,
            3 => ($x + $y) % 3,
            4 => (intdiv($y, 2) + intdiv($x, 3)) % 2,
            5 => $x * $y % 2 + $x * $y % 3,
            6 => ($x * $y % 2 + $x * $y % 3) % 2,
            7 => (($x + $y) % 2 + $x * $y % 3) % 2,
        };
    }

    /** Error correction level M is 00, followed by the mask and its check bits. */
    private static function formatMarks(array &$grid, int $mask): void
    {
        $size = count($grid);
        $remainder = $mask;
        for ($i = 0; $i < 10; $i++) {
            $remainder = $remainder << 1 ^ ($remainder >> 9) * 0x537;
        }
        $bits = ($mask << 10 | $remainder) ^ 0x5412;
        for ($i = 0; $i < 15; $i++) {
            $dark = ($bits >> $i & 1) === 1;
            $grid[$i < 6 ? $i : ($i < 8 ? $i + 1 : $size - 15 + $i)][8] = $dark;
            $grid[8][$i < 8 ? $size - 1 - $i : ($i === 8 ? 7 : 14 - $i)] = $dark;
        }
        $grid[$size - 8][8] = true;
    }

    private static function penalty(array $grid): int
    {
        $size = count($grid);
        $penalty = $dark = 0;
        $lines = [];
        for ($i = 0; $i < $size; $i++) {
            $lines[] = implode('', array_map(fn ($module) => $module ? '1' : '0', $grid[$i]));
            $lines[] = implode('', array_map(fn ($row) => $row[$i] ? '1' : '0', $grid));
            $dark += count(array_filter($grid[$i]));
        }
        foreach ($lines as $line) {
            preg_match_all('/0{5,}|1{5,}/', $line, $runs);
            foreach ($runs[0] as $run) {
                $penalty += strlen($run) - 2;
            }
            $penalty += 40 * (preg_match_all('/(?=10111010000|00001011101)/', $line));
        }
        for ($y = 1; $y < $size; $y++) {
            for ($x = 1; $x < $size; $x++) {
                if ($grid[$y][$x] === $grid[$y - 1][$x] && $grid[$y][$x] === $grid[$y][$x - 1] && $grid[$y][$x] === $grid[$y - 1][$x - 1]) {
                    $penalty += 3;
                }
            }
        }
        return $penalty + 10 * intdiv((int) abs($dark * 100 / ($size * $size) - 50), 5);
    }
}
