<?php

namespace App\Console\Commands;

use App\Readings\CitationChecker;
use App\Readings\ReadingLibrary;
use Illuminate\Console\Command;

/** Checks every greeting quote in quotes.json, and every quotation in the demo conversations, against the transcriptions. */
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

        // The landing page's demo conversations.
        foreach ($library->demos() as $name => $demo) {
            $reading = $library->find($demo['reading'] ?? '');
            foreach (collect($demo['messages'])->pluck('citations')->flatten(1)->filter() as $c) {
                $result = $reading?->isAvailable() ? $checker->check($reading, $c['page'], $c['quote']) : ['verified' => false, 'page' => null];
                $ok = $result['verified'] && str_replace('pp.', 'p.', $c['page']) === $result['page']
                    && mb_stripos($c['quote'], $c['highlight'] ?? '') !== false;
                $failed += $ok ? 0 : 1;
                $this->line(sprintf('%s demo %s, %s %s', $ok ? '✓' : '✗', $name, $c['page'], mb_strimwidth($c['quote'], 0, 60, '…')));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
