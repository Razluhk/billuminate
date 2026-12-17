<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Service;

/**
 * The renderer's view of translation: English source string in, display
 * string out. In Nextcloud it wraps IL10N::t; the tests feed it the real
 * l10n/de.json, so they check the German pages users actually get.
 */
final class Translator {
    /** @param \Closure(string, list<string>): string $translate */
    public function __construct(
        private readonly \Closure $translate,
        public readonly string $language,
    ) {
    }

    /** @param list<string> $params replace %s / %1$s like IL10N::t */
    public function t(string $text, array $params = []): string {
        return ($this->translate)($text, $params);
    }

    /** German number and date conventions for every German locale. */
    public function isGerman(): bool {
        return str_starts_with(strtolower($this->language), 'de');
    }

    /**
     * A translator from an l10n JSON file (Nextcloud's format), for tests and
     * tools.
     */
    public static function fromJsonFile(string $path, string $language): self {
        $data = json_decode((string)file_get_contents($path), true);
        $map = is_array($data) && is_array($data['translations'] ?? null) ? $data['translations'] : [];
        return new self(
            static fn (string $text, array $params): string => vsprintf(
                is_string($map[$text] ?? null) ? $map[$text] : $text,
                $params,
            ),
            $language,
        );
    }

    /** English source strings, unchanged. */
    public static function english(): self {
        return new self(static fn (string $text, array $params): string => vsprintf($text, $params), 'en');
    }
}
