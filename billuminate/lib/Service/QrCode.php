<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Service;

/**
 * A QR code encoder (ISO/IEC 18004), only as far as the GiroCode needs it:
 * byte mode, error correction level M, versions 1 to 13. The EPC guideline
 * for the GiroCode prescribes exactly that, and version 13 holds its maximum
 * of 331 bytes.
 *
 * Written here instead of taken from a library, like the PDF reader: the app
 * ships no third-party PHP code. tests/qr/qrcode_probe.php compares every
 * module with reference symbols of an independent encoder.
 */
final class QrCode {
    /** The most bytes version 13 holds at level M, and the EPC limit. */
    public const MAX_BYTES = 331;

    /**
     * Level M per version: error correction codewords per block, then groups
     * of [number of blocks, data codewords per block].
     */
    private const BLOCKS = [
        1 => [10, [[1, 16]]],
        2 => [16, [[1, 28]]],
        3 => [26, [[1, 44]]],
        4 => [18, [[2, 32]]],
        5 => [24, [[2, 43]]],
        6 => [16, [[4, 27]]],
        7 => [18, [[4, 31]]],
        8 => [22, [[2, 38], [2, 39]]],
        9 => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]],
        11 => [30, [[1, 50], [4, 51]]],
        12 => [22, [[6, 36], [2, 37]]],
        13 => [22, [[8, 37], [1, 38]]],
    ];

    /** Centre rows and columns of the alignment patterns per version. */
    private const ALIGNMENT = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
        7 => [6, 22, 38],
        8 => [6, 24, 42],
        9 => [6, 26, 46],
        10 => [6, 28, 50],
        11 => [6, 30, 54],
        12 => [6, 32, 58],
        13 => [6, 34, 62],
    ];

    /**
     * @param int|null $mask 0 to 7, or null for the mask with the lowest penalty
     * @return array{version: int, mask: int, modules: list<string>} one string
     *         per row, "1" dark and "0" light, without the quiet zone
     * @throws \InvalidArgumentException for more than MAX_BYTES or an unknown mask
     */
    public static function encode(string $data, ?int $mask = null): array {
        $length = strlen($data);
        if ($length > self::MAX_BYTES) {
            throw new \InvalidArgumentException('too much data for a GiroCode');
        }
        if ($mask !== null && ($mask < 0 || $mask > 7)) {
            throw new \InvalidArgumentException('mask must be 0 to 7');
        }
        $version = self::version($length);
        $size = 17 + 4 * $version;

        [$modules, $isFunction] = self::functionPatterns($version, $size);
        self::placeData($modules, $isFunction, self::codewords($data, $version), $size);

        if ($mask === null) {
            $mask = 0;
            $best = PHP_INT_MAX;
            for ($m = 0; $m < 8; $m++) {
                $trial = $modules;
                self::applyMask($trial, $isFunction, $m, $size);
                self::drawFormat($trial, $isFunction, $m, $size);
                $score = self::penalty($trial, $size);
                if ($score < $best) {
                    $best = $score;
                    $mask = $m;
                }
            }
        }
        self::applyMask($modules, $isFunction, $mask, $size);
        self::drawFormat($modules, $isFunction, $mask, $size);

        $rows = [];
        foreach ($modules as $row) {
            $rows[] = implode('', array_map(static fn (bool $dark): string => $dark ? '1' : '0', $row));
        }
        return ['version' => $version, 'mask' => $mask, 'modules' => $rows];
    }

    /** Data codewords of a version: the sum over its blocks. */
    private static function dataCodewords(int $version): int {
        $n = 0;
        foreach (self::BLOCKS[$version][1] as [$blocks, $perBlock]) {
            $n += $blocks * $perBlock;
        }
        return $n;
    }

    /** The smallest version that holds the bytes, with mode and count bits. */
    private static function version(int $length): int {
        foreach (array_keys(self::BLOCKS) as $version) {
            $countBits = $version <= 9 ? 8 : 16;
            if (4 + $countBits + 8 * $length <= 8 * self::dataCodewords($version)) {
                return $version;
            }
        }
        throw new \InvalidArgumentException('too much data for a GiroCode');
    }

    /**
     * The final codeword sequence: data with mode, count, terminator and pad
     * bytes, split into blocks, each with its error correction, interleaved.
     *
     * @return list<int>
     */
    private static function codewords(string $data, int $version): array {
        $capacity = 8 * self::dataCodewords($version);
        $bits = '0100' . str_pad(decbin(strlen($data)), $version <= 9 ? 8 : 16, '0', STR_PAD_LEFT);
        foreach (str_split($data) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', min(4, $capacity - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        for ($pad = 0; strlen($bits) < $capacity; $pad ^= 1) {
            $bits .= $pad === 0 ? '11101100' : '00010001';
        }
        // Eight bits each: bindec() gives an int for every one of them.
        $bytes = array_map(static fn (string $byte): int => (int)bindec($byte), str_split($bits, 8));

        [$ecLength, $groups] = self::BLOCKS[$version];
        $divisor = self::divisor($ecLength);
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        foreach ($groups as [$blocks, $perBlock]) {
            for ($b = 0; $b < $blocks; $b++) {
                $block = array_slice($bytes, $offset, $perBlock);
                $offset += $perBlock;
                $dataBlocks[] = $block;
                $ecBlocks[] = self::remainder($block, $divisor);
            }
        }

        $out = [];
        $longest = max(array_map('count', $dataBlocks));
        for ($i = 0; $i < $longest; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $out[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $ecLength; $i++) {
            foreach ($ecBlocks as $block) {
                $out[] = $block[$i];
            }
        }
        return $out;
    }

    /** Product of two elements of GF(256) with the polynomial 0x11D. */
    private static function multiply(int $x, int $y): int {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }

    /**
     * Coefficients of the generator polynomial of the given degree, highest
     * first and without the leading 1.
     *
     * @return array<int, int>
     */
    private static function divisor(int $degree): array {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::multiply($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::multiply($root, 0x02);
        }
        return $result;
    }

    /**
     * The error correction codewords of one block.
     *
     * @param list<int> $data
     * @param array<int, int> $divisor
     * @return array<int, int>
     */
    private static function remainder(array $data, array $divisor): array {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coefficient) {
                $result[$i] ^= self::multiply($coefficient, $factor);
            }
        }
        return $result;
    }

    /**
     * Finder, timing and alignment patterns, version information, and the
     * reserved format areas.
     *
     * @return array{0: array<int, array<int, bool>>, 1: array<int, array<int, bool>>} modules, and
     *         which of them belong to a function pattern
     */
    private static function functionPatterns(int $version, int $size): array {
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $isFunction = $modules;
        $set = static function (int $x, int $y, bool $dark) use (&$modules, &$isFunction): void {
            $modules[$y][$x] = $dark;
            $isFunction[$y][$x] = true;
        };

        for ($i = 0; $i < $size; $i++) {
            $set(6, $i, $i % 2 === 0);
            $set($i, 6, $i % 2 === 0);
        }
        // Finders with their separators, around the three centres.
        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) {
                        $distance = max(abs($dx), abs($dy));
                        $set($x, $y, $distance !== 2 && $distance !== 4);
                    }
                }
            }
        }
        $centres = self::ALIGNMENT[$version];
        $last = count($centres) - 1;
        foreach ($centres as $i => $cx) {
            foreach ($centres as $j => $cy) {
                // The three corners where a finder sits.
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $set($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        // Reserve the format areas; the real bits come with the mask.
        self::drawFormat($modules, $isFunction, 0, $size);
        if ($version >= 7) {
            $rem = $version;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = ($version << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $dark = (($bits >> $i) & 1) === 1;
                $a = $size - 11 + $i % 3;
                $b = intdiv($i, 3);
                $set($a, $b, $dark);
                $set($b, $a, $dark);
            }
        }
        return [$modules, $isFunction];
    }

    /**
     * Format information (level M and the mask) in both copies, and the dark
     * module next to the lower one.
     *
     * @param array<int, array<int, bool>> $modules
     * @param array<int, array<int, bool>> $isFunction
     */
    private static function drawFormat(array &$modules, array &$isFunction, int $mask, int $size): void {
        $data = $mask; // the level bits of M are 00
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $set = static function (int $x, int $y, bool $dark) use (&$modules, &$isFunction): void {
            $modules[$y][$x] = $dark;
            $isFunction[$y][$x] = true;
        };
        $bit = static fn (int $i): bool => (($bits >> $i) & 1) === 1;

        for ($i = 0; $i <= 5; $i++) {
            $set(8, $i, $bit($i));
        }
        $set(8, 7, $bit(6));
        $set(8, 8, $bit(7));
        $set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $set(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $set($size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $set(8, $size - 15 + $i, $bit($i));
        }
        $set(8, $size - 8, true);
    }

    /**
     * The codeword bits in the zigzag order: column pairs from the right,
     * up and down in turn, column 6 left out. Modules left over stay light.
     *
     * @param array<int, array<int, bool>> $modules
     * @param array<int, array<int, bool>> $isFunction
     * @param list<int> $codewords
     */
    private static function placeData(array &$modules, array $isFunction, array $codewords, int $size): void {
        $total = 8 * count($codewords);
        $i = 0;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            $upward = (($right + 1) & 2) === 0;
            for ($vert = 0; $vert < $size; $vert++) {
                $y = $upward ? $size - 1 - $vert : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    if (!$isFunction[$y][$x] && $i < $total) {
                        $modules[$y][$x] = (($codewords[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    /**
     * @param array<int, array<int, bool>> $modules
     * @param array<int, array<int, bool>> $isFunction
     */
    private static function applyMask(array &$modules, array $isFunction, int $mask, int $size): void {
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($isFunction[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    default => (($x + $y) % 2 + ($x * $y) % 3) % 2 === 0,
                };
                if ($invert) {
                    $modules[$y][$x] = !$modules[$y][$x];
                }
            }
        }
    }

    /**
     * The penalty of a masked symbol (ISO/IEC 18004, 7.8.3): runs, 2x2
     * blocks, finder-like patterns and the balance of dark and light.
     *
     * @param array<int, array<int, bool>> $modules
     */
    private static function penalty(array $modules, int $size): int {
        $result = 0;
        $columns = [];
        for ($x = 0; $x < $size; $x++) {
            $columns[] = array_column($modules, $x);
        }
        foreach ([$modules, $columns] as $lines) {
            foreach ($lines as $line) {
                $runColor = false;
                $run = 0;
                $history = [0, 0, 0, 0, 0, 0, 0];
                foreach ($line as $dark) {
                    if ($dark === $runColor) {
                        $run++;
                        if ($run === 5) {
                            $result += 3;
                        } elseif ($run > 5) {
                            $result++;
                        }
                    } else {
                        self::addHistory($run, $history, $size);
                        if (!$runColor) {
                            $result += self::finderLike($history) * 40;
                        }
                        $runColor = $dark;
                        $run = 1;
                    }
                }
                // Close the line: the quiet zone beyond it counts as light.
                if ($runColor) {
                    self::addHistory($run, $history, $size);
                    $run = 0;
                }
                self::addHistory($run + $size, $history, $size);
                $result += self::finderLike($history) * 40;
            }
        }
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $c = $modules[$y][$x];
                if ($c === $modules[$y][$x + 1] && $c === $modules[$y + 1][$x] && $c === $modules[$y + 1][$x + 1]) {
                    $result += 3;
                }
            }
        }
        $dark = 0;
        foreach ($modules as $row) {
            $dark += count(array_filter($row));
        }
        $total = $size * $size;
        $k = intdiv(abs($dark * 20 - $total * 10) + $total - 1, $total) - 1;
        return $result + $k * 10;
    }

    /**
     * Pushes a run length to the front of the last seven; the first run of a
     * line gets the light quiet zone before it added.
     *
     * @param list<int> $history
     */
    private static function addHistory(int $run, array &$history, int $size): void {
        if ($history[0] === 0) {
            $run += $size;
        }
        array_pop($history);
        array_unshift($history, $run);
    }

    /**
     * How many finder-like patterns (dark 1:1:3:1:1 with four light modules
     * on one side) end at the latest runs: 0, 1 or 2.
     *
     * @param list<int> $history
     */
    private static function finderLike(array $history): int {
        $n = $history[1];
        $core = $n > 0 && $history[2] === $n && $history[3] === $n * 3 && $history[4] === $n && $history[5] === $n;
        return ($core && $history[0] >= $n * 4 && $history[6] >= $n ? 1 : 0)
            + ($core && $history[6] >= $n * 4 && $history[0] >= $n ? 1 : 0);
    }
}
