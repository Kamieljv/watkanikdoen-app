<?php

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Actie;
use App\Models\ActieOccurrence;
use App\Models\Organizer;
use App\Models\Report;
use App\Models\User;
use App\Services\ActieOccurrenceSync;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    // Friday 1 January 2027, 10:00 in Amsterdam
    $this->travelTo(now()->setTimezone('Europe/Amsterdam')->setDate(2027, 1, 1)->setTime(10, 0));
    $this->withoutMiddleware([VerifyCsrfToken::class, ThrottleRequests::class]);
    Notification::fake();
});

function actie(array $attributes = []): Actie
{
    return Actie::factory()->create(array_merge([
        'user_id' => User::factory()->create()->id,
        'status' => 'PUBLISHED',
        'start_date' => '2027-01-02',
        'start_time' => '14:00:00',
        'end_date' => '2027-01-02',
        'end_time' => '16:00:00',
    ], $attributes));
}

/** Occurrence start dates of an actie, as 'Y-m-d' */
function occurrenceDates(Actie $actie): array
{
    return $actie->occurrences()->pluck('start_date')->map(fn ($date) => (string) $date)->all();
}

describe('Occurrences', function () {

    it('gives a one-off actie exactly one occurrence', function () {
        $actie = actie(['end_time' => null]);

        $occurrence = $actie->occurrences()->sole();

        expect($occurrence->start_date)->toBe('2027-01-02')
            ->and($occurrence->starts_at->format('Y-m-d H:i'))->toBe('2027-01-02 14:00')
            // Without an end time the actie lasts until the end of the day
            ->and($occurrence->ends_at->format('Y-m-d H:i:s'))->toBe('2027-01-02 23:59:59');
    });

    it('generates the dates of a recurring actie for the coming months', function () {
        $actie = actie(['recurrence_frequency' => 'weekly']); // Saturdays

        $dates = occurrenceDates($actie);

        expect($dates[0])->toBe('2027-01-02')
            ->and($dates[1])->toBe('2027-01-09')
            // Until 6 months ahead (1 July): the last Saturday before it
            ->and(end($dates))->toBe('2027-06-26')
            ->and(count($dates))->toBe(26)
            ->and($actie->occurrences()->first()->start_time)->toBe('14:00:00');
    });

    it('keeps the length of a multi-day actie on every date', function () {
        $actie = actie(['end_date' => '2027-01-03', 'recurrence_frequency' => 'monthly', 'recurrence_week_of_month' => 1, 'recurrence_weekdays' => ['SA']]);

        $second = $actie->occurrences()->skip(1)->first();

        expect($second->start_date)->toBe('2027-02-06')
            ->and($second->end_date)->toBe('2027-02-07');
    });

    it('regenerates the dates when the rule changes, but keeps cancelled dates', function () {
        $actie = actie(['recurrence_frequency' => 'weekly']);
        $actie->occurrences()->where('start_date', '2027-01-09')->update(['cancelled' => true]);

        $actie->update(['recurrence_frequency' => 'daily', 'recurrence_interval' => 7]);

        expect($actie->occurrences()->where('cancelled', true)->pluck('start_date')->all())->toBe(['2027-01-09'])
            ->and($actie->occurrences()->where('start_date', '2027-01-09')->count())->toBe(1);
    });

    it('does not regenerate when other fields change', function () {
        $actie = actie(['recurrence_frequency' => 'weekly']);
        $ids = $actie->occurrences()->pluck('id')->all();

        $actie->update(['title' => 'Nieuwe titel']);

        expect($actie->occurrences()->pluck('id')->all())->toBe($ids);
    });

    it('generates dates for a recurring actie that starts more than the window ahead', function () {
        $actie = actie(['start_date' => '2028-11-12', 'end_date' => '2028-11-15', 'recurrence_frequency' => 'weekly', 'recurrence_weekdays' => ['MO']]);

        $dates = occurrenceDates($actie);

        expect($dates[0])->toBe('2028-11-13')
            // 6 months from the start date
            ->and(end($dates))->toBe('2029-05-07')
            ->and(Actie::find($actie->id)->afgelopen)->toBeFalse();
    });

    it('only keeps dates that are not over when the rule started in the past', function () {
        $actie = actie(['start_date' => '2026-06-06', 'end_date' => '2026-06-06', 'recurrence_frequency' => 'weekly']);

        expect(occurrenceDates($actie)[0])->toBe('2027-01-02');
    });

    it('moves the window forward with the scheduled command', function () {
        $actie = actie(['recurrence_frequency' => 'monthly']); // the 2nd of every month
        $dates = occurrenceDates($actie);
        // 6 months from the start date (2 January)
        expect(end($dates))->toBe('2027-07-02');

        $this->travel(3)->months();
        $this->artisan('acties:sync-occurrences')->assertSuccessful();

        $dates = occurrenceDates($actie);
        expect($dates[0])->toBe('2027-04-02')
            // 6 months ahead of 1 April is 1 October
            ->and(end($dates))->toBe('2027-09-02');
    });

    it('clears recurrence fields that do not belong to the frequency', function () {
        $actie = actie([
            'recurrence_frequency' => 'monthly',
            'recurrence_weekdays' => ['TU', 'SA'],
            'recurrence_month_day' => 15,
            'recurrence_week_of_month' => -1,
        ]);

        expect($actie->recurrence_weekdays)->toBe(['TU'])
            ->and($actie->recurrence_month_day)->toBeNull()
            ->and($actie->recurrence_week_of_month)->toBe(-1);

        $actie->update(['recurrence_frequency' => null]);

        expect($actie->fresh()->recurrence_weekdays)->toBeNull()
            ->and($actie->fresh()->recurrence_week_of_month)->toBeNull();
    });

    it('deletes the occurrences with the actie', function () {
        $actie = actie(['recurrence_frequency' => 'weekly']);

        $actie->delete();

        expect(ActieOccurrence::count())->toBe(0);
    });

});

