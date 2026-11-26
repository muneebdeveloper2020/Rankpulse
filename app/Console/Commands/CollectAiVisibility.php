<?php

namespace App\Console\Commands;

use App\Services\Ai\AiCollectionService;
use Illuminate\Console\Command;

class CollectAiVisibility extends Command
{
    protected $signature = 'rankpulse:collect-ai';

    protected $description = 'Submit due AI visibility prompts and collect completed answers';

    public function handle(AiCollectionService $collector): int
    {
        $result = $collector->run();
        $this->info("Submitted {$result['submitted']}; completed {$result['completed']}; failed {$result['failed']}.");

        return self::SUCCESS;
    }
}
