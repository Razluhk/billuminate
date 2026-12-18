<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Billuminate\Reader\DecimalAmount;

// External review 2026-12-18 (P2): an entry that is no amount makes the sum
// unknown instead of disappearing from it; an empty entry is an absent value.
check(DecimalAmount::sum(['11.82', 'abc']) === null, 'P2: a sum with an unreadable entry is unknown, not the sum of the rest');
check(DecimalAmount::sum(['11.82', '', '1.00']) === '12.82', 'P2: empty entries stand for absent values and are left out');
check(DecimalAmount::sum(['', '']) === null, 'P2: a sum of nothing but absent values is unknown');

// P4: xs:decimal collapses white space, so " 10000.00 " is a valid amount.
check(DecimalAmount::isAmount(" 10000.00\n") && DecimalAmount::isAmount("\t+5"), 'P4: white space around a decimal is allowed');
check(DecimalAmount::sum([' 1.00 ', "2\n"]) === '3.00' && DecimalAmount::negate(' 5.50 ') === '-5.50' && DecimalAmount::difference(' 10.00', '2.50 ') === '7.50', 'P4: white space is dropped before computing');
check(!DecimalAmount::isAmount('1 000.00') && !DecimalAmount::isAmount('') && !DecimalAmount::isAmount(' '), 'P4: white space inside a number or alone is no amount');

// P6: no overflow of a PHP integer, whatever the size or the number of decimals.
check(DecimalAmount::sum(['9223372036854775807.99', '0.01']) === '9223372036854775808.00', 'P6: a sum beyond the largest PHP integer stays exact');
check(DecimalAmount::sum(['0.000000000000000000001', '1']) === '1.000000000000000000001', 'P6: many decimals stay exact');
check(DecimalAmount::sum(['-99999999999999999999.5', '99999999999999999999.25']) === '-0.25', 'P6: large amounts of opposite sign');
check(DecimalAmount::difference('100000000000000000000', '0.000000000000000000001') === '99999999999999999999.999999999999999999999', 'P6: a large difference stays exact');
check(DecimalAmount::sum(['0.1', '0.2']) === '0.3' && DecimalAmount::sum(['-1.50', '1']) === '-0.50' && DecimalAmount::sum(['-0.50', '0.50']) === '0.00', 'P6: the known sums keep their results, zero without a sign');

// Security review 2026-12-18: an amount from a file has a bounded number of
// digits, so a crafted file cannot make the sums slow.
check(DecimalAmount::isAmount(str_repeat('9', 64)) && DecimalAmount::isAmount(str_repeat('9', 32) . '.' . str_repeat('9', 32)), 'an amount of 64 digits is read');
check(!DecimalAmount::isAmount(str_repeat('9', 65)) && !DecimalAmount::isAmount('1.' . str_repeat('0', 64)), 'an amount of more than 64 digits is no amount');
$started = microtime(true);
check(DecimalAmount::sum([str_repeat('9', 200000), '1']) === null && microtime(true) - $started < 0.5, 'a huge number makes the sum unknown at once');

// Second external review 2026-12-18 (P2.2): every xs:decimal form is an amount,
// in one canonical form: ".50" is 0.50, "1." is 1, a plus sign is dropped.
check(DecimalAmount::normalize('.50') === '0.50' && DecimalAmount::normalize('1.') === '1' && DecimalAmount::normalize('+.5') === '0.5' && DecimalAmount::normalize('-1.') === '-1' && DecimalAmount::normalize(' +7.25 ') === '7.25', 'P2.2: ".50", "1." and a plus sign are read in canonical form');
check(DecimalAmount::normalize('.') === null && DecimalAmount::normalize('+') === null && DecimalAmount::normalize('1.2.3') === null && DecimalAmount::normalize('1e3') === null, 'P2.2: a point alone, a sign alone or an exponent is no amount');
check(DecimalAmount::sum(['.50', '1.']) === '1.50' && DecimalAmount::negate('.25') === '-0.25' && DecimalAmount::difference('10.', '.5') === '9.5', 'P2.2: sums and differences take every form');
