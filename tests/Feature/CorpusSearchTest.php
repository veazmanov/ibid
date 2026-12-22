<?php

use App\Bas\Tutor;
use App\Models\Discussion;
use App\Models\Turn;
use App\Models\User;
use App\Models\UserText;
use App\Readings\CitationChecker;
use App\Readings\CorpusSearch;
use App\Readings\CourseAccess;
use App\Readings\ReadingLibrary;
use Tests\Support\FakeTutor;

/** @return list<string> "slug page" for each passage found */
function found(User $user, string $query, array $except = []): array
{
    return array_map(fn (array $p) => $p['reading']->slug.' '.$p['page'], app(CorpusSearch::class)->search($user, $query, $except));
}

test('a search finds the best-matching pages first, only in readings the reader may use, leaving out those already in the chat', function () {
    $admin = User::factory()->create(['email' => 'admin@example.com']);
    $reader = User::factory()->create(['approved_at' => now()]);

    expect(found($admin, 'placeholder page 686'))->toHaveCount(CorpusSearch::MAX_PASSAGES)
        ->and(found($admin, 'placeholder page 686')[0])->toBe('hempel-1962 p. 686');

    // Raj is in a restricted collection: found for the admin, not for a reader who isn't listed.
    expect(found($admin, '"page 139"'))->toBe(['raj-2007 p. 139'])
        ->and(found($reader, '"page 139"'))->toBe([]);

    // Once the admin lists them on that collection, it is theirs to search too.
    app(CourseAccess::class)->save([], ['hok-2' => [$reader->email]]);
    expect(found($reader, '"page 139"'))->toBe(['raj-2007 p. 139']);

    // The readings in the chat are in Ibid's context already.
    expect(found($reader, 'placeholder 79'))->toContain('woody-2015 p. 79')
        ->and(found($reader, 'placeholder 79', ['woody-2015', 'hempel-1962']))->not->toContain('woody-2015 p. 79')
        ->each->not->toStartWith('hempel-1962');
});

test('what the model searches for is taken as words, so FTS syntax in it cannot break the query', function () {
    $admin = User::factory()->create(['email' => 'admin@example.com']);

    expect(found($admin, 'NEAR( "page 79 AND woody* -:'))->toContain('woody-2015 p. 79')
        ->and(found($admin, '*** ()'))->toBe([]);
});

test('the index is rebuilt when a transcription changes', function () {
    $dir = sys_get_temp_dir().'/bas-corpus-'.uniqid();
    mkdir($dir);
    file_put_contents($dir.'/readings.json', json_encode([
        'courses' => [['slug' => 'c', 'title' => 'C']],
        'readings' => [['slug' => 'kuhn-1962', 'course' => 'c', 'week' => 1, 'week_title' => 'Paradigms', 'author' => 'Kuhn', 'title' => 'Structure', 'year' => '1962', 'apa' => 'Kuhn.', 'file' => 'kuhn.txt']],
    ]));
    file_put_contents($dir.'/kuhn.txt', "=== p. 1 ===\n\nNormal science is puzzle solving.\n");
    $this->app->instance(ReadingLibrary::class, new ReadingLibrary($dir, $dir));
    $admin = User::factory()->create(['email' => 'admin@example.com']);

    expect(found($admin, 'puzzle'))->toBe(['kuhn-1962 p. 1']);

    file_put_contents($dir.'/kuhn.txt', "=== p. 1 ===\n\nNormal science is puzzle solving.\n\n=== p. 2 ===\n\nAnomalies lead to crisis.\n");
    touch($dir.'/kuhn.txt', time() + 10);
    $this->app->instance(ReadingLibrary::class, new ReadingLibrary($dir, $dir));

    expect(found($admin, 'crisis'))->toBe(['kuhn-1962 p. 2']);
});

test('a reader\'s own uploaded texts are searched for them alone, and leave the index when deleted', function () {
    $owner = User::factory()->create(['approved_at' => now()]);
    $admin = User::factory()->create(['email' => 'admin@example.com']);
    $text = $owner->texts()->create(['author' => 'Daston', 'title' => 'Objectivity', 'year' => '2007', 'paginated_as' => 'markers', 'bytes' => 0]);
    $text->saveText("=== p. 17 ===\n\nMechanical objectivity restrains the willful self.\n");

    expect(found($owner, '"willful self"'))->toBe(["own-{$text->id} p. 17"])
        ->and(found($admin, '"willful self"'))->toBe([]);

    $text->delete();
    expect(found($owner, '"willful self"'))->toBe([]);
    UserText::all()->each->delete();
});

test('an upload is indexed on its own, without indexing the library again', function () {
    $owner = User::factory()->create(['approved_at' => now()]);
    $corpus = app(CorpusSearch::class);
    expect($corpus->ensureFresh())->toBeGreaterThan(1);

    $text = $owner->texts()->create(['author' => 'Daston', 'title' => 'Objectivity', 'year' => '2007', 'paginated_as' => 'markers', 'bytes' => 0]);
    $text->saveText("=== p. 17 ===\n\nOne page.\n");
    expect(app(CorpusSearch::class)->ensureFresh())->toBe(1)
        ->and(app(CorpusSearch::class)->ensureFresh())->toBe(0);
    $text->delete();
});

test('in a chat about a reading Ibid may search the library; quotations from the pages found are checked against their reading and attributed', function () {
    $user = User::factory()->create(['email' => 'admin@example.com', 'anthropic_api_key' => 'sk-ant-test-users-own-key']);
    $tutor = new FakeTutor(app(CitationChecker::class));
    $this->app->instance(Tutor::class, $tutor);
    $tutor->replies = [['answer' => 'Woody takes this further (Woody, p. 79). [Q1]', 'beyond' => '', 'citations' => [
        ['page' => 'p. 79', 'quote' => 'Placeholder text for page 79', 'highlight' => 'page 79', 'reading' => 'woody-2015'],
        // Not a reading the search gave: checked against the main reading, where it isn't.
        ['page' => 'p. 99', 'quote' => 'Placeholder text for page 99', 'highlight' => 'page 99', 'reading' => 'ladyman-2018'],
    ], 'transcription_issues' => []]];
    $tutor->searched = [['woody-2015']];

    $this->actingAs($user)->post(route('discussions.store', 'hempel-1962'), ['part' => 'discussion', 'question' => 'What do other authors say?']);
    $discussion = Discussion::sole();
    $this->postJson(route('discussions.next', $discussion))->assertOk();

    $request = $tutor->requests[0];
    expect(array_column($request['tools'], 'name'))->toBe(['wikipedia', 'search_readings'])
        ->and($request['corpus']['user']->is($user))->toBeTrue()
        ->and($request['corpus']['except'])->toBe(['hempel-1962'])
        ->and($request['system'][0]['text'])->toContain('search_readings');
    $citations = $discussion->turns()->where('role', Turn::BAS)->sole()->citations;
    expect($citations[0])->toMatchArray(['verified' => true, 'reading' => 'woody-2015', 'author' => 'Woody'])
        ->and($citations[1]['verified'])->toBeFalse();
    $this->get(route('discussions.show', $discussion))->assertSee('Woody, ', false);
});
