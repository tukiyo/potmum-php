<?php
declare(strict_types=1);

namespace Potmum\Core;

use RuntimeException;

/**
 * Self-contained pure-PHP ISO/IEC 18004 QR Code (Model 2, Byte mode, EC Level M, Versions 1-12)
 * SVG generator. Zero external dependencies, zero GD/Imagick, zero external network calls.
 */
class QrCode
{
    /**
     * EC Level M parameters per Version (1..12):
     * [totalDataCodewords, ecCodewordsPerBlock, group1Blocks, group1DataCW, group2Blocks, group2DataCW]
     */
    private const VERSION_SPEC_M = [
        1  => [16,  10, 1, 16, 0, 0],
        2  => [28,  16, 1, 28, 0, 0],
        3  => [44,  26, 1, 44, 0, 0],
        4  => [64,  18, 2, 32, 0, 0],
        5  => [86,  24, 2, 43, 0, 0],
        6  => [108, 16, 4, 27, 0, 0],
        7  => [124, 18, 4, 31, 0, 0],
        8  => [154, 22, 2, 38, 2, 39],
        9  => [182, 22, 3, 36, 2, 37],
        10 => [216, 26, 4, 43, 1, 44],
        11 => [254, 30, 1, 50, 4, 51],
        12 => [290, 22, 6, 36, 2, 37],
    ];

    private const ALIGNMENT_POS = [
        1  => [],
        2  => [6, 18],
        3  => [6, 22],
        4  => [6, 26],
        5  => [6, 30],
        6  => [6, 34],
        7  => [6, 22, 38],
        8  => [6, 24, 42],
        9  => [6, 26, 46],
        10 => [6, 28, 50],
        11 => [6, 30, 54],
        12 => [6, 32, 58],
    ];

    /** Precomputed 15-bit format info for EC Level M (00) + masks 0..7 (with XOR mask 0x5412). */
    private const FORMAT_INFO_M = [
        0 => 0x5412,
        1 => 0x5125,
        2 => 0x5E7C,
        3 => 0x5B4B,
        4 => 0x45F9,
        5 => 0x40CE,
        6 => 0x4F97,
        7 => 0x4AA0,
    ];

    /** Precomputed 18-bit version info for Versions 7..12. */
    private const VERSION_INFO = [
        7  => 0x07C94,
        8  => 0x085BC,
        9  => 0x09A99,
        10 => 0x0A4D3,
        11 => 0x0BBF6,
        12 => 0x0C762,
    ];

    /**
     * Render a QR code as a crisp inline SVG string.
     */
    public static function svg(string $text, int $sizePx = 220, int $quietZone = 4): string
    {
        $matrix = self::encodeMatrix($text);
        $dim = count($matrix);
        $total = $dim + $quietZone * 2;

        $paths = [];
        for ($y = 0; $y < $dim; $y++) {
            $row = $matrix[$y];
            $x = 0;
            while ($x < $dim) {
                if (!$row[$x]) {
                    $x++;
                    continue;
                }
                $startX = $x;
                while ($x < $dim && $row[$x]) {
                    $x++;
                }
                $w = $x - $startX;
                $px = $startX + $quietZone;
                $py = $y + $quietZone;
                $paths[] = "M{$px},{$py}h{$w}v1h-{$w}z";
            }
        }
        $d = implode('', $paths);

        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $sizePx . '" height="' . $sizePx
            . '" viewBox="0 0 ' . $total . ' ' . $total . '" shape-rendering="crispEdges" role="img" aria-label="QR Code">'
            . '<rect width="100%" height="100%" fill="#ffffff"/>'
            . '<path d="' . $d . '" fill="#000000"/>'
            . '</svg>';
    }

    /**
     * Encode text into a 2D boolean module matrix ($matrix[$y][$x] === true means dark).
     *
     * @return array<int, array<int, bool>>
     */
    public static function encodeMatrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $byteLen = count($bytes);

        // Select smallest version that fits Byte mode header + payload
        $version = 0;
        foreach (self::VERSION_SPEC_M as $v => $spec) {
            $charCountBits = $v <= 9 ? 8 : 16;
            $requiredBits = 4 + $charCountBits + ($byteLen * 8);
            if ($requiredBits <= $spec[0] * 8) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            throw new RuntimeException('QRコードのデータ長が上限を超えています。');
        }

