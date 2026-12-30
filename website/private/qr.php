<?php
declare(strict_types=1);

// Draws a QR code as an inline picture, so the two-step key never leaves this site.
// One size is enough here: version 7, error correction L, up to 154 bytes.

/** Reed-Solomon check bytes for one block. */
function qrCheck(array $data, int $count): array
{
    static $exp = [], $log = [];
    if (!$exp) {
        for ($x = 1, $i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x = $x << 1 ^ ($x & 128 ? 0x11D : 0);
        }
    }
    $times = fn(int $a, int $b) => $a && $b ? $exp[($log[$a] + $log[$b]) % 255] : 0;
    $poly = [1];
    for ($i = 0; $i < $count; $i++) {
        $next = [...$poly, 0];
        foreach ($poly as $k => $c) {
            $next[$k + 1] ^= $times($c, $exp[$i]);
        }
        $poly = $next;
    }
    $left = [...$data, ...array_fill(0, $count, 0)];
    for ($i = 0; $i < count($data); $i++) {
        $lead = $left[$i];
        foreach ($poly as $k => $c) {
            $left[$i + $k] ^= $times($c, $lead);
        }
    }
    return array_slice($left, count($data));
}

/** The 45 by 45 grid, or [] when the text is too long. */
function qrGrid(string $text): array
{
    if (strlen($text) > 154) {
        return [];
    }
    $bits = '0100' . sprintf('%08b', strlen($text));
    foreach (str_split($text) as $c) {
        $bits .= sprintf('%08b', ord($c));
    }
    $data = array_map('bindec', str_split(str_pad($bits . '0000', (int)ceil((strlen($bits) + 4) / 8) * 8, '0'), 8));
    for ($pad = 0xEC; count($data) < 156; $pad ^= 0xEC ^ 0x11) {
        $data[] = $pad;
    }
    $blocks = array_chunk($data, 78);
    $checks = array_map(fn($b) => qrCheck($b, 20), $blocks);
    $stream = '';
    foreach ([[$blocks, 78], [$checks, 20]] as [$set, $length]) {
        for ($i = 0; $i < $length; $i++) {
            foreach ($set as $b) {
                $stream .= sprintf('%08b', $b[$i]);
            }
        }
    }

    $n = 45;
    $grid = array_fill(0, $n, array_fill(0, $n, null));
    foreach ([[0, 0], [0, $n - 7], [$n - 7, 0]] as [$r, $c]) {
        for ($i = -1; $i < 8; $i++) {
            for ($j = -1; $j < 8; $j++) {
                if (isset($grid[$r + $i]) && $c + $j >= 0 && $c + $j < $n) {
                    $ring = max(abs($i - 3), abs($j - 3));
                    $grid[$r + $i][$c + $j] = $ring !== 2 && $ring !== 4 ? 1 : 0;
                }
            }
        }
    }
    foreach ([6, 22, 38] as $r) {
        foreach ([6, 22, 38] as $c) {
            if ($grid[$r][$c] !== null) {
                continue;
            }
            for ($i = -2; $i <= 2; $i++) {
                for ($j = -2; $j <= 2; $j++) {
                    $grid[$r + $i][$c + $j] = max(abs($i), abs($j)) !== 1 ? 1 : 0;
                }
            }
        }
    }
    for ($i = 8; $i < $n - 8; $i++) {
        $grid[6][$i] ??= 1 - $i % 2;
        $grid[$i][6] ??= 1 - $i % 2;
    }
    // Version 7, and "level L, mask 0", each with its own check bits.
    for ($i = 0; $i < 18; $i++) {
        $on = 0x07C94 >> $i & 1;
        $grid[intdiv($i, 3)][$n - 11 + $i % 3] = $on;
        $grid[$n - 11 + $i % 3][intdiv($i, 3)] = $on;
    }
    for ($i = 0; $i < 15; $i++) {
        $on = 0x77C4 >> $i & 1;
        $grid[$i < 6 ? $i : ($i < 8 ? $i + 1 : $n - 15 + $i)][8] = $on;
        $grid[8][$i < 8 ? $n - 1 - $i : ($i < 9 ? 7 : 14 - $i)] = $on;
    }
    $grid[$n - 8][8] = 1;

    $at = 0;
    for ($col = $n - 1; $col > 0; $col -= 2) {
        $col -= $col === 6 ? 1 : 0;
        for ($k = 0; $k < $n; $k++) {
            $row = (($col + 1) & 2) === 0 ? $n - 1 - $k : $k;
            foreach ([$col, $col - 1] as $c) {
                if ($grid[$row][$c] === null) {
                    $grid[$row][$c] = (int)($stream[$at++] ?? 0) ^ (($row + $c) % 2 === 0 ? 1 : 0);
                }
            }
        }
    }
    return $grid;
}

function qrPicture(string $text, string $label): string
{
    $path = '';
    foreach (qrGrid($text) as $r => $row) {
        foreach ($row as $c => $on) {
            $path .= $on ? 'M' . ($c + 4) . ' ' . ($r + 4) . 'h1v1h-1z' : '';
        }
    }
    return $path === '' ? '' : '<svg class="qr" viewBox="0 0 53 53" role="img" aria-label="' . e($label) . '" shape-rendering="crispEdges"><path fill="#fff" d="M0 0h53v53H0z"/><path d="' . $path . '"/></svg>';
}
