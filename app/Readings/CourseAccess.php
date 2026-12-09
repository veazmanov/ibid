<?php

namespace App\Readings;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who may use each collection (course). The admin sets a mode per
 * collection on /access, and lists the people it is open to:
 *  - everyone: open to every reader;
 *  - listed: shown to everyone, but greyed out except for listed people;
 *  - hidden: invisible except to listed people.
 * Admins can always use everything. Without a saved mode a collection
 * follows readings.json ("restricted" means listed, "hidden" hidden).
 */
class CourseAccess
{
    public const EVERYONE = 'everyone';

    public const LISTED = 'listed';

    public const HIDDEN = 'hidden';

    public const MODES = [
        self::EVERYONE => 'Everyone',
        self::LISTED => 'Only people ticked below (others see it greyed out)',
        self::HIDDEN => 'Only people ticked below (hidden from others)',
    ];

    private ?array $modes = null;

    private ?array $readers = null;

    public function mode(string $slug, ?array $course): string
    {
        $this->modes ??= DB::table('course_modes')->pluck('mode', 'course')->all();

        return $this->modes[$slug] ?? match (true) {
            (bool) ($course['hidden'] ?? false) => self::HIDDEN,
            (bool) ($course['restricted'] ?? false) => self::LISTED,
            default => self::EVERYONE,
        };
    }

    /** @return array<string, list<string>> course => emails */
    public function readers(): array
    {
        return $this->readers ??= DB::table('course_readers')->orderBy('email')->get()
            ->groupBy('course')->map(fn ($rows) => $rows->pluck('email')->all())->all();
    }

    public function isListed(string $email, string $slug): bool
    {
        return in_array(strtolower($email), $this->readers()[$slug] ?? [], true);
    }

    public function canRead(User $user, string $slug, ?array $course): bool
    {
        return $user->isAdmin()
            || $this->mode($slug, $course) === self::EVERYONE
            || $this->isListed($user->email, $slug);
    }

    public function canSee(User $user, string $slug, ?array $course): bool
    {
        return $this->mode($slug, $course) !== self::HIDDEN || $this->canRead($user, $slug, $course);
    }

    /**
     * Replace all settings at once.
     *
     * @param  array<string, string>  $modes  course => mode
     * @param  array<string, list<string>>  $readers  course => emails
     */
    public function save(array $modes, array $readers): void
    {
        DB::transaction(function () use ($modes, $readers) {
            foreach ($modes as $course => $mode) {
                DB::table('course_modes')->updateOrInsert(['course' => $course], ['mode' => $mode, 'updated_at' => now(), 'created_at' => now()]);
            }
            DB::table('course_readers')->delete();
            foreach ($readers as $course => $emails) {
                foreach (array_unique(array_map('strtolower', $emails)) as $email) {
                    DB::table('course_readers')->insert(['course' => $course, 'email' => $email, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        });
        $this->modes = $this->readers = null;
    }

    public function forget(string $email): void
    {
        DB::table('course_readers')->where('email', strtolower($email))->delete();
        $this->readers = null;
    }
}
