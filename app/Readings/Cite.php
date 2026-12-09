<?php

namespace App\Readings;

use App\Models\Discussion;

/**
 * The citation style each reader has chosen, per collection (APA 7 unless
 * they picked Chicago 17), and the short in-text forms that follow it:
 * APA "(Mach, p. 207)", Chicago "(Mach, 207)". Paragraph labels (§ 23)
 * are the same in both.
 */
class Cite
{
    public static function style(?string $course): string
    {
        $user = auth()->user();
        $style = $course && $user ? ($user->citation_styles[$course] ?? null) : null;

        return isset(Reference::STYLES[$style]) ? $style : Reference::APA;
    }

    /** The style for a chat: that of the collection its reading is shown under for this reader. */
    public static function forDiscussion(?Discussion $discussion): string
    {
        if (! $discussion || ! auth()->user()) {
            return Reference::APA;
        }

        // Worked out once per request and chat: the page asks for it for every quotation.
        $key = 'cite-style.'.$discussion->id;
        if (! request()->attributes->has($key)) {
            $reading = $discussion->reading();
            request()->attributes->set($key, $reading ? self::style(app(ReadingLibrary::class)->courseFor(auth()->user(), $reading)) : Reference::APA);
        }

        return request()->attributes->get($key);
    }

    /** A page label as cited: "p. 207" (APA), "207" (Chicago). */
    public static function page(string $label, string $style): string
    {
        return $style === Reference::CHICAGO ? preg_replace('/^(?:ms\. )?pp?\. /u', '', $label) : $label;
    }

    /** Ibid's prose with its inline citations in the style: "(Woody, p. 80)" becomes "(Woody, 80)" in Chicago. */
    public static function text(string $text, string $style): string
    {
        if ($style !== Reference::CHICAGO) {
            return $text;
        }

        return preg_replace_callback('/\(([^()]*?\bpp?\. [^()]*)\)/u', fn ($m) => '('.preg_replace('/\bpp?\. (?=[\dxivlc])/u', '', $m[1]).')', $text);
    }
}
