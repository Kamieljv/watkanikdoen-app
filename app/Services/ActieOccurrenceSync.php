<?php

namespace App\Services;

use App\Models\Actie;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Keeps an actie's actie_occurrences in line with its dates and recurrence rule.
 *
 * - One-off actie: exactly one occurrence.
 * - Recurring actie: one occurrence per date, from today until HORIZON_MONTHS ahead (the scheduled
 *   acties:sync-occurrences command moves that window forward). Dates that are over are not kept:
 *   only upcoming dates are ever queried.
 *
 * Cancelled occurrences (single dates that are skipped) are never deleted, so they survive edits.
 */
class ActieOccurrenceSync
{
    public const HORIZON_MONTHS = 6;

    public static function sync(Actie $actie): void
    {
        DB::transaction(function () use ($actie) {
            $actie->occurrences()->where('cancelled', false)->delete();

            if (!$actie->start_date) {
                return;
            }

            $rows = array_map(
                fn (array $dates) => self::row($actie, ...$dates),
                self::dates($actie),
            );

            // insertOrIgnore: a cancelled occurrence on the same date stays as it is
            foreach (array_chunk($rows, 200) as $chunk) {
                $actie->occurrences()->getQuery()->insertOrIgnore($chunk);
            }
        });
    }

    /**
     * [start date, end date] pairs.
     *
     * @return array<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private static function dates(Actie $actie): array
    {
        $start = CarbonImmutable::parse($actie->start_date)->startOfDay();
        $end = $actie->end_date ? CarbonImmutable::parse($actie->end_date)->startOfDay() : $start;
        // A multi-day actie keeps its length on every date
        $lengthInDays = max(0, (int) $start->diffInDays($end));

        $rule = $actie->recurrenceRule();
        if (!$rule) {
            return [[$start, $end]];
        }

        // Include dates that started earlier but are still going on (multi-day acties)
        $from = CarbonImmutable::today()->subDays($lengthInDays);
        // Counted from the start date when that is further away, so an actie starting in a year still gets dates
        $to = CarbonImmutable::today()->max($start)->addMonths(self::HORIZON_MONTHS);

        return array_map(
            fn (CarbonImmutable $date) => [$date, $date->addDays($lengthInDays)],
            $rule->datesBetween($from, $to),
        );
    }

    private static function row(Actie $actie, CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $startTime = $actie->start_time ? substr((string) $actie->start_time, 0, 8) : null;
        $endTime = $actie->end_time ? substr((string) $actie->end_time, 0, 8) : null;
        $now = now();

        return [
            'actie_id' => $actie->id,
            'start_date' => $startDate->toDateString(),
            'start_time' => $startTime,
            'end_date' => $endDate->toDateString(),
            'end_time' => $endTime,
            'starts_at' => $startDate->toDateString() . ' ' . ($startTime ?? '00:00:00'),
            'ends_at' => $endDate->toDateString() . ' ' . ($endTime ?? '23:59:59'),
            'cancelled' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
