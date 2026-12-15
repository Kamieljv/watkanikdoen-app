<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * A recurrence rule for acties: daily, weekly or monthly, every `interval` days/weeks/months.
 *
 * Follows iCalendar (RFC 5545) semantics, so it can be exported as an RRULE:
 * - weekly: on the given weekdays (default: the weekday of the start date), weeks start on Monday
 * - monthly: on a day of the month (default: the day of the start date); months without that day
 *   are skipped (no 31st in April), or on a weekday in a week of the month ("first Saturday",
 *   "last Friday": week -1)
 *
 * Only dates are generated; times and duration come from the actie itself.
 */
class RecurrenceRule
{
    public const FREQUENCIES = ['daily', 'weekly', 'monthly'];

    /** iCalendar weekday codes, indexed by ISO weekday (1 = Monday) */
    public const WEEKDAYS = [1 => 'MO', 2 => 'TU', 3 => 'WE', 4 => 'TH', 5 => 'FR', 6 => 'SA', 7 => 'SU'];

    /** Allowed weeks of the month: 1st to 4th, and the last (-1). A 5th week does not exist in every month. */
    public const WEEKS_OF_MONTH = [1, 2, 3, 4, -1];

    /** Safety cap on generated dates per call */
    public const MAX_OCCURRENCES = 1000;

    public readonly CarbonImmutable $start;

    /** @var string[] iCalendar weekday codes, in week order */
    public readonly array $weekdays;

    public function __construct(
        public readonly string $frequency,
        CarbonInterface $start,
        public readonly int $interval = 1,
        array $weekdays = [],
        public readonly ?int $monthDay = null,
        public readonly ?int $weekOfMonth = null,
        public readonly ?CarbonImmutable $until = null,
    ) {
        if (!in_array($frequency, self::FREQUENCIES, true)) {
            throw new InvalidArgumentException("Unknown frequency [{$frequency}]");
        }
        if ($interval < 1) {
            throw new InvalidArgumentException('The interval must be at least 1');
        }
        if ($monthDay !== null && ($monthDay < 1 || $monthDay > 31)) {
            throw new InvalidArgumentException('The day of the month must be between 1 and 31');
        }
        if ($weekOfMonth !== null && !in_array($weekOfMonth, self::WEEKS_OF_MONTH, true)) {
            throw new InvalidArgumentException('The week of the month must be 1-4 or -1 (last)');
        }

        $this->start = CarbonImmutable::instance($start)->startOfDay();

        // Normalise weekdays: valid codes only, in week order, no duplicates
        $weekdays = array_map('strtoupper', $weekdays);
        $this->weekdays = array_values(array_filter(self::WEEKDAYS, fn (string $day) => in_array($day, $weekdays, true)));
    }

    /**
     * Build the rule from a model using the HasRecurrence columns; null when it does not repeat.
     */
    public static function fromAttributes(
        ?string $frequency,
        ?string $startDate,
        ?int $interval,
        ?array $weekdays,
        ?int $monthDay,
        ?int $weekOfMonth,
        ?string $until,
    ): ?self {
        if (!$frequency || !$startDate) {
            return null;
        }

        return new self(
            frequency: $frequency,
            start: CarbonImmutable::parse($startDate),
            interval: max(1, (int) $interval),
            weekdays: $weekdays ?? [],
            monthDay: $monthDay,
            weekOfMonth: $weekOfMonth,
            until: $until ? CarbonImmutable::parse($until)->startOfDay() : null,
        );
    }

    /**
     * All dates of the rule between $from and $to (inclusive), at most MAX_OCCURRENCES.
     *
     * @return CarbonImmutable[]
     */
    public function datesBetween(CarbonInterface $from, CarbonInterface $to): array
    {
        $from = CarbonImmutable::instance($from)->startOfDay()->max($this->start);
        $to = CarbonImmutable::instance($to)->startOfDay();
        if ($this->until) {
            $to = $to->min($this->until);
        }

        $dates = [];
        foreach ($this->candidates($from) as $date) {
            if ($date > $to || count($dates) >= self::MAX_OCCURRENCES) {
                break;
            }
            if ($date >= $from) {
                $dates[] = $date;
            }
        }

        return $dates;
    }