describe('Dates shown for a recurring actie', function () {

    it('shows the next date that is not cancelled', function () {
        $actie = actie(['recurrence_frequency' => 'weekly']);
        $actie->occurrences()->where('start_date', '2027-01-02')->update(['cancelled' => true]);

        $actie = Actie::find($actie->id);

        expect($actie->displayDates()['start_date'])->toBe('2027-01-09')
            ->and($actie->start_end)->toContain('9 jan. 2027')
            ->and($actie->afgelopen)->toBeFalse()
            ->and($actie->recurrence_text)->toBe('Elke week op zaterdag');
    });

    it('is over when the rule has no dates left', function () {
        $actie = actie(['recurrence_frequency' => 'weekly', 'recurrence_until' => '2027-01-09']);
        expect(Actie::find($actie->id)->afgelopen)->toBeFalse();

        $this->travel(10)->days();
        $this->artisan('acties:sync-occurrences', ['--all' => true]);

        expect(Actie::find($actie->id)->afgelopen)->toBeTrue();
    });

});

describe('Queries', function () {

    it('finds acties that are not over, including recurring ones that started long ago', function () {
        $recurring = actie(['start_date' => '2025-01-04', 'end_date' => '2025-01-04', 'recurrence_frequency' => 'weekly']);
        $upcoming = actie();
        $past = actie(['start_date' => '2026-12-01', 'end_date' => '2026-12-01']);

        expect(Actie::nietAfgelopen()->pluck('id')->sort()->values()->all())->toBe([$recurring->id, $upcoming->id])
            ->and(Actie::afgelopen()->pluck('id')->all())->toBe([$past->id]);
    });

    it('does not return drafts when combined with published()', function () {
        // The old scope used an ungrouped OR, which let unpublished acties through
        actie(['status' => 'DRAFT', 'end_time' => null]);

        expect(Actie::published()->nietAfgelopen()->count())->toBe(0);
    });

    it('sorts on the next date', function () {
        $nextWeek = actie(['start_date' => '2027-01-08', 'end_date' => '2027-01-08', 'title' => 'Next week']);
        $recurring = actie(['start_date' => '2025-01-04', 'end_date' => '2025-01-04', 'recurrence_frequency' => 'weekly', 'title' => 'Weekly, tomorrow']);

        expect(Actie::orderByNextDate()->pluck('title')->all())->toBe(['Weekly, tomorrow', 'Next week'])
            ->and(Actie::orderByNextDate('desc')->pluck('title')->all())->toBe(['Next week', 'Weekly, tomorrow']);
    });

});

