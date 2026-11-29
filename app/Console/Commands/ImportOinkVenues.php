<?php

namespace App\Console\Commands;

use App\Support\OinkVenues;
use Illuminate\Console\Command;
use RuntimeException;

class ImportOinkVenues extends Command
{
    protected $signature = 'venues:import-oink {--file=}';

    protected $description = 'Load Oink clubs and bars into the venues table';

    public function handle(): int
    {
        $path = $this->option('file') ?: database_path('data/oink-venues.json');

        try {
            $counts = OinkVenues::import($path);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Venues %d new, %d updated, %d skipped.',
            $counts['created'],
            $counts['updated'],
            $counts['skipped'],
        ));

        return self::SUCCESS;
    }
}
