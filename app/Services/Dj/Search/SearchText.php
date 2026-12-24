<?php

namespace App\Services\Dj\Search;

use App\Services\Dj\Matching\TrackNormaliser;

/**
 * A title, an artist's name or what someone typed, made comparable: lower case words without
 * accents or punctuation, e.g. "03’ Bonnie & Clyde" → 03, bonnie, and, clyde
 */
final readonly class SearchText
{
    /**
     * Words people add or leave out, e.g. "Crazy in Love by Beyoncé", which needn't match
     */
    private const array OPTIONAL_WORDS = ['and', 'by', 'feat', 'featuring', 'ft', 'the'];

    /**
     * @param  list<string>  $words
     * @param  list<string>  $keyWords  The words that matter: all of them when every one is optional
     * @param  string  $joined  The key words without spaces, so "jayz" and "JAY-Z" are the same
     */
    private function __construct(
        public string $original,
        public array $words,
        public array $keyWords,
        public string $joined,
    ) {}

    public static function from(?string $original): self
    {
        $original = trim((string) $original);

        // "Don't" is one word, "&" is a word, and "A$AP" and "P!nk" are spelt with letters
        $text = str_replace(["'", '’', '‘', '`', '&'], ['', '', '', '', ' and '], $original);
        $text = (string) preg_replace(['/\$(?=\p{L})/u', '/(?<=\p{L})!(?=\p{L})/u'], ['s', 'i'], $text);

        $key = TrackNormaliser::key($text);
        $words = $key === '' ? [] : explode(' ', $key);
        $keyWords = array_values(array_diff($words, self::OPTIONAL_WORDS));
        $keyWords = $keyWords === [] ? $words : $keyWords;

        return new self($original, $words, $keyWords, implode('', $keyWords));
    }
}
