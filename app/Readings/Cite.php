<?php

namespace App\Readings;

use App\Models\Discussion;

/**
 * Ibid cites in Chicago 17, notes and bibliography: references as
 * bibliography entries, short forms as "(Mach, 207)". (APA 7 was dropped;
 * the old per-reader choice is ignored.) Paragraph labels (§ 23) stay as they are.
 */
class Cite
{
    public static function style(?string $course): string
    {
        return Reference::CHICAGO;
    }

    /** The style for a chat: that of the collection its reading is shown under for this reader. */
    public static function forDiscussion(?Discussion $discussion): string
    {
        return Reference::CHICAGO;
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
