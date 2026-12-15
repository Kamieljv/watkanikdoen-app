<?php

namespace App\Filament\Forms;

use App\Services\RecurrenceRule;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/**
 * The recurrence fields of the actie and report forms (see App\Models\Concerns\HasRecurrence).
 *
 * "Monthly" has two modes that both need a weekday: weekly's CheckboxList stores the weekdays,
 * the monthly weekday has its own form-only field. fillData() and saveData() translate between
 * the form and the columns; call them from the page's mutateFormDataBeforeFill/Save/Create.
 */
class RecurrenceSection
{
    public static function make(): Section
    {
        $isFrequency = fn(string ...$frequencies) => fn(Get $get) => in_array($get('recurrence_frequency'), $frequencies, true);
        $isMonthlyBy = fn(string $mode) => fn(Get $get) => $get('recurrence_frequency') === 'monthly' && $get('recurrence_monthly_mode') === $mode;

        return Section::make(__('acties.recurrence.label'))
            ->schema([
                Select::make('recurrence_frequency')
                    ->label(__('acties.recurrence.label'))
                    ->placeholder(__('acties.recurrence.once'))
                    ->options([
                        'daily' => __('acties.recurrence.daily'),
                        'weekly' => __('acties.recurrence.weekly'),
                        'monthly' => __('acties.recurrence.monthly'),
                    ])
                    ->live(),
                TextInput::make('recurrence_interval')
                    ->label(__('acties.recurrence.interval'))
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(52)
                    ->default(1)
                    ->visible($isFrequency('daily', 'weekly', 'monthly')),
                CheckboxList::make('recurrence_weekdays')
                    ->label(__('acties.recurrence.on_weekdays'))
                    ->options(self::weekdayOptions())
                    ->columns(4)
                    ->helperText('Leeg: de weekdag van de begindatum.')
                    ->visible($isFrequency('weekly')),
                Radio::make('recurrence_monthly_mode')
                    ->label(__('acties.recurrence.monthly_by'))
                    ->options([
                        'day' => __('acties.recurrence.monthly_by_day'),
                        'weekday' => __('acties.recurrence.monthly_by_weekday'),
                    ])
                    ->default('day')
                    ->live()
                    ->visible($isFrequency('monthly')),
                TextInput::make('recurrence_month_day')
                    ->label(__('acties.recurrence.month_day'))
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(31)
                    ->placeholder('Dag van de begindatum')
                    ->helperText(__('acties.recurrence.month_day_help'))
                    ->visible($isMonthlyBy('day')),
                Select::make('recurrence_week_of_month')
                    ->label(__('acties.recurrence.week_of_month'))
                    ->options(collect(RecurrenceRule::WEEKS_OF_MONTH)
                        ->mapWithKeys(fn(int $week) => [$week => __("acties.recurrence.weeks_of_month.{$week}")]))
                    ->required($isMonthlyBy('weekday'))
                    ->visible($isMonthlyBy('weekday')),
                Select::make('recurrence_month_weekday')
                    ->label(__('acties.recurrence.weekday'))
                    ->options(self::weekdayOptions())
                    ->placeholder('Weekdag van de begindatum')
                    ->visible($isMonthlyBy('weekday')),
                DatePicker::make('recurrence_until')
                    ->label(__('acties.recurrence.until_label'))
                    ->helperText(__('acties.recurrence.until_help'))
                    ->afterOrEqual('start_date')
                    ->visible($isFrequency('daily', 'weekly', 'monthly')),
            ])
            ->columnSpan(2);
    }

    /**
     * Columns → form: set the form-only monthly fields.
     */
    public static function fillData(array $data): array
    {
        $byWeekday = ($data['recurrence_frequency'] ?? null) === 'monthly' && ($data['recurrence_week_of_month'] ?? null) !== null;

        $data['recurrence_monthly_mode'] = $byWeekday ? 'weekday' : 'day';
        $data['recurrence_month_weekday'] = $byWeekday ? ($data['recurrence_weekdays'][0] ?? null) : null;

        return $data;
    }

    /**
     * Form → columns. Hidden fields are not submitted, so every column is set explicitly:
     * values of another frequency or monthly mode are cleared instead of left behind.
     */
    public static function saveData(array $data): array
    {
        $frequency = $data['recurrence_frequency'] ?? null;
        $mode = $data['recurrence_monthly_mode'] ?? 'day';

        $data['recurrence_interval'] = $frequency ? max(1, (int) ($data['recurrence_interval'] ?? 1)) : 1;
        $data['recurrence_until'] = $frequency ? ($data['recurrence_until'] ?? null) : null;
        $data['recurrence_weekdays'] = match (true) {
            $frequency === 'weekly' => array_values($data['recurrence_weekdays'] ?? []) ?: null,
            $frequency === 'monthly' && $mode === 'weekday' => array_filter([$data['recurrence_month_weekday'] ?? null]) ?: null,
            default => null,
        };
        $data['recurrence_month_day'] = $frequency === 'monthly' && $mode === 'day' ? ($data['recurrence_month_day'] ?? null) : null;
        $data['recurrence_week_of_month'] = $frequency === 'monthly' && $mode === 'weekday' ? ($data['recurrence_week_of_month'] ?? null) : null;

        unset($data['recurrence_monthly_mode'], $data['recurrence_month_weekday']);

        return $data;
    }

    private static function weekdayOptions(): array
    {
        return collect(RecurrenceRule::WEEKDAYS)
            ->mapWithKeys(fn(string $code) => [$code => ucfirst(__("acties.recurrence.weekdays.{$code}"))])
            ->all();
    }
}