describe('Pages', function () {

    it('shows the rule and the next dates on the actie page', function () {
        $actie = actie(['recurrence_frequency' => 'weekly']);

        $this->get(route('acties.actie', $actie->slug))
            ->assertOk()
            ->assertSee('Elke week op zaterdag')
            ->assertSeeInOrder([__('acties.next_dates'), '9 jan.', '16 jan.']);
    });

    it('renders the admin edit page with the recurrence fields', function () {
        Role::create(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $actie = actie(['recurrence_frequency' => 'monthly', 'recurrence_week_of_month' => 1, 'recurrence_weekdays' => ['SA']]);

        $this->actingAs($admin)
            ->get(\App\Filament\Resources\Acties\ActieResource::getUrl('edit', ['record' => $actie]))
            ->assertOk()
            ->assertSee(__('acties.recurrence.label'));
    });

    it('lets admins cancel a single date in the dates tab', function () {
        Role::create(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        $actie = actie(['recurrence_frequency' => 'weekly']);
        $second = $actie->occurrences()->skip(1)->first();

        \Livewire\Livewire::test(\App\Filament\Resources\Acties\RelationManagers\OccurrencesRelationManager::class, [
            'ownerRecord' => $actie,
            'pageClass' => \App\Filament\Resources\Acties\Pages\EditActie::class,
        ])
            ->assertCanSeeTableRecords($actie->occurrences()->limit(10)->get())
            ->call('updateTableColumnState', 'cancelled', (string) $second->id, true);

        expect($second->fresh()->cancelled)->toBeTrue()
            ->and(Actie::find($actie->id)->upcomingOccurrences(2)->pluck('start_date')->all())->toBe(['2027-01-02', '2027-01-16']);
    });

    it('maps the admin form fields to the columns and back', function () {
        $section = \App\Filament\Forms\RecurrenceSection::class;

        // Monthly on the last Friday; the weekly checkboxes were left ticked
        $saved = $section::saveData([
            'recurrence_frequency' => 'monthly',
            'recurrence_interval' => '2',
            'recurrence_weekdays' => ['MO', 'TU'],
            'recurrence_monthly_mode' => 'weekday',
            'recurrence_month_day' => 12,
            'recurrence_week_of_month' => -1,
            'recurrence_month_weekday' => 'FR',
            'recurrence_until' => null,
        ]);

        expect($saved)->toBe([
            'recurrence_frequency' => 'monthly',
            'recurrence_interval' => 2,
            'recurrence_weekdays' => ['FR'],
            'recurrence_month_day' => null,
            'recurrence_week_of_month' => -1,
            'recurrence_until' => null,
        ])->and($section::fillData($saved))->toMatchArray([
            'recurrence_monthly_mode' => 'weekday',
            'recurrence_month_weekday' => 'FR',
        ]);

        // Back to one-off: everything cleared
        expect($section::saveData(['recurrence_frequency' => null] + $saved))->toMatchArray([
            'recurrence_interval' => 1,
            'recurrence_weekdays' => null,
            'recurrence_week_of_month' => null,
        ]);
    });

    it('hides the dates tab for one-off acties', function () {
        expect(\App\Filament\Resources\Acties\RelationManagers\OccurrencesRelationManager::canViewForRecord(
            actie(), \App\Filament\Resources\Acties\Pages\EditActie::class,
        ))->toBeFalse();
    });

});

describe('API and calendar', function () {

    it('returns the next date and the rule in the API', function () {
        $actie = actie(['start_date' => '2026-12-05', 'end_date' => '2026-12-05', 'recurrence_frequency' => 'monthly', 'recurrence_week_of_month' => 1, 'recurrence_weekdays' => ['SA']]);

        $this->getJson(route('api.v1.acties.index', ['upcoming' => 'true']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $actie->id)
            ->assertJsonPath('data.0.start_date', '2027-01-02')
            ->assertJsonPath('data.0.recurrence.rrule', 'FREQ=MONTHLY;BYDAY=1SA')
            ->assertJsonPath('data.0.recurrence.text', 'Elke eerste zaterdag van de maand');
    });

    it('exports a recurring actie as a repeating event without the cancelled dates', function () {
        $actie = actie(['recurrence_frequency' => 'weekly']);
        $actie->occurrences()->where('start_date', '2027-01-16')->update(['cancelled' => true]);

        $ics = preg_replace("/\r?\n[ \t]/", '', $this->get(route('ical.actie', $actie->slug))->assertOk()->getContent());

        expect($ics)->toContain('DTSTART;TZID=Europe/Amsterdam:20270102T140000')
            ->toContain('RRULE:FREQ=WEEKLY;BYDAY=SA')
            ->toMatch('/EXDATE;TZID=Europe\/Amsterdam(;VALUE=DATE-TIME)?:20270116T140000/');
    });

});

describe('Submitting a recurring actie', function () {

    it('stores the rule on the report and copies it to the actie on approval', function () {
        Role::create(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $reporter = User::factory()->create();
        $organizer = Organizer::factory()->create(['status' => 'PUBLISHED']);

        $this->actingAs($reporter)->postJson(route('report.create'), [
            'userId' => $reporter->id,
            'organizers' => [['id' => $organizer->id]],
            'report' => [
                'title' => 'Wake',
                'body' => '<p>Elke maand</p>',
                'actionUrls' => ['https://example.com'],
                'start_date' => '2027-01-02',
                'end_date' => '2027-01-02',
                'location_human' => 'Den Haag',
                'recurrence_frequency' => 'monthly',
                'recurrence_week_of_month' => -1,
                'recurrence_weekdays' => ['FR'],
                // Left behind by the form; does not belong to "last Friday"
                'recurrence_month_day' => 12,
            ],
        ])->assertJson(['status' => 'success']);

        $report = Report::sole();
        expect($report->recurrence_text)->toBe('Elke laatste vrijdag van de maand')
            ->and($report->recurrence_month_day)->toBeNull();

        $this->actingAs($admin)->get(route('report.approve', $report->id))->assertRedirect();

        $actie = Actie::sole();
        expect($actie->recurrence_text)->toBe('Elke laatste vrijdag van de maand')
            ->and(occurrenceDates($actie)[0])->toBe('2027-01-29');
    });

    it('rejects an invalid rule', function (array $recurrence, string $field) {
        $reporter = User::factory()->create();

        $this->actingAs($reporter)->postJson(route('report.create'), [
            'userId' => $reporter->id,
            'organizers' => [],
            'report' => array_merge([
                'title' => 'Wake',
                'body' => '<p>Tekst</p>',
                'actionUrls' => ['https://example.com'],
                'start_date' => '2027-01-02',
                'end_date' => '2027-01-02',
                'location_human' => 'Den Haag',
            ], $recurrence),
        ])->assertUnprocessable()->assertJsonValidationErrors("report.{$field}");
    })->with([
        'frequency' => [['recurrence_frequency' => 'yearly'], 'recurrence_frequency'],
        'weekday' => [['recurrence_frequency' => 'weekly', 'recurrence_weekdays' => ['XX']], 'recurrence_weekdays.0'],
        'month day' => [['recurrence_frequency' => 'monthly', 'recurrence_month_day' => 32], 'recurrence_month_day'],
        'week of month' => [['recurrence_frequency' => 'monthly', 'recurrence_week_of_month' => 5], 'recurrence_week_of_month'],
        'until before start' => [['recurrence_frequency' => 'daily', 'recurrence_until' => '2027-01-01'], 'recurrence_until'],
    ]);

});
