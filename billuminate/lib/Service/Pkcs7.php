<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Service;

/**
 * Takes the signed content out of a CAdES / PKCS#7 envelope (.p7m), as
 * Italian invoices often arrive through the SdI. The signature is NOT
 * checked: the app shows an invoice, it does not validate it.
 *
 * Accepts DER and BER (indefinite lengths, content split into chunks), and
 * the same in base64 with or without PEM lines. Pure PHP and bounded: depth,
 * element count and output size are limited, so a hostile file costs at most
 * a few walks over its own bytes.
 */
final class Pkcs7 {
    /** id-signedData (1.2.840.113549.1.7.2) */
    private const SIGNED_DATA = "\x2a\x86\x48\x86\xf7\x0d\x01\x07\x02";

    private const MAX_DEPTH = 16;
    private const MAX_ELEMENTS = 100000;

    private string $der = '';
    private int $elements = 0;

    /** The content of the envelope, or null when the bytes are no signed-data envelope. */
    public static function content(string $bytes, int $maxBytes): ?string {
        $der = self::binary($bytes);
        if ($der === null || $der === '' || $der[0] !== "\x30") {
            return null;
        }
        $parser = new self();
        $parser->der = $der;
        try {
            return $parser->signedContent($maxBytes);
        } catch (\RangeException) {
            return null;
        }
    }

    /** DER as it is, or decoded from base64 with or without PEM armour. */
    private static function binary(string $bytes): ?string {
        if ($bytes !== '' && $bytes[0] === "\x30") {
            return $bytes;
        }
        $text = preg_replace('/-----(BEGIN|END)[^-]*-----/', '', $bytes) ?? '';
        $text = preg_replace('/\s+/', '', $text) ?? '';
        if ($text === '' || preg_match('/^[A-Za-z0-9+\/]+={0,2}$/D', $text) !== 1) {
            return null;
        }
        $decoded = base64_decode($text, true);
        return $decoded === false ? null : $decoded;
    }

    /**
     * ContentInfo { contentType signedData, [0] SignedData { version,
     * digestAlgorithms, encapContentInfo { eContentType, [0] eContent } } }.
     */
    private function signedContent(int $maxBytes): ?string {
        $info = $this->element(0, 0);
        if ($info['tag'] !== 0x30) {
            return null;
        }
        $parts = $this->children($info, 1);
        if (count($parts) < 2 || $parts[0]['tag'] !== 0x06 || $this->value($parts[0]) !== self::SIGNED_DATA || $parts[1]['tag'] !== 0xa0) {
            return null;
        }
        $signed = $this->children($parts[1], 2)[0] ?? null;
        if ($signed === null || $signed['tag'] !== 0x30) {
            return null;
        }
        $fields = $this->children($signed, 3);
        $encap = $fields[2] ?? null;
        if ($encap === null || $encap['tag'] !== 0x30) {
            return null;
        }
        $encapFields = $this->children($encap, 4);
        $explicit = $encapFields[1] ?? null;
        if ($explicit === null || $explicit['tag'] !== 0xa0) {
            return null;
        }
        $octets = $this->children($explicit, 5)[0] ?? null;
        if ($octets === null) {
            return null;
        }
        return $this->octets($octets, 6, $maxBytes);
    }

    /**
     * The bytes of an OCTET STRING, primitive (0x04) or constructed (0x24)
     * from chunks.
     *
     * @param array{tag: int, start: int, length: ?int, end: int, contentEnd: int} $node
     */
    private function octets(array $node, int $depth, int $maxBytes): string {
        if ($node['tag'] === 0x04) {
            $value = $this->value($node);
            if (strlen($value) > $maxBytes) {
                throw new \RangeException('content too large');
            }
            return $value;
        }
        if ($node['tag'] !== 0x24) {
            throw new \RangeException('content is no octet string');
        }
        $out = '';
        foreach ($this->children($node, $depth + 1) as $chunk) {
            $out .= $this->octets($chunk, $depth + 1, $maxBytes - strlen($out));
        }
        return $out;
    }

    /**
     * The element at an offset: tag, start of its content, length (null when
     * indefinite), the offset after it and the end of its content.
     *
     * @return array{tag: int, start: int, length: ?int, end: int, contentEnd: int}
     */
    private function element(int $offset, int $depth): array {
        if ($depth > self::MAX_DEPTH || ++$this->elements > self::MAX_ELEMENTS) {
            throw new \RangeException('too deep or too many elements');
        }
        $size = strlen($this->der);
        if ($offset + 2 > $size) {
            throw new \RangeException('truncated');
        }
        $tag = ord($this->der[$offset]);
        if (($tag & 0x1f) === 0x1f) {
            throw new \RangeException('high tag numbers are not used here');
        }
        $first = ord($this->der[$offset + 1]);
        $pos = $offset + 2;
        if ($first === 0x80) {
            if (($tag & 0x20) === 0) {
                throw new \RangeException('indefinite length on a primitive');
            }
            // Indefinite: the content runs to the end-of-contents marker.
            $child = $pos;
            while (true) {
                if ($child + 2 > $size) {
                    throw new \RangeException('truncated');
                }
                if ($this->der[$child] === "\x00" && $this->der[$child + 1] === "\x00") {
                    return ['tag' => $tag, 'start' => $pos, 'length' => null, 'end' => $child + 2, 'contentEnd' => $child];
                }
                $child = $this->element($child, $depth + 1)['end'];
            }
        }
        if ($first < 0x80) {
            $length = $first;
        } else {
            $count = $first & 0x7f;
            if ($count > 4 || $pos + $count > $size) {
                throw new \RangeException('bad length');
            }
            $length = 0;
            for ($i = 0; $i < $count; $i++) {
                $length = ($length << 8) | ord($this->der[$pos + $i]);
            }
            $pos += $count;
        }
        if ($pos + $length > $size) {
            throw new \RangeException('truncated');
        }
        return ['tag' => $tag, 'start' => $pos, 'length' => $length, 'end' => $pos + $length, 'contentEnd' => $pos + $length];
    }

    /**
     * @param array{tag: int, start: int, length: ?int, end: int, contentEnd: int} $node
     * @return list<array{tag: int, start: int, length: ?int, end: int, contentEnd: int}>
     */
    private function children(array $node, int $depth): array {
        if (($node['tag'] & 0x20) === 0) {
            throw new \RangeException('primitive has no children');
        }
        $out = [];
        for ($pos = $node['start']; $pos < $node['contentEnd'];) {
            $child = $this->element($pos, $depth);
            $out[] = $child;
            $pos = $child['end'];
        }
        return $out;
    }

    /** @param array{tag: int, start: int, length: ?int, end: int, contentEnd: int} $node */
    private function value(array $node): string {
        return substr($this->der, $node['start'], $node['contentEnd'] - $node['start']);
    }
}
