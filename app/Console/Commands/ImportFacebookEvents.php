<?php

namespace App\Console\Commands;

use App\Models\PinImport;
use App\Models\Setting;
use App\Services\FacebookEvents\Importer;
use App\Services\ImportHalted;
use Illuminate\Console\Command;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;

class ImportFacebookEvents extends Command
{
    protected $signature = 'pins:import-facebook
        {city? : One city, like stara-zagora. Without it, every city}
        {--credits= : The most that this run may spend}
        {--deep : Read the next eight months, not only the daily part}
        {--refresh : Read the saved events again instead of looking for new ones}
        {--lanes=1 : Read this many cities at the same time. ScrapeAtlas allows four}
        {--old : With --refresh, only events that this importer has never read in full}
        {--stopped : The run was ended from outside. Let the next one start}
        {--lane= : Used by a run with lanes, like 0/3}';

    protected $description = 'Save the new public Facebook events of every map city';

    public function handle(Importer $importer): int
    {
        if ($this->option('stopped')) {
            Cache::lock('pins-import-facebook')->forceRelease();

            return self::SUCCESS;
        }

        if ((string) $this->option('lane') !== '') {
            return $this->lane($importer);
        }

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
        try {
            $counts = $this->option('refresh')
                ? $importer->refresh($credits, $this->say(...), (bool) $this->option('old'))
                : ((int) $this->option('lanes') > 1 && (string) $this->argument('city') === ''
                    ? $this->lanes(min(4, (int) $this->option('lanes')), $credits)
                    : $importer->run((string) $this->argument('city'), $credits, (bool) $this->option('deep'), $this->say(...)));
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

    private function say(string $line): void
    {
        $this->output->writeln(now('Europe/Sofia')->format('H:i:s ').$line, OutputInterface::OUTPUT_RAW);
    }

    /**
     * Each lane is a process of its own with its own cities and its own part of the credits.
     *
     * @return array<string, int>
     */
    private function lanes(int $lanes, int $credits): array
    {
        $counts = ['upcoming' => 0, 'current' => 0, 'unassigned' => 0, 'skipped' => 0, 'hidden' => 0];
        $failed = null;
        $rest = array_fill(0, $lanes, '');

        $pool = Process::pool(function (Pool $pool) use ($lanes, $credits): void {
            foreach (range(0, $lanes - 1) as $lane) {
                $pool->path(base_path())->forever()->command(array_filter([
                    PHP_BINARY, 'artisan', 'pins:import-facebook', '--lane='.$lane.'/'.$lanes,
                    '--credits='.max(1, intdiv($credits, $lanes)), $this->option('deep') ? '--deep' : null,
                ]));
            }
        })->start(function (string $type, string $output, int|string $lane) use (&$counts, &$failed, &$rest): void {
            $lines = explode("\n", $rest[$lane].$output);
            $rest[$lane] = array_pop($lines);

            foreach ($lines as $line) {
                if (str_starts_with($line, 'COUNTS ')) {
                    foreach ((array) json_decode(substr($line, 7), true) as $name => $count) {
                        $counts[$name] = ($counts[$name] ?? 0) + $count;
                    }
                } elseif (str_starts_with($line, 'FAILED ')) {
                    $failed = substr($line, 7);
                }

                $this->output->writeln($line, OutputInterface::OUTPUT_RAW);
            }
        });

        // Every lane is read in turn. One that nobody reads stops when its pipe is full.
        while ($pool->running()->isNotEmpty()) {
            usleep(200_000);
        }

        $results = $pool->wait();

        if ($failed !== null || $results->collect()->contains(fn ($result): bool => $result->failed())) {
            throw new ImportHalted($failed ?? 'A part of the import stopped. Its last lines are in the log.', $counts);
        }

        return $counts;
    }

    private function lane(Importer $importer): int
    {
        [$lane, $lanes] = array_map('intval', explode('/', (string) $this->option('lane')) + [1 => 1]);
        $status = self::SUCCESS;

        try {
            $counts = $importer->run(null, max(1, (int) $this->option('credits')), (bool) $this->option('deep'), $this->say(...), [$lane, max(1, $lanes)]);
        } catch (ImportHalted $exception) {
            $counts = $exception->counts;
            $this->output->writeln('FAILED '.$exception->getMessage(), OutputInterface::OUTPUT_RAW);
            $status = self::FAILURE;
        }

        $this->output->writeln('COUNTS '.json_encode($counts), OutputInterface::OUTPUT_RAW);

        return $status;
    }
}
