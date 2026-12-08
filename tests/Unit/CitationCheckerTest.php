<?php

use App\Bas\Tutor;
use App\Readings\CitationChecker;
use App\Readings\Reading;

function reading(array $pages): Reading
{
    $path = tempnam(sys_get_temp_dir(), 'bas');
    $text = '';
    foreach ($pages as $label => $body) {
        $text .= "=== {$label} ===\n\n{$body}\n\n";
    }
    file_put_contents($path, $text);

    return new Reading('x', 1, 'W', 'A', 'T', '2000', 'A. (2000). T.', null, $path);
}

test('a quotation on the cited page is verified, ignoring case, punctuation and line-break hyphens', function () {
    $r = reading(['p. 10' => "The explanans must be ex-\nplanatory, as it were.", 'p. 11' => 'Other text.']);

    $c = (new CitationChecker)->check($r, '10', 'the explanans must be explanatory as it were');
    expect($c)->toMatchArray(['page' => 'p. 10', 'verified' => true]);
});

test('a quotation on a different page is verified and its page corrected', function () {
    $r = reading(['p. 10' => 'Nothing here.', 'p. 11' => 'Laws of nature are general.']);

    $c = (new CitationChecker)->check($r, 'p. 10', 'Laws of nature are general');
    expect($c)->toMatchArray(['page' => 'p. 11', 'claimed_page' => 'p. 10', 'verified' => true]);
});

test('a quotation running across a page break is verified with a page range', function () {
    $r = reading(['p. 10' => 'The first half of a', 'p. 11' => 'sentence ends here.']);

    $c = (new CitationChecker)->check($r, 'p. 10', 'first half of a sentence ends here');
    expect($c)->toMatchArray(['page' => 'p. 10–11', 'verified' => true]);
});

test('an invented or tiny quotation is not verified', function () {
    $r = reading(['p. 10' => 'Real text about explanation.']);

    expect((new CitationChecker)->check($r, 'p. 10', 'Invented words about causation')['verified'])->toBeFalse();
    expect((new CitationChecker)->check($r, 'p. 10', 'text')['verified'])->toBeFalse();
});

test('quotations with TeX maths match the TeX in the transcription, or the same maths written plainly', function () {
    $r = reading(['p. 26' => 'the action $do(X = x_0)$ and is denoted as $P(y, z \mid do(x_0))$. It is']);
    $checker = new CitationChecker;

    expect($checker->check($r, 'p. 26', 'the action $do(X = x_0)$ and is denoted as $P(y, z \mid do(x_0))$')['verified'])->toBeTrue();
    expect($checker->check($r, 'p. 26', 'the action do(X = x0) and is denoted as P(y, z | do(x0))')['verified'])->toBeTrue();
});

test('earlier turns can be replayed without their thinking', function () {
    $messages = [
        ['role' => 'user', 'content' => 'Ask question 1.'],
        ['role' => 'assistant', 'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 's'], ['type' => 'text', 'text' => '{}']]],
    ];

    expect(Tutor::withoutThinking($messages)[1]['content'])->toBe([['type' => 'text', 'text' => '{}']]);
});

test('a quotation across a page break is verified though it skips the footnotes at the foot of the page', function () {
    $r = reading([
        'p. 20' => "Spending in the early years did not go down well with the shareholders, already deprived of dividends because of a\n\n30 Farrington, op. cit., p. 6.\n\n31 NAI, Home Miscellaneous Series, Proceedings of the College.",
        'p. 21' => 'severe financial crisis. The governor general, however, received backing.',
    ]);

    $c = (new CitationChecker)->check($r, 'p. 20', 'did not go down well with the shareholders, already deprived of dividends because of a severe financial crisis.');
    expect($c)->toMatchArray(['page' => 'p. 20–21', 'verified' => true]);
});

test('a quotation of an older transcription still matches after OCR fixes, but a changed word does not', function () {
    $r = reading(['p. 157' => 'It is not common to see the College of Fort William, the Royal Institution and the Board of Agriculture as a triad, but it was the same set of developments that gave them a similar agenda.']);
    $checker = new CitationChecker;

    expect($checker->check($r, 'p. 157', 'the Royal Insticution and the Board of Agriculture asa triad, but it was the same set of developments that gave thema similar agenda.'))
        ->toMatchArray(['page' => 'p. 157', 'verified' => true])
        ->and($checker->check($r, 'p. 157', 'the Royal Institution and the Board of Agriculture as a triad, but it was never the same set of developments that gave them a similar agenda.')['verified'])
        ->toBeFalse();
});

test('footnote calls in the transcription do not stop a quotation matching', function () {
    $r = reading(['p. 229' => "greater dominance than did the British’ in this process.[7]\n\nTaking a much longer historical swathe.\n\n[7] Irschick, op. cit., p. 9."]);

    expect((new CitationChecker)->check($r, 'p. 229', 'than did the British’ in this process. Taking a much longer historical swathe.'))
        ->toMatchArray(['page' => 'p. 229', 'verified' => true]);
});

test('the author\'s footnotes on the quoted words come with the quotation', function () {
    $r = reading(['p. 264' => "As he crowed to his sister, “It is a rare piece of good fortune for me. I shall enter the field unopposed.”[23]\nMore text with another call.[24]\n\n[23] Darwin to Caroline Darwin, 29 Apr. 1836, CCD. This style of reason-\ning was common.\n\n[24] Something else."]);
    $notes = CitationChecker::notes($r, 'p. 264', 'It is a rare piece of good fortune for me. I shall enter the field unopposed.');
    expect($notes)->toBe([['n' => 23, 'text' => 'Darwin to Caroline Darwin, 29 Apr. 1836, CCD. This style of reasoning was common.']]);
    expect(CitationChecker::notes($r, 'p. 264', 'It is a rare piece of good fortune'))->toBe([]);
});

test('what Ibid writes is kept to plain text', function () {
    expect(\App\Bas\Tutor::plain("**The narrow view.** Here\n### Heading\nit is, with __emphasis__ and a * star."))
        ->toBe("The narrow view. Here\nHeading\nit is, with emphasis and a * star.");
});
