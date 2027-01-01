<?php

namespace App\Console\Commands;

use App\Models\PinImport;
use App\Models\Setting;
use App\Services\FacebookEvents\Importer;
use App\Services\ImportHalted;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class ImportFacebookEvents extends Command
{
    protected $signature = 'pins:import-facebook
        {city? : One city, like stara-zagora. Without it, every city}
        {--credits= : The most that this run may spend}
        {--deep : Read the next eight months, not only the daily part}
        {--refresh : Read the saved events again instead of looking for new ones}';

    protected $description = 'Save the new public Facebook events of every map city';

    public function handle(Importer $importer): int
    {
        if (! Setting::enabled('import_facebook_enabled')) {
            $this->info('The Facebook events import is turned off.');

            return self::SUCCESS;
        }

        $lock = Cache::lock('pins-import-facebook', 12 * 3600);

        if (! $lock->get()) {
            $this->warn('An import is already running.');

            return self::SUCCESS;
        }

        $import = PinImport::begin(PinImport::SOURCE_FACEBOOK);
        $none = ['upcoming' => 0, 'current' => 0, 'unassigned' => 0];
        $credits = max(1, (int) ($this->option('credits') ?: config('blip.facebook_daily_credits', 250)));
        $progress = function (string $line): void {
            $this->output->writeln($line, \Symfony\Component\Console\Output\OutputInterface::OUTPUT_RAW);
        };

        try {
            $counts = $this->option('refresh')
                ? $importer->refresh($credits, $progress)
                : $importer->run((string) $this->argument('city'), $credits, (bool) $this->option('deep'), $progress);
            $import->complete($counts);
            $this->info(sprintf(
                'Upcoming %d, on the map now %d, unassigned %d, skipped %d, hidden %d.',
                $counts['upcoming'], $counts['current'], $counts['unassigned'], $counts['skipped'], $counts['hidden'],
            ));
            $this->call('pins:collapse-duplicate-events');

            return self::SUCCESS;
        } catch (RuntimeException $exception) {
            $import->fail($exception instanceof ImportHalted ? $exception->counts : $none, $exception->getMessage());
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
