<?php

use App\Services\Dj\Matching\ArtistCredits;
use App\Services\Dj\Matching\TrackNormaliser;

test('a credit is split into its names', function (?string $credit, array $names) {
    expect((new ArtistCredits(new TrackNormaliser))->names($credit))->toBe($names);
})->with([
    'one artist' => ['J. Cole', ['j cole']],
    'commas and an ampersand' => ['J. Cole, Bas & Central Cee', ['j cole', 'bas', 'central cee']],
    'a feature' => ['Tee Grizzley ft. J. Cole', ['tee grizzley', 'j cole']],
    'a feature, spelt out' => ['Wale featuring J. Cole', ['wale', 'j cole']],
    'an x' => ['Vidojean X Oliver Loenn', ['vidojean', 'oliver loenn']],
    'a name with an x in it' => ['Lil Nas X', ['lil nas x']],
    'the same name twice' => ['Bas, Bas', ['bas']],
    'nobody' => [null, []],
]);
