<?php

namespace App\Static\Deploy;

/**
 * BLAKE3 (unkeyed, 32-byte output) in plain PHP, after the reference
 * implementation. Cloudflare Pages names uploaded files by a BLAKE3 hash,
 * and PHP has no BLAKE3 of its own. It is slower than native code (around
 * ten megabytes a second), so CloudflareTarget remembers the hashes it made.
 */
final class Blake3
{
    private const IV = [0x6A09E667, 0xBB67AE85, 0x3C6EF372, 0xA54FF53A, 0x510E527F, 0x9B05688C, 0x1F83D9AB, 0x5BE0CD19];

    private const CHUNK_START = 1;

    private const CHUNK_END = 2;

    private const PARENT = 4;

    private const ROOT = 8;

    private const CHUNK_LEN = 1024;

    /** @var list<list<int>>|null The message word order of each of the 7 rounds. */
    private static ?array $schedule = null;

    public static function hex(string $input): string
    {
        $stack = [];
        $chunks = intdiv(strlen($input), self::CHUNK_LEN);
        // The last chunk, full or not, is finished below: it may be the root.
        if ($chunks > 0 && strlen($input) % self::CHUNK_LEN === 0) {
            $chunks--;
        }

        for ($i = 0; $i < $chunks; $i++) {
            [$cv, $block, $len, $flags] = self::chunk(substr($input, $i * self::CHUNK_LEN, self::CHUNK_LEN), $i);
            $cv = array_slice(self::compress($cv, $block, $i, $len, $flags), 0, 8);

            // Merge completed subtrees: one merge per trailing zero bit of the chunk count.
            $total = $i + 1;
            while (($total & 1) === 0) {
                $cv = array_slice(self::compress(self::IV, array_merge(array_pop($stack), $cv), 0, 64, self::PARENT), 0, 8);
                $total >>= 1;
            }
            $stack[] = $cv;
        }

        [$cv, $block, $len, $flags] = self::chunk((string) substr($input, $chunks * self::CHUNK_LEN), $chunks);
        $counter = $chunks;

        while ($stack !== []) {
            $child = array_slice(self::compress($cv, $block, $counter, $len, $flags), 0, 8);
            [$cv, $block, $counter, $len, $flags] = [self::IV, array_merge(array_pop($stack), $child), 0, 64, self::PARENT];
        }

        $out = self::compress($cv, $block, $counter, $len, $flags | self::ROOT);

        return bin2hex(pack('V8', ...array_slice($out, 0, 8)));
    }

    /**
     * Run a chunk up to its last block.
     *
     * @return array{0: list<int>, 1: list<int>, 2: int, 3: int} The chaining value, the last block's words, its length and flags.
     */
    private static function chunk(string $chunk, int $counter): array
    {
        $cv = self::IV;
        $blocks = max(1, (int) ceil(strlen($chunk) / 64));

        for ($b = 0; $b < $blocks - 1; $b++) {
            $cv = array_slice(self::compress($cv, self::words(substr($chunk, $b * 64, 64)), $counter, 64, $b === 0 ? self::CHUNK_START : 0), 0, 8);
        }

        $last = (string) substr($chunk, ($blocks - 1) * 64);

        return [$cv, self::words($last), strlen($last), ($blocks === 1 ? self::CHUNK_START : 0) | self::CHUNK_END];
    }

    /** @return list<int> */
    private static function words(string $block): array
    {
        return array_values(unpack('V16', str_pad($block, 64, "\0")));
    }

