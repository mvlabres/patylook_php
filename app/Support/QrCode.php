<?php

declare(strict_types=1);

namespace Patylook\Support;

use InvalidArgumentException;

/**
 * A QR Code generator (ISO/IEC 18004) for short texts: byte mode, error correction level M, versions 1 to 40.
 * Pure PHP so it needs no library and no image of its own: callers read the modules with isDark() and draw them.
 */
final class QrCode
{
    /** Error correction codewords per block, level M, indexed by version (index 0 unused). */
    private const ECC_PER_BLOCK = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28];

    /** Number of error correction blocks, level M, indexed by version (index 0 unused). */
    private const BLOCKS = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49];

    /** The two format bits of level M. */
    private const FORMAT_LEVEL_M = 0;

    /** @var list<list<bool>> modules[y][x], true = dark */
    private array $modules = [];

    /** @var list<list<bool>> true where a module belongs to a pattern (not to data) */
    private array $function = [];

    private int $size;

    private function __construct(private readonly int $version, string $data)
    {
        $this->size = $version * 4 + 17;
        $this->modules = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->function = $this->modules;
        $this->drawFunctionPatterns();
        $this->drawCodewords($this->addEccAndInterleave($this->dataCodewords($data)));

        $best = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->applyMask($mask);
            $this->drawFormatBits($mask);
            $penalty = $this->penalty();
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $best = $mask;
            }
            $this->applyMask($mask); // masking twice undoes it
        }
        $this->applyMask($best);
        $this->drawFormatBits($best);
    }

    /** @throws InvalidArgumentException when the text does not fit the largest QR Code */
    public static function encode(string $text): self
    {
        $bytes = strlen($text);
        for ($version = 1; $version <= 40; $version++) {
            $capacityBits = self::dataCodewordCount($version) * 8;
            $needed = 4 + ($version <= 9 ? 8 : 16) + $bytes * 8;
            if ($needed <= $capacityBits) {
                return new self($version, $text);
            }
        }
        throw new InvalidArgumentException('texto grande demais para um QR Code');
    }

    /** Modules per side (quiet zone not included). */
    public function size(): int
    {
        return $this->size;
    }

    public function isDark(int $x, int $y): bool
    {
        return $x >= 0 && $y >= 0 && $x < $this->size && $y < $this->size && $this->modules[$y][$x];
    }

    // ---- Data ---------------------------------------------------------------------------------------------------

    private static function rawModuleCount(int $version): int
    {
        $result = (16 * $version + 128) * $version + 64;
        if ($version >= 2) {
            $align = intdiv($version, 7) + 2;
            $result -= (25 * $align - 10) * $align - 55;
            if ($version >= 7) {
                $result -= 36;
            }
        }
        return $result;
    }

    private static function dataCodewordCount(int $version): int
    {
        return intdiv(self::rawModuleCount($version), 8) - self::ECC_PER_BLOCK[$version] * self::BLOCKS[$version];
    }

    /** @return list<int> */
    private function dataCodewords(string $text): array
    {
        $bits = [];
        $append = static function (int $value, int $count) use (&$bits): void {
            for ($i = $count - 1; $i >= 0; $i--) {
                $bits[] = ($value >> $i) & 1;
            }
        };
        $append(0b0100, 4); // byte mode
        $append(strlen($text), $this->version <= 9 ? 8 : 16);
        foreach (str_split($text) as $char) {
            $append(ord($char), 8);
        }

        $capacity = self::dataCodewordCount($this->version) * 8;
        $append(0, min(4, $capacity - count($bits)));
        $append(0, (8 - count($bits) % 8) % 8);

        $codewords = [];
        foreach (array_chunk($bits, 8) as $byte) {
            $codewords[] = bindec(implode('', $byte));
        }
        for ($pad = 0xEC; count($codewords) < $capacity / 8; $pad ^= 0xEC ^ 0x11) {
            $codewords[] = $pad;
        }
        return $codewords;
    }

    /**
     * @param list<int> $data
     * @return list<int>
     */
    private function addEccAndInterleave(array $data): array
    {
        $blocks = self::BLOCKS[$this->version];
        $eccLen = self::ECC_PER_BLOCK[$this->version];
        $raw = intdiv(self::rawModuleCount($this->version), 8);
        $shortBlocks = $blocks - $raw % $blocks;
        $shortLen = intdiv($raw, $blocks);

        $divisor = self::reedSolomonDivisor($eccLen);
        $split = [];
        for ($i = 0, $offset = 0; $i < $blocks; $i++) {
            $length = $shortLen - $eccLen + ($i < $shortBlocks ? 0 : 1);
            $block = array_slice($data, $offset, $length);
            $offset += $length;
            $ecc = self::reedSolomonRemainder($block, $divisor);
            // A short block gets a placeholder where the long ones carry one more data byte, so the ECC lines up.
            $split[] = [...$block, ...($i < $shortBlocks ? [0] : []), ...$ecc];
        }

        $result = [];
        for ($i = 0; $i < count($split[0]); $i++) {
            foreach ($split as $j => $block) {
                if ($i !== $shortLen - $eccLen || $j >= $shortBlocks) {
                    $result[] = $block[$i];
                }
            }
        }
        return $result;
    }

    // ---- Reed-Solomon over GF(256), polynomial 0x11D -------------------------------------------------------------

    private static function gfMultiply(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }

    /** @return list<int> */
    private static function reedSolomonDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMultiply($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMultiply($root, 0x02);
        }
        return $result;
    }

    /**
     * @param list<int> $data
     * @param list<int> $divisor
     * @return list<int>
     */
    private static function reedSolomonRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coefficient) {
                $result[$i] ^= self::gfMultiply($coefficient, $factor);
            }
        }
        return $result;
    }

    // ---- Patterns -----------------------------------------------------------------------------------------------

    private function setFunction(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->function[$y][$x] = true;
    }

    private function drawFunctionPatterns(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->setFunction(6, $i, $i % 2 === 0);
            $this->setFunction($i, 6, $i % 2 === 0);
        }
        $this->drawFinder(3, 3);
        $this->drawFinder($this->size - 4, 3);
        $this->drawFinder(3, $this->size - 4);

        $positions = $this->alignmentPositions();
        $count = count($positions);
        foreach ($positions as $i => $cx) {
            foreach ($positions as $j => $cy) {
                $corner = ($i === 0 && $j === 0) || ($i === 0 && $j === $count - 1) || ($i === $count - 1 && $j === 0);
                if (!$corner) {
                    $this->drawAlignment($cx, $cy);
                }
            }
        }

        $this->drawFormatBits(0); // reserves the area; drawn again with the chosen mask
        $this->drawVersion();
    }

    private function drawFinder(int $cx, int $cy): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $distance = max(abs($dx), abs($dy));
                $x = $cx + $dx;
                $y = $cy + $dy;
                if ($x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size) {
                    $this->setFunction($x, $y, $distance !== 2 && $distance !== 4);
                }
            }
        }
    }

    private function drawAlignment(int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $this->setFunction($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
            }
        }
    }

    /** @return list<int> */
    private function alignmentPositions(): array
    {
        if ($this->version === 1) {
            return [];
        }
        $count = intdiv($this->version, 7) + 2;
        $step = $this->version === 32 ? 26 : intdiv($this->version * 4 + $count * 2 + 1, $count * 2 - 2) * 2;
        $positions = [];
        for ($position = $this->size - 7; count($positions) < $count - 1; $position -= $step) {
            array_unshift($positions, $position);
        }
        array_unshift($positions, 6);
        return $positions;
    }

    private function drawFormatBits(int $mask): void
    {
        $data = self::FORMAT_LEVEL_M << 3 | $mask;
        $remainder = $data;
        for ($i = 0; $i < 10; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 9) * 0x537);
        }
        $bits = ($data << 10 | $remainder) ^ 0x5412;
        $bit = static fn (int $i): bool => (($bits >> $i) & 1) === 1;

        for ($i = 0; $i <= 5; $i++) {
            $this->setFunction(8, $i, $bit($i));
        }
        $this->setFunction(8, 7, $bit(6));
        $this->setFunction(8, 8, $bit(7));
        $this->setFunction(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->setFunction(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->setFunction($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->setFunction(8, $this->size - 15 + $i, $bit($i));
        }
        $this->setFunction(8, $this->size - 8, true); // the always-dark module
    }

    private function drawVersion(): void
    {
        if ($this->version < 7) {
            return;
        }
        $remainder = $this->version;
        for ($i = 0; $i < 12; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 11) * 0x1F25);
        }
        $bits = $this->version << 12 | $remainder;
        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) === 1;
            $a = $this->size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $this->setFunction($a, $b, $dark);
            $this->setFunction($b, $a, $dark);
        }
    }

    // ---- Placement, masking and scoring ---------------------------------------------------------------------------

    /** @param list<int> $codewords */
    private function drawCodewords(array $codewords): void
    {
        $total = count($codewords) * 8;
        $i = 0;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $this->size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $this->size - 1 - $vert : $vert;
                    if (!$this->function[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (($codewords[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($invert && !$this->function[$y][$x]) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    /** The standard four penalty rules: runs, 2x2 blocks, finder-like patterns and dark/light balance. */
    private function penalty(): int
    {
        $score = 0;
        $n = $this->size;
        $dark = 0;

        $lines = [];
        for ($i = 0; $i < $n; $i++) {
            $row = [];
            $column = [];
            for ($j = 0; $j < $n; $j++) {
                $row[] = $this->modules[$i][$j];
                $column[] = $this->modules[$j][$i];
                $dark += $this->modules[$i][$j] ? 1 : 0;
            }
            $lines[] = $row;
            $lines[] = $column;
        }
        foreach ($lines as $line) {
            $run = 1;
            for ($j = 1; $j <= $n; $j++) {
                if ($j < $n && $line[$j] === $line[$j - 1]) {
                    $run++;
                    continue;
                }
                if ($run >= 5) {
                    $score += 3 + $run - 5;
                }
                $run = 1;
            }
            $text = implode('', array_map(static fn (bool $b): string => $b ? '1' : '0', $line));
            $score += 40 * (substr_count($text, '10111010000') + substr_count($text, '00001011101'));
        }

        for ($y = 0; $y < $n - 1; $y++) {
            for ($x = 0; $x < $n - 1; $x++) {
                $c = $this->modules[$y][$x];
                if ($c === $this->modules[$y][$x + 1] && $c === $this->modules[$y + 1][$x] && $c === $this->modules[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }

        $total = $n * $n;
        $k = intdiv(abs($dark * 20 - $total * 10) + $total - 1, $total) - 1;
        return $score + max(0, $k) * 10;
    }
}
