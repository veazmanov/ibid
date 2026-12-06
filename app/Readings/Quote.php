<?php

namespace App\Readings;

/** A short line from a reading, shown as a greeting with an APA 7 in-text citation. */
class Quote
{
    public function __construct(
        public readonly Reading $reading,
        public readonly string $page,
        public readonly string $text,
        public readonly ?string $source = null,
        // The author's full name, for the home-page attribution ("Bas van Fraassen").
        public readonly ?string $name = null,
        // Shown on the home pages.
        public readonly bool $home = false,
    ) {}

    /** The quote as shown: with an ellipsis where it starts or ends mid-sentence. */
    public function display(): string
    {
        $text = $this->text;
        if (preg_match('/^\p{Ll}/u', $text)) {
            $text = '…'.$text;
        }
        if (! preg_match('/[.!?”"’)]$/u', $text)) {
            $text .= '…';
        }

        return $text;
    }

    /** e.g. "(Pearl, 2001, p. 19)" or "(Freud, as cited in Hempel, 1962/1998, p. 692)". */
    public function citation(): string
    {
        $cited = "{$this->reading->author}, {$this->reading->year}, {$this->page}";

        return '('.($this->source ? "{$this->source}, as cited in {$cited}" : $cited).')';
    }
}
