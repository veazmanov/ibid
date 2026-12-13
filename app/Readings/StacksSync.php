<?php

namespace App\Readings;

use App\Models\User;
use App\Models\UserText;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Copies the transcriptions in Stacks (Victor's reference manager,
 * stacks.vjbe.net) in as private texts of ONE reader: the Stacks owner
 * (BAS_STACKS_OWNER). They are ordinary UserTexts of that reader, so the
 * same rule keeps them from everyone else, admins included: a text is only
 * ever shown to, attached by or chatted about by the user it belongs to.
 */
class StacksSync
{
    /** The reader the Stacks texts belong to, or null when the link isn't set up. */
    public static function owner(): ?User
    {
        $email = strtolower(trim((string) config('bas.stacks.owner')));
        if ($email === '' || blank(config('bas.stacks.token')) || blank(config('bas.stacks.url'))) {
            return null;
        }

        return User::whereRaw('lower(email) = ?', [$email])->first();
    }

    public static function isOwner(?User $user): bool
    {
        return $user !== null && ($owner = self::owner()) !== null && $owner->id === $user->id;
    }

    /** Refresh in the background when the owner opens their texts, at most every 10 minutes. */
    public static function soon(?User $user): void
    {
        if (self::isOwner($user) && Cache::add('stacks-sync', true, now()->addMinutes(10))) {
            defer(fn () => app(self::class)->sync());
        }
    }

    /** @return array{added: int, updated: int, removed: int}|null null when not set up or Stacks can't be reached */
    public function sync(): ?array
    {
        $owner = self::owner();
        if (! $owner) {
            return null;
        }
        try {
            $list = $this->get(rtrim(config('bas.stacks.url'), '/').'/api/transcripts')->json();
        } catch (\Throwable $e) {
            Log::warning('Stacks sync: '.$e->getMessage());

            return null;
        }
        if (! is_array($list)) {
            return null;
        }

        $counts = ['added' => 0, 'updated' => 0, 'removed' => 0];
        $seen = [];
        foreach ($list as $item) {
            $id = (int) ($item['id'] ?? 0);
            if ($id <= 0 || empty($item['text_url'])) {
                continue;
            }
            $seen[] = $id;
            $text = UserText::where('user_id', $owner->id)->where('stacks_id', $id)->first();
            // Stacks' chapters become the text's sections: [number, title, page label].
            $chapters = array_values(array_filter((array) ($item['chapters'] ?? []), fn ($c) => is_array($c) && count($c) === 3)) ?: null;
            if ($text && $text->stacks_chapters !== $chapters) {
                $text->forceFill(['stacks_chapters' => $chapters])->save();
            }
            $changed = ! $text || ! is_file($text->path()) || ! $text->synced_at
                || (isset($item['updated_at']) && strtotime($item['updated_at']) > $text->synced_at->getTimestamp());
            if (! $changed) {
                continue;
            }
            try {
                $body = $this->get($item['text_url'])->body();
            } catch (\Throwable $e) {
                Log::warning("Stacks sync: item {$id}: ".$e->getMessage());

                continue;
            }
            $paged = preg_match('/^=== .+? ===$/m', $body) ? ['text' => trim($body)."\n", 'mode' => 'marked'] : Paginator::paginate($body);

            $text ??= new UserText;
            $wasNew = ! $text->exists;
            $text->forceFill([
                'user_id' => $owner->id,
                'stacks_id' => $id,
                'author' => mb_substr((string) ($item['author'] ?: 'Anonymous'), 0, 200),
                'title' => mb_substr((string) ($item['title'] ?: 'Untitled'), 0, 300),
                'year' => isset($item['year']) ? mb_substr((string) $item['year'], 0, 20) : null,
                'reference' => $item['reference'] ?? null,
                'paginated_as' => $paged['mode'],
                'bytes' => 0,
                'synced_at' => now(),
                'stacks_chapters' => $chapters,
            ])->save();
            $text->saveText($paged['text']);
            $counts[$wasNew ? 'added' : 'updated']++;
        }

        // Gone from Stacks (deleted, or the transcription removed): gone here too.
        UserText::where('user_id', $owner->id)->whereNotNull('stacks_id')->whereNotIn('stacks_id', $seen ?: [0])
            ->get()->each(function (UserText $t) use (&$counts) {
                $t->delete();
                $counts['removed']++;
            });

        return $counts;
    }

    private function get(string $url): \Illuminate\Http\Client\Response
    {
        // Only ever send the token to the Stacks address we were configured with.
        $base = rtrim(config('bas.stacks.url'), '/').'/';
        if (! str_starts_with($url, $base)) {
            throw new \RuntimeException('Refusing a URL outside Stacks: '.$url);
        }

        return Http::withToken(config('bas.stacks.token'))->accept('application/json')->timeout(30)->get($url)->throw();
    }
}
