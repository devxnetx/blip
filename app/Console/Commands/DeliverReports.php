<?php

namespace App\Console\Commands;

use App\Models\Report;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class DeliverReports extends Command
{
    protected $signature = 'discord:deliver-reports';

    protected $description = 'Post stored pin reports that Discord refused before the bot could send';

    public function handle(): int
    {
        $token = trim((string) config('blip.discord_bot_token'));
        $channel = trim((string) config('blip.discord_report_channel_id'));
        if ($channel === '') {
            $channel = '1577244794885767208';
        }
        if ($token === '') {
            $this->line('token missing');

            return self::FAILURE;
        }

        $rows = Report::query()->orderBy('id')->get(['id', 'pin_id', 'reason']);
        $this->line('queued '.$rows->count());
        $failed = 0;

        foreach ($rows as $row) {
            $reason = (string) $row->reason;
            $phrase = Report::PHRASES[$reason] ?? '';
            if ($phrase === '') {
                $this->line('pin '.$row->pin_id.' skipped');
                $failed++;

                continue;
            }

            $url = 'https://kostaa.space/map?pin='.$row->pin_id;
            $content = 'User reported '.$phrase.' pin [#'.$row->pin_id.']('.$url.')';

            try {
                $response = Http::withHeaders([
                    'Authorization' => 'Bot '.$token,
                    'User-Agent' => 'KostaaBot/1.0 (https://kostaa.space)',
                ])->timeout(12)->acceptJson()->post(
                    'https://discord.com/api/v10/channels/'.$channel.'/messages',
                    [
                        'content' => $content,
                        'allowed_mentions' => ['parse' => []],
                    ],
                );
            } catch (\Throwable $exception) {
                $this->line('pin '.$row->pin_id.' status 0');
                $failed++;

                continue;
            }

            $code = (string) ($response->json('code') ?? '');
            $this->line('pin '.$row->pin_id.' status '.$response->status().($code !== '' ? ' code '.$code : ''));
            if (! $response->successful()) {
                $failed++;
            }
            usleep(400000);
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
