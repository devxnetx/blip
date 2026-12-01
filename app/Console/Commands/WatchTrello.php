<?php

namespace App\Console\Commands;

use App\Services\Trello\TaskFeed;
use Illuminate\Console\Command;

class WatchTrello extends Command
{
    protected $signature = 'trello:watch';

    protected $description = 'Keep the Trello board webhook pointed at the task channel';

    public function handle(TaskFeed $feed): int
    {
        $status = $feed->ensureWebhook();

        if ($status === 'ready') {
            $this->info('Trello task webhook is ready.');

            return self::SUCCESS;
        }

        if ($status === 'missing') {
            $this->warn('Trello task webhook is not configured.');

            return self::SUCCESS;
        }

        $reason = $feed->failure();
        $this->error('Trello task webhook could not be saved.'.($reason !== '' ? ' '.$reason : ''));

        return self::FAILURE;
    }
}
