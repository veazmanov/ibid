<?php

namespace App\Console\Commands;

use App\Readings\CitationChecker;
use App\Readings\ReadingLibrary;
use Illuminate\Console\Command;

/** Checks every greeting quote in quotes.json against its transcription. */
class CheckQuotes extends Command
{
    protected $signature = 'ibid:check-quotes';

    protected $description = 'Check the greeting quotes word for word against the transcriptions';

    public function handle(ReadingLibrary $library, CitationChecker $checker): int
    {
        $failed = 0;
        foreach ($library->quotes()->filter(fn ($q) => $q->reading) as $quote) {
            $result = $checker->check($quote->reading, $quote->page, $quote->text);
            $ok = $result['verified'] && $result['page'] === $quote->page;
            $failed += $ok ? 0 : 1;
            $this->line(sprintf('%s %s %s%s', $ok ? '✓' : '✗', $quote->citation(), mb_strimwidth($quote->text, 0, 60, '…'),
                $result['verified'] && ! $ok ? " (found on {$result['page']})" : ''));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