        $spec = self::VERSION_SPEC_M[$version];
        $dataCodewords = self::buildDataCodewords($bytes, $version, $spec[0]);
        $finalCodewords = self::interleaveWithEc($dataCodewords, $spec);

        $dim = $version * 4 + 17;
        $modules = array_fill(0, $dim, array_fill(0, $dim, false));
        $isFunc = array_fill(0, $dim, array_fill(0, $dim, false));

        self::drawFunctionPatterns($modules, $isFunc, $version, $dim);
        self::placeDataBits($modules, $isFunc, $finalCodewords, $dim);

        // Choose mask (0..7) with lowest penalty score per ISO/IEC 18004
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        $bestMatrix = $modules;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::applyMask($modules, $isFunc, $mask, $dim);
            self::drawFormatBits($candidate, self::FORMAT_INFO_M[$mask], $dim);
            if ($version >= 7) {
                self::drawVersionBits($candidate, self::VERSION_INFO[$version], $dim);
            }
            $penalty = self::penaltyScore($candidate, $dim);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
                $bestMatrix = $candidate;
            }
        }

        return $bestMatrix;
    }

    private static function buildDataCodewords(array $bytes, int $version, int $capacityCw): array
    {
        $bits = [];
        $pushBits = static function (int $val, int $len) use (&$bits): void {
            for ($i = $len - 1; $i >= 0; $i--) {
                $bits[] = ($val >> $i) & 1;
            }
        };

        // Mode indicator: Byte mode = 0100
        $pushBits(0b0100, 4);
        // Character count indicator
        $pushBits(count($bytes), $version <= 9 ? 8 : 16);
        foreach ($bytes as $b) {
            $pushBits($b, 8);
        }

        $maxBits = $capacityCw * 8;
        // Terminator (up to 4 zero bits)
        $term = min(4, $maxBits - count($bits));
        $pushBits(0, $term);
        // Pad to byte boundary
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $codewords = [];
        $bitCount = count($bits);
        for ($i = 0; $i < $bitCount; $i += 8) {
            $byte = 0;
            for ($j = 0; $j < 8; $j++) {
                $byte = ($byte << 1) | $bits[$i + $j];
            }
            $codewords[] = $byte;
        }

        // Pad alternating 0xEC, 0x11
        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($codewords) < $capacityCw) {
            $codewords[] = $padBytes[$padIdx];
            $padIdx = 1 - $padIdx;
        }
        return $codewords;
    }

    private static function interleaveWithEc(array $dataCodewords, array $spec): array
    {
        [$totalData, $ecLen, $g1Blocks, $g1Cw, $g2Blocks, $g2Cw] = $spec;
        $dataBlocks = [];
        $ecBlocks = [];
        $genPoly = self::rsGeneratorPoly($ecLen);

        $offset = 0;
        for ($i = 0; $i < $g1Blocks; $i++) {
            $blk = array_slice($dataCodewords, $offset, $g1Cw);
            $offset += $g1Cw;
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rsComputeRemainder($blk, $genPoly);
        }
        for ($i = 0; $i < $g2Blocks; $i++) {
            $blk = array_slice($dataCodewords, $offset, $g2Cw);
            $offset += $g2Cw;
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rsComputeRemainder($blk, $genPoly);
        }

        $result = [];
        $maxDataLen = max($g1Cw, $g2Cw);
        for ($col = 0; $col < $maxDataLen; $col++) {
            foreach ($dataBlocks as $blk) {
                if (isset($blk[$col])) {
                    $result[] = $blk[$col];
                }
            }
        }
        for ($col = 0; $col < $ecLen; $col++) {
            foreach ($ecBlocks as $ec) {
                $result[] = $ec[$col];
            }
        }
        return $result;
    }

    private static function gfMul(int $a, int $b): int
    {
        $res = 0;
        for ($i = 0; $i < 8; $i++) {
            if (($b & 1) !== 0) {
                $res ^= $a;
            }
            $hi = ($a & 0x80) !== 0;
            $a = ($a << 1) & 0xFF;
            if ($hi) {
                $a ^= 0x1D; // x^8 + x^4 + x^3 + x^2 + 1 (0x11D)
            }
            $b >>= 1;
        }
        return $res;
    }

    private static function rsGeneratorPoly(int $degree): array
    {
        $poly = [1];
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            for ($j = 0; $j < count($poly); $j++) {
                $next[$j] ^= $poly[$j];
                $next[$j + 1] ^= self::gfMul($poly[$j], $root);
            }
            $poly = $next;
            $root = self::gfMul($root, 2);
        }
        // Drop leading 1 (monic)
        return array_slice($poly, 1);
    }

    private static function rsComputeRemainder(array $data, array $genPoly): array
    {
        $ecLen = count($genPoly);
        $rem = array_fill(0, $ecLen, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($rem);
            $rem[] = 0;
            for ($i = 0; $i < $ecLen; $i++) {
                $rem[$i] ^= self::gfMul($genPoly[$i], $factor);
            }
        }
        return $rem;
    }

    private static function drawFunctionPatterns(array &$m, array &$f, int $version, int $dim): void
    {
        // Timing patterns
        for ($i = 0; $i < $dim; $i++) {
            $dark = ($i % 2) === 0;
            $m[6][$i] = $dark;
            $f[6][$i] = true;
            $m[$i][6] = $dark;
            $f[$i][6] = true;
        }

        // Finder patterns + separators
        self::drawFinder($m, $f, 0, 0, $dim);
        self::drawFinder($m, $f, $dim - 7, 0, $dim);
        self::drawFinder($m, $f, 0, $dim - 7, $dim);

        // Alignment patterns
        $pos = self::ALIGNMENT_POS[$version];
        $cnt = count($pos);
        for ($i = 0; $i < $cnt; $i++) {
            for ($j = 0; $j < $cnt; $j++) {
                if (
                    ($i === 0 && $j === 0) ||
                    ($i === 0 && $j === $cnt - 1) ||
                    ($i === $cnt - 1 && $j === 0)
                ) {
                    continue;
                }
                self::drawAlignment($m, $f, $pos[$i], $pos[$j]);
            }
        }

        // Reserve format info areas
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $f[8][$i] = true;
                $f[$i][8] = true;
            }
        }
        for ($i = $dim - 8; $i < $dim; $i++) {
            $f[8][$i] = true;
            $f[$i][8] = true;
        }
        // Dark module
        $m[$dim - 8][8] = true;
        $f[$dim - 8][8] = true;

        // Reserve version info areas (versions >= 7)
        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $f[$i][$dim - 11 + $j] = true;
                    $f[$dim - 11 + $j][$i] = true;
                }
            }
        }
    }

    private static function drawFinder(array &$m, array &$f, int $ox, int $oy, int $dim): void
    {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $x = $ox + $dx;
                $y = $oy + $dy;
                if ($x < 0 || $y < 0 || $x >= $dim || $y >= $dim) {
                    continue;
                }
                $inBorder = ($dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6) &&
                    ($dx === 0 || $dx === 6 || $dy === 0 || $dy === 6);
                $inCore = ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4);
                $m[$y][$x] = $inBorder || $inCore;
                $f[$y][$x] = true;
            }
        }
    }

    private static function drawAlignment(array &$m, array &$f, int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $dist = max(abs($dx), abs($dy));
                $m[$cy + $dy][$cx + $dx] = ($dist !== 1);
                $f[$cy + $dy][$cx + $dx] = true;
            }
        }
    }

    private static function placeDataBits(array &$m, array $f, array $codewords, int $dim): void
    {
        $totalBits = count($codewords) * 8;
        $bitIdx = 0;
        $upward = true;

        for ($right = $dim - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($step = 0; $step < $dim; $step++) {
                $y = $upward ? ($dim - 1 - $step) : $step;
                for ($colOffset = 0; $colOffset < 2; $colOffset++) {
                    $x = $right - $colOffset;
                    if ($f[$y][$x]) {
                        continue;
                    }
                    $dark = false;
                    if ($bitIdx < $totalBits) {
                        $cw = $codewords[$bitIdx >> 3];
                        $dark = (($cw >> (7 - ($bitIdx & 7))) & 1) !== 0;
                        $bitIdx++;
                    }
                    $m[$y][$x] = $dark;
                }
            }
            $upward = !$upward;
        }
    }

    private static function applyMask(array $m, array $f, int $mask, int $dim): array
    {
        $out = $m;
        for ($y = 0; $y < $dim; $y++) {
            for ($x = 0; $x < $dim; $x++) {
                if ($f[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($x + $y) % 2) === 0,
                    1 => ($y % 2) === 0,
                    2 => ($x % 3) === 0,
                    3 => (($x + $y) % 3) === 0,
                    4 => (((int)($y / 2) + (int)($x / 3)) % 2) === 0,
                    5 => ((($x * $y) % 2) + (($x * $y) % 3)) === 0,
                    6 => (((($x * $y) % 2) + (($x * $y) % 3)) % 2) === 0,
                    7 => (((($x + $y) % 2) + (($x * $y) % 3)) % 2) === 0,
                    default => false,
                };
                if ($invert) {
                    $out[$y][$x] = !$out[$y][$x];
                }
            }
        }
        return $out;
    }

    private static function drawFormatBits(array &$m, int $bits, int $dim): void
    {
        // Primary copy around top-left finder
        for ($i = 0; $i <= 5; $i++) {
            $m[$i][8] = (($bits >> $i) & 1) !== 0;
        }
        $m[7][8] = (($bits >> 6) & 1) !== 0;
        $m[8][8] = (($bits >> 7) & 1) !== 0;
        $m[8][7] = (($bits >> 8) & 1) !== 0;
        for ($i = 9; $i < 15; $i++) {
            $m[8][14 - $i] = (($bits >> $i) & 1) !== 0;
        }

        // Secondary copy around top-right and bottom-left finders
        for ($i = 0; $i < 8; $i++) {
            $m[8][$dim - 1 - $i] = (($bits >> $i) & 1) !== 0;
        }
        for ($i = 8; $i < 15; $i++) {
            $m[$dim - 15 + $i][8] = (($bits >> $i) & 1) !== 0;
        }
        $m[$dim - 8][8] = true;
    }

    private static function drawVersionBits(array &$m, int $bits, int $dim): void
    {
        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) !== 0;
            $a = $dim - 11 + ($i % 3);
            $b = (int)($i / 3);
            $m[$b][$a] = $dark;
            $m[$a][$b] = $dark;
        }
    }

    private static function penaltyScore(array $m, int $dim): int
    {
        $score = 0;

        // Rule 1: Runs of 5+ same-colored modules in rows and columns
        for ($y = 0; $y < $dim; $y++) {
            $runColor = $m[$y][0];
            $runLen = 1;
            for ($x = 1; $x < $dim; $x++) {
                if ($m[$y][$x] === $runColor) {
                    $runLen++;
                    if ($runLen === 5) {
                        $score += 3;
                    } elseif ($runLen > 5) {
                        $score += 1;
                    }
                } else {
                    $runColor = $m[$y][$x];
                    $runLen = 1;
                }
            }
        }
        for ($x = 0; $x < $dim; $x++) {
            $runColor = $m[0][$x];
            $runLen = 1;
            for ($y = 1; $y < $dim; $y++) {
                if ($m[$y][$x] === $runColor) {
                    $runLen++;
                    if ($runLen === 5) {
                        $score += 3;
                    } elseif ($runLen > 5) {
                        $score += 1;
                    }
                } else {
                    $runColor = $m[$y][$x];
                    $runLen = 1;
                }
            }
        }

        // Rule 2: 2x2 blocks of same color
        for ($y = 0; $y < $dim - 1; $y++) {
            for ($x = 0; $x < $dim - 1; $x++) {
                $c = $m[$y][$x];
                if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }

        // Rule 4: Dark module ratio balance
        $dark = 0;
        for ($y = 0; $y < $dim; $y++) {
            for ($x = 0; $x < $dim; $x++) {
                if ($m[$y][$x]) {
                    $dark++;
                }
            }
        }
        $total = $dim * $dim;
        $k = (int)(abs($dark * 20 - $total * 10) / $total);
        $score += $k * 10;

        return $score;
    }
}
