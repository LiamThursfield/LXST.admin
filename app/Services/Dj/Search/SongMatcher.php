<?php

namespace App\Services\Dj\Search;

/**
 * Compares a search with a song's title and artist. Every word has to be in one or the other, in
 * any order, so "bonnie jay z" finds "03' Bonnie & Clyde" by JAY Z.
 */
class SongMatcher
{
    /**
     * How well the song matches as typed, or null when it doesn't
     */
    public function match(SearchText $search, SearchText $title, SearchText $artist): ?SongMatch
    {
        // Only symbols, or a script with no Latin spelling: compare it as it is
        if ($search->words === []) {
            return $this->matchOriginal($search, $title, $artist);
        }

        if ($search->joined === $title->joined) {
            return SongMatch::Title;
        }

        if (in_array($search->joined, [$artist->joined, $title->joined.$artist->joined, $artist->joined.$title->joined], true)) {
            return SongMatch::Artist;
        }

        if (str_starts_with($title->joined, $search->joined)) {
            return SongMatch::TitleStart;
        }

        $worst = SongMatch::Words;

        foreach ($search->keyWords as $word) {
            $match = $this->matchWord($word, $title->words, $artist->words);

            if ($match === null) {
                return null;
            }

            $worst = $match->value > $worst->value ? $match : $worst;
        }

        return $worst;
    }

    /**
     * Whether the song matches once small typos are allowed, e.g. "beyonse" for "Beyoncé". The
     * other words have to start one, as typos and the middle of words together match too much.
     */
    public function matchesWithTypos(SearchText $search, SearchText $title, SearchText $artist): bool
    {
        if ($search->words === []) {
            return false;
        }

        $words = [...$title->words, ...$artist->words];

        return array_all($search->keyWords, fn (string $word): bool => in_array($this->matchWord($word, $title->words, $artist->words), [SongMatch::Words, SongMatch::WordStarts], true)
            || array_any($words, fn (string $candidate): bool => $this->isTypo($word, $candidate)));
    }

    protected function matchOriginal(SearchText $search, SearchText $title, SearchText $artist): ?SongMatch
    {
        if ($search->original === '') {
            return null;
        }

        $inTitle = mb_stripos($title->original, $search->original);
        $inArtist = mb_stripos($artist->original, $search->original);
        $length = mb_strlen($search->original);

        return match (true) {
            $inTitle === 0 && $length === mb_strlen($title->original) => SongMatch::Title,
            $inArtist === 0 && $length === mb_strlen($artist->original) => SongMatch::Artist,
            $inTitle === 0 => SongMatch::TitleStart,
            $inTitle !== false, $inArtist !== false => SongMatch::Anywhere,
            default => null,
        };
    }

    /**
     * @param  list<string>  $titleWords
     * @param  list<string>  $artistWords
     */
    protected function matchWord(string $word, array $titleWords, array $artistWords): ?SongMatch
    {
        if (in_array($word, $titleWords, true) || in_array($word, $artistWords, true)
            || $this->isJoinedWords($word, $titleWords) || $this->isJoinedWords($word, $artistWords)) {
            return SongMatch::Words;
        }

        $match = null;

        foreach ([$titleWords, $artistWords] as $words) {
            foreach ($words as $candidate) {
                $position = strpos($candidate, $word);

                if ($position === 0) {
                    return SongMatch::WordStarts;
                }

                $match = $position === false ? $match : SongMatch::Anywhere;
            }
        }

        return $match;
    }

    /**
     * Whether the word is several of the words written as one, e.g. "jayz" for "JAY Z"
     *
     * @param  list<string>  $words
     */
    protected function isJoinedWords(string $word, array $words): bool
    {
        foreach ($words as $start => $first) {
            if (! str_starts_with($word, $first)) {
                continue;
            }

            $joined = $first;

            for ($next = $start + 1; isset($words[$next]) && strlen($joined) < strlen($word); $next++) {
                $joined .= $words[$next];
            }

            if ($joined === $word) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the word is a small typo of the other, or of its start: one letter out, two in
     * longer words, or two letters swapped. Short words and numbers have to be right, as most
     * are one letter from another.
     */
    protected function isTypo(string $word, string $candidate): bool
    {
        $length = strlen($word);

        if ($length < 4 || strlen($candidate) < $length - 2 || ctype_digit($word) || ctype_digit($candidate)) {
            return false;
        }

        $allowed = $length >= 8 ? 2 : 1;

        foreach (array_unique([$candidate, substr($candidate, 0, $length)]) as $spelling) {
            // Cheap check first: the lengths alone can put it out of reach
            if (abs(strlen($spelling) - $length) <= $allowed
                && (levenshtein($word, $spelling) <= $allowed || $this->isSwap($word, $spelling))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether two letters next to each other are swapped, e.g. "draek" for "drake"
     */
    protected function isSwap(string $first, string $second): bool
    {
        if (strlen($first) !== strlen($second)) {
            return false;
        }

        $at = strspn($first ^ $second, "\0");

        return $at < strlen($first) - 1
            && $first[$at] === $second[$at + 1]
            && $first[$at + 1] === $second[$at]
            && substr($first, $at + 2) === substr($second, $at + 2);
    }
}
