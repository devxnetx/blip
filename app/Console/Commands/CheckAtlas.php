<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class CheckAtlas extends Command
{
    protected $signature = 'atlas:check {route=events : events, events/search or event/details} {params?* : name=value pairs; city=slug is turned into its address} {--pages=1} {--full=1 : How many events to show whole}';

    protected $description = 'Ask ScrapeAtlas one question and show the answer. Costs one credit a page';

    public function handle(): int
    {
        $key = (string) config('services.atlas.key');

        if ($key === '') {
            $this->error('The ATLAS key is missing.');

            return self::FAILURE;
        }

        $query = [];

        foreach ((array) $this->argument('params') as $pair) {
            [$name, $value] = explode('=', str_replace('+', ' ', $pair), 2) + [1 => ''];

            if ($name === 'city' || $name === 'in') {
                $city = collect(config('blip.facebook_cities'))->first(fn (array $row): bool => str_contains($row['url'], '/'.$value.'-bulgaria/'));
                [$name, $value] = $name === 'city' ? ['url', $city['url'] ?? ''] : ['location_id', $city['city_id'] ?? ''];
            }

            $query[$name] = $value;
        }

        $this->line('ASK '.$this->argument('route').' '.json_encode($query, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $shown = 0;

        for ($page = 1; $page <= (int) $this->option('pages'); $page++) {
            $response = Http::withHeaders(['x-api-key' => $key])->acceptJson()->timeout(90)
                ->get('https://api.scrapeatlas.com/v1/facebook/'.$this->argument('route'), $query);
            $body = (array) $response->json();
            $data = is_array($body['data'] ?? null) ? $body['data'] : [];
            $events = $data['items'] ?? $body['events'] ?? [];
            $events = $events === [] && str_contains((string) $this->argument('route'), 'details') ? [$data] : $events;
            $this->line(sprintf(
                'page %d HTTP %d events %d cursor %s left %s %s',
                $page, $response->status(), count($events), empty($body['cursor']) ? 'no' : 'yes', $response->header('X-Credits-Remaining'),
                json_encode([$body['status'] ?? null, $body['failure'] ?? null, $body['coverage'] ?? null, $body['hydration'] ?? null, isset($data['page']['hasMore']) ? $data['page']['hasMore'] : null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ));

            foreach ($events as $row) {
                // The city page and the search give the same event in two shapes.
                $row = isset($row['post']) ? ['id' => $row['post']['id'], 'name' => $row['post']['content']['text'] ?? '', ...$row['post']['ext']['event'] ?? []] : $row;
                if (is_string($row['event']['description'] ?? null)) { $row['event']['description'] = mb_substr($row['event']['description'], 0, 60); }
                unset($row['hosts'], $row['typeaheadProfilePicture'], $row['rsvp_button_renderer'], $row['cover_photo']);
                $this->line($shown++ < (int) $this->option('full')
                    ? json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : '  '.implode(' | ', [$row['id'] ?? '', mb_substr((string) ($row['name'] ?? ''), 0, 60), $row['day_time_sentence'] ?? $row['time_text'] ?? '', $row['start_time'] ?? '', $row['location_name'] ?? $row['event_place']['contextual_name'] ?? '', $row['city'] ?? '', $row['latitude'] ?? '', isset($row['description']) ? 'text' : 'no text']));
            }

            if (empty($body['cursor'])) {
                break;
            }

            $query['cursor'] = $body['cursor'];
        }

        return self::SUCCESS;
    }
}
