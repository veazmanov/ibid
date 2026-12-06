<?php

use App\Readings\ReadingLibrary;

it('leaves hidden readings out of the list but still finds them', function () {
    $dir = sys_get_temp_dir().'/bas-library-'.uniqid();
    mkdir($dir);
    $entry = fn (string $slug, array $extra = []) => [
        'slug' => $slug, 'course' => 'pos-2', 'week' => 4, 'week_title' => 'Realism', 'author' => 'Ismael',
        'title' => $slug, 'year' => '2018', 'apa' => 'Ismael.', 'file' => null, ...$extra,
    ];
    file_put_contents($dir.'/readings.json', json_encode(['readings' => [
        $entry('ismael-2014', ['hidden' => true]),
        $entry('ismael-2018'),
    ]]));

    $library = new ReadingLibrary($dir, $dir);

    expect($library->byWeek()[4]->keys()->all())->toBe(['ismael-2018'])
        ->and($library->find('ismael-2014')?->hidden)->toBeTrue();
});

it('cites a greeting quote in APA style, secondary sources included, with ellipses where it is cut', function () {
    $reading = new App\Readings\Reading('hempel-1962', 1, 'Explanation', 'Hempel', 'Two Basic Types', '1962/1998', 'Hempel.', null, null);

    $quote = new App\Readings\Quote($reading, 'p. 692', 'what a pity about that whole month', 'Freud');
    expect($quote->citation())->toBe('(Freud, as cited in Hempel, 1962/1998, p. 692)')
        ->and($quote->display())->toBe('…what a pity about that whole month…');

    expect((new App\Readings\Quote($reading, 'p. 686', 'A whole sentence.'))->citation())->toBe('(Hempel, 1962/1998, p. 686)');
});

it('reads a saying from no reading, signed by name with a note instead of a reference', function () {
    $dir = sys_get_temp_dir().'/bas-library-'.uniqid();
    mkdir($dir);
    file_put_contents($dir.'/readings.json', json_encode(['readings' => []]));
    file_put_contents($dir.'/quotes.json', json_encode(['quotes' => [
        ['quote' => 'Ignorato motu ignoratur natura.', 'name' => 'Scholastic adage', 'note' => 'After Aristotle.', 'home' => true],
        ['quote' => 'No name, so never shown.'],
    ]]));

    $quotes = (new ReadingLibrary($dir, $dir))->quotes();

    expect($quotes)->toHaveCount(1)
        ->and($quotes[0]->reading)->toBeNull()
        ->and($quotes[0]->note)->toBe('After Aristotle.')
        ->and($quotes[0]->citation())->toBe('(Scholastic adage)')
        ->and($quotes[0]->display())->toBe('Ignorato motu ignoratur natura.');

});
