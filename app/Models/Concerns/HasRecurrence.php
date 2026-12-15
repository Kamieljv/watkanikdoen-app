<?php

namespace App\Models\Concerns;

use App\Services\RecurrenceRule;

/**
 * The recurrence columns shared by acties and reports (see the add_recurrence_to_acties migration).
 */
trait HasRecurrence
{
    public const RECURRENCE_FIELDS = [
        'recurrence_frequency',
        'recurrence_interval',
        'recurrence_weekdays',
        'recurrence_month_day',
        'recurrence_week_of_month',
        'recurrence_until',
    ];

    public function initializeHasRecurrence(): void
    {
        $this->mergeFillable(self::RECURRENCE_FIELDS);
        $this->mergeCasts([
            'recurrence_interval' => 'integer',
            'recurrence_weekdays' => 'array',
            'recurrence_month_day' => 'integer',
            'recurrence_week_of_month' => 'integer',
        ]);
    }

    public static function bootHasRecurrence(): void
    {
        static::saving(fn ($model) => $model->normalizeRecurrence());
    }

    /**
     * Clear the fields that do not belong to the chosen frequency, so forms can leave them behind.
     */
    public function normalizeRecurrence(): void
    {
        $frequency = $this->recurrence_frequency ?: null;
        $this->recurrence_frequency = $frequency;
        $this->recurrence_interval = max(1, (int) ($this->recurrence_interval ?: 1));

        $weekdays = array_values(array_unique(array_filter((array) $this->recurrence_weekdays)));
        $byWeekOfMonth = $frequency === 'monthly' && $this->recurrence_week_of_month !== null && $this->recurrence_week_of_month !== '';

        $this->recurrence_weekdays = match (true) {
            $frequency === 'weekly' => $weekdays ?: null,
            $byWeekOfMonth => array_slice($weekdays, 0, 1) ?: null,
            default => null,
        };
        $this->recurrence_month_day = $frequency === 'monthly' && !$byWeekOfMonth && $this->recurrence_month_day
            ? (int) $this->recurrence_month_day
            : null;
        $this->recurrence_week_of_month = $byWeekOfMonth ? (int) $this->recurrence_week_of_month : null;

        if (!$frequency) {
            $this->recurrence_interval = 1;
            $this->recurrence_until = null;
        }
    }

    /**
     * Validation rules for the recurrence fields, e.g. recurrenceValidationRules('report.') for nested input.
     */
    public static function recurrenceValidationRules(string $prefix = '', string $startDateField = 'start_date'): array
    {
        return [
            "{$prefix}recurrence_frequency" => ['nullable', 'in:' . implode(',', RecurrenceRule::FREQUENCIES)],
            "{$prefix}recurrence_interval" => ['nullable', 'integer', 'min:1', 'max:52'],
            "{$prefix}recurrence_weekdays" => ['nullable', 'array'],
            "{$prefix}recurrence_weekdays.*" => ['in:' . implode(',', RecurrenceRule::WEEKDAYS)],
            "{$prefix}recurrence_month_day" => ['nullable', 'integer', 'min:1', 'max:31'],
            "{$prefix}recurrence_week_of_month" => ['nullable', 'integer', 'in:' . implode(',', RecurrenceRule::WEEKS_OF_MONTH)],
            "{$prefix}recurrence_until" => ['nullable', 'date_format:Y-m-d', "after_or_equal:{$prefix}{$startDateField}"],
        ];
    }

    public function isRecurring(): bool
    {
        return $this->recurrence_frequency !== null;
    }

    public function recurrenceRule(): ?RecurrenceRule
    {
        $until = $this->recurrence_until;

        return RecurrenceRule::fromAttributes(
            frequency: $this->recurrence_frequency,
            startDate: $this->start_date ? (string) $this->start_date : null,
            interval: $this->recurrence_interval,
            weekdays: $this->recurrence_weekdays,
            monthDay: $this->recurrence_month_day,
            weekOfMonth: $this->recurrence_week_of_month,
            until: $until ? (string) $until : null,
        );
    }

    /**
     * E.g. "Elke eerste zaterdag van de maand"; null when it happens once.
     */
    public function getRecurrenceTextAttribute(): ?string
    {
        return $this->recurrenceRule()?->describe();
    }

    public function getIsRecurringAttribute(): bool
    {
        return $this->isRecurring();
    }
}
