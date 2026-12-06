<?php

namespace App\Console\Commands;

use App\Models\Turn;
use App\Readings\CitationChecker;
use Illuminate\Console\Command;

/**
 * Checks again the quotations Ibid gave that were marked "not found in the
 * text", after the checker or a transcription has improved.
 */
class RecheckCitations extends Command
{
    protected $signature = 'ibid:recheck-citations';

    protected $description = 'Check again the quotations in past chats that were not found in the text';

    public function handle(CitationChecker $checker): int
    {
        $fixed = 0;
        Turn::with('discussion')->whereNotNull('citations')->where('citations', 'like', '%"verified":false%')
            ->each(function (Turn $turn) use ($checker, &$fixed) {
                $reading = $turn->discussion?->reading();
                if (! $reading?->isAvailable()) {
                    return;
                }
                $citations = array_map(function (array $c) use ($checker, $reading, &$fixed) {
                    if ($c['verified'] ?? true) {
                        return $c;
                    }
                    $check = $checker->check($reading, (string) ($c['claimed_page'] ?? $c['page']), (string) $c['quote']);
                    if (! $check['verified']) {
                        return $c;
                    }
                    $fixed++;

                    return ['page' => $check['page'], 'verified' => true] + $c;
                }, $turn->citations);
                $turn->forceFill(['citations' => $citations])->save();
            });

        $this->info("{$fixed} quotation(s) now found in the text.");

        return self::SUCCESS;
    }
}
