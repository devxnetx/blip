<?php

namespace App\Console\Commands;

use App\Models\CrashReport;
use App\Models\Report;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class ProbeReportChannel extends Command
{
    protected $signature = 'discord:probe-report';

    protected $description = 'Check whether the Kostaa bot can post in the report channel';

    public function handle(): int
    {
        $token = trim((string) config('blip.discord_bot_token'));
        $report = trim((string) config('blip.discord_report_channel_id'));
        if ($report === '') {
            $report = '1577244794885767208';
        }
        $task = trim((string) config('blip.discord_task_channel_id'));
        $guild = trim((string) config('blip.discord_guild_id'));

        $this->line('token '.($token === '' ? 'missing' : 'present'));
        $this->line('env-report '.$this->envChannel('DISCORD_REPORT_CHANNEL_ID'));
        $this->line('report-channel '.$report);
        $this->line('task-channel '.$task);
        $this->line('stored-reports '.Report::query()->count());
        $this->line('stored-crashes '.CrashReport::query()->count());

        foreach (Report::query()->latest('id')->limit(5)->get(['id', 'pin_id', 'reason', 'created_at']) as $row) {
            $this->line('latest-report pin '.$row->pin_id.' reason '.($row->reason ?? '').' at '.$row->created_at);
        }

        $this->logLines();

        if ($token === '') {
            return self::FAILURE;
        }

        $me = $this->discord($token, 'GET', '/users/@me');
        $this->line($this->summary('bot', $me));

        $reportInfo = $this->discord($token, 'GET', '/channels/'.$report);
        $this->line($this->summary('report-get', $reportInfo));
        if ($task !== '') {
            $this->line($this->summary('task-get', $this->discord($token, 'GET', '/channels/'.$task)));
        }

        if ($guild !== '') {
            $list = $this->discord($token, 'GET', '/guilds/'.$guild.'/channels');
            $ids = [];
            if (is_array($list['json']) && array_is_list($list['json'])) {
                foreach ($list['json'] as $channel) {
                    if (is_array($channel) && isset($channel['id'])) {
                        $ids[] = (string) $channel['id'];
                    }
                }
            }
            $this->line('guild-list status '.$list['status'].' count '.count($ids));
            $this->line('report-visible '.(in_array($report, $ids, true) ? 'yes' : 'no'));
            $this->line('task-visible '.($task !== '' && in_array($task, $ids, true) ? 'yes' : 'no'));
        }

        $type = (int) ($reportInfo['json']['type'] ?? -1);
        if ($type === 11 || $type === 12) {
            $this->line($this->summary('thread-join', $this->discord($token, 'PUT', '/channels/'.$report.'/thread-members/@me')));
        }

        if ($type === 15 || $type === 16) {
            $posted = $this->discord($token, 'POST', '/channels/'.$report.'/threads', [
                'name' => 'Kostaa report channel is connected',
                'message' => [
                    'content' => 'Kostaa report channel is connected.',
                    'allowed_mentions' => ['parse' => []],
                ],
            ]);
            $this->line($this->summary('report-thread', $posted));
        } else {
            $posted = $this->discord($token, 'POST', '/channels/'.$report.'/messages', [
                'content' => 'Kostaa report channel is connected.',
                'allowed_mentions' => ['parse' => []],
            ]);
            $this->line($this->summary('report-post', $posted));
        }

        $status = (int) ($posted['status'] ?? 0);

        return $status >= 200 && $status < 300 ? self::SUCCESS : self::FAILURE;
    }

    private function envChannel(string $key): string
    {
        $raw = getenv($key);
        if ($raw === false) {
            return 'unset';
        }
        $raw = trim((string) $raw);
        if (preg_match('/^\d{5,25}$/', $raw) === 1) {
            return $raw;
        }

        return $raw === '' ? 'empty' : 'invalid';
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array{status: int, json: array<string, mixed>}
     */
    private function discord(string $token, string $method, string $path, ?array $body = null): array
    {
        try {
            $pending = Http::withHeaders([
                'Authorization' => 'Bot '.$token,
                'User-Agent' => 'KostaaBot/1.0 (https://kostaa.space)',
            ])->timeout(12)->acceptJson();
            $url = 'https://discord.com/api/v10'.$path;
            $response = match ($method) {
                'GET' => $pending->get($url),
                'PUT' => $pending->put($url),
                default => $pending->post($url, $body ?? []),
            };
        } catch (\Throwable $exception) {
            return ['status' => 0, 'json' => ['message' => 'request failed']];
        }

        $json = $response->json();

        return [
            'status' => $response->status(),
            'json' => is_array($json) ? $json : [],
        ];
    }

    /**
     * @param  array{status: int, json: array<string, mixed>}  $result
     */
    private function summary(string $label, array $result): string
    {
        $json = $result['json'];
        $name = isset($json['name']) ? (string) $json['name'] : '';
        $username = isset($json['username']) ? (string) $json['username'] : '';
        $type = array_key_exists('type', $json) ? (string) $json['type'] : '';
        $code = isset($json['code']) ? (string) $json['code'] : '';
        $message = isset($json['message']) ? mb_substr((string) $json['message'], 0, 120) : '';
        $id = isset($json['id']) && ! isset($json['username']) ? (string) $json['id'] : '';

        return trim($label
            .' status '.$result['status']
            .($username !== '' ? ' username '.$username : '')
            .($type !== '' ? ' type '.$type : '')
            .($name !== '' ? ' name '.$name : '')
            .($code !== '' ? ' code '.$code : '')
            .($message !== '' ? ' '.$message : '')
            .($id !== '' ? ' id '.$id : ''));
    }

    private function logLines(): void
    {
        $paths = glob(storage_path('logs/laravel*.log')) ?: [];
        rsort($paths);
        $hits = [];
        foreach ($paths as $path) {
            $handle = fopen($path, 'rb');
            if ($handle === false) {
                continue;
            }
            $size = filesize($path);
            if (is_int($size) && $size > 400000) {
                fseek($handle, $size - 400000);
                fgets($handle);
            }
            $chunk = stream_get_contents($handle);
            fclose($handle);
            if (! is_string($chunk)) {
                continue;
            }
            foreach (preg_split('/\R/', $chunk) ?: [] as $line) {
                if (str_contains($line, 'Discord report')) {
                    $hits[] = mb_substr($line, 0, 300);
                }
            }
            if ($hits !== []) {
                break;
            }
        }
        if ($hits === []) {
            $this->line('log none');

            return;
        }
        foreach (array_slice($hits, -8) as $line) {
            $this->line('log '.$line);
        }
    }
}
