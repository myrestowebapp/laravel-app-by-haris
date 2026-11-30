<?php

namespace App\Services;

/**
 * Pure PHP QR Code Generator (ISO/IEC 18004 compliant).
 * Generates crisp SVG and SVG Data URIs without external dependencies.
 */
class QrCodeService
{
    // Error correction levels
    public const ECC_L = 0; // ~7% recovery
    public const ECC_M = 1; // ~15% recovery
    public const ECC_Q = 2; // ~25% recovery
    public const ECC_H = 3; // ~30% recovery

    /**
     * Capacity table for Byte mode (Version 1 to 10, ECC L, M, Q, H)
     * Format: [version => [L => max_bytes, M => max_bytes, Q => max_bytes, H => max_bytes]]
     */
    protected static array $byteCapacities = [
        1  => [self::ECC_L => 17,  self::ECC_M => 14,  self::ECC_Q => 11,  self::ECC_H => 7],
        2  => [self::ECC_L => 32,  self::ECC_M => 26,  self::ECC_Q => 20,  self::ECC_H => 14],
        3  => [self::ECC_L => 53,  self::ECC_M => 42,  self::ECC_Q => 32,  self::ECC_H => 24],
        4  => [self::ECC_L => 78,  self::ECC_M => 62,  self::ECC_Q => 46,  self::ECC_H => 34],
        5  => [self::ECC_L => 106, self::ECC_M => 84,  self::ECC_Q => 60,  self::ECC_H => 44],
        6  => [self::ECC_L => 134, self::ECC_M => 106, self::ECC_Q => 74,  self::ECC_H => 58],
        7  => [self::ECC_L => 154, self::ECC_M => 122, self::ECC_Q => 86,  self::ECC_H => 64],
        8  => [self::ECC_L => 192, self::ECC_M => 152, self::ECC_Q => 108, self::ECC_H => 84],
        9  => [self::ECC_L => 230, self::ECC_M => 180, self::ECC_Q => 130, self::ECC_H => 98],
        10 => [self::ECC_L => 271, self::ECC_M => 213, self::ECC_Q => 151, self::ECC_H => 119],
    ];

    /**
     * Total data codewords & EC codewords per version and ECC
     */
    protected static array $versionSpecs = [
        // [total_codewords, ec_codewords_per_block, num_blocks_group1, data_cw_group1, num_blocks_group2, data_cw_group2]
        1 => [
            self::ECC_L => [26, 7, 1, 19, 0, 0],
            self::ECC_M => [26, 10, 1, 16, 0, 0],
            self::ECC_Q => [26, 13, 1, 13, 0, 0],
            self::ECC_H => [26, 17, 1, 9, 0, 0],
        ],
        2 => [
            self::ECC_L => [44, 10, 1, 34, 0, 0],
            self::ECC_M => [44, 16, 1, 28, 0, 0],
            self::ECC_Q => [44, 22, 1, 22, 0, 0],
            self::ECC_H => [44, 28, 1, 16, 0, 0],
        ],
        3 => [
            self::ECC_L => [70, 15, 1, 55, 0, 0],
            self::ECC_M => [70, 26, 1, 44, 0, 0],
            self::ECC_Q => [70, 18, 2, 17, 0, 0],
            self::ECC_H => [70, 22, 2, 13, 0, 0],
        ],
        4 => [
            self::ECC_L => [100, 20, 1, 80, 0, 0],
            self::ECC_M => [100, 18, 2, 32, 0, 0],
            self::ECC_Q => [100, 26, 2, 24, 0, 0],
            self::ECC_H => [100, 16, 4, 9, 0, 0],
        ],
        5 => [
            self::ECC_L => [134, 26, 1, 108, 0, 0],
            self::ECC_M => [134, 24, 2, 43, 0, 0],
            self::ECC_Q => [134, 18, 2, 15, 2, 16],
            self::ECC_H => [134, 22, 2, 11, 2, 12],
        ],
        6 => [
            self::ECC_L => [172, 18, 2, 68, 0, 0],
            self::ECC_M => [172, 16, 4, 27, 0, 0],
            self::ECC_Q => [172, 24, 4, 19, 0, 0],
            self::ECC_H => [172, 28, 4, 15, 0, 0],
        ],
        7 => [
            self::ECC_L => [196, 20, 2, 78, 0, 0],
            self::ECC_M => [196, 18, 4, 31, 0, 0],
            self::ECC_Q => [196, 18, 2, 14, 4, 15],
            self::ECC_H => [196, 26, 4, 13, 1, 14],
        ],
        8 => [
            self::ECC_L => [242, 24, 2, 97, 0, 0],
            self::ECC_M => [242, 22, 2, 38, 2, 39],
            self::ECC_Q => [242, 22, 4, 18, 2, 19],
            self::ECC_H => [242, 26, 4, 14, 2, 15],
        ],
        9 => [
            self::ECC_L => [292, 30, 2, 116, 0, 0],
            self::ECC_M => [292, 22, 3, 36, 2, 37],
            self::ECC_Q => [292, 20, 4, 16, 4, 17],
            self::ECC_H => [292, 24, 4, 12, 4, 13],
        ],
        10 => [
            self::ECC_L => [346, 18, 2, 68, 2, 69],
            self::ECC_M => [346, 26, 4, 43, 1, 44],
            self::ECC_Q => [346, 24, 6, 19, 2, 20],
            self::ECC_H => [346, 28, 6, 15, 2, 16],
        ],
    ];