    /**
     * @param  list<int>  $cv
     * @param  list<int>  $m
     * @return list<int>
     */
    private static function compress(array $cv, array $m, int $counter, int $len, int $flags): array
    {
        self::$schedule ??= self::schedule();

        [$v0, $v1, $v2, $v3, $v4, $v5, $v6, $v7] = $cv;
        [$v8, $v9, $v10, $v11] = [self::IV[0], self::IV[1], self::IV[2], self::IV[3]];
        $v12 = $counter & 0xFFFFFFFF;
        $v13 = ($counter >> 32) & 0xFFFFFFFF;
        $v14 = $len;
        $v15 = $flags;

        foreach (self::$schedule as $s) {
            // Columns.
            $v0 = ($v0 + $v4 + $m[$s[0]]) & 0xFFFFFFFF;
            $v12 ^= $v0;
            $v12 = (($v12 >> 16) | ($v12 << 16)) & 0xFFFFFFFF;
            $v8 = ($v8 + $v12) & 0xFFFFFFFF;
            $v4 ^= $v8;
            $v4 = (($v4 >> 12) | ($v4 << 20)) & 0xFFFFFFFF;
            $v0 = ($v0 + $v4 + $m[$s[1]]) & 0xFFFFFFFF;
            $v12 ^= $v0;
            $v12 = (($v12 >> 8) | ($v12 << 24)) & 0xFFFFFFFF;
            $v8 = ($v8 + $v12) & 0xFFFFFFFF;
            $v4 ^= $v8;
            $v4 = (($v4 >> 7) | ($v4 << 25)) & 0xFFFFFFFF;

            $v1 = ($v1 + $v5 + $m[$s[2]]) & 0xFFFFFFFF;
            $v13 ^= $v1;
            $v13 = (($v13 >> 16) | ($v13 << 16)) & 0xFFFFFFFF;
            $v9 = ($v9 + $v13) & 0xFFFFFFFF;
            $v5 ^= $v9;
            $v5 = (($v5 >> 12) | ($v5 << 20)) & 0xFFFFFFFF;
            $v1 = ($v1 + $v5 + $m[$s[3]]) & 0xFFFFFFFF;
            $v13 ^= $v1;
            $v13 = (($v13 >> 8) | ($v13 << 24)) & 0xFFFFFFFF;
            $v9 = ($v9 + $v13) & 0xFFFFFFFF;
            $v5 ^= $v9;
            $v5 = (($v5 >> 7) | ($v5 << 25)) & 0xFFFFFFFF;

            $v2 = ($v2 + $v6 + $m[$s[4]]) & 0xFFFFFFFF;
            $v14 ^= $v2;
            $v14 = (($v14 >> 16) | ($v14 << 16)) & 0xFFFFFFFF;
            $v10 = ($v10 + $v14) & 0xFFFFFFFF;
            $v6 ^= $v10;
            $v6 = (($v6 >> 12) | ($v6 << 20)) & 0xFFFFFFFF;
            $v2 = ($v2 + $v6 + $m[$s[5]]) & 0xFFFFFFFF;
            $v14 ^= $v2;
            $v14 = (($v14 >> 8) | ($v14 << 24)) & 0xFFFFFFFF;
            $v10 = ($v10 + $v14) & 0xFFFFFFFF;
            $v6 ^= $v10;
            $v6 = (($v6 >> 7) | ($v6 << 25)) & 0xFFFFFFFF;

            $v3 = ($v3 + $v7 + $m[$s[6]]) & 0xFFFFFFFF;
            $v15 ^= $v3;
            $v15 = (($v15 >> 16) | ($v15 << 16)) & 0xFFFFFFFF;
            $v11 = ($v11 + $v15) & 0xFFFFFFFF;
            $v7 ^= $v11;
            $v7 = (($v7 >> 12) | ($v7 << 20)) & 0xFFFFFFFF;
            $v3 = ($v3 + $v7 + $m[$s[7]]) & 0xFFFFFFFF;
            $v15 ^= $v3;
            $v15 = (($v15 >> 8) | ($v15 << 24)) & 0xFFFFFFFF;
            $v11 = ($v11 + $v15) & 0xFFFFFFFF;
            $v7 ^= $v11;
            $v7 = (($v7 >> 7) | ($v7 << 25)) & 0xFFFFFFFF;

            // Diagonals.
            $v0 = ($v0 + $v5 + $m[$s[8]]) & 0xFFFFFFFF;
            $v15 ^= $v0;
            $v15 = (($v15 >> 16) | ($v15 << 16)) & 0xFFFFFFFF;
            $v10 = ($v10 + $v15) & 0xFFFFFFFF;
            $v5 ^= $v10;
            $v5 = (($v5 >> 12) | ($v5 << 20)) & 0xFFFFFFFF;
            $v0 = ($v0 + $v5 + $m[$s[9]]) & 0xFFFFFFFF;
            $v15 ^= $v0;
            $v15 = (($v15 >> 8) | ($v15 << 24)) & 0xFFFFFFFF;
            $v10 = ($v10 + $v15) & 0xFFFFFFFF;
            $v5 ^= $v10;
            $v5 = (($v5 >> 7) | ($v5 << 25)) & 0xFFFFFFFF;

            $v1 = ($v1 + $v6 + $m[$s[10]]) & 0xFFFFFFFF;
            $v12 ^= $v1;
            $v12 = (($v12 >> 16) | ($v12 << 16)) & 0xFFFFFFFF;
            $v11 = ($v11 + $v12) & 0xFFFFFFFF;
            $v6 ^= $v11;
            $v6 = (($v6 >> 12) | ($v6 << 20)) & 0xFFFFFFFF;
            $v1 = ($v1 + $v6 + $m[$s[11]]) & 0xFFFFFFFF;
            $v12 ^= $v1;
            $v12 = (($v12 >> 8) | ($v12 << 24)) & 0xFFFFFFFF;
            $v11 = ($v11 + $v12) & 0xFFFFFFFF;
            $v6 ^= $v11;
            $v6 = (($v6 >> 7) | ($v6 << 25)) & 0xFFFFFFFF;

            $v2 = ($v2 + $v7 + $m[$s[12]]) & 0xFFFFFFFF;
            $v13 ^= $v2;
            $v13 = (($v13 >> 16) | ($v13 << 16)) & 0xFFFFFFFF;
            $v8 = ($v8 + $v13) & 0xFFFFFFFF;
            $v7 ^= $v8;
            $v7 = (($v7 >> 12) | ($v7 << 20)) & 0xFFFFFFFF;
            $v2 = ($v2 + $v7 + $m[$s[13]]) & 0xFFFFFFFF;
            $v13 ^= $v2;
            $v13 = (($v13 >> 8) | ($v13 << 24)) & 0xFFFFFFFF;
            $v8 = ($v8 + $v13) & 0xFFFFFFFF;
            $v7 ^= $v8;
            $v7 = (($v7 >> 7) | ($v7 << 25)) & 0xFFFFFFFF;

            $v3 = ($v3 + $v4 + $m[$s[14]]) & 0xFFFFFFFF;
            $v14 ^= $v3;
            $v14 = (($v14 >> 16) | ($v14 << 16)) & 0xFFFFFFFF;
            $v9 = ($v9 + $v14) & 0xFFFFFFFF;
            $v4 ^= $v9;
            $v4 = (($v4 >> 12) | ($v4 << 20)) & 0xFFFFFFFF;
            $v3 = ($v3 + $v4 + $m[$s[15]]) & 0xFFFFFFFF;
            $v14 ^= $v3;
            $v14 = (($v14 >> 8) | ($v14 << 24)) & 0xFFFFFFFF;
            $v9 = ($v9 + $v14) & 0xFFFFFFFF;
            $v4 ^= $v9;
            $v4 = (($v4 >> 7) | ($v4 << 25)) & 0xFFFFFFFF;
        }

        return [
            $v0 ^ $v8, $v1 ^ $v9, $v2 ^ $v10, $v3 ^ $v11, $v4 ^ $v12, $v5 ^ $v13, $v6 ^ $v14, $v7 ^ $v15,
            $v8 ^ $cv[0], $v9 ^ $cv[1], $v10 ^ $cv[2], $v11 ^ $cv[3], $v12 ^ $cv[4], $v13 ^ $cv[5], $v14 ^ $cv[6], $v15 ^ $cv[7],
        ];
    }

    /** @return list<list<int>> */
    private static function schedule(): array
    {
        $permutation = [2, 6, 3, 10, 7, 0, 4, 13, 1, 11, 12, 5, 9, 14, 15, 8];
        $order = range(0, 15);
        $rounds = [];

        for ($r = 0; $r < 7; $r++) {
            $rounds[] = $order;
            $order = array_map(fn ($i) => $order[$i], $permutation);
        }

        return $rounds;
    }
}
