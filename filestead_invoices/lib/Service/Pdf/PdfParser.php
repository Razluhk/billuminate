<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\FilesteadInvoices\Service\Pdf;

use OCA\FilesteadInvoices\Service\ReaderException;

/**
 * Single-pass tokenizer and object parser for PDF syntax (ISO 32000-1, 7.3).
 *
 * It works on one string (the PDF, or the decoded bytes of an object stream)
 * and an offset into it. Nothing here copies "the rest" of the string or runs
 * a regular expression over it: every scan is a strspn/strcspn call bounded
 * by a limit, and every token advances the offset, so reading an object costs
 * what the object is long. Values are PHP types: int, float, bool, null,
 * string (a name), PdfString, list (array), PdfDict, PdfRef.
 */
final class PdfParser {
    /**
     * Nesting of arrays and dictionaries. Objects on the path from the catalog
     * to an attachment nest about five deep; the limit stops a file that
     * nests thousands deep (each level is a PHP stack frame and a copy).
     */
    public const MAX_DEPTH = 32;

    /** Bytes in one name. The names that matter (/EmbeddedFiles, /Subtype values) are far shorter. */
    public const MAX_NAME_BYTES = 1024;

    /**
     * Bytes in one string. File names and descriptions are far shorter. The
     * limit also bounds the scan for the closing parenthesis: without it a
     * file of 50 MB of "(" would be scanned once per string that starts in it.
     */
    public const MAX_STRING_BYTES = 65536;

    /** Tokens in one object, so that one array of millions of numbers cannot fill memory. */
    public const MAX_TOKENS_PER_OBJECT = 100_000;

    public const WHITESPACE = "\0\t\n\f\r ";

    /** Whitespace and delimiters: the characters that end a regular token or a name. */
    private const SEPARATORS = "\0\t\n\f\r ()<>[]{}/%";

    private readonly int $len;
    private int $objectTokens = 0;

    public function __construct(
        private readonly string $s,
        private readonly PdfWork $work,
    ) {
        $this->len = strlen($s);
    }

    /** Offset of the next token: skips whitespace and comments. */
    public function skipWs(int $pos): int {
        $start = $pos;
        while ($pos < $this->len) {
            $pos += strspn($this->s, self::WHITESPACE, $pos);
            if ($pos < $this->len && $this->s[$pos] === '%') {
                $pos += strcspn($this->s, "\r\n", $pos);
                continue;
            }
            break;
        }
        $this->work->bytes($pos - $start);
        return $pos;
    }

    /**
     * An unsigned integer written in decimal, or null when none starts here.
     * Advances $pos past it. $countToken is false for cross-reference table
     * entries: their number is bounded by PdfDocument::MAX_XREF_ENTRIES, and
     * they must not eat the token budget that the objects need.
     */
    public function readUInt(int &$pos, int $maxDigits = 10, bool $countToken = true): ?int {
        $pos = $this->skipWs($pos);
        if ($pos >= $this->len) {
            return null;
        }
        $n = strspn($this->s, '0123456789', $pos, $maxDigits + 1);
        if ($n === 0 || $n > $maxDigits) {
            return null;
        }
        if ($countToken) {
            $this->work->token($n);
        } else {
            $this->work->bytes($n);
        }
        $value = (int)substr($this->s, $pos, $n);
        $pos += $n;
        return $value;
    }

    /** Whether the keyword stands at $pos and is not the start of a longer token. */
    public function matchKeyword(int $pos, string $keyword): bool {
        $n = strlen($keyword);
        if ($pos < 0 || $pos + $n > $this->len || substr_compare($this->s, $keyword, $pos, $n) !== 0) {
            return false;
        }
        $next = $this->s[$pos + $n] ?? '';
        return $next === '' || str_contains(self::SEPARATORS, $next);
    }

    /**
     * Parses one value starting at $offset (an object inside an object stream).
     *
     * @throws ReaderException
     */
    public function valueAt(int $offset): mixed {
        if ($offset < 0 || $offset >= $this->len) {
            throw new ReaderException(ReaderException::MALFORMED, 'object offset outside the data');
        }
        $this->objectTokens = 0;
        $pos = $offset;
        return $this->value($pos, 0);
    }

