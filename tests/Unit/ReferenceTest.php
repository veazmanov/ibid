<?php

use App\Readings\Reference;

test('every APA reference generated from the data matches the one typed before', function () {
    $before = json_decode(file_get_contents(__DIR__.'/../Fixtures/apa-references.json'), true);
    $data = json_decode(file_get_contents(dirname(__DIR__, 2).'/resources/readings/readings.json'), true);

    foreach ($data['readings'] as $r) {
        if (isset($before[$r['slug']])) {
            expect((new Reference($r['ref']))->apa())->toBe($before[$r['slug']], $r['slug']);
        }
    }
});

test('Chicago 17 bibliography entries', function () {
    $refs = collect(json_decode(file_get_contents(dirname(__DIR__, 2).'/resources/readings/readings.json'), true)['readings'])->pluck('ref', 'slug');
    $chicago = fn (string $slug) => (new Reference($refs[$slug]))->chicago();

    expect($chicago('hempel-1962'))->toBe('Hempel, Carl G. “Two Basic Types of Scientific Explanation.” In *Philosophy of Science: The Central Issues*, edited by Martin Curd and J. A. Cover, 685–94. W. W. Norton, 1998. Originally published 1962.')
        ->and($chicago('van-fraassen-1977'))->toBe('van Fraassen, Bas C. “The Pragmatics of Explanation.” *American Philosophical Quarterly* 14, no. 2 (1977): 143–50.')
        ->and($chicago('mach-1898'))->toBe('Mach, Ernst. “The Economical Nature of Physical Inquiry.” In *Popular Scientific Lectures*, 3rd ed., translated by Thomas J. McCormack, 186–213. Open Court, 1898. Originally published 1882.')
        ->and($chicago('castellani-gerrits-2024a'))->toStartWith('Castellani, Brian, and Lasse Gerrits. “Origins')
        ->and($chicago('alder-2002'))->toBe('Alder, Ken. *The Measure of All Things: The Seven-Year Odyssey That Transformed the World*. Little, Brown, 2002.')
        ->and($chicago('mcguire-rattansi-1966'))->toContain('“Newton and the ‘Pipes of Pan.’”');
});

test('headline case and Chicago page ranges', function () {
    expect(Reference::headline('Re-orienting discussions of scientific explanation: A functional perspective'))
        ->toBe('Re-orienting Discussions of Scientific Explanation: A Functional Perspective')
        ->and(Reference::headline('Bayesianism and causality, or, why I am only a half-Bayesian'))->toBe('Bayesianism and Causality, or, Why I Am Only a Half-Bayesian')
        ->and(Reference::pages('685–694, 101–108, 100–104, 9–24, 1496–1504, 1064–1087'))->toBe('685–94, 101–8, 100–104, 9–24, 1496–1504, 1064–87');
});
