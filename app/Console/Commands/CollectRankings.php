<?php

namespace App\Console\Commands;

use App\Services\RankCollectionService;
use Illuminate\Console\Command;

class CollectRankings extends Command
{
    protected $signature = 'rankpulse:collect';

    protected $description = 'Submit due SERP checks and collect completed provider tasks';

    public function handle(RankCollectionService $collector): int
    {
        $result = $collector->run();
        $this->info("Submitted {$result['submitted']}; completed {$result['completed']}; failed {$result['failed']}.");

        return self::SUCCESS;
    }
}
