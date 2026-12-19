<?php

namespace App\Portal;

use App\Models\Portal\Period;
use Carbon\CarbonImmutable;

/**
 * Insurance reporting months run from the policy's anniversary day, not calendar months:
 * a policy starting 25 Apr 2026 has Month 1 = 25 Apr – 24 May, Month 2 = 25 May – 24 Jun, …
 *
 * Month n starts on (policy start + n-1 months), always computed from the ORIGINAL start date
 * (no drift), clamped to the last day of shorter months: a policy starting 31 Jan has months
 * starting 31 Jan, 28/29 Feb, 31 Mar, 30 Apr, … Each month ends the day before the next one
 * starts, and the last month ends on the policy end date. Dates are inclusive; there are no gaps
 * or overlapping days, and nothing outside the policy's coverage belongs to any month.
 */
class InsuranceMonths
{
    /** @var array<string, list<array{index:int,start:string,end:string}>> */
    protected static array $cache = [];

    /** @return list<array{index:int,start:string,end:string}> */
    public static function between(?string $start, ?string $end): array
    {
        if (! $start || ! $end) {
            return [];
        }
        $key = $start.'|'.$end;
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }
        $base = CarbonImmutable::parse($start)->startOfDay();
        $last = CarbonImmutable::parse($end)->startOfDay();
        $out = [];
        for ($i = 0; $i < 600; $i++) {
            $s = $base->addMonthsNoOverflow($i);
            if ($s->gt($last)) {
                break;
            }
            $e = $base->addMonthsNoOverflow($i + 1)->subDay();
            $out[] = ['index' => $i + 1, 'start' => $s->toDateString(), 'end' => ($e->gt($last) ? $last : $e)->toDateString()];
        }

        return self::$cache[$key] = $out;
    }

    /** @return list<array{index:int,start:string,end:string}> */
    public static function forPolicy(?Period $policy): array
    {
        return $policy ? self::between($policy->starts_on?->toDateString(), $policy->ends_on?->toDateString()) : [];
    }

    /** Insurance month number (1-based) containing the date, or null when outside the policy coverage. */
    public static function indexFor(array $months, ?string $date): ?int
    {
        if (! $date || ! $months) {
            return null;
        }
        $d = substr($date, 0, 10);
        // Months are ordered and contiguous: binary search.
        $lo = 0;
        $hi = count($months) - 1;
        while ($lo <= $hi) {
            $mid = intdiv($lo + $hi, 2);
            if ($d < $months[$mid]['start']) {
                $hi = $mid - 1;
            } elseif ($d > $months[$mid]['end']) {
                $lo = $mid + 1;
            } else {
                return $months[$mid]['index'];
            }
        }

        return null;
    }

    /** @param list<int> $indexes  @return array{start:?string,end:?string} the inclusive span covering the given months */
    public static function span(array $months, array $indexes): array
    {
        $sel = array_values(array_filter($months, fn ($m) => in_array($m['index'], $indexes, true)));

        return ['start' => $sel[0]['start'] ?? null, 'end' => $sel ? end($sel)['end'] : null];
    }

    public static function label(array $m, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $s = CarbonImmutable::parse($m['start'])->locale($locale);
        $e = CarbonImmutable::parse($m['end'])->locale($locale);
        $range = $s->year === $e->year ? $s->translatedFormat('j M').' – '.$e->translatedFormat('j M Y') : $s->translatedFormat('j M Y').' – '.$e->translatedFormat('j M Y');

        return __('portal.month_n', ['n' => $m['index']], $locale).' · '.$range;
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
