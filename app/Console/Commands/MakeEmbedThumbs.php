<?php

namespace App\Console\Commands;

use App\Support\EmbedException;
use App\Support\EmbedFeed;
use Illuminate\Console\Command;

class MakeEmbedThumbs extends Command
{
    protected $signature = 'embeds:make-thumbs {--seconds=240 : How long to work on one partner}';

    protected $description = 'Make the small copies of the photos in the lists of our partners';

    public function handle(): int
    {
        foreach (array_keys(EmbedFeed::partners()) as $slug) {
            try {
                $done = EmbedFeed::makeThumbs($slug, (int) $this->option('seconds'));
                $this->info("{$slug}: made {$done['made']}, failed {$done['failed']}, left {$done['left']}, deleted {$done['deleted']}.");
            } catch (EmbedException $error) {
                $this->warn($slug.': '.$error->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
