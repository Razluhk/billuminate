<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Payment;

/**
 * The check digits in places 3 and 4 of an IBAN (ISO 13616) and of a creditor
 * reference ("RF..", ISO 11649): both are ISO 7064, mod 97-10.
 */
final class CheckDigits {
    /** @param string $code letters and digits only, in capitals, without spaces */
    public static function valid(string $code): bool {
        $rearranged = substr($code, 4) . substr($code, 0, 4);
        $remainder = 0;
        foreach (str_split($rearranged) as $char) {
            $digits = ctype_digit($char) ? $char : (string)(ord($char) - 55);
            foreach (str_split($digits) as $digit) {
                $remainder = ($remainder * 10 + (int)$digit) % 97;
            }
        }
        return $remainder === 1;
    }
}