    /**
     * Candidate dates in ascending order, starting at the period (day/week/month) that contains $from.
     *
     * @return \Generator<CarbonImmutable>
     */
    private function candidates(CarbonImmutable $from): \Generator
    {
        switch ($this->frequency) {
            case 'daily':
                // First day on the rule's grid (start + k * interval) that is >= $from
                $periods = intdiv((int) $this->start->diffInDays($from), $this->interval);
                for ($day = $this->start->addDays($periods * $this->interval); ; $day = $day->addDays($this->interval)) {
                    yield $day;
                }

            case 'weekly':
                $days = $this->weekdays ?: [self::WEEKDAYS[$this->start->dayOfWeekIso]];
                $firstWeek = $this->start->startOfWeek(CarbonInterface::MONDAY);
                $periods = intdiv((int) $firstWeek->diffInWeeks($from->startOfWeek(CarbonInterface::MONDAY)), $this->interval);
                for ($week = $firstWeek->addWeeks($periods * $this->interval); ; $week = $week->addWeeks($this->interval)) {
                    foreach ($days as $code) {
                        yield $week->addDays(array_search($code, self::WEEKDAYS, true) - 1);
                    }
                }

            case 'monthly':
                $firstMonth = $this->start->startOfMonth();
                $periods = intdiv((int) $firstMonth->diffInMonths($from->startOfMonth()), $this->interval);
                // A rule like "every 12 months on the 31st" starting in April never matches: stop instead of looping forever
                $misses = 0;
                for ($month = $firstMonth->addMonthsNoOverflow($periods * $this->interval); $misses < 24; $month = $month->addMonthsNoOverflow($this->interval)) {
                    $date = $this->weekOfMonth !== null
                        ? $this->nthWeekdayOfMonth($month)
                        : $this->dayOfMonth($month);
                    if ($date) {
                        $misses = 0;
                        yield $date;
                    } else {
                        $misses++;
                    }
                }
        }
    }

    /**
     * The rule's day in $month, or null when the month is too short (iCalendar skips it).
     */
    private function dayOfMonth(CarbonImmutable $month): ?CarbonImmutable
    {
        $day = $this->monthDay ?? $this->start->day;

        return $day <= $month->daysInMonth ? $month->setDay($day) : null;
    }

    /**
     * E.g. the first Saturday or the last Friday of $month.
     */
    private function nthWeekdayOfMonth(CarbonImmutable $month): CarbonImmutable
    {
        $isoDay = array_search($this->weekdays[0] ?? self::WEEKDAYS[$this->start->dayOfWeekIso], self::WEEKDAYS, true);

        if ($this->weekOfMonth === -1) {
            $date = $month->endOfMonth()->startOfDay();
            return $date->subDays(($date->dayOfWeekIso - $isoDay + 7) % 7);
        }

        $first = $month->addDays(($isoDay - $month->dayOfWeekIso + 7) % 7);
        return $first->addWeeks($this->weekOfMonth - 1);
    }

    /**
     * The rule as an iCalendar RRULE value (without "RRULE:"), e.g. "FREQ=MONTHLY;BYDAY=1SA".
     */
    public function toRRule(): string
    {
        $parts = ['FREQ=' . strtoupper($this->frequency)];

        if ($this->interval > 1) {
            $parts[] = 'INTERVAL=' . $this->interval;
        }

        if ($this->frequency === 'weekly') {
            $parts[] = 'BYDAY=' . implode(',', $this->weekdays ?: [self::WEEKDAYS[$this->start->dayOfWeekIso]]);
        } elseif ($this->frequency === 'monthly' && $this->weekOfMonth !== null) {
            $parts[] = 'BYDAY=' . $this->weekOfMonth . ($this->weekdays[0] ?? self::WEEKDAYS[$this->start->dayOfWeekIso]);
        } elseif ($this->frequency === 'monthly') {
            $parts[] = 'BYMONTHDAY=' . ($this->monthDay ?? $this->start->day);
        }

        if ($this->until) {
            // With a time zone on DTSTART, UNTIL must be in UTC (RFC 5545 §3.3.10): the end of that day, locally
            $parts[] = 'UNTIL=' . $this->until->endOfDay()->utc()->format('Ymd\THis\Z');
        }

        return implode(';', $parts);
    }

    /**
     * Human-readable description, e.g. "Elke 2 weken op dinsdag en donderdag".
     */
    public function describe(): string
    {
        $key = 'acties.recurrence';
        $n = $this->interval;

        $text = match (true) {
            $this->frequency === 'daily' => trans_choice("{$key}.every_day", $n, ['count' => $n]),
            $this->frequency === 'weekly' => trans_choice("{$key}.every_week_on", $n, [
                'count' => $n,
                'days' => $this->joinList(array_map(
                    fn (string $code) => __("{$key}.weekdays.{$code}"),
                    $this->weekdays ?: [self::WEEKDAYS[$this->start->dayOfWeekIso]],
                )),
            ]),
            $this->weekOfMonth !== null => trans_choice("{$key}.every_month_on_weekday", $n, [
                'count' => $n,
                'week' => __("{$key}.weeks_of_month.{$this->weekOfMonth}"),
                'day' => __("{$key}.weekdays." . ($this->weekdays[0] ?? self::WEEKDAYS[$this->start->dayOfWeekIso])),
            ]),
            default => trans_choice("{$key}.every_month_on_day", $n, [
                'count' => $n,
                // Dutch ordinal: "de 15e"
                'day' => ($this->monthDay ?? $this->start->day) . 'e',
            ]),
        };

        if ($this->until) {
            $text .= ' ' . __("{$key}.until", ['date' => $this->until->translatedFormat('j F Y')]);
        }

        return $text;
    }

    private function joinList(array $items): string
    {
        if (count($items) <= 1) {
            return $items[0] ?? '';
        }

        return implode(', ', array_slice($items, 0, -1)) . ' ' . __('acties.recurrence.and') . ' ' . end($items);
    }
}
