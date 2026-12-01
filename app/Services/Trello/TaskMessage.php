<?php

namespace App\Services\Trello;

/**
 * Turns one Trello action into the Discord message for the private task channel.
 * A move names both columns, each with its own color. Discord can tint a whole
 * message only one color, so the two names carry a colored mark instead.
 */
class TaskMessage
{
    /** @var array<string, array{color: int, mark: string}> */
    private const COLUMNS = [
        'to do' => ['color' => 0x3B82F6, 'mark' => '🔵'],
        'todo' => ['color' => 0x3B82F6, 'mark' => '🔵'],
        'idea' => ['color' => 0xF97316, 'mark' => '🟠'],
        'review' => ['color' => 0xEAB308, 'mark' => '🟡'],
        'done' => ['color' => 0x22C55E, 'mark' => '🟢'],
        'rejected' => ['color' => 0xEF4444, 'mark' => '🔴'],
    ];

    /**
     * @param  array<string, mixed>  $action
     * @return array<string, mixed>|null
     */
    public function fromAction(array $action): ?array
    {
        if (! $this->onBoard($action)) {
            return null;
        }

        $type = (string) ($action['type'] ?? '');

        return match ($type) {
            'createCard', 'copyCard' => $this->created($action),
            'commentCard' => $this->comment($action),
            'updateCard' => $this->moved($action),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $action
     * @return array<string, mixed>|null
     */
    private function created(array $action): ?array
    {
        $name = $this->cardName($action);
        $list = $this->listName($action, 'list');
        if ($name === null || $list === null) {
            return null;
        }

        return $this->colored('task created "'.$name.'"', $list);
    }

    /**
     * @param  array<string, mixed>  $action
     * @return array<string, mixed>|null
     */
    private function moved(array $action): ?array
    {
        $from = $this->listName($action, 'listBefore');
        $to = $this->listName($action, 'listAfter');
        if ($from === null || $to === null || $from === $to) {
            return null;
        }

        return [
            'content' => 'task moved '.$this->marked($from).' -> '.$this->marked($to),
        ];
    }

    /**
     * @param  array<string, mixed>  $action
     * @return array<string, mixed>|null
     */
    private function comment(array $action): ?array
    {
        $text = $action['data']['text'] ?? null;
        if (! is_string($text) || trim($text) === '') {
            return null;
        }

        $list = $this->listName($action, 'list') ?? '';
        $body = $this->clip($this->quiet($text), 1500);

        return $this->colored('Someone wrote comment: '.$body, $list);
    }

    /**
     * @return array{embeds: list<array{description: string, color: int}>}
     */
    private function colored(string $text, string $list): array
    {
        return [
            'embeds' => [[
                'description' => $text,
                'color' => $this->column($list)['color'],
            ]],
        ];
    }

    private function marked(string $list): string
    {
        return $this->column($list)['mark'].' '.$this->clip($this->quiet($list), 80);
    }

    /**
     * @return array{color: int, mark: string}
     */
    private function column(string $name): array
    {
        $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? $name));

        return self::COLUMNS[$key] ?? ['color' => 0x9A9690, 'mark' => '⚪'];
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function onBoard(array $action): bool
    {
        $board = $action['data']['board'] ?? null;
        if (! is_array($board)) {
            return false;
        }

        $configured = trim((string) config('blip.trello_board'));
        $short = (string) ($board['shortLink'] ?? '');
        if ($short !== '') {
            return $short === $configured;
        }

        $id = (string) ($board['id'] ?? '');

        return $id === '' || $id === $configured;
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function cardName(array $action): ?string
    {
        $name = $action['data']['card']['name'] ?? null;
        if (! is_string($name) || trim($name) === '') {
            return null;
        }

        $name = preg_replace('/\s+/u', ' ', $this->quiet($name)) ?? $name;

        return $this->clip(trim($name), 300);
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function listName(array $action, string $key): ?string
    {
        $name = $action['data'][$key]['name'] ?? null;
        if (! is_string($name) || trim($name) === '') {
            return null;
        }

        return trim($name);
    }

    private function quiet(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/@(everyone|here)/iu', "@\u{200B}$1", $text) ?? $text;

        return str_replace(['<@', '<#'], ["<\u{200B}@", "<\u{200B}#"], $text);
    }

    private function clip(string $text, int $limit): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        return mb_substr($text, 0, $limit - 1).'…';
    }
}
