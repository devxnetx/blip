<?php

namespace App\Console\Commands;

use App\Models\Pin;
use Illuminate\Console\Command;

class PruneExpiredPhotos extends Command
{
    protected $signature = 'pins:prune-photos';

    protected $description = 'Delete the photos of pins that have expired';

    public function handle(): int
    {
        $this->info('Photos deleted: '.Pin::pruneExpired().'.');

        return self::SUCCESS;
    }
}
