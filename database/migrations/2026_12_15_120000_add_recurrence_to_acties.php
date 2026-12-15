<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recurring acties: the rule is stored on the actie (and on reports, so visitors can submit recurring acties),
 * the concrete dates in actie_occurrences. See App\Services\RecurrenceRule and App\Services\ActieOccurrenceSync.
 */
return new class extends Migration
{
    private const TABLES = ['acties', 'reports'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table) {
                // null = happens once
                $table->enum('recurrence_frequency', ['daily', 'weekly', 'monthly'])->nullable()->after('end_time');
                // every X days/weeks/months
                $table->unsignedTinyInteger('recurrence_interval')->default(1)->after('recurrence_frequency');
                // weekly: ["TU","TH"]; monthly by week: the weekday, e.g. ["SA"]. Empty: weekday of start_date
                $table->json('recurrence_weekdays')->nullable()->after('recurrence_interval');
                // monthly: day 1-31 (months without that day are skipped). Empty: day of start_date
                $table->unsignedTinyInteger('recurrence_month_day')->nullable()->after('recurrence_weekdays');
                // monthly: 1-4, or -1 for the last week ("first Saturday", "last Friday")
                $table->tinyInteger('recurrence_week_of_month')->nullable()->after('recurrence_month_day');
                // last possible date (inclusive); null = no end
                $table->date('recurrence_until')->nullable()->after('recurrence_week_of_month');
            });
        }

        Schema::create('actie_occurrences', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('actie_id');
            // Same split as on acties, for display (times are optional)
            $table->date('start_date');
            $table->time('start_time')->nullable();
            $table->date('end_date');
            $table->time('end_time')->nullable();
            // For querying and sorting: local time (Europe/Amsterdam); without a time the start/end of the day
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            // A single date that is skipped; kept when the occurrences are regenerated
            $table->boolean('cancelled')->default(false);
            $table->timestamps();

            $table->foreign('actie_id')->references('id')->on('acties')->cascadeOnDelete();
            $table->unique(['actie_id', 'starts_at']);
            $table->index(['ends_at', 'cancelled']);
            $table->index('starts_at');
        });

        // Every existing actie happens once: one occurrence each
        DB::statement(<<<'SQL'
            INSERT INTO actie_occurrences (actie_id, start_date, start_time, end_date, end_time, starts_at, ends_at, created_at, updated_at)
            SELECT id, start_date, start_time, COALESCE(end_date, start_date), end_time,
                   TIMESTAMP(start_date, COALESCE(start_time, '00:00:00')),
                   TIMESTAMP(COALESCE(end_date, start_date), COALESCE(end_time, '23:59:59')),
                   NOW(), NOW()
            FROM acties
            WHERE start_date IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('actie_occurrences');

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn([
                    'recurrence_frequency',
                    'recurrence_interval',
                    'recurrence_weekdays',
                    'recurrence_month_day',
                    'recurrence_week_of_month',
                    'recurrence_until',
                ]);
            });
        }
    }
};
