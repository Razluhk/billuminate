<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Payment;

/**
 * Payment terms (BT-20) taken apart: the free text, and the discount and
 * late payment lines that XRechnung writes in machine form
 * ("#SKONTO#TAGE=7#PROZENT=2.00#", BR-DE-18). The one place that reads
 * these lines, for the header as for the payment block.
 */
final class PaymentTerms {
    /** One machine line: kind, days, percent, optional base amount. */
    private const LINE = '/^#(SKONTO|VERZUG)#TAGE=(\d+)#PROZENT=(\d+\.\d{2})(?:#BASISBETRAG=(-?\d+\.\d{2}))?#\s*$/D';

    /**
     * @param string $text what remains of the terms once the machine lines are taken out
     * @param list<array{kind: string, days: int, percent: string, base: ?string}> $steps
     *        the machine lines in the order they stand, kind "SKONTO" or "VERZUG"
     */
    private function __construct(
        public readonly string $text,
        public readonly array $steps,
    ) {
    }

    public static function parse(string $terms): self {
        $lines = [];
        foreach (preg_split('/\r?\n/', $terms) ?: [] as $line) {
            // The CII reader joins several term descriptions with ";". The
            // machine lines among them are taken out; the rest stays one
            // line of free text, joined as it was, so a semicolon inside
            // free text survives.
            $parts = array_values(array_filter(array_map('trim', explode(';', $line)), static fn (string $p): bool => $p !== ''));
            $machine = array_values(array_filter($parts, static fn (string $p): bool => preg_match(self::LINE, $p) === 1));
            if ($machine === []) {
                $lines[] = $line;
                continue;
            }
            $free = array_values(array_filter($parts, static fn (string $p): bool => preg_match(self::LINE, $p) !== 1));
            if ($free !== []) {
                $lines[] = implode('; ', $free);
            }
            array_push($lines, ...$machine);
        }
        $text = [];
        $steps = [];
        foreach ($lines as $line) {
            if (preg_match(self::LINE, $line, $m) !== 1) {
                $text[] = $line;
                continue;
            }
            $steps[] = ['kind' => $m[1], 'days' => (int)$m[2], 'percent' => $m[3], 'base' => ($m[4] ?? '') === '' ? null : $m[4]];
        }
        return new self(trim(implode("\n", $text)), $steps);
    }

    /** @return list<array{kind: string, days: int, percent: string, base: ?string}> the discount steps */
    public function discounts(): array {
        return array_values(array_filter($this->steps, static fn (array $s): bool => $s['kind'] === 'SKONTO'));
    }
}