    /**
     * Parses "N G obj <value>" at $offset and notes where stream data starts.
     *
     * @return array{0: int, 1: int, 2: mixed, 3: ?int} number, generation, value, stream data offset
     * @throws ReaderException
     */
    public function indirectAt(int $offset): array {
        if ($offset < 0 || $offset >= $this->len) {
            throw new ReaderException(ReaderException::MALFORMED, 'object offset outside the file');
        }
        $this->objectTokens = 0;
        $pos = $offset;
        $num = $this->readUInt($pos);
        $gen = $this->readUInt($pos, 5);
        $pos = $this->skipWs($pos);
        if ($num === null || $gen === null || !$this->matchKeyword($pos, 'obj')) {
            throw new ReaderException(ReaderException::MALFORMED, 'no object header at the given offset');
        }
        $pos += 3;
        $value = $this->value($pos, 0);
        $pos = $this->skipWs($pos);
        $streamStart = null;
        if ($this->matchKeyword($pos, 'stream')) {
            if (!$value instanceof PdfDict) {
                throw new ReaderException(ReaderException::MALFORMED, 'stream without a dictionary');
            }
            $pos += 6;
            $next = $this->s[$pos] ?? '';
            if ($next === "\r" && ($this->s[$pos + 1] ?? '') === "\n") {
                $pos += 2;
            } elseif ($next === "\n" || $next === "\r") {
                $pos++;
            }
            $streamStart = $pos;
        }
        return [$num, $gen, $value, $streamStart];
    }

