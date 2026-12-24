<?php

use App\Services\Dj\Search\SearchText;
use App\Services\Dj\Search\SongMatch;
use App\Services\Dj\Search\SongMatcher;

beforeEach(function () {
    $this->match = fn (string $search, string $title, ?string $artist): ?SongMatch => (new SongMatcher)
        ->match(SearchText::from($search), SearchText::from($title), SearchText::from($artist));
    $this->typo = fn (string $search, string $title, ?string $artist): bool => (new SongMatcher)
        ->matchesWithTypos(SearchText::from($search), SearchText::from($title), SearchText::from($artist));
});

test('a search is ranked by how well it matches the title and artist', function (string $search, string $title, ?string $artist, SongMatch $match) {
    expect(($this->match)($search, $title, $artist))->toBe($match);
})->with([
    'the title' => ['one dance', 'One Dance', 'Drake', SongMatch::Title],
    'the title without punctuation' => ['dont start now', 'Don’t Start Now', 'Dua Lipa', SongMatch::Title],
    'and for &' => ['bonnie and clyde', 'Bonnie & Clyde', 'JAY Z', SongMatch::Title],
    'the artist' => ['jay-z', '99 Problems', 'JAY Z', SongMatch::Artist],
    'the artist as one word' => ['jayz', '99 Problems', 'JAY Z', SongMatch::Artist],
    'letters written as symbols' => ['asap rocky', 'Praise the Lord', 'A$AP Rocky', SongMatch::Artist],
    'title by artist' => ['glue by bicep', 'Glue', 'Bicep', SongMatch::Artist],
    'artist then title' => ['bicep glue', 'Glue', 'Bicep', SongMatch::Artist],
    'the start of the title' => ['one d', 'One Dance', 'Drake', SongMatch::TitleStart],
    'words from both, in any order' => ['jay z bonnie', '03\' Bonnie & Clyde', 'JAY Z', SongMatch::Words],
    'joined words from both' => ['jayz bonnie', '03\' Bonnie & Clyde', 'JAY Z', SongMatch::Words],
    'without accents' => ['beyonce soul', 'BREAK MY SOUL', 'Beyoncé', SongMatch::Words],
    'a word still being typed' => ['drake dan', 'One Dance', 'Drake', SongMatch::WordStarts],
    'the middle of a word' => ['glue', 'Superglue', 'Someone', SongMatch::Anywhere],
    'no artist' => ['glue', 'Glue', null, SongMatch::Title],
    'a script with no Latin spelling' => ['!!!', 'Must Be the Moon', '!!!', SongMatch::Artist],
]);

test('every word has to match', function () {
    expect(($this->match)('drake hello', 'One Dance', 'Drake'))->toBeNull()
        ->and(($this->match)('beyonse', 'Halo', 'Beyoncé'))->toBeNull()
        ->and(($this->match)('???', 'Halo', 'Beyoncé'))->toBeNull();
});

test('small typos are allowed in longer words', function (string $search, string $title, string $artist, bool $matches) {
    expect(($this->typo)($search, $title, $artist))->toBe($matches);
})->with([
    'a wrong letter' => ['beyonse halo', 'Halo', 'Beyoncé', true],
    'a missing letter' => ['rihana', 'Umbrella', 'Rihanna', true],
    'swapped letters' => ['draek', 'One Dance', 'Drake', true],
    'two wrong letters in a long word' => ['timberlaek', 'Mirrors', 'Justin Timberlake', true],
    'while still typing' => ['beyons', 'Halo', 'Beyoncé', true],
    'a typo with the middle of other words' => ['draek one dance', 'No Guidance', 'Drake, John Stone', false],
    'a short word' => ['sza', 'Halo', 'Szn', false],
    'a different number' => ['1998', '1999', 'Prince', false],
    'a different word' => ['hello', 'Halo', 'Beyoncé', false],
]);
