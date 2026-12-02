<?php

namespace App\Services\Dataset;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Lenient parsing of raw cell values as stored from the upload.
 */
class ValueParser
{
    /** @var array<array-key, CarbonImmutable|null> */
    private array $dateCache = [];

    /**
     * Interpret a raw cell as a number, tolerating currency symbols, thousands
     * separators, percent signs and accounting-style negatives "(1,234)".
     */
    public function number(mixed $value): int|float|null
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return $value;
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        $negative = false;
        if (str_starts_with($raw, '(') && str_ends_with($raw, ')')) {
            $negative = true;
            $raw = substr($raw, 1, -1);
        }

        $clean = preg_replace('/[\s,$€£¥%]/u', '', $raw) ?? '';

        if ($clean === '' || ! is_numeric($clean)) {
            return null;
        }

        $number = $clean + 0;

        return $negative ? -$number : $number;
    }

    public function date(mixed $value): ?CarbonImmutable
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        if (array_key_exists($raw, $this->dateCache)) {
            return $this->dateCache[$raw];
        }

        // Pure numbers are not dates (Carbon would read them as timestamps).
        if (is_numeric($raw)) {
            return $this->dateCache[$raw] = null;
        }

        try {
            $date = CarbonImmutable::parse($raw);
        } catch (Throwable) {
            $date = null;
        }

        if (count($this->dateCache) > 50_000) {
            $this->dateCache = [];
        }

        return $this->dateCache[$raw] = $date;
    }

    /**
     * Bucket a date into a sortable label.
     */
    public function bucket(CarbonImmutable $date, string $bucket): string
    {
        return match ($bucket) {
            'year' => $date->format('Y'),
            'quarter' => $date->format('Y').'-Q'.$date->quarter,
            'month' => $date->format('Y-m'),
            'week' => $date->format('o-\WW'),
            'weekday' => $date->format('N').' '.$date->format('l'),
            default => $date->format('Y-m-d'),
        };
    }
}
