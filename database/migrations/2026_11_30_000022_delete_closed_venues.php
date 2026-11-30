<?php

use App\Models\Venue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('venues')) {
            return;
        }

        $ids = [];
        Venue::query()->orderBy('id')->each(function (Venue $venue) use (&$ids): void {
            if ($venue->closedForever()) {
                $ids[] = $venue->id;
            }
        });

        foreach (array_chunk($ids, 200) as $chunk) {
            Venue::query()->whereIn('id', $chunk)->delete();
        }
    }

    public function down(): void
    {
        // Closed places are not restored.
    }
};
