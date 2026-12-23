<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service;

/**
 * Plain-language names for the codes a reader meets most often. The code
 * itself is always shown as well; a code missing here is shown alone. The
 * names are English source strings, translated through l10n.
 */
final class CodeLists {
    /** UNTDID 1001 invoice type codes used in XRechnung (BT-3). */
    public const INVOICE_TYPES = [
        '326' => 'Partial invoice',
        '380' => 'Commercial invoice',
        '381' => 'Credit note',
        '383' => 'Debit note',
        '384' => 'Corrected invoice',
        '386' => 'Prepayment invoice',
        '389' => 'Self-billed invoice',
        '875' => 'Partial construction invoice',
        '876' => 'Partial final construction invoice',
        '877' => 'Final construction invoice',
    ];

    /** Type codes that make the document a credit note. */
    public const CREDIT_TYPES = ['381', '261', '262', '296', '308', '396', '420', '458', '532'];

    /** UNTDID 5305 VAT category codes (BT-118, BT-151). */
    public const VAT_CATEGORIES = [
        'S' => 'Standard rate',
        'Z' => 'Zero rated',
        'E' => 'Exempt from tax',
        'AE' => 'Reverse charge',
        'K' => 'Intra-community supply',
        'G' => 'Export outside the EU',
        'O' => 'Not subject to VAT',
        'L' => 'Canary Islands tax (IGIC)',
        'M' => 'Ceuta and Melilla tax (IPSI)',
    ];

    /**
     * ISO 6523 ICD and Peppol EAS codes that name the scheme of a party or
     * item identifier (BT-29, BT-30, BT-34, BT-46, BT-47, BT-49, BT-60,
     * BT-61, BT-157). Only codes whose meaning is settled are listed.
     */
    public const IDENTIFIER_SCHEMES = [
        '0002' => 'SIREN',
        '0007' => 'Swedish organisation number',
        '0009' => 'SIRET',
        '0037' => 'Finnish business ID',
        '0060' => 'DUNS number',
        '0088' => 'GLN',
        '0106' => 'Dutch Chamber of Commerce number',
        '0160' => 'GTIN',
        '0183' => 'Swiss business ID (UID)',
        '0184' => 'Danish CVR number',
        '0190' => 'Dutch OIN',
        '0192' => 'Norwegian organisation number',
        '0204' => 'Leitweg-ID',
        '0208' => 'Belgian enterprise number',
        '0210' => 'Italian tax code (codice fiscale)',
        '0211' => 'Italian VAT number (partita IVA)',
        '9914' => 'Austrian VAT ID',
        '9920' => 'Spanish VAT ID',
        '9925' => 'Belgian VAT ID',
        '9930' => 'German VAT ID',
        '9944' => 'Dutch VAT ID',
        '9957' => 'French VAT ID',
    ];

    /** UNTDID 4451 subject codes of invoice notes (BT-21) met in practice. */
    public const NOTE_SUBJECTS = [
        'AAI' => 'General information',
        'ACB' => 'Additional information',
        'ADU' => 'Note',
        'PMD' => 'Payment details',
        'PMT' => 'Payment information',
        'REG' => 'Regulatory information',
        'SUR' => 'Supplier remarks',
        'TXD' => 'Tax declaration',
    ];

    /** UNTDID 4461 payment means codes (BT-81). */
    public const PAYMENT_MEANS = [
        '1' => 'Not defined',
        '10' => 'Cash',
        '20' => 'Cheque',
        '30' => 'Credit transfer',
        '31' => 'Debit transfer',
        '42' => 'Payment to bank account',
        '48' => 'Bank card',
        '49' => 'Direct debit',
        '54' => 'Credit card',
        '55' => 'Debit card',
        '57' => 'Standing agreement',
        '58' => 'SEPA credit transfer',
        '59' => 'SEPA direct debit',
        '97' => 'Clearing between partners',
        'ZZZ' => 'Mutually defined',
    ];

