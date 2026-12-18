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


// P6: no overflow of a PHP integer, whatever the size or the number of decimals.
check(DecimalAmount::sum(['9223372036854775807.99', '0.01']) === '9223372036854775808.00', 'P6: a sum beyond the largest PHP integer stays exact');
check(DecimalAmount::sum(['0.000000000000000000001', '1']) === '1.000000000000000000001', 'P6: many decimals stay exact');
check(DecimalAmount::sum(['-99999999999999999999.5', '99999999999999999999.25']) === '-0.25', 'P6: large amounts of opposite sign');
check(DecimalAmount::difference('100000000000000000000', '0.000000000000000000001') === '99999999999999999999.999999999999999999999', 'P6: a large difference stays exact');
check(DecimalAmount::sum(['0.1', '0.2']) === '0.3' && DecimalAmount::sum(['-1.50', '1']) === '-0.50' && DecimalAmount::sum(['-0.50', '0.50']) === '0.00', 'P6: the known sums keep their results, zero without a sign');
