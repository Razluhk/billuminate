<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Waxbill\Model\InvoiceModel;
use OCA\Waxbill\Model\Node;
use OCA\Waxbill\Payment\PaymentSummary;
use OCA\Waxbill\Payment\PaymentTerms;
use OCA\Waxbill\Service\Detector;

// The payment decisions in one place: terms, credit, self-billing,
// instalments, due date and discount steps.
$terms = PaymentTerms::parse("Zahlbar ohne Abzug\n#SKONTO#TAGE=14#PROZENT=1.00#\n#SKONTO#TAGE=7#PROZENT=2.00#BASISBETRAG=100.00#\n#VERZUG#TAGE=30#PROZENT=5.00#");
check($terms->text === 'Zahlbar ohne Abzug' && count($terms->steps) === 3 && count($terms->discounts()) === 2 && $terms->steps[1]['base'] === '100.00' && $terms->steps[2]['kind'] === 'VERZUG', 'terms: free text, two discount steps with base, late interest');
check(count(PaymentTerms::parse('#SKONTO#TAGE=7#PROZENT=2.00#;#SKONTO#TAGE=14#PROZENT=1.00#')->discounts()) === 2, 'terms: machine lines joined by ";" are taken apart');
check(PaymentTerms::parse('Skonto; siehe #SKONTO#TAGE=7#PROZENT=2.00#')->steps === [], 'terms: free text with a semicolon stays text');

$model = static function (array $leaves, string $format = Detector::CII, bool $selfBilled = false, array $groups = []): InvoiceModel {
    $children = [];
    foreach ($leaves as $id => $value) {
        $children[] = new Node($id, $id, $value);
    }
    return new InvoiceModel($format, new Node('invoice', 'invoice', null, [], [...$children, ...$groups]), $selfBilled);
};
$due = static fn (string $amount): Node => new Node('BG-22', 'BG-22', null, [], [new Node('BT-115', 'BT-115', $amount)]);

$plain = PaymentSummary::of($model(['BT-2' => '2026-10-20', 'BT-3' => '380', 'BT-5' => 'eur', 'BT-9' => '2026-11-03', 'BT-20' => "#SKONTO#TAGE=14#PROZENT=1.00#\n#SKONTO#TAGE=7#PROZENT=2.00#"], groups: [$due('100.00')]));
check(!$plain->transferRuledOut() && $plain->somethingDue() && $plain->currency === 'EUR', 'an ordinary invoice: transfer possible, something due, currency normalised');
check($plain->daysUntilDue('2026-10-24') === 10 && $plain->daysUntilDue('2026-11-05') === -2 && $plain->daysUntilDue(null) === null, 'days until the due date, negative when passed');
check($plain->runningDiscount('2026-10-24')['percent'] === '2.00' && $plain->runningDiscount('2026-10-29')['percent'] === '1.00' && $plain->runningDiscount('2026-11-04') === null, 'the discount step still running, in any order');

check(PaymentSummary::of($model(['BT-3' => '381'], groups: [$due('10.00')]))->transferRuledOut(), 'a credit note rules a transfer out');
check(PaymentSummary::of($model(['BT-3' => '384'], selfBilled: true, groups: [$due('10.00')]))->transferRuledOut(), 'a self-billed correction rules a transfer out');
check(PaymentSummary::of($model(['BT-3' => '380', 'BT-9' => '2026-11-03;2026-12-03'], groups: [$due('10.00')]))->transferRuledOut(), 'several due dates rule a transfer out');
// Review 2026-12-21, P2.6: UBL gives one due date per payment instruction.
$twoDue = PaymentSummary::of($model(['BT-3' => '381'], Detector::UBL_CREDITNOTE, groups: [new Node('BT-9', 'BT-9', '2026-12-24'), new Node('BT-9', 'BT-9', '2026-12-30'), $due('10.00')]));
check($twoDue->dueDates === ['2026-12-24', '2026-12-30'] && $twoDue->instalments && $twoDue->wholeDueDate() === null, 'P2.6: two due dates of two instructions are both kept, and none is the date of the whole');
$sameDue = PaymentSummary::of($model(['BT-3' => '380'], Detector::UBL_INVOICE, groups: [new Node('BT-9', 'BT-9', '2026-12-24'), new Node('BT-9', 'BT-9', '2026-12-24'), $due('10.00')]));
check($sameDue->dueDates === ['2026-12-24'] && !$sameDue->instalments && $sameDue->wholeDueDate() === '2026-12-24', 'P2.6: the same date twice is one date');
check(!PaymentSummary::of($model(['BT-3' => '380'], groups: [$due('0.00')]))->somethingDue() && !PaymentSummary::of($model(['BT-3' => '380']))->somethingDue(), 'nothing due at zero or without an amount');
check(PaymentSummary::of(new InvoiceModel(Detector::FATTURAPA, new Node('invoice', 'invoice', null, [], [new Node('BT-9', 'BT-9', '2026-11-03'), $due('10.00')]), false, true))->daysUntilDue('2026-10-24') === null, 'instalments: no single due date for the whole sum');

// Fourth release review 2026-12-18: CII joins term descriptions with ";"; a machine line next to free text still counts.
$mixedTerms = PaymentTerms::parse('Zahlbar innerhalb 30 Tagen; netto;#SKONTO#TAGE=7#PROZENT=2.00#');
check($mixedTerms->text === 'Zahlbar innerhalb 30 Tagen; netto' && count($mixedTerms->discounts()) === 1, 'free text and a discount line joined by ";": the discount counts, the free text keeps its semicolon');