    /** UN/ECE Recommendation 20/21 units seen in practice (BT-130, BT-150). */
    public const UNITS = [
        'C62' => 'piece',
        'H87' => 'piece',
        'XPP' => 'piece',
        'EA' => 'each',
        'LS' => 'lump sum',
        'SET' => 'set',
        'PR' => 'pair',
        'HUR' => 'hour',
        'SEC' => 'second',
        'MIN' => 'minute',
        'DAY' => 'day',
        'WEE' => 'week',
        'MON' => 'month',
        'ANN' => 'year',
        'KGM' => 'kilogram',
        'GRM' => 'gram',
        'TNE' => 'tonne',
        'MMT' => 'millimetre',
        'CMT' => 'centimetre',
        'MTR' => 'metre',
        'KMT' => 'kilometre',
        'MTK' => 'square metre',
        'MTQ' => 'cubic metre',
        'CLT' => 'centilitre',
        'LTR' => 'litre',
        'WTT' => 'watt',
        'KWH' => 'kilowatt hour',
        'P1' => 'percent',
    ];

    /**
     * Plural names for the units that have one in everyday language; the
     * rest (metre, kilogram, percent) read the same with any quantity.
     */
    public const UNITS_PLURAL = [
        'C62' => 'pieces',
        'H87' => 'pieces',
        'XPP' => 'pieces',
        'SET' => 'sets',
        'PR' => 'pairs',
        'HUR' => 'hours',
        'SEC' => 'seconds',
        'MIN' => 'minutes',
        'DAY' => 'days',
        'WEE' => 'weeks',
        'MON' => 'months',
        'ANN' => 'years',
        'KGM' => 'kilograms',
        'GRM' => 'grams',
        'TNE' => 'tonnes',
        'MMT' => 'millimetres',
        'CMT' => 'centimetres',
        'MTR' => 'metres',
        'KMT' => 'kilometres',
        'MTK' => 'square metres',
        'MTQ' => 'cubic metres',
        'CLT' => 'centilitres',
        'LTR' => 'litres',
        'WTT' => 'watts',
        'KWH' => 'kilowatt hours',
    ];

    /** ISO 3166-1 country codes (BT-40, BT-55, BT-69, BT-80, BT-159) met in European invoicing. */
    public const COUNTRIES = [
        'DE' => 'Germany',
        'AT' => 'Austria',
        'CH' => 'Switzerland',
        'LI' => 'Liechtenstein',
        'LU' => 'Luxembourg',
        'NL' => 'Netherlands',
        'BE' => 'Belgium',
        'FR' => 'France',
        'IT' => 'Italy',
        'ES' => 'Spain',
        'PT' => 'Portugal',
        'PL' => 'Poland',
        'CZ' => 'Czechia',
        'SK' => 'Slovakia',
        'HU' => 'Hungary',
        'SI' => 'Slovenia',
        'HR' => 'Croatia',
        'RO' => 'Romania',
        'BG' => 'Bulgaria',
        'GR' => 'Greece',
        'DK' => 'Denmark',
        'SE' => 'Sweden',
        'NO' => 'Norway',
        'FI' => 'Finland',
        'IS' => 'Iceland',
        'EE' => 'Estonia',
        'LV' => 'Latvia',
        'LT' => 'Lithuania',
        'IE' => 'Ireland',
        'GB' => 'United Kingdom',
        'MT' => 'Malta',
        'CY' => 'Cyprus',
        'TR' => 'Turkey',
        'UA' => 'Ukraine',
        'RS' => 'Serbia',
        'BA' => 'Bosnia and Herzegovina',
        'ME' => 'Montenegro',
        'MK' => 'North Macedonia',
        'AL' => 'Albania',
        'US' => 'United States',
        'CA' => 'Canada',
        'MX' => 'Mexico',
        'BR' => 'Brazil',
        'CN' => 'China',
        'JP' => 'Japan',
        'KR' => 'South Korea',
        'IN' => 'India',
        'AU' => 'Australia',
        'NZ' => 'New Zealand',
        'ZA' => 'South Africa',
        'IL' => 'Israel',
        'AE' => 'United Arab Emirates',
        'SG' => 'Singapore',
    ];
}
