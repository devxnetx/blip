<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class CheckAtlas extends Command
{
    protected $signature = 'atlas:check {city=stara-zagora} {--details : Ask for the details of every event in the same call} {--event= : Read one event by its id}';

    protected $description = 'Ask ScrapeAtlas one question and show the shape of the answer. Costs one credit';

    public function handle(): int
    {
        $key = (string) config('services.atlas.key');
        $this->line('Key: '.($key === '' ? 'missing' : 'set, '.strlen($key).' characters'));

        if ($key === '') {
            return self::FAILURE;
        }

        $event = (string) $this->option('event');
        $city = collect(config('blip.facebook_cities'))->first(fn (array $row): bool => str_contains($row['url'], '/'.$this->argument('city').'-bulgaria/'));
        $query = $event !== '' ? ['id' => $event] : ['url' => $city['url'] ?? ''];

        if ($this->option('details') && $event === '') {
            $query['include'] = 'details';
        }

        $response = Http::withHeaders(['x-api-key' => $key])->acceptJson()->timeout(90)
            ->get('https://api.scrapeatlas.com/v1/facebook/'.($event !== '' ? 'event/details' : 'events'), $query);

        $this->line('HTTP '.$response->status());

        foreach ($response->headers() as $name => $value) {
            if (preg_match('/credit|limit|remain|retry|scrapeatlas/i', $name) === 1) {
                $this->line($name.': '.implode(', ', $value));
            }
        }

        $body = (array) $response->json();
        $data = is_array($body['data'] ?? null) ? $body['data'] : [];
        $events = $data['items'] ?? $body['events'] ?? (array_is_list($data) ? $data : [$data]);
        $this->line('Data: '.implode(', ', array_map(fn ($key): string => $key.'='.(is_scalar($data[$key]) ? mb_substr((string) $data[$key], 0, 60) : gettype($data[$key]).(is_array($data[$key]) ? count($data[$key]) : '')), array_keys($data))));
        $this->line(json_encode([...$body, 'events' => count($events), 'cursor' => isset($body['cursor']) ? 'yes' : 'no', 'data' => count($data)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        foreach ($events as $index => $row) {
            $this->line($index < 2
                ? json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : implode(' | ', [$row['id'] ?? '', $row['name'] ?? '', $row['start_time'] ?? $row['start_timestamp'] ?? '', $row['city'] ?? '', $row['latitude'] ?? '', isset($row['description']) ? 'text' : 'no text']));
        }

        return $response->successful() ? self::SUCCESS : self::FAILURE;
    }
}
