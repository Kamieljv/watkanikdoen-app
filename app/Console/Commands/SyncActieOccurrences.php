<?php

namespace App\Console\Commands;

use App\Models\Actie;
use App\Services\ActieOccurrenceSync;
use Illuminate\Console\Command;

class SyncActieOccurrences extends Command
{
    protected $signature = 'acties:sync-occurrences {--all : Also one-off acties, not only recurring ones}';

    protected $description = 'Generates the dates of recurring acties for the coming ' . ActieOccurrenceSync::HORIZON_MONTHS . ' months.';

    public function handle(): int
    {
        $query = Actie::query()->without(['organizers', 'categories', 'themes', 'nextOccurrence']);

        if (!$this->option('all')) {
            $query->whereNotNull('recurrence_frequency')
                // Rules that ended before today produce no more dates
                ->where(fn ($q) => $q->whereNull('recurrence_until')->orWhere('recurrence_until', '>=', today()));
        }

        $count = 0;
        $query->chunkById(100, function ($acties) use (&$count) {
            foreach ($acties as $actie) {
                ActieOccurrenceSync::sync($actie);
                $count++;
            }
        });

        $this->info("Synced the occurrences of {$count} acties.");

        return self::SUCCESS;
    }
}
