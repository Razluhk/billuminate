<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace FilesteadInvoicesTests;

/**
 * A stream that hands out at most 8 KB per read, like Nextcloud's storage
 * wrappers (encryption, object storage, SMB) do. A single fread() on such a
 * stream returns one chunk, not the number of bytes asked for.
 */
final class ChunkedStream {
    private const SCHEME = 'erlchunk';
    private const CHUNK = 8192;

    /** @var array<string, string> */
    private static array $buffers = [];

    /** @var resource|null set by PHP for stream wrappers */
    public $context;

    private string $key = '';
    private int $pos = 0;

    /** @return resource */
    public static function open(string $bytes) {
        if (!in_array(self::SCHEME, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::SCHEME, self::class);
        }
        $key = bin2hex(random_bytes(8));
        self::$buffers[$key] = $bytes;
        $handle = fopen(self::SCHEME . '://' . $key, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('cannot open chunked stream');
        }
        return $handle;
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool {
        $this->key = substr($path, strlen(self::SCHEME . '://'));
        return isset(self::$buffers[$this->key]);
    }

    public function stream_read(int $count): string {
        $chunk = substr(self::$buffers[$this->key], $this->pos, min($count, self::CHUNK));
        $this->pos += strlen($chunk);
        return $chunk;
    }

    public function stream_eof(): bool {
        return $this->pos >= strlen(self::$buffers[$this->key]);
    }

    /** @return array<string, int> */
    public function stream_stat(): array {
        return [];
    }
}
