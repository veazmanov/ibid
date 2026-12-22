<?php

namespace App\Console\Commands;

use App\Readings\CorpusSearch;
use Illuminate\Console\Command;

/**
 * Builds the full-text index of the library's transcriptions. Searching
 * rebuilds it by itself when a transcription changes; run this after a
 * deploy so the first search doesn't wait for it.
 */
class IndexCorpus extends Command
{
    protected $signature = 'ibid:index-corpus {--force : Rebuild even if no transcription changed}';

    protected $description = 'Build the full-text index the search_readings tool searches';

    public function handle(CorpusSearch $corpus): int
    {
        $pages = $corpus->ensureFresh((bool) $this->option('force'));
        $this->info($pages ? "Indexed {$pages} pages." : 'The index is up to date.');

        return self::SUCCESS;
    }
}
