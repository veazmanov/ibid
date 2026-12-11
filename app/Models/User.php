<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    private ?array $tagCache = null;

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
    ];

    protected $hidden = [
        'remember_token',
        'anthropic_api_key',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'approved_at' => 'datetime',
            'declined_at' => 'datetime',
            'anthropic_api_key' => 'encrypted',
            'server_spend_usd' => 'float',
            'citation_styles' => 'array',
            'drafts' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // An address that deleted its account before keeps the free credit it spent.
        static::creating(function (User $user) {
            $spent = DB::table('spent_credits')->where('email_hash', self::emailHash($user->email))->value('server_spend_usd');
            if ($spent !== null) {
                $user->server_spend_usd = (float) $spent;
            }
        });
    }

    /** A keyed hash of an email address: the same address gives the same hash, but the address can't be read back. */
    public static function emailHash(string $email): string
    {
        return hash_hmac('sha256', strtolower(trim($email)), config('app.key'));
    }

    /**
     * Delete the account: chats, the stored API key, sessions. Only the free
     * credit already spent is kept, under a hash of the email.
     */
    public function deleteAccount(): void
    {
        DB::transaction(function () {
            if ($this->server_spend_usd > 0) {
                DB::table('spent_credits')->updateOrInsert(
                    ['email_hash' => self::emailHash($this->email)],
                    ['server_spend_usd' => $this->server_spend_usd, 'created_at' => now(), 'updated_at' => now()],
                );
            }
            Turn::whereIn('discussion_id', $this->discussions()->select('id'))->delete();
            $this->discussions()->delete();
            $this->texts->each->delete();
            $this->readingTags()->delete();
            DB::table('sessions')->where('user_id', $this->id)->delete();
            app(\App\Readings\CourseAccess::class)->forget($this->email);
            $this->delete();
        });
    }

    public function isAdmin(): bool
    {
        return self::isAdminEmail($this->email);
    }

    public static function isAdminEmail(string $email): bool
    {
        return in_array(strtolower($email), config('bas.admin_emails'), true);
    }

    /** May use this collection's readings: see App\Readings\CourseAccess. */
    public function canReadCourse(?array $course, string $slug): bool
    {
        return app(\App\Readings\CourseAccess::class)->canRead($this, $slug, $course);
    }

    /** May see that this collection exists (hidden ones only for people with access). */
    public function canSeeCourse(?array $course, string $slug): bool
    {
        return app(\App\Readings\CourseAccess::class)->canSee($this, $slug, $course);
    }

    /** Let in by an admin (or an admin). New sign-ups wait for this. */
    public function isApproved(): bool
    {
        return $this->approved_at !== null || $this->isAdmin();
    }

    public function isPending(): bool
    {
        return ! $this->isApproved() && $this->declined_at === null;
    }

    /** @param  \Illuminate\Database\Eloquent\Builder<self>  $query */
    public function scopePending($query): void
    {
        $query->whereNull('approved_at')->whereNull('declined_at');
    }

    /** Whether another reader can be let in under the cap (counting approved readers). */
    public static function hasRoom(): bool
    {
        return self::whereNotNull('approved_at')->count() < config('bas.max_users');
    }

    /** Dollars of free use left on the server key (null = unlimited). */
    public function freeCreditLeft(): ?float
    {
        if (blank(config('bas.anthropic.server_key'))) {
            return 0.0;
        }
        if ($this->isAdmin()) {
            return null;
        }

        return max(0.0, config('bas.anthropic.free_credit_usd') - $this->server_spend_usd);
    }

    /**
     * The key a request should use: their own if they've added one, else the
     * server key while free credit lasts. Null when they need to add a key.
     *
     * @return array{key: string, source: 'user'|'server'}|null
     */
    public function apiKeyForRequest(): ?array
    {
        if ($this->hasApiKey()) {
            return ['key' => $this->anthropic_api_key, 'source' => 'user'];
        }
        $left = $this->freeCreditLeft();
        if ($left === null || $left > 0) {
            return ['key' => config('bas.anthropic.server_key'), 'source' => 'server'];
        }

        return null;
    }

    public function canDiscuss(): bool
    {
        return $this->apiKeyForRequest() !== null;
    }

    public function hasApiKey(): bool
    {
        return filled($this->anthropic_api_key);
    }

    /** e.g. "sk-ant-…a1B2", safe to show on screen. */
    public function maskedApiKey(): ?string
    {
        if (! $this->hasApiKey()) {
            return null;
        }

        return substr($this->anthropic_api_key, 0, 7).'…'.substr($this->anthropic_api_key, -4);
    }

    /** Each use of a login link, for the admins' list on the home page. */
    public function logins(): HasMany
    {
        return $this->hasMany(Login::class);
    }

    /** Transcriptions this reader uploaded: private to them. */
    public function texts(): HasMany
    {
        return $this->hasMany(UserText::class);
    }

    public function discussions(): HasMany
    {
        return $this->hasMany(Discussion::class);
    }

    public function readingTags(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ReadingTag::class);
    }

    /** This reader's tags, by reading: [slug => [tag, …]], memoised per request. */
    public function tagsByReading(): array
    {
        return $this->tagCache ??= $this->readingTags()->orderBy('tag')->get()
            ->groupBy('reading_slug')->map(fn ($tags) => $tags->pluck('tag')->all())->all();
    }

    /** Replace this reader's tags on one reading. */
    public function setTags(string $slug, array $tags): void
    {
        $this->readingTags()->where('reading_slug', $slug)->delete();
        foreach ($tags as $tag) {
            $this->readingTags()->create(['reading_slug' => $slug, 'tag' => $tag]);
        }
        $this->tagCache = null;
    }

    /** At most this many boxes keep a draft; the oldest goes first. */
    public const MAX_DRAFTS = 30;

    /** The half-written question in one box (see DraftController), or ''. */
    public function draft(string $key): string
    {
        return (string) ($this->drafts[$key] ?? '');
    }

    public function setDraft(string $key, ?string $text): void
    {
        $drafts = $this->drafts ?? [];
        unset($drafts[$key]);
        if (trim((string) $text) !== '') {
            $drafts[$key] = $text;
        }
        $this->forceFill(['drafts' => $drafts ? array_slice($drafts, -self::MAX_DRAFTS, null, true) : null])->save();
    }
}
