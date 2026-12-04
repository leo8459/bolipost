<?php

namespace App\Support;

class InternationalS10BillingClassifier
{
    private const CONCEPTS_BY_SERVICE_INDICATOR = [
        'E' => ['code' => 'SRVE-3', 'name' => 'EMS Internacional'],
        'C' => ['code' => 'SRVE-4', 'name' => 'Encomienda Internacional'],
        'L' => ['code' => 'SRVE-12', 'name' => 'Certificado Internacional'],
        'R' => ['code' => 'SRVE-12', 'name' => 'Certificado Internacional'],
        'U' => ['code' => 'SRVE-2', 'name' => 'Ordinarias Internacional'],
    ];

    private const MANUAL_REVIEW_INDICATORS = ['EX', 'EY', 'EZ', 'LZ', 'RZ', 'UZ'];

    public static function classify(string $code, mixed $weightKg = null): array
    {
        $packageCode = strtoupper(trim($code));
        $normalizedCode = strtoupper(str_replace(['-', ' '], '', $packageCode));
        $isValidS10 = preg_match('/^[A-Z]{2}[0-9]{9}[A-Z]{2}$/', $normalizedCode) === 1;
        $serviceIndicator = substr($normalizedCode, 0, 2);
        $requiresManualReview = in_array($serviceIndicator, self::MANUAL_REVIEW_INDICATORS, true);
        $concept = $isValidS10 && !$requiresManualReview
            ? (self::CONCEPTS_BY_SERVICE_INDICATOR[$normalizedCode[0]] ?? null)
            : null;
        $weight = is_numeric($weightKg) ? (float) $weightKg : null;

        return [
            'status' => $concept !== null ? 'suggested' : 'manual_review',
            'format_valid' => $isValidS10,
            'service_indicator' => $serviceIndicator,
            'concept_code' => $concept['code'] ?? null,
            'concept_name' => $concept['name'] ?? null,
            'package_code' => $packageCode,
            'normalized_code' => $normalizedCode,
            'weight_kg' => $weight !== null && $weight > 0 ? round($weight, 3) : null,
        ];
    }
}
