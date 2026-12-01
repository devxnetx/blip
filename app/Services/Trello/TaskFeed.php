<?php

namespace App\Services\Trello;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TaskFeed
{
    private string $failure = '';

    public function __construct(private TaskMessage $messages) {}

    public function failure(): string
    {
        return $this->failure;
    }

    /**
     * @param  array<string, mixed>  $action
     * @return array<string, mixed>|null
     */
    public function message(array $action): ?array
    {
        return $this->messages->fromAction($action);
    }

    public function signatureOk(Request $request): bool
    {
        $secret = trim((string) config('blip.trello_secret'));
        $given = trim((string) $request->header('X-Trello-Webhook', ''));
        if ($secret === '' || $given === '') {
            return false;
        }

        // Trello signs the raw body plus the callback URL that was registered.
        $callback = trim((string) config('blip.trello_callback'));
        $expected = base64_encode(hash_hmac('sha1', $request->getContent().$callback, $secret, true));

        return hash_equals($expected, $given);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    public function send(array $message): bool
    {
        $channel = trim((string) config('blip.discord_task_channel_id'));
        $token = trim((string) config('blip.discord_bot_token'));
        if ($channel === '' || $token === '') {
            return false;
        }

        $message['allowed_mentions'] = ['parse' => []];

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bot '.$token,
                'User-Agent' => 'KostaaBot/1.0 (https://kostaa.space)',
            ])->timeout(12)->acceptJson()->post(
                'https://discord.com/api/v10/channels/'.$channel.'/messages',
                $message,
            );
        } catch (\Throwable $exception) {
            Log::warning('Discord task message failed.');

            return false;
        }

        if ($response->status() === 429) {
            Log::warning('Discord task message was rate limited.');

            return false;
        }

        if (! $response->successful() || ! is_string($response->json('id'))) {
            Log::warning('Discord task message was refused.', ['status' => $response->status()]);

            return false;
        }

        return true;
    }

    public function ensureWebhook(): string
    {
        $key = trim((string) config('blip.trello_key'));
        $token = trim((string) config('blip.trello_token'));
        $board = trim((string) config('blip.trello_board'));
        $callback = trim((string) config('blip.trello_callback'));
        if ($key === '' || $token === '' || $board === '' || $callback === '') {
            return 'missing';
        }

        $boardId = $this->boardId($board);
        if ($boardId === null) {
            return 'failed';
        }

        $hooks = $this->trello('GET', '/tokens/'.rawurlencode($token).'/webhooks');
        if ($hooks === null) {
            return 'failed';
        }

        foreach ($hooks as $hook) {
            if (! is_array($hook) || ($hook['callbackURL'] ?? '') !== $callback) {
                continue;
            }

            if (($hook['active'] ?? false) === true) {
                return 'ready';
            }

            $id = (string) ($hook['id'] ?? '');
            if ($id !== '') {
                $this->trello('DELETE', '/webhooks/'.$id);
            }
        }

        $created = $this->trello('POST', '/webhooks', [
            'callbackURL' => $callback,
            'idModel' => $boardId,
            'description' => 'Kostaa task changes',
        ]);

        return is_array($created) && isset($created['id']) ? 'ready' : 'failed';
    }

    private function boardId(string $board): ?string
    {
        $details = $this->trello('GET', '/boards/'.rawurlencode($board), [
            'fields' => 'id',
        ]);
        $id = is_array($details) ? (string) ($details['id'] ?? '') : '';

        return $id !== '' ? $id : null;
    }

    /**
     * @param  array<string, string>  $fields
     * @return array<string, mixed>|list<array<string, mixed>>|null
     */
    private function trello(string $method, string $path, array $fields = []): ?array
    {
        $query = [
            'key' => trim((string) config('blip.trello_key')),
            'token' => trim((string) config('blip.trello_token')),
        ];

        try {
            $pending = Http::timeout(12)->acceptJson();
            $url = 'https://api.trello.com/1'.$path;
            $response = match ($method) {
                'GET' => $pending->get($url, $query + $fields),
                'DELETE' => $pending->delete($url, $query),
                default => $pending->asForm()->post($url, $query + $fields),
            };
        } catch (\Throwable $exception) {
            Log::warning('Trello webhook request failed.');

            return null;
        }

        if (! $response->successful()) {
            $this->failure = $this->safeError($response);
            Log::warning('Trello webhook request was refused.', ['status' => $response->status()]);

            return null;
        }

        if ($method === 'DELETE') {
            return ['deleted' => true];
        }

        $json = $response->json();
        if (! is_array($json)) {
            $this->failure = $response->status().' empty';

            return null;
        }

        if ($method === 'GET' && ! isset($json['id']) && ! array_is_list($json)) {
            $this->failure = $response->status().' unexpected';

            return null;
        }

        return $json;
    }

    private function safeError(\Illuminate\Http\Client\Response $response): string
    {
        $message = $response->json('message');
        $message = is_string($message) ? $message : '';
        $message = preg_replace('/(key|token|secret)=[^&\s]+/i', '$1=***', $message) ?? '';
        $message = trim(mb_substr($message, 0, 180));

        return $response->status().($message !== '' ? ' '.$message : '');
    }
}
