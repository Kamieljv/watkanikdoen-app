<?php

use App\Models\Actie;
use App\Models\User;
use Carbon\Carbon;
use Tests\TestCase;

const ICAL_TIMEZONE = 'Europe/Amsterdam';

function icalCreateActie(string $startDate, string $startTime, string $endDate, string $endTime): Actie
{
    $user = User::factory()->create();

    return Actie::factory()->create([
        'user_id' => $user->id,
        'status' => 'PUBLISHED',
        'start_date' => $startDate,
        'start_time' => $startTime,
        'end_date' => $endDate,
        'end_time' => $endTime,
    ]);
}

/**
 * Fetch the .ics for an actie and return its unfolded lines.
 */
function icalGetLines(TestCase $test, Actie $actie): array
{
    $response = $test->get(route('ical.actie', $actie->slug));

    $response->assertOk();
    $test->assertStringStartsWith('text/calendar', $response->headers->get('Content-Type'));

    // Unfold folded lines (RFC 5545 §3.1) and split on CRLF/LF.
    $content = preg_replace("/\r?\n[ \t]/", '', $response->getContent());

    return preg_split("/\r?\n/", trim($content));
}

/**
 * Find a property line inside the VEVENT block (VTIMEZONE also has DTSTART lines).
 */
function icalFindLine(array $lines, string $property): ?string
{
    $inEvent = false;

    foreach ($lines as $line) {
        if ($line === 'BEGIN:VEVENT') {
            $inEvent = true;
        } elseif ($line === 'END:VEVENT') {
            $inEvent = false;
        } elseif ($inEvent && preg_match('/^' . preg_quote($property, '/') . '[;:]/', $line)) {
            return $line;
        }
    }

    return null;
}

describe('iCal timezone', function () {

    it('uses Europe/Amsterdam as the app timezone', function () {
        $this->assertSame(ICAL_TIMEZONE, config('app.timezone'));
        $this->assertSame(ICAL_TIMEZONE, date_default_timezone_get());
    });

    it('uses Europe/Amsterdam for actie start and end', function () {
        $actie = Actie::factory()->make([
            'start_date' => '2030-07-15',
            'start_time' => '14:00:00',
            'end_date' => '2030-07-15',
            'end_time' => '16:30:00',
        ]);

        $this->assertSame(ICAL_TIMEZONE, $actie->start->getTimezone()->getName());
        $this->assertSame(ICAL_TIMEZONE, $actie->end->getTimezone()->getName());

        // 14:00 CEST is 12:00 UTC
        $this->assertSame('2030-07-15 12:00:00', $actie->start->copy()->utc()->format('Y-m-d H:i:s'));
    });

    it('exports summer events in Europe/Amsterdam timezone', function () {
        $year = now()->addYear()->year;
        $actie = icalCreateActie("$year-07-15", '14:00:00', "$year-07-15", '16:30:00');

        $lines = icalGetLines($this, $actie);

        // Local wall-clock time, tagged with the Amsterdam TZID (not converted to UTC)
        $this->assertSame("DTSTART;TZID=Europe/Amsterdam:{$year}0715T140000", icalFindLine($lines, 'DTSTART'));
        $this->assertSame("DTEND;TZID=Europe/Amsterdam:{$year}0715T163000", icalFindLine($lines, 'DTEND'));

        // The calendar must define the referenced timezone, including the summer (CEST) offset
        $this->assertContains('TZID:Europe/Amsterdam', $lines);
        $this->assertContains('BEGIN:DAYLIGHT', $lines);
        $this->assertContains('TZOFFSETTO:+0200', $lines);
    });

    it('exports winter events in Europe/Amsterdam timezone', function () {
        $year = now()->addYears(2)->year;
        $actie = icalCreateActie("$year-01-15", '19:00:00', "$year-01-15", '21:00:00');

        $lines = icalGetLines($this, $actie);

        $this->assertSame("DTSTART;TZID=Europe/Amsterdam:{$year}0115T190000", icalFindLine($lines, 'DTSTART'));
        $this->assertSame("DTEND;TZID=Europe/Amsterdam:{$year}0115T210000", icalFindLine($lines, 'DTEND'));

        // Standard time (CET) offset must be defined
        $this->assertContains('TZID:Europe/Amsterdam', $lines);
        $this->assertContains('BEGIN:STANDARD', $lines);
        $this->assertContains('TZOFFSETTO:+0100', $lines);
    });

    it('does not export event times as UTC', function () {
        $year = now()->addYear()->year;
        $actie = icalCreateActie("$year-07-15", '14:00:00', "$year-07-15", '16:30:00');

        $lines = icalGetLines($this, $actie);

        foreach (['DTSTART', 'DTEND'] as $property) {
            $line = icalFindLine($lines, $property);

            $this->assertNotNull($line, "$property missing from ics");
            $this->assertStringNotContainsString('TZID=UTC', $line);
            $this->assertStringEndsNotWith('Z', $line, "$property should not be a UTC timestamp");
        }
    });

    it('uses correct local times for events spanning a DST change', function () {
        // Last Sunday of October: clocks go back from CEST to CET
        $year = now()->addYear()->year;
        $dstEnd = Carbon::parse("last sunday of october $year", ICAL_TIMEZONE);
        $start = $dstEnd->copy()->subDay()->setTime(20, 0);
        $end = $dstEnd->copy()->setTime(10, 0);

        $actie = icalCreateActie(
            $start->toDateString(), $start->toTimeString(),
            $end->toDateString(), $end->toTimeString(),
        );

        $lines = icalGetLines($this, $actie);

        $this->assertSame('DTSTART;TZID=Europe/Amsterdam:' . $start->format('Ymd\THis'), icalFindLine($lines, 'DTSTART'));
        $this->assertSame('DTEND;TZID=Europe/Amsterdam:' . $end->format('Ymd\THis'), icalFindLine($lines, 'DTEND'));

        // Both offsets must be present so clients can resolve each side of the change
        $this->assertContains('TZOFFSETTO:+0200', $lines);
        $this->assertContains('TZOFFSETTO:+0100', $lines);
    });

});
