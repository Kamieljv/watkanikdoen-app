<?php

use App\Services\RecurrenceRule;
use Carbon\CarbonImmutable;

/**
 * Dates of a rule in 2027 as 'Y-m-d' strings (1 January 2027 is a Friday).
 */
function ruleDates(RecurrenceRule $rule, string $from = '2027-01-01', string $to = '2027-12-31', ?int $take = null): array
{
    $dates = array_map(
        fn ($date) => $date->toDateString(),
        $rule->datesBetween(CarbonImmutable::parse($from), CarbonImmutable::parse($to)),
    );

    return $take ? array_slice($dates, 0, $take) : $dates;
}

describe('RecurrenceRule dates', function () {

    it('repeats every X days', function () {
        $rule = new RecurrenceRule('daily', CarbonImmutable::parse('2027-01-01'), interval: 3);

        expect(ruleDates($rule, take: 4))->toBe(['2027-01-01', '2027-01-04', '2027-01-07', '2027-01-10']);
    });

    it('starts on the grid of the start date, also when asked for a later period', function () {
        $rule = new RecurrenceRule('daily', CarbonImmutable::parse('2027-01-01'), interval: 3);

        expect(ruleDates($rule, from: '2027-01-05', take: 2))->toBe(['2027-01-07', '2027-01-10']);
    });

    it('repeats weekly on the weekday of the start date by default', function () {
        $rule = new RecurrenceRule('weekly', CarbonImmutable::parse('2027-01-06')); // a Wednesday

        expect(ruleDates($rule, take: 3))->toBe(['2027-01-06', '2027-01-13', '2027-01-20']);
    });

    it('repeats weekly on several weekdays, in week order', function () {
        $rule = new RecurrenceRule('weekly', CarbonImmutable::parse('2027-01-04'), weekdays: ['th', 'TU']);

        expect($rule->weekdays)->toBe(['TU', 'TH'])
            ->and(ruleDates($rule, take: 4))->toBe(['2027-01-05', '2027-01-07', '2027-01-12', '2027-01-14']);
    });

    it('repeats every X weeks, counted from the week of the start date', function () {
        $rule = new RecurrenceRule('weekly', CarbonImmutable::parse('2027-01-06'), interval: 2);

        expect(ruleDates($rule, from: '2027-01-10', take: 2))->toBe(['2027-01-20', '2027-02-03']);
    });

    it('skips months without the day of the month', function () {
        $rule = new RecurrenceRule('monthly', CarbonImmutable::parse('2027-01-31'));

        expect(ruleDates($rule))->toBe([
            '2027-01-31', '2027-03-31', '2027-05-31', '2027-07-31', '2027-08-31', '2027-10-31', '2027-12-31',
        ]);
    });

    it('repeats monthly on a given day', function () {
        $rule = new RecurrenceRule('monthly', CarbonImmutable::parse('2027-01-01'), monthDay: 15);

        expect(ruleDates($rule, take: 3))->toBe(['2027-01-15', '2027-02-15', '2027-03-15']);
    });

    it('repeats monthly on a weekday in a week of the month', function (int $week, string $weekday, array $expected) {
        $rule = new RecurrenceRule('monthly', CarbonImmutable::parse('2027-01-01'), weekdays: [$weekday], weekOfMonth: $week);

        expect(ruleDates($rule, take: 3))->toBe($expected);
    })->with([
        'first Saturday' => [1, 'SA', ['2027-01-02', '2027-02-06', '2027-03-06']],
        'fourth Monday' => [4, 'MO', ['2027-01-25', '2027-02-22', '2027-03-22']],
        'last Friday' => [-1, 'FR', ['2027-01-29', '2027-02-26', '2027-03-26']],
        'last Sunday' => [-1, 'SU', ['2027-01-31', '2027-02-28', '2027-03-28']],
    ]);

    it('uses the weekday of the start date for a week of the month without weekday', function () {
        $rule = new RecurrenceRule('monthly', CarbonImmutable::parse('2027-01-02'), weekOfMonth: 1); // a Saturday

        expect(ruleDates($rule, take: 2))->toBe(['2027-01-02', '2027-02-06']);
    });

    it('stops at the until date (inclusive)', function () {
        $rule = new RecurrenceRule('weekly', CarbonImmutable::parse('2027-01-04'), until: CarbonImmutable::parse('2027-01-18'));

        expect(ruleDates($rule))->toBe(['2027-01-04', '2027-01-11', '2027-01-18']);
    });

    it('never returns dates before the start date', function () {
        $rule = new RecurrenceRule('daily', CarbonImmutable::parse('2027-06-01'));

        expect(ruleDates($rule, from: '2027-01-01', take: 1))->toBe(['2027-06-01']);
    });

    it('returns nothing for a rule that can never match, instead of looping forever', function () {
        // April has no 31st, and every 12 months it is April again
        $rule = new RecurrenceRule('monthly', CarbonImmutable::parse('2027-04-01'), interval: 12, monthDay: 31);

        expect(ruleDates($rule, to: '2040-01-01'))->toBe([]);
    });

    it('caps the number of dates', function () {
        $rule = new RecurrenceRule('daily', CarbonImmutable::parse('2027-01-01'));

        expect(ruleDates($rule, to: '2035-01-01'))->toHaveCount(RecurrenceRule::MAX_OCCURRENCES);
    });

    it('rejects invalid rules', function (array $arguments) {
        new RecurrenceRule(...$arguments);
    })->with([
        'frequency' => [['yearly', CarbonImmutable::parse('2027-01-01')]],
        'interval' => [['daily', CarbonImmutable::parse('2027-01-01'), 0]],
        'month day' => [['monthly', CarbonImmutable::parse('2027-01-01'), 1, [], 32]],
        'week of month' => [['monthly', CarbonImmutable::parse('2027-01-01'), 1, [], null, 5]],
    ])->throws(InvalidArgumentException::class);

});

