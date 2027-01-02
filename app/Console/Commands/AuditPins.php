<?php

namespace App\Console\Commands;

use App\Models\Pin;
use App\Support\PinPage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class AuditPins extends Command
{
    protected $signature = 'pins:audit {--files : Only the photos on the disk, and how many of them a live pin still uses}';

    protected $description = 'Show what the imports put on the map: counts by source, and names that are there more than once. Changes nothing';

    public function handle(): int
    {
        if ($this->option('files')) {
            return $this->files();
        }

        $cities = PinPage::directory();
        $pins = Pin::query()->whereNotNull('source')->where('source', '!=', '')
            ->whereNull('suppressed_at')->where('expires_at', '>', now())->orderBy('starts_at')->get();

        foreach ($pins->groupBy('source') as $source => $rows) {
            $this->line(sprintf(
                '%s: %d, no place %d, no photo %d, no text %d, no hour %d, longer than a day %d',
                $source,
                $rows->count(),
                $rows->whereNull('latitude')->count(),
                $rows->whereNull('image_path')->count(),
                $rows->filter(fn (Pin $pin): bool => trim((string) $pin->description) === '')->count(),
                $rows->filter(fn (Pin $pin): bool => $pin->starts_at?->copy()->timezone('Europe/Sofia')->format('H:i') === '00:00')->count(),
                $rows->filter(fn (Pin $pin): bool => $pin->duration_minutes > 1440)->count(),
            ));
        }

        $this->line('');

        foreach ($pins->filter(fn (Pin $pin): bool => $pin->duration_minutes > 1440) as $pin) {
            $this->line(sprintf('long %d %s %s > %s %s', $pin->id, $pin->source, $pin->starts_at?->copy()->timezone('Europe/Sofia')->format('d.m.Y H:i'), $pin->expires_at?->copy()->timezone('Europe/Sofia')->format('d.m.Y H:i'), mb_substr((string) $pin->message, 0, 90)));
        }

        foreach ($pins->whereNull('latitude') as $pin) {
            $this->line(sprintf('no place %d %s %s | %s | %s', $pin->id, $pin->source, $pin->starts_at?->format('d.m.Y'), mb_substr((string) $pin->message, 0, 60), mb_substr((string) preg_replace('/\s+/u', ' ', (string) $pin->description), 0, 140)));
        }

        $this->line('');
        $named = $pins->groupBy(fn (Pin $pin): string => mb_strtolower(trim((string) $pin->message)).'|'.(PinPage::cityFor($pin, $cities)['name'] ?? '-'));

        foreach ($named->filter(fn ($rows): bool => $rows->count() > 1)->sortByDesc->count() as $name => $rows) {
            $this->line($rows->count().' x '.$name);

            foreach ($rows as $pin) {
                $this->line(sprintf(
                    '    %d %s %s > %s %.4f,%.4f %s',
                    $pin->id,
                    $pin->source,
                    $pin->starts_at?->copy()->timezone('Europe/Sofia')->format('d.m.Y H:i'),
                    $pin->expires_at?->copy()->timezone('Europe/Sofia')->format('d.m.Y H:i'),
                    $pin->latitude,
                    $pin->longitude,
                    $pin->external_id,
                ));
            }
        }

        return self::SUCCESS;
    }

    private function files(): int
    {
        $live = Pin::query()->whereNotNull('image_path')->whereNull('suppressed_at')->where('expires_at', '>', now())->pluck('image_path')->flip();
        $known = Pin::query()->whereNotNull('image_path')->pluck('image_path')->flip();
        $sizes = ['live' => [0, 0], 'over or hidden' => [0, 0], 'no pin' => [0, 0]];
        $disk = Storage::disk('public');

        foreach ($disk->files('pins') as $path) {
            $kind = isset($live[$path]) ? 'live' : (isset($known[$path]) ? 'over or hidden' : 'no pin');
            $sizes[$kind][0]++;
            $sizes[$kind][1] += $disk->size($path);
        }

        foreach ($sizes as $kind => [$count, $bytes]) {
            $this->line(sprintf('pins, %s: %d files, %.1f MB', $kind, $count, $bytes / 1048576));
        }

        return self::SUCCESS;
    }
}
