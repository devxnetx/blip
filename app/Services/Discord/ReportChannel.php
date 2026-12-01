<?php

namespace App\Services\Discord;

use App\Models\Report;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ReportChannel
{
    public function pin(int $pinId, string $reason): void
    {
        $phrase = Report::PHRASES[$reason] ?? $reason;
        $url = 'https://kostaa.space/map?pin='.$pinId;
        $this->send('User reported '.$phrase.' pin [#'.$pinId.']('.$url.')');
    }

    public function crash(string $message): void
    {
        $line = trim(preg_replace('/\s+/u', ' ', $message) ?? $message);
        $line = mb_substr($line, 0, 180);
        if ($line === '') {
            return;
        }

        $this->send('App crashed: '.$line);
    }

    private function send(string $content): void
    {
        $token = trim((string) config('blip.discord_bot_token'));
        $channel = trim((string) config('blip.discord_report_channel_id'));
        if ($channel === '') {
            $channel = '1577244794885767208';
        }
        if ($token === '') {
            return;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bot '.$token,
                'User-Agent' => 'KostaaBot/1.0 (https://kostaa.space)',
            ])->timeout(12)->acceptJson()->asJson()->post(
                'https://discord.com/api/v10/channels/'.$channel.'/messages',
                [
                    'content' => $content,
                    'allowed_mentions' => ['parse' => []],
                ],
            );
        } catch (\Throwable $exception) {
            Log::warning('Discord report was not sent.', ['channel' => $channel]);

            return;
        }

        if (! $response->successful()) {
            Log::warning('Discord report was refused.', [
                'channel' => $channel,
                'status' => $response->status(),
                'code' => $response->json('code'),
            ]);
        }
    }
}
