<?php

namespace App\Console\Commands;

use App\Readings\StacksSync;
use Illuminate\Console\Command;

class SyncStacks extends Command
{
    protected $signature = 'ibid:sync-stacks';

    protected $description = 'Copy the transcriptions in Stacks in as the Stacks owner’s private texts';

    public function handle(StacksSync $sync): int
    {
        if (! StacksSync::owner()) {
            $this->error('Set BAS_STACKS_URL, BAS_STACKS_TOKEN and BAS_STACKS_OWNER (a reader who has signed in) in .env, then run php artisan config:cache.');

            return self::FAILURE;
        }
        $counts = $sync->sync();
        if ($counts === null) {
            $this->error('Couldn’t reach Stacks; see storage/logs.');

            return self::FAILURE;
        }
        $this->info("Added {$counts['added']}, updated {$counts['updated']}, removed {$counts['removed']}.");

        return self::SUCCESS;
    }
}