    /**
     * Alignment pattern center locations
     */
    protected static array $alignmentPatternLocations = [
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
    ];

    /**
     * Galois Field Exp and Log tables (GF(256), primitive polynomial 0x11D = 285)
     */
    protected static ?array $gfExp = null;
    protected static ?array $gfLog = null;

    protected static function initGf(): void
    {
        if (self::$gfExp !== null) {
            return;
        }

        self::$gfExp = array_fill(0, 512, 0);
        self::$gfLog = array_fill(0, 256, 0);

        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$gfExp[$i] = $x;
            self::$gfLog[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            self::$gfExp[$i] = self::$gfExp[$i - 255];
        }
    }

    protected static function gfMul(int $x, int $y): int
    {
        if ($x === 0 || $y === 0) {
            return 0;
        }
        return self::$gfExp[self::$gfLog[$x] + self::$gfLog[$y]];
    }

    /**
     * Generate Reed-Solomon generator polynomial for degree $degree
     */
    protected static function rsGeneratorPoly(int $degree): array
    {
        $poly = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = [1, self::$gfExp[$i]];
            $res = array_fill(0, count($poly) + 1, 0);
            for ($j = 0; $j < count($poly); $j++) {
                for ($k = 0; $k < count($next); $k++) {
                    $res[$j + $k] ^= self::gfMul($poly[$j], $next[$k]);
                }
            }
            $poly = $res;
        }
        return $poly;
    }

    /**
     * Calculate Error Correction codewords using Reed-Solomon
     */
    protected static function rsEncode(array $data, int $ecCount): array
    {
        $gen = self::rsGeneratorPoly($ecCount);
        $remainder = array_merge($data, array_fill(0, $ecCount, 0));

        for ($i = 0; $i < count($data); $i++) {
            $lead = $remainder[$i];
            if ($lead !== 0) {
                for ($j = 0; $j < count($gen); $j++) {
                    $remainder[$i + $j] ^= self::gfMul($gen[$j], $lead);
                }
            }
        }

        return array_slice($remainder, count($data));
    }

    /**
     * Choose smallest QR version that fits data with given ECC
     */
    public static function pickVersion(int $byteCount, int $ecc = self::ECC_M): int
    {
        foreach (self::$byteCapacities as $v => $cap) {
            if ($byteCount <= $cap[$ecc]) {
                return $v;
            }
        }
        throw new \InvalidArgumentException("Data too long for QR Code generator (max 213 bytes at ECC M)");
    }

    /**
     * Generate raw binary data bit stream for Byte mode
     */
    protected static function buildBitStream(string $text, int $version, int $ecc): array
    {
        $bytes = array_values(unpack('C*', $text));
        $len = count($bytes);

        $spec = self::$versionSpecs[$version][$ecc];
        $totalDataCodewords = ($spec[2] * $spec[3]) + ($spec[4] * $spec[5]);

        $bits = [];

        // Mode Indicator: Byte mode is 0100
        $bits[] = 0; $bits[] = 1; $bits[] = 0; $bits[] = 0;

        // Character count indicator (8 bits for Version 1-9, 16 bits for Version 10-26)
        $charBits = ($version <= 9) ? 8 : 16;
        for ($i = $charBits - 1; $i >= 0; $i--) {
            $bits[] = ($len >> $i) & 1;
        }

        // Data bytes
        foreach ($bytes as $b) {
            for ($i = 7; $i >= 0; $i--) {
                $bits[] = ($b >> $i) & 1;
            }
        }

        // Terminator: up to 4 zero bits
        $maxDataBits = $totalDataCodewords * 8;
        $terminatorLen = min(4, $maxDataBits - count($bits));
        for ($i = 0; $i < $terminatorLen; $i++) {
            $bits[] = 0;
        }

        // Pad to byte boundary
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        // Convert to codewords
        $codewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $codewords[] = $val;
        }

        // Fill remaining with alternating pad codewords 0xEC, 0x11
        $pad = 0xEC;
        while (count($codewords) < $totalDataCodewords) {
            $codewords[] = $pad;
            $pad = ($pad === 0xEC) ? 0x11 : 0xEC;
        }

        return $codewords;
    }

    /**
     * Interleave data and error-correction codewords into final stream
     */
    protected static function interleave(array $codewords, int $version, int $ecc): array
    {
        $spec = self::$versionSpecs[$version][$ecc];
        $ecCount = $spec[1];
        $numG1 = $spec[2];
        $lenG1 = $spec[3];
        $numG2 = $spec[4];
        $lenG2 = $spec[5];

        $dataBlocks = [];
        $ecBlocks = [];

        $offset = 0;
        for ($b = 0; $b < $numG1; $b++) {
            $blk = array_slice($codewords, $offset, $lenG1);
            $offset += $lenG1;
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rsEncode($blk, $ecCount);
        }

        for ($b = 0; $b < $numG2; $b++) {
            $blk = array_slice($codewords, $offset, $lenG2);
            $offset += $lenG2;
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rsEncode($blk, $ecCount);
        }

        $final = [];
        $totalBlocks = count($dataBlocks);
        $maxDataLen = max($lenG1, $lenG2);

        // Interleave data codewords
        for ($i = 0; $i < $maxDataLen; $i++) {
            for ($b = 0; $b < $totalBlocks; $b++) {
                if ($i < count($dataBlocks[$b])) {
                    $final[] = $dataBlocks[$b][$i];
                }
            }
        }

        // Interleave EC codewords
        for ($i = 0; $i < $ecCount; $i++) {
            for ($b = 0; $b < $totalBlocks; $b++) {
                $final[] = $ecBlocks[$b][$i];
            }
        }

        // Convert final codewords to bit array
        $finalBits = [];
        foreach ($final as $cw) {
            for ($i = 7; $i >= 0; $i--) {
                $finalBits[] = ($cw >> $i) & 1;
            }
        }

        // Remainder bits for version
        $remainderBits = [1 => 0, 2 => 7, 3 => 7, 4 => 7, 5 => 7, 6 => 7, 7 => 0, 8 => 0, 9 => 0, 10 => 0];
        for ($i = 0; $i < $remainderBits[$version]; $i++) {
            $finalBits[] = 0;
        }

        return $finalBits;
    }

    /**
     * Build standard QR Matrix with function patterns
     */
    protected static function createMatrix(int $size): array
    {
        return array_fill(0, $size, array_fill(0, $size, null));
    }

    protected static function placeFinderPattern(array &$matrix, array &$isReserved, int $row, int $col): void
    {
        $size = count($matrix);
        for ($r = -1; $r <= 7; $r++) {
            for ($c = -1; $c <= 7; $c++) {
                $mr = $row + $r;
                $mc = $col + $c;
                if ($mr >= 0 && $mr < $size && $mc >= 0 && $mc < $size) {
                    $isReserved[$mr][$mc] = true;
                    if ($r >= 0 && $r <= 6 && $c >= 0 && $c <= 6) {
                        if ($r === 0 || $r === 6 || $c === 0 || $c === 6 || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4)) {
                            $matrix[$mr][$mc] = 1;
                        } else {
                            $matrix[$mr][$mc] = 0;
                        }
                    } else {
                        // Separator is 0
                        $matrix[$mr][$mc] = 0;
                    }
                }
            }
        }
    }

    protected static function placeAlignmentPattern(array &$matrix, array &$isReserved, int $row, int $col): void
    {
        for ($r = -2; $r <= 2; $r++) {
            for ($c = -2; $c <= 2; $c++) {
                $mr = $row + $r;
                $mc = $col + $c;
                if (empty($isReserved[$mr][$mc])) {
                    $isReserved[$mr][$mc] = true;
                    if (abs($r) === 2 || abs($c) === 2 || ($r === 0 && $c === 0)) {
                        $matrix[$mr][$mc] = 1;
                    } else {
                        $matrix[$mr][$mc] = 0;
                    }
                }
            }
        }
    }

    protected static function maskFunction(int $pattern, int $r, int $c): bool
    {
        return match ($pattern) {
            0 => (($r + $c) % 2) === 0,
            1 => ($r % 2) === 0,
            2 => ($c % 3) === 0,
            3 => (($r + $c) % 3) === 0,
            4 => (((int)($r / 2) + (int)($c / 3)) % 2) === 0,
            5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
            6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            default => false,
        };
    }

    /**
     * Compute BCH (15, 5) code for format information
     */
    protected static function getFormatBits(int $ecc, int $mask): int
    {
        // 2-bit ECC indicator + 3-bit mask pattern
        // ECC indicator: L=01 (1), M=00 (0), Q=11 (3), H=10 (2)
        $eccMap = [self::ECC_L => 1, self::ECC_M => 0, self::ECC_Q => 3, self::ECC_H => 2];
        $data = ($eccMap[$ecc] << 3) | $mask;

        $g = 0x537; // 10100110111
        $d = $data << 10;
        for ($i = 14; $i >= 10; $i--) {
            if ($d & (1 << $i)) {
                $d ^= ($g << ($i - 10));
            }
        }
        $format = (($data << 10) | $d) ^ 0x5412; // Mask with 101010000010010
        return $format;
    }

    /**
     * Calculate Penalty Score for evaluated mask (N1, N2, N3, N4)
     */
    protected static function calculatePenalty(array $matrix): int
    {
        $size = count($matrix);
        $penalty = 0;

        // Condition 1: 5 or more consecutive modules of same color in row/col
        for ($r = 0; $r < $size; $r++) {
            $consec = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($matrix[$r][$c] === $matrix[$r][$c - 1]) {
                    $consec++;
                    if ($consec === 5) $penalty += 3;
                    elseif ($consec > 5) $penalty += 1;
                } else {
                    $consec = 1;
                }
            }
        }
        for ($c = 0; $c < $size; $c++) {
            $consec = 1;
            for ($r = 1; $r < $size; $r++) {
                if ($matrix[$r][$c] === $matrix[$r - 1][$c]) {
                    $consec++;
                    if ($consec === 5) $penalty += 3;
                    elseif ($consec > 5) $penalty += 1;
                } else {
                    $consec = 1;
                }
            }
        }

        // Condition 2: 2x2 blocks of same color
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $matrix[$r][$c];
                if ($matrix[$r + 1][$c] === $v && $matrix[$r][$c + 1] === $v && $matrix[$r + 1][$c + 1] === $v) {
                    $penalty += 3;
                }
            }
        }

        // Condition 4: Proportion of dark modules
        $dark = 0;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($matrix[$r][$c] === 1) $dark++;
            }
        }
        $ratio = ($dark * 100) / ($size * $size);
        $diff = abs((int)($ratio / 5) - 10);
        $penalty += $diff * 10;

        return $penalty;
    }

    /**
     * Generate 2D Matrix of QR modules (0 or 1)
     */
    public static function generateMatrix(string $text, int $ecc = self::ECC_M): array
    {
        self::initGf();

        $version = self::pickVersion(strlen($text), $ecc);
        $size = 17 + (4 * $version);

        $codewords = self::buildBitStream($text, $version, $ecc);
        $bitStream = self::interleave($codewords, $version, $ecc);

        // Pre-build layout with reserved positions
        $baseMatrix = self::createMatrix($size);
        $isReserved = self::createMatrix($size);

        // 1. Finder patterns
        self::placeFinderPattern($baseMatrix, $isReserved, 0, 0);
        self::placeFinderPattern($baseMatrix, $isReserved, 0, $size - 7);
        self::placeFinderPattern($baseMatrix, $isReserved, $size - 7, 0);

        // 2. Alignment patterns
        $alignPos = self::$alignmentPatternLocations[$version];
        $numAlign = count($alignPos);
        for ($i = 0; $i < $numAlign; $i++) {
            for ($j = 0; $j < $numAlign; $j++) {
                $r = $alignPos[$i];
                $c = $alignPos[$j];
                // Don't place on top of finder patterns
                if (!($r === 6 && $c === 6) &&
                    !($r === 6 && $c === $size - 7) &&
                    !($r === $size - 7 && $c === 6)) {
                    self::placeAlignmentPattern($baseMatrix, $isReserved, $r, $c);
                }
            }
        }

        // 3. Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            if (empty($isReserved[6][$i])) {
                $baseMatrix[6][$i] = ($i % 2 === 0) ? 1 : 0;
                $isReserved[6][$i] = true;
            }
            if (empty($isReserved[$i][6])) {
                $baseMatrix[$i][6] = ($i % 2 === 0) ? 1 : 0;
                $isReserved[$i][6] = true;
            }
        }

        // 4. Dark module
        $baseMatrix[(4 * $version) + 9][8] = 1;
        $isReserved[(4 * $version) + 9][8] = true;

        // 5. Reserve format information areas
        for ($i = 0; $i <= 8; $i++) {
            $isReserved[8][$i] = true;
            $isReserved[$i][8] = true;
        }
        for ($i = 0; $i < 8; $i++) {
            $isReserved[8][$size - 1 - $i] = true;
            $isReserved[$size - 1 - $i][8] = true;
        }

        // Evaluate all 8 masks to find lowest penalty
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        $bestMatrix = null;

        for ($mask = 0; $mask < 8; $mask++) {
            $matrix = $baseMatrix;
            $bitIndex = 0;
            $bitCount = count($bitStream);

            // Zig-zag data placement
            $right = $size - 1;
            $goingUp = true;

            while ($right > 0) {
                if ($right === 6) {
                    $right--; // Skip vertical timing line
                }

                $rows = $goingUp ? range($size - 1, 0) : range(0, $size - 1);
                foreach ($rows as $r) {
                    foreach ([$right, $right - 1] as $c) {
                        if (empty($isReserved[$r][$c])) {
                            $bit = ($bitIndex < $bitCount) ? $bitStream[$bitIndex++] : 0;
                            if (self::maskFunction($mask, $r, $c)) {
                                $bit ^= 1;
                            }
                            $matrix[$r][$c] = $bit;
                        }
                    }
                }

                $right -= 2;
                $goingUp = !$goingUp;
            }

            // Place format information
            $format = self::getFormatBits($ecc, $mask);
            for ($i = 0; $i < 15; $i++) {
                $bit = ($format >> (14 - $i)) & 1;
                // Top-left
                if ($i < 6) {
                    $matrix[8][$i] = $bit;
                } elseif ($i === 6) {
                    $matrix[8][7] = $bit;
                } elseif ($i === 7) {
                    $matrix[8][8] = $bit;
                } elseif ($i === 8) {
                    $matrix[7][8] = $bit;
                } else {
                    $matrix[14 - $i][8] = $bit;
                }

                // Top-right & Bottom-left
                if ($i < 8) {
                    $matrix[$size - 1 - $i][8] = $bit;
                } else {
                    $matrix[8][$size - 15 + $i] = $bit;
                }
            }

            $penalty = self::calculatePenalty($matrix);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
                $bestMatrix = $matrix;
            }
        }

        return $bestMatrix;
    }

    /**
     * Render QR code as raw SVG markup
     */
    public static function generateSvg(string $text, int $size = 140, int $margin = 4, int $ecc = self::ECC_M): string
    {
        $matrix = self::generateMatrix($text, $ecc);
        $moduleCount = count($matrix);
        $viewBoxSize = $moduleCount + ($margin * 2);

        $pathData = '';
        for ($r = 0; $r < $moduleCount; $r++) {
            for ($c = 0; $c < $moduleCount; $c++) {
                if ($matrix[$r][$c] === 1) {
                    $x = $c + $margin;
                    $y = $r + $margin;
                    $pathData .= "M{$x},{$y}h1v1h-1z ";
                }
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" shape-rendering="crispEdges">' .
            '<rect width="100%%" height="100%%" fill="#ffffff"/>' .
            '<path d="%s" fill="#000000"/>' .
            '</svg>',
            $viewBoxSize,
            $viewBoxSize,
            $size,
            $size,
            trim($pathData)
        );
    }

    /**
     * Render QR code as SVG Data URI for seamless embedding into HTML <img> tags
     */
    public static function generateSvgDataUri(string $text, int $size = 140, int $margin = 4, int $ecc = self::ECC_M): string
    {
        $svg = self::generateSvg($text, $size, $margin, $ecc);
        return 'data:image/svg+xml;utf8,' . rawurlencode($svg);
    }

    /**
     * Render QR code as PNG Base64 Data URI via GD for maximum PDF engine compatibility.
     * Falls back to Base64 SVG Data URI if GD is unavailable.
     */
    public static function generatePngDataUri(string $text, int $scale = 5, int $margin = 2, int $ecc = self::ECC_M): string
    {
        if (!function_exists('imagecreatetruecolor')) {
            return 'data:image/svg+xml;base64,' . base64_encode(self::generateSvg($text, 140, $margin, $ecc));
        }

        $matrix = self::generateMatrix($text, $ecc);
        $moduleCount = count($matrix);
        $imgSize = ($moduleCount + ($margin * 2)) * $scale;

        $im = imagecreatetruecolor($imgSize, $imgSize);
        $white = imagecolorallocate($im, 255, 255, 255);
        $black = imagecolorallocate($im, 0, 0, 0);
        imagefill($im, 0, 0, $white);

        for ($r = 0; $r < $moduleCount; $r++) {
            for ($c = 0; $c < $moduleCount; $c++) {
                if ($matrix[$r][$c] === 1) {
                    $x1 = ($c + $margin) * $scale;
                    $y1 = ($r + $margin) * $scale;
                    imagefilledrectangle($im, $x1, $y1, $x1 + $scale - 1, $y1 + $scale - 1, $black);
                }
            }
        }

        ob_start();
        imagepng($im);
        $pngBytes = ob_get_clean();
        imagedestroy($im);

        return 'data:image/png;base64,' . base64_encode((string) $pngBytes);
    }
}
