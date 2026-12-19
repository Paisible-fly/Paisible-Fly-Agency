<?php
/**
 * QR Code (byte mode, correction M, versions 2 à 6) — matrice noir/blanc.
 */
class PfQr
{
    /** @return list<list<int>> modules, 1 = noir, avec marge de 4 */
    public static function matrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text));
        $version = self::pickVersion(count($bytes));
        $size = 21 + ($version - 1) * 4;
        $spec = self::spec($version);
        $data = self::dataCodewords($bytes, $spec['data']);
        $blocks = self::splitBlocks($data, $spec['dataPer']);
        $ecBlocks = [];
        foreach ($blocks as $block) {
            $ecBlocks[] = self::rsRemainder($block, $spec['ecPer']);
        }
        $inter = self::interleave($blocks, $ecBlocks);
        $bits = [];
        foreach ($inter as $cw) {
            for ($i = 7; $i >= 0; $i--) {
                $bits[] = ($cw >> $i) & 1;
            }
        }
        for ($i = 0; $i < $spec['rem']; $i++) {
            $bits[] = 0;
        }

        $func = [];
        $grid = [];
        for ($y = 0; $y < $size; $y++) {
            $func[$y] = array_fill(0, $size, false);
            $grid[$y] = array_fill(0, $size, 0);
        }
        $set = static function (int $x, int $y, int $v) use (&$grid, &$func, $size): void {
            if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) {
                return;
            }
            $grid[$y][$x] = $v ? 1 : 0;
            $func[$y][$x] = true;
        };
        self::drawFinders($set, $size);
        self::drawTiming($set, $size);
        self::drawAlign($set, $grid, $func, $version, $size);
        self::reserveFormat($set, $size);
        $set(8, $size - 8, 1);

        self::placeBits($grid, $func, $size, $bits);
        $mask = self::bestMask($grid, $func, $size);
        self::applyMask($grid, $func, $size, $mask);
        self::drawFormat($set, $size, $mask);

        $quiet = 4;
        $out = [];
        $full = $size + $quiet * 2;
        for ($y = 0; $y < $full; $y++) {
            $row = array_fill(0, $full, 0);
            for ($x = 0; $x < $full; $x++) {
                $gx = $x - $quiet;
                $gy = $y - $quiet;
                if ($gx >= 0 && $gy >= 0 && $gx < $size && $gy < $size) {
                    $row[$x] = $grid[$gy][$gx];
                }
            }
            $out[] = $row;
        }
        return $out;
    }

    private static function pickVersion(int $len): int
    {
        foreach ([2 => 26, 3 => 42, 4 => 62, 5 => 84, 6 => 106] as $ver => $cap) {
            if ($len <= $cap) {
                return $ver;
            }
        }
        return 6;
    }

    /** @return array{data:int,dataPer:list<int>,ecPer:int,rem:int} */
    private static function spec(int $version): array
    {
        $table = [
            2 => ['data' => 28, 'dataPer' => [28], 'ecPer' => 16, 'rem' => 7],
            3 => ['data' => 44, 'dataPer' => [44], 'ecPer' => 26, 'rem' => 7],
            4 => ['data' => 64, 'dataPer' => [32, 32], 'ecPer' => 18, 'rem' => 7],
            5 => ['data' => 86, 'dataPer' => [43, 43], 'ecPer' => 24, 'rem' => 7],
            6 => ['data' => 108, 'dataPer' => [27, 27, 27, 27], 'ecPer' => 16, 'rem' => 7],
        ];
        return $table[$version] ?? $table[6];
    }

    /** @param list<int> $bytes */
    private static function dataCodewords(array $bytes, int $capacity): array
    {
        $bits = [0, 1, 0, 0];
        $count = count($bytes);
        for ($i = 7; $i >= 0; $i--) {
            $bits[] = ($count >> $i) & 1;
        }
        foreach ($bytes as $b) {
            for ($i = 7; $i >= 0; $i--) {
                $bits[] = ($b >> $i) & 1;
            }
        }
        $max = $capacity * 8;
        $term = min(4, $max - count($bits));
        for ($i = 0; $i < $term; $i++) {
            $bits[] = 0;
        }
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }
        $out = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $v = 0;
            for ($b = 0; $b < 8; $b++) {
                $v = ($v << 1) | ($bits[$i + $b] ?? 0);
            }
            $out[] = $v;
        }
        $pad = 0xEC;
        while (count($out) < $capacity) {
            $out[] = $pad;
            $pad = $pad === 0xEC ? 0x11 : 0xEC;
        }
        return array_slice($out, 0, $capacity);
    }

    /**
     * @param list<int> $data
     * @param list<int> $per
     * @return list<list<int>>
     */
    private static function splitBlocks(array $data, array $per): array
    {
        $blocks = [];
        $off = 0;
        foreach ($per as $n) {
            $blocks[] = array_slice($data, $off, $n);
            $off += $n;
        }
        return $blocks;
    }

    /**
     * @param list<list<int>> $dataBlocks
     * @param list<list<int>> $ecBlocks
     * @return list<int>
     */
    private static function interleave(array $dataBlocks, array $ecBlocks): array
    {
        $out = [];
        $max = 0;
        foreach ($dataBlocks as $b) {
            $max = max($max, count($b));
        }
        for ($i = 0; $i < $max; $i++) {
            foreach ($dataBlocks as $b) {
                if ($i < count($b)) {
                    $out[] = $b[$i];
                }
            }
        }
        $maxE = 0;
        foreach ($ecBlocks as $b) {
            $maxE = max($maxE, count($b));
        }
        for ($i = 0; $i < $maxE; $i++) {
            foreach ($ecBlocks as $b) {
                if ($i < count($b)) {
                    $out[] = $b[$i];
                }
            }
        }
        return $out;
    }

    /** @param list<int> $data */
    private static function rsRemainder(array $data, int $ec): array
    {
        $gen = [1];
        for ($i = 0; $i < $ec; $i++) {
            $gen = self::polyMul($gen, [1, self::gfPow(2, $i)]);
        }
        $msg = array_merge($data, array_fill(0, $ec, 0));
        $glen = count($gen);
        $dlen = count($data);
        for ($i = 0; $i < $dlen; $i++) {
            $coef = $msg[$i];
            if ($coef === 0) {
                continue;
            }
            for ($j = 0; $j < $glen; $j++) {
                $msg[$i + $j] ^= self::gfMul($gen[$j], $coef);
            }
        }
        return array_slice($msg, $dlen);
    }

    /** @param list<int> $a @param list<int> $b */
    private static function polyMul(array $a, array $b): array
    {
        $out = array_fill(0, count($a) + count($b) - 1, 0);
        foreach ($a as $i => $av) {
            foreach ($b as $j => $bv) {
                $out[$i + $j] ^= self::gfMul($av, $bv);
            }
        }
        return $out;
    }

    private static function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        $exp = self::gfExp();
        $log = self::gfLog();
        return $exp[($log[$a] + $log[$b]) % 255];
    }

    private static function gfPow(int $base, int $exp): int
    {
        $e = self::gfExp();
        $l = self::gfLog();
        if ($base === 0) {
            return 0;
        }
        return $e[($l[$base] * $exp) % 255];
    }

    /** @return list<int> */
    private static function gfExp(): array
    {
        static $exp = null;
        if ($exp === null) {
            self::gfInit();
            $exp = self::$exp;
        }
        return $exp;
    }

    /** @return list<int> */
    private static function gfLog(): array
    {
        static $log = null;
        if ($log === null) {
            self::gfInit();
            $log = self::$log;
        }
        return $log;
    }

    /** @var list<int>|null */
    private static $exp;
    /** @var list<int>|null */
    private static $log;

    private static function gfInit(): void
    {
        if (self::$exp !== null) {
            return;
        }
        $exp = [];
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11d;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }
        self::$exp = $exp;
        self::$log = $log;
    }

    private static function drawFinders(callable $set, int $size): void
    {
        foreach ([[0, 0], [$size - 7, 0], [0, $size - 7]] as $o) {
            for ($y = -1; $y <= 7; $y++) {
                for ($x = -1; $x <= 7; $x++) {
                    $xx = $o[0] + $x;
                    $yy = $o[1] + $y;
                    $black = $x >= 0 && $x <= 6 && $y >= 0 && $y <= 6
                        && ($x === 0 || $x === 6 || $y === 0 || $y === 6 || ($x >= 2 && $x <= 4 && $y >= 2 && $y <= 4));
                    $set($xx, $yy, $black ? 1 : 0);
                }
            }
        }
    }

    private static function drawTiming(callable $set, int $size): void
    {
        for ($i = 8; $i < $size - 8; $i++) {
            $v = ($i % 2 === 0) ? 1 : 0;
            $set($i, 6, $v);
            $set(6, $i, $v);
        }
    }

    /** @param list<list<int>> $grid @param list<list<bool>> $func */
    private static function drawAlign(callable $set, array $grid, array $func, int $version, int $size): void
    {
        $pos = [2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34]];
        $centers = $pos[$version] ?? [6, 34];
        foreach ($centers as $cy) {
            foreach ($centers as $cx) {
                $free = true;
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $x = $cx + $dx;
                        $y = $cy + $dy;
                        if ($x < 0 || $y < 0 || $x >= $size || $y >= $size || !empty($func[$y][$x])) {
                            $free = false;
                            break 2;
                        }
                    }
                }
                if (!$free) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $edge = max(abs($dx), abs($dy)) === 2 || ($dx === 0 && $dy === 0);
                        $set($cx + $dx, $cy + $dy, $edge ? 1 : 0);
                    }
                }
            }
        }
    }

    private static function reserveFormat(callable $set, int $size): void
    {
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $set(8, $i, 0);
                $set($i, 8, 0);
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $set($size - 1 - $i, 8, 0);
        }
        for ($i = 0; $i < 7; $i++) {
            $set(8, $size - 1 - $i, 0);
        }
    }

    /** @param list<list<int>> $grid @param list<list<bool>> $func @param list<int> $bits */
    private static function placeBits(array &$grid, array $func, int $size, array $bits): void
    {
        $i = 0;
        $bitCount = count($bits);
        $up = true;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right--;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $y = $up ? ($size - 1 - $vert) : $vert;
                    if (!empty($func[$y][$x])) {
                        continue;
                    }
                    $grid[$y][$x] = ($i < $bitCount) ? (int) $bits[$i] : 0;
                    $i++;
                }
            }
            $up = !$up;
        }
    }

    /** @param list<list<int>> $grid @param list<list<bool>> $func */
    private static function bestMask(array $grid, array $func, int $size): int
    {
        $best = 0;
        $bestScore = PHP_INT_MAX;
        for ($m = 0; $m < 8; $m++) {
            $copy = $grid;
            self::applyMask($copy, $func, $size, $m);
            $score = self::penalty($copy, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $best = $m;
            }
        }
        return $best;
    }

    /** @param list<list<int>> $grid @param list<list<bool>> $func */
    private static function applyMask(array &$grid, array $func, int $size, int $mask): void
    {
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if (!empty($func[$y][$x])) {
                    continue;
                }
                if (self::maskBit($mask, $y, $x)) {
                    $grid[$y][$x] ^= 1;
                }
            }
        }
    }

    private static function maskBit(int $mask, int $y, int $x): bool
    {
        switch ($mask) {
            case 0: return (($y + $x) % 2) === 0;
            case 1: return ($y % 2) === 0;
            case 2: return ($x % 3) === 0;
            case 3: return (($y + $x) % 3) === 0;
            case 4: return ((intdiv($y, 2) + intdiv($x, 3)) % 2) === 0;
            case 5: return (($y * $x) % 2 + ($y * $x) % 3) === 0;
            case 6: return ((($y * $x) % 2 + ($y * $x) % 3) % 2) === 0;
            default: return ((($y + $x) % 2 + ($y * $x) % 3) % 2) === 0;
        }
    }

    /** @param list<list<int>> $grid */
    private static function penalty(array $grid, int $size): int
    {
        $score = 0;
        for ($y = 0; $y < $size; $y++) {
            $run = 1;
            for ($x = 1; $x < $size; $x++) {
                if ($grid[$y][$x] === $grid[$y][$x - 1]) {
                    $run++;
                    if ($run === 5) {
                        $score += 3;
                    } elseif ($run > 5) {
                        $score++;
                    }
                } else {
                    $run = 1;
                }
            }
        }
        for ($x = 0; $x < $size; $x++) {
            $run = 1;
            for ($y = 1; $y < $size; $y++) {
                if ($grid[$y][$x] === $grid[$y - 1][$x]) {
                    $run++;
                    if ($run === 5) {
                        $score += 3;
                    } elseif ($run > 5) {
                        $score++;
                    }
                } else {
                    $run = 1;
                }
            }
        }
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $v = $grid[$y][$x];
                if ($v === $grid[$y][$x + 1] && $v === $grid[$y + 1][$x] && $v === $grid[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }
        $dark = 0;
        foreach ($grid as $row) {
            foreach ($row as $c) {
                $dark += $c;
            }
        }
        $total = $size * $size;
        $pct = (int) (abs($dark * 100 / $total - 50) / 5);
        $score += $pct * 10;
        return $score;
    }

    private static function drawFormat(callable $set, int $size, int $mask): void
    {
        $fmt = self::formatBits($mask);
        $bit = static function (int $i) use ($fmt): int {
            return ($fmt >> $i) & 1;
        };
        for ($i = 0; $i <= 5; $i++) {
            $set(8, $i, $bit($i));
        }
        $set(8, 7, $bit(6));
        $set(8, 8, $bit(7));
        $set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $set(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i <= 7; $i++) {
            $set($size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $set(8, $size - 15 + $i, $bit($i));
        }
    }

    private static function formatBits(int $mask): int
    {
        $data = $mask & 7;
        $rem = $data << 10;
        for ($i = 14; $i >= 10; $i--) {
            if (($rem >> $i) & 1) {
                $rem ^= 0x537 << ($i - 10);
            }
        }
        return (($data << 10) | ($rem & 0x3FF)) ^ 0x5412;
    }
}
