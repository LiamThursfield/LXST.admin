<?php

use App\Enums\Dj\KeyRule;
use App\Enums\Dj\MusicalKey;

test('keys are read from Camelot, Open Key and standard notation', function (string $notation, MusicalKey $key) {
    expect(MusicalKey::fromNotation($notation))->toBe($key);
})->with([
    'Camelot' => ['8A', MusicalKey::AMinor],
    'Camelot, lower case' => ['12b', MusicalKey::EMajor],
    'Camelot, spaced' => ['10 B', MusicalKey::DMajor],
    'Open Key minor' => ['1m', MusicalKey::AMinor],
    'Open Key major' => ['1d', MusicalKey::CMajor],
    'Open Key 6d' => ['6d', MusicalKey::BMajor],
    'minor' => ['Am', MusicalKey::AMinor],
    'major' => ['C', MusicalKey::CMajor],
    'sharp minor' => ['F#m', MusicalKey::FSharpMinor],
    'flat minor' => ['Abm', MusicalKey::AFlatMinor],
    'enharmonic sharp minor' => ['G#m', MusicalKey::AFlatMinor],
    'enharmonic flat major' => ['Gb', MusicalKey::FSharpMajor],
    'enharmonic sharp major' => ['C#', MusicalKey::DFlatMajor],
    'music symbols' => ['B♭m', MusicalKey::BFlatMinor],
    'spelt out' => ['D minor', MusicalKey::DMinor],
    'abbreviated major' => ['Eb maj', MusicalKey::EFlatMajor],
    'surrounding spaces' => ['  Em ', MusicalKey::EMinor],
]);

test('anything that is not a key reads as no key', function (?string $notation) {
    expect(MusicalKey::fromNotation($notation))->toBeNull();
})->with([
    'null' => null,
    'empty' => '',
    'unknown note' => 'H',
    'out of range Camelot' => '13A',
    'nonsense' => 'nonsense',
]);

test('every key round trips through each notation', function () {
    foreach (MusicalKey::cases() as $key) {
        expect(MusicalKey::fromNotation($key->camelot()))->toBe($key)
            ->and(MusicalKey::fromNotation($key->openKey()))->toBe($key)
            ->and(MusicalKey::fromNotation($key->standard()))->toBe($key);
    }
});

test('a key is shown in each notation', function () {
    expect(MusicalKey::FSharpMinor->camelot())->toBe('11A')
        ->and(MusicalKey::FSharpMinor->openKey())->toBe('4m')
        ->and(MusicalKey::FSharpMinor->standard())->toBe('F#m')
        ->and(MusicalKey::DFlatMajor->standard())->toBe('Db')
        ->and(MusicalKey::AMinor->label())->toBe('8A (Am)')
        ->and(MusicalKey::AMinor->isMinor())->toBeTrue()
        ->and(MusicalKey::CMajor->isMinor())->toBeFalse()
        ->and(MusicalKey::BMinor->number())->toBe(10);
});

test('compatible keys are the key, its neighbours on the wheel and its relative major or minor', function (MusicalKey $key, array $compatible) {
    expect(array_map(fn (MusicalKey $key) => $key->value, $key->compatible()))->toBe($compatible);
})->with([
    'A minor' => [MusicalKey::AMinor, ['8A', '7A', '9A', '8B']],
    'wraps from 1 to 12' => [MusicalKey::AFlatMinor, ['1A', '12A', '2A', '1B']],
    'wraps from 12 to 1' => [MusicalKey::EMajor, ['12B', '11B', '1B', '12A']],
]);

test('a key moves seven numbers round the wheel for each semitone, keeping its letter', function (MusicalKey $key, int $semitones, MusicalKey $shifted) {
    expect($key->shifted($semitones))->toBe($shifted);
})->with([
    'not moved' => [MusicalKey::AMinor, 0, MusicalKey::AMinor],
    'A minor up one is B flat minor' => [MusicalKey::AMinor, 1, MusicalKey::BFlatMinor],
    'A minor down one is A flat minor' => [MusicalKey::AMinor, -1, MusicalKey::AFlatMinor],
    'C major up two is D major' => [MusicalKey::CMajor, 2, MusicalKey::DMajor],
    'C major down two is B flat major' => [MusicalKey::CMajor, -2, MusicalKey::BFlatMajor],
]);

test('each key rule matches the keys it should', function (KeyRule $rule, array $matching) {
    $matches = array_filter(MusicalKey::cases(), fn (MusicalKey $key) => $rule->matches(MusicalKey::AFlatMinor, $key));

    expect(array_column($matches, 'value'))->toEqualCanonicalizing($matching);
})->with([
    'harmonic' => [KeyRule::Harmonic, ['1A', '12A', '2A', '1B']],
    'fuzzy ignores the letter' => [KeyRule::Fuzzy, ['1A', '12A', '2A', '1B', '12B', '2B']],
    'off matches everything' => [KeyRule::Off, array_column(MusicalKey::cases(), 'value')],
]);