describe('RecurrenceRule export and text', function () {

    it('builds an iCalendar RRULE', function (RecurrenceRule $rule, string $expected) {
        expect($rule->toRRule())->toBe($expected);
    })->with([
        'daily' => [fn () => new RecurrenceRule('daily', CarbonImmutable::parse('2027-01-01')), 'FREQ=DAILY'],
        'every 2 weeks' => [fn () => new RecurrenceRule('weekly', CarbonImmutable::parse('2027-01-06'), 2), 'FREQ=WEEKLY;INTERVAL=2;BYDAY=WE'],
        'weekly on days' => [fn () => new RecurrenceRule('weekly', CarbonImmutable::parse('2027-01-04'), 1, ['TU', 'TH']), 'FREQ=WEEKLY;BYDAY=TU,TH'],
        'monthly day' => [fn () => new RecurrenceRule('monthly', CarbonImmutable::parse('2027-01-31')), 'FREQ=MONTHLY;BYMONTHDAY=31'],
        'first Saturday' => [fn () => new RecurrenceRule('monthly', CarbonImmutable::parse('2027-01-01'), 1, ['SA'], null, 1), 'FREQ=MONTHLY;BYDAY=1SA'],
        'last Friday' => [fn () => new RecurrenceRule('monthly', CarbonImmutable::parse('2027-01-01'), 1, ['FR'], null, -1), 'FREQ=MONTHLY;BYDAY=-1FR'],
    ]);

    it('puts UNTIL at the end of that day, in UTC', function () {
        // 23:59:59 in Amsterdam (winter, UTC+1) is 22:59:59 UTC
        $rule = new RecurrenceRule('weekly', CarbonImmutable::parse('2027-01-04'), until: CarbonImmutable::parse('2027-01-20'));

        expect($rule->toRRule())->toBe('FREQ=WEEKLY;BYDAY=MO;UNTIL=20270120T225959Z');
    });

    it('describes the rule in Dutch', function (RecurrenceRule $rule, string $expected) {
        expect($rule->describe())->toBe($expected);
    })->with([
        'daily' => [fn () => new RecurrenceRule('daily', CarbonImmutable::parse('2027-01-01')), 'Elke dag'],
        'every 3 days' => [fn () => new RecurrenceRule('daily', CarbonImmutable::parse('2027-01-01'), 3), 'Elke 3 dagen'],
        'weekly' => [fn () => new RecurrenceRule('weekly', CarbonImmutable::parse('2027-01-06')), 'Elke week op woensdag'],
        'every 2 weeks on days' => [fn () => new RecurrenceRule('weekly', CarbonImmutable::parse('2027-01-04'), 2, ['MO', 'WE', 'FR']), 'Elke 2 weken op maandag, woensdag en vrijdag'],
        'monthly day' => [fn () => new RecurrenceRule('monthly', CarbonImmutable::parse('2027-01-01'), 1, [], 15), 'Elke maand op de 15e'],
        'every 3 months day' => [fn () => new RecurrenceRule('monthly', CarbonImmutable::parse('2027-01-01'), 3, [], 15), 'Elke 3 maanden op de 15e'],
        'first Saturday' => [fn () => new RecurrenceRule('monthly', CarbonImmutable::parse('2027-01-01'), 1, ['SA'], null, 1), 'Elke eerste zaterdag van de maand'],
        'last Friday every 2 months' => [fn () => new RecurrenceRule('monthly', CarbonImmutable::parse('2027-01-01'), 2, ['FR'], null, -1), 'Elke 2 maanden op de laatste vrijdag'],
        'until' => [fn () => new RecurrenceRule('daily', CarbonImmutable::parse('2027-01-01'), 1, [], null, null, CarbonImmutable::parse('2027-03-31')), 'Elke dag tot en met 31 maart 2027'],
    ]);

});
