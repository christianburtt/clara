<?php

namespace App\Services\Chat;

/**
 * Checks that figures Clara T. writes in prose can be traced to values that
 * actually came out of the uploaded file.
 *
 * A written figure is accepted when it matches a known value after rounding
 * (including "1.2M" style shorthand and percentages), or when it is simple
 * arithmetic on two known values: a difference, a ratio, a percent change
 * or a share. Small integers and years are ignored because they are almost
 * always ordinals, counts of items in the answer ("top 5") or dates.
 */
class FigureVerifier
{
    private const string PATTERN = '/(?<![\w.\-\/])(-|−)?[$€£]?(\d{1,3}(?:,\d{3})+|\d+)(\.\d+)?(\s?%|\s?(?:k|K|m|M|bn|b|B)\b|\s(?:thousand|million|billion)\b)?/u';

    /** Above this many known values, pairwise arithmetic is skipped. */
    private const int MAX_PAIRWISE = 600;

    /**
     * Return the figures in $text that cannot be traced to $known.
     *
     * @param  list<int|float>  $known
     * @param  string  $context  Text whose figures are always allowed (e.g. the user's question).
     * @return list<string>
     */
    public function unverified(string $text, array $known, string $context = ''): array
    {
        $figures = $this->extract($text);

        if ($figures === []) {
            return [];
        }

        $known = $this->unique($known);
        $allowed = array_map(fn (array $f) => $f['value'], $this->extract($context, includeTrivial: true));
        $pairwise = count($known) <= self::MAX_PAIRWISE;
        $failures = [];

        foreach ($figures as $figure) {
            if ($this->matchesAny($figure, $allowed)
                || $this->matchesAny($figure, $known)
                || ($pairwise && $this->matchesDerived($figure, $known))) {
                continue;
            }

            $failures[$figure['text']] = true;
        }

        return array_keys($failures);
    }

    /**
     * @return list<array{text: string, value: float, tolerance: float, percent: bool}>
     */
    public function extract(string $text, bool $includeTrivial = false): array
    {
        // Ignore code spans and ISO-like dates, which aren't figures.
        $text = preg_replace(['/`[^`]*`/', '/\b\d{4}-\d{2}(-\d{2})?\b/', '/\b\d{1,2}[\/.]\d{1,2}[\/.]\d{2,4}\b/'], ' ', $text) ?? $text;

        preg_match_all(self::PATTERN, $text, $matches, PREG_SET_ORDER);

        $figures = [];

        foreach ($matches as $match) {
            $integer = str_replace(',', '', $match[2]);
            $fraction = $match[3] ?? '';
            $suffix = strtolower(trim($match[4] ?? ''));
            $decimals = $fraction === '' ? 0 : strlen($fraction) - 1;
            $value = (float) ($integer.$fraction);

            $multiplier = match ($suffix) {
                'k', 'thousand' => 1_000,
                'm', 'million' => 1_000_000,
                'b', 'bn', 'billion' => 1_000_000_000,
                default => 1,
            };

            $isPlainInteger = $decimals === 0 && $multiplier === 1 && $suffix !== '%' && ! str_contains($match[2], ',');

            if (! $includeTrivial && $isPlainInteger && ($value <= 31 || ($value >= 1900 && $value <= 2100))) {
                continue;
            }

            $figures[] = [
                'text' => trim($match[0]),
                'value' => $value * $multiplier,
                // Half a unit in the last written place, e.g. "1.2M" covers 1.15M–1.25M.
                'tolerance' => 0.5 * (10 ** -$decimals) * $multiplier,
                'percent' => $suffix === '%',
            ];
        }

        return $figures;
    }

    /**
     * @param  array{text: string, value: float, tolerance: float, percent: bool}  $figure
     * @param  list<int|float>  $candidates
     */
    private function matchesAny(array $figure, array $candidates): bool
    {
        foreach ($candidates as $candidate) {
            $candidate = abs((float) $candidate);
            $options = $figure['percent'] ? [$candidate, $candidate * 100] : [$candidate];

            foreach ($options as $option) {
                $tolerance = $figure['tolerance'] + 1e-9 * max(1, $option);

                if (abs($figure['value'] - $option) <= $tolerance) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Whether the figure is one arithmetic step away from two known values.
     *
     * @param  array{text: string, value: float, tolerance: float, percent: bool}  $figure
     * @param  list<int|float>  $known
     */
    private function matchesDerived(array $figure, array $known): bool
    {
        $count = count($known);

        for ($i = 0; $i < $count; $i++) {
            for ($j = 0; $j < $count; $j++) {
                if ($i === $j) {
                    continue;
                }

                $a = (float) $known[$i];
                $b = (float) $known[$j];

                if ($figure['percent']) {
                    // Share of a total, or percent change between two values.
                    $candidates = $b != 0.0 ? [$a / $b, ($a - $b) / $b] : [];
                } else {
                    // Difference, sum, or ratio ("2.5x").
                    $candidates = [$a - $b, $a + $b];
                    if ($b != 0.0) {
                        $candidates[] = $a / $b;
                    }
                }

                if ($this->matchesAny($figure, $candidates)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<int|float>  $numbers
     * @return list<int|float>
     */
    private function unique(array $numbers): array
    {
        $unique = [];
        foreach ($numbers as $number) {
            $unique[(string) round((float) $number, 6)] = $number;
        }

        return array_values($unique);
    }
}