    /**
     * Parses a value at $pos and advances $pos past it.
     *
     * @throws ReaderException
     */
    public function value(int &$pos, int $depth): mixed {
        if ($depth > self::MAX_DEPTH) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'PDF objects nest too deeply');
        }
        $pos = $this->skipWs($pos);
        if ($pos >= $this->len) {
            throw new ReaderException(ReaderException::MALFORMED, 'unexpected end of data');
        }
        $this->countToken();
        $c = $this->s[$pos];
        switch ($c) {
            case '/':
                return $this->name($pos);
            case '(':
                return $this->literalString($pos);
            case '<':
                if (($this->s[$pos + 1] ?? '') === '<') {
                    return $this->dict($pos, $depth);
                }
                return $this->hexString($pos);
            case '[':
                return $this->array($pos, $depth);
            case '+':
            case '-':
            case '.':
            case '0':
            case '1':
            case '2':
            case '3':
            case '4':
            case '5':
            case '6':
            case '7':
            case '8':
            case '9':
                return $this->numberOrRef($pos);
        }
        $n = strcspn($this->s, self::SEPARATORS, $pos, 6);
        $word = substr($this->s, $pos, $n);
        $pos += $n;
        return match ($word) {
            'true' => true,
            'false' => false,
            'null' => null,
            default => throw new ReaderException(ReaderException::MALFORMED, 'unexpected token in PDF syntax'),
        };
    }

    private function countToken(): void {
        if (++$this->objectTokens > self::MAX_TOKENS_PER_OBJECT) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'PDF object has too many tokens');
        }
        $this->work->token();
    }

    private function name(int &$pos): string {
        $pos++;
        $n = strcspn($this->s, self::SEPARATORS, $pos, self::MAX_NAME_BYTES + 1);
        if ($n > self::MAX_NAME_BYTES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'PDF name is too long');
        }
        $name = substr($this->s, $pos, $n);
        $pos += $n;
        $this->work->bytes($n);
        if (str_contains($name, '#')) {
            $name = (string)preg_replace_callback(
                '/#([0-9A-Fa-f]{2})/',
                static fn (array $m): string => chr((int)hexdec($m[1])),
                $name,
            );
        }
        return $name;
    }

    private function literalString(int &$pos): PdfString {
        $pos++;
        // Input bound, not output bound: "\" followed by a line break adds
        // nothing to the output but still has to be read.
        $end = min($this->len, $pos + self::MAX_STRING_BYTES);
        $out = '';
        $depth = 1;
        while ($pos < $end) {
            $n = strcspn($this->s, "()\\\r", $pos, $end - $pos);
            $out .= substr($this->s, $pos, $n);
            $pos += $n;
            if ($pos >= $end) {
                break;
            }
            $c = $this->s[$pos++];
            if ($c === '(') {
                $depth++;
                $out .= '(';
            } elseif ($c === ')') {
                if (--$depth === 0) {
                    $this->work->bytes(strlen($out) + 2);
                    return new PdfString($out);
                }
                $out .= ')';
            } elseif ($c === "\r") {
                // A bare CR or CRLF inside a string reads as one LF.
                if (($this->s[$pos] ?? '') === "\n") {
                    $pos++;
                }
                $out .= "\n";
            } else {
                $out .= $this->escape($pos);
            }
        }
        if ($end < $this->len) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'PDF string is too long');
        }
        throw new ReaderException(ReaderException::MALFORMED, 'unterminated PDF string');
    }

    /** The bytes a backslash escape stands for; $pos is just after the backslash. */
    private function escape(int &$pos): string {
        $c = $this->s[$pos] ?? '';
        $pos++;
        switch ($c) {
            case 'n':
                return "\n";
            case 'r':
                return "\r";
            case 't':
                return "\t";
            case 'b':
                return "\x08";
            case 'f':
                return "\f";
            case "\n":
                return '';
            case "\r":
                if (($this->s[$pos] ?? '') === "\n") {
                    $pos++;
                }
                return '';
            case '':
                return '';
        }
        if ($c >= '0' && $c <= '7') {
            $octal = $c;
            for ($i = 0; $i < 2; $i++) {
                $d = $this->s[$pos] ?? '';
                if ($d < '0' || $d > '7' || $d === '') {
                    break;
                }
                $octal .= $d;
                $pos++;
            }
            return chr(octdec($octal) & 0xFF);
        }
        // "\(" "\)" "\\" and any other escaped character stand for the character.
        return $c;
    }

    private function hexString(int &$pos): PdfString {
        $pos++;
        $n = strspn($this->s, "0123456789abcdefABCDEF\0\t\n\f\r ", $pos, 2 * self::MAX_STRING_BYTES + 1);
        if ($n > 2 * self::MAX_STRING_BYTES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'PDF hex string is too long');
        }
        if (($this->s[$pos + $n] ?? '') !== '>') {
            throw new ReaderException(ReaderException::MALFORMED, 'unterminated PDF hex string');
        }
        $hex = str_replace(["\0", "\t", "\n", "\f", "\r", ' '], '', substr($this->s, $pos, $n));
        $pos += $n + 1;
        $this->work->bytes($n);
        if (strlen($hex) % 2 === 1) {
            $hex .= '0';
        }
        return new PdfString((string)hex2bin($hex));
    }

    /** @return list<mixed> */
    private function array(int &$pos, int $depth): array {
        $pos++;
        $items = [];
        while (true) {
            $pos = $this->skipWs($pos);
            if ($pos >= $this->len) {
                throw new ReaderException(ReaderException::MALFORMED, 'unterminated PDF array');
            }
            if ($this->s[$pos] === ']') {
                $pos++;
                return $items;
            }
            $items[] = $this->value($pos, $depth + 1);
        }
    }

    private function dict(int &$pos, int $depth): PdfDict {
        $pos += 2;
        $items = [];
        while (true) {
            $pos = $this->skipWs($pos);
            if ($pos >= $this->len) {
                throw new ReaderException(ReaderException::MALFORMED, 'unterminated PDF dictionary');
            }
            if ($this->s[$pos] === '>' && ($this->s[$pos + 1] ?? '') === '>') {
                $pos += 2;
                return new PdfDict($items);
            }
            if ($this->s[$pos] !== '/') {
                throw new ReaderException(ReaderException::MALFORMED, 'PDF dictionary key is not a name');
            }
            $this->countToken();
            $key = $this->name($pos);
            // A key directly followed by ">>" has no value; read it as null.
            $after = $this->skipWs($pos);
            if (($this->s[$after] ?? '') === '>' && ($this->s[$after + 1] ?? '') === '>') {
                $items[$key] = null;
                continue;
            }
            $items[$key] = $this->value($pos, $depth + 1);
        }
    }

    private function numberOrRef(int &$pos): int|float|PdfRef {
        $n = strspn($this->s, '+-.0123456789', $pos, 33);
        if ($n > 32) {
            throw new ReaderException(ReaderException::MALFORMED, 'PDF number is too long');
        }
        $token = substr($this->s, $pos, $n);
        $pos += $n;
        $this->work->bytes($n);

        $digits = strspn($token, '0123456789') === $n;
        if ($n <= 10 && $digits) {
            // "N G R": two unsigned integers and the letter R, separated by whitespace.
            $p = $pos + strspn($this->s, self::WHITESPACE, $pos);
            if ($p > $pos) {
                $g = strspn($this->s, '0123456789', $p, 6);
                if ($g > 0 && $g <= 5) {
                    $r = $p + $g;
                    $afterGen = $r + strspn($this->s, self::WHITESPACE, $r);
                    if ($afterGen > $r && ($this->s[$afterGen] ?? '') === 'R') {
                        $next = $this->s[$afterGen + 1] ?? '';
                        if ($next === '' || str_contains(self::SEPARATORS, $next)) {
                            $ref = new PdfRef((int)$token, (int)substr($this->s, $p, $g));
                            $pos = $afterGen + 1;
                            return $ref;
                        }
                    }
                }
            }
        }
        if ($digits) {
            return $n <= 18 ? (int)$token : (float)$token;
        }
        if (preg_match('/^([+-]*)(\d*)(?:\.(\d*))?$/', $token, $m) !== 1 || ($m[2] === '' && ($m[3] ?? '') === '')) {
            throw new ReaderException(ReaderException::MALFORMED, 'invalid PDF number');
        }
        $negative = str_contains($m[1], '-');
        $text = ($m[2] === '' ? '0' : $m[2]) . (isset($m[3]) && $m[3] !== '' ? '.' . $m[3] : '');
        $value = isset($m[3]) && $m[3] !== '' ? (float)$text : ($n <= 18 ? (int)$text : (float)$text);
        return $negative ? -$value : $value;
    }
}
