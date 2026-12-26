#!/usr/bin/env python3
"""Searches an exported song library, suggests what mixes well next, and checks a setlist.

Reads the JSON file from the admin's Songs page (see SongExporter) and nothing else: it never uses the
network. Mixes are rated as the app rates them (see TransitionRater), and SetlistSkillScriptTest
compares the two, so change them together.
"""

import argparse
import json
import math
import random
import re
import sys
import unicodedata
from collections import Counter
from datetime import datetime, timedelta, timezone

FORMAT = "lxst-songs"
VERSION = 1

# As in MixingRules: a song's length in seconds when it isn't known
TYPICAL_DURATION = 220

# Best first. "run" is an artist played too many times in a row, which the app rates apart from the mix.
RANKS = {"good": 0, "ok": 1, "unknown": 2, "run": 3, "clash": 4}

# As in ArtistCredits: what goes between the names in a credit
SEPARATORS = re.compile(r"\s*[,&;]\s*|\s+(?:ft|feat|featuring|vs|x)\b\.?\s+", re.IGNORECASE)


def fail(message):
    sys.exit(f"Error: {message}")


def key_of(text):
    """Lower case letters and numbers, single spaced, so spelling differences don't matter."""
    text = unicodedata.normalize("NFKD", text or "").encode("ascii", "ignore").decode().lower()

    return re.sub(r"[^a-z0-9]+", " ", text).strip()


def names_in(credit):
    """Each name in an artist credit, so collaborations count for everyone on them."""
    names = {re.sub(r"^the ", "", key_of(name)) for name in SEPARATORS.split((credit or "").strip())}

    return names - {""}


def rounded(value, places=0):
    """Halves away from zero, as PHP does."""
    scale = 10**places

    return math.copysign(math.floor(abs(value) * scale + 0.5) / scale, value)


def clock(seconds):
    hours, rest = divmod(int(seconds), 3600)
    minutes, seconds = divmod(rest, 60)

    return f"{hours}:{minutes:02}:{seconds:02}" if hours else f"{minutes}:{seconds:02}"


# Reading the library


def load(path):
    try:
        with open(path, encoding="utf-8") as file:
            library = json.load(file)
    except OSError as error:
        fail(f"can't read {path}: {error.strerror}")
    except ValueError:
        fail(f"{path} isn't a JSON file.")

    if not isinstance(library, dict) or library.get("format") != FORMAT:
        fail(f"{path} isn't a song export. Download one from the admin: DJ > Songs > Export.")

    if library.get("version") != VERSION:
        fail(f"{path} is version {library.get('version')} of the format, and this script reads version {VERSION}.")

    return {song["id"]: song for song in library["songs"]}, library


def versions(song):
    """The copies that really differ. The same track in two libraries is one version, the first listed."""
    different = {}

    for copy in song["copies"]:
        different.setdefault((copy["title"], copy["service"], copy["duration"]), copy)

    return list(different.values())


def picks(text, songs):
    """The songs in a list such as "#12, 34/56 78", each with the copy chosen for it."""
    chosen = []

    for part in re.split(r"[\s,]+", " ".join(text).strip()):
        if not part:
            continue

        match = re.fullmatch(r"#?(\d+)(?:/(\d+))?", part)

        if match is None:
            fail(f'"{part}" isn\'t a song number, e.g. 123 or 123/456.')

        song = songs.get(int(match[1]))

        if song is None:
            fail(f"there's no song #{match[1]} in the library. Only use numbers from this script.")

        copy = None

        if match[2] is not None:
            copy = next((copy for copy in song["copies"] if copy["id"] == int(match[2])), None)

            if copy is None:
                fail(f"#{match[1]} has no copy {match[2]}. Its copies are listed by: show {match[1]}")

        chosen.append((song, copy))

    return chosen


# Mixing, as TransitionRater does it


def number_of(key):
    return int(key[:-1])


def steps_between(first, second):
    steps = abs(number_of(first) - number_of(second))

    return min(steps, 12 - steps)


def shifted(key, semitones):
    # A semitone is seven numbers round the Camelot wheel
    return f"{(number_of(key) - 1 + 7 * semitones) % 12 + 1}{key[-1]}"


def keys_match(rule, first, second):
    steps = steps_between(first, second)

    if rule == "fuzzy":
        return steps <= 1

    return steps <= 1 if first[-1] == second[-1] else steps == 0


def tempo_between(first, second, rules):
    if not first or not second:
        return None, None

    def change(multiplier):
        return (second * multiplier - first) / first * 100

    as_is = change(1)

    if rules.half_time and abs(as_is) > rules.max_bpm_change:
        for tempo, multiplier in (("half", 2), ("double", 0.5)):
            if abs(change(multiplier)) <= rules.max_bpm_change:
                return tempo, change(multiplier)

    return "same", as_is


def key_between(first, second, rules):
    if rules.key_rule == "off" or not first or not second:
        return None, 0

    if first == second:
        return "same", 0

    if keys_match(rules.key_rule, first, second):
        return "compatible", 0

    for semitones in range(1, rules.key_shift + 1):
        for shift in (semitones, -semitones):
            if keys_match(rules.key_rule, first, shifted(second, shift)):
                return "shifted", shift

    return "clash", 0


def mix(first, second, rules, shift=0):
    """How well one song goes into the next. The shift is how far the first one has been moved itself."""
    tempo, change = tempo_between(first["bpm"], second["bpm"], rules)
    match, next_shift = key_between(first["key"] and shifted(first["key"], shift), second["key"], rules)

    if (change is not None and abs(change) > rules.max_bpm_change) or (match == "clash" and rules.key_required):
        rating = "clash"
    elif tempo is None or (match is None and rules.key_rule != "off"):
        rating = "unknown"
    elif tempo != "same" or match in ("shifted", "clash"):
        rating = "ok"
    else:
        rating = "good"

    return {
        "rating": rating,
        "bpm_change": None if change is None else rounded(change, 1),
        "tempo": tempo,
        "key_match": match,
        "key_shift": next_shift,
    }


def play_time(song, rules):
    duration = song["duration"]

    if rules.play_seconds is not None:
        return min(rules.play_seconds, duration) if duration else rules.play_seconds

    return int(rounded((duration or TYPICAL_DURATION) * rules.play_percent / 100))


def runs_after(runs, song):
    """How many songs in a row each of the song's artists has had, once it's played."""
    return {name: runs.get(name, 0) + 1 for name in names_in(song["artist"])}


# Writing songs out


def describe(song):
    tags = [tag for names in song["tags"].values() for tag in names]
    last = f", last {song['last_played_at'][:10]}" if song["last_played_at"] else ""
    count = len(versions(song))

    return " | ".join(
        filter(
            None,
            [
                f"#{song['id']} {song['title']}",
                song["artist"],
                f"{song['bpm']:g} BPM" if song["bpm"] else "BPM unknown",
                song["key"] or "key unknown",
                f"energy {song['energy']}" if song["energy"] else None,
                ", ".join(tags),
                f"played {song['plays']}{last}",
                f"{count} versions" if count > 1 else None,
            ],
        )
    )


def describe_mix(result):
    change = result["bpm_change"]
    bits = [
        result["rating"].upper() if result["rating"] == "clash" else result["rating"],
        "BPM unknown" if change is None else f"{change:+g}% BPM",
        f"{result['tempo']} time" if result["tempo"] in ("half", "double") else None,
        {
            "same": "same key",
            "compatible": "keys match",
            "shifted": f"keys match if the next song is shifted {result['key_shift']:+d}",
            "clash": "keys clash",
            None: None,
        }[result["key_match"]],
    ]

    return ", ".join(filter(None, bits))


# Finding songs


def matching(songs, options):
    """The songs that fit every filter. Different kinds of filter all have to match."""
    excluded = {song["id"] for song, _ in picks(options.exclude, songs)}
    known = {key_of(tag) for song in songs.values() for names in song["tags"].values() for tag in names}
    wanted = [key_of(tag) for tag in options.tag]
    missing = [tag for tag in options.tag if key_of(tag) not in known]

    if missing:
        fail(f"no songs have the tag {', '.join(missing)}. Run info to see the tags there are.")

    kind_of = {key_of(tag): kind for song in songs.values() for kind, names in song["tags"].items() for tag in names}
    kinds = {}

    for tag in wanted:
        kinds.setdefault(kind_of[tag], set()).add(tag)

    playlists = {key_of(name) for name in options.playlist}
    unknown = playlists - {key_of(name) for song in songs.values() for name in song["playlists"]}

    if unknown:
        fail(f"there's no playlist called {', '.join(sorted(unknown))}. Run info to see the playlists there are.")

    artists = [names_in(artist) for artist in options.artist]
    words = key_of(options.text).split()
    recently = datetime.now(timezone.utc) - timedelta(days=options.not_played_days or 0)

    def fits(song):
        tags = {key_of(tag) for names in song["tags"].values() for tag in names}

        if song["id"] in excluded or (song["is_hidden_from_requests"] and not options.include_hidden):
            return False

        if wanted:
            tagged = {
                "any": bool(tags & set(wanted)),
                "all": tags >= set(wanted),
                "each-kind": all(tags & group for group in kinds.values()),
            }[options.tag_match]

            if not tagged:
                return False

        if options.not_played_days and song["last_played_at"]:
            if datetime.fromisoformat(song["last_played_at"].replace("Z", "+00:00")) > recently:
                return False

        return (
            (not options.energy or song["energy"] in options.energy)
            and (options.bpm_min is None or (song["bpm"] or 0) >= options.bpm_min)
            and (options.bpm_max is None or 0 < (song["bpm"] or 0) <= options.bpm_max)
            and (not playlists or bool(playlists & {key_of(name) for name in song["playlists"]}))
            and (not artists or any(names and names <= names_in(song["artist"]) for names in artists))
            and all(word in key_of(f"{song['title']} {song['artist'] or ''}") for word in words)
        )

    return favoured([song for song in songs.values() if fits(song)], options.prefer)


def favoured(songs, preference):
    """Those to favour first. Songs played as often are in no particular order."""
    songs = random.sample(songs, len(songs))

    if preference == "fresh":
        return songs

    # Rekordbox's count settles ties, and stands in when no play history has been imported
    return sorted(
        songs,
        key=lambda song: (song["plays"], song["rekordbox_plays"]),
        reverse=preference == "most-played",
    )


# Commands


def info(songs, library, options):
    shown = [song for song in songs.values() if not song["is_hidden_from_requests"]]
    bpms = sorted(song["bpm"] for song in shown if song["bpm"])
    print(f"{len(shown)} songs, exported {library['exported_at'][:10]}. {len(songs) - len(shown)} more are hidden (intros, sound effects).")

    if bpms:
        print(f"BPM: {bpms[0]:g} to {bpms[-1]:g}, half of them from {bpms[len(bpms) // 4]:g} to {bpms[len(bpms) * 3 // 4]:g}")

    print(f"With an energy level: {sum(1 for song in shown if song['energy'])}. With play history: {sum(1 for song in shown if song['plays'])}.")

    for kind in next(iter(songs.values()), {"tags": {}})["tags"]:
        counts = Counter(tag for song in shown for tag in song["tags"][kind])
        print(f"{kind.capitalize()} tags: " + (", ".join(f"{tag} ({count})" for tag, count in counts.most_common()) or "none"))

    playlists = Counter(name for song in shown for name in song["playlists"])
    print("Playlists: " + (", ".join(f"{name} ({count})" for name, count in playlists.most_common(60)) or "none"))


def search(songs, library, options):
    found = matching(songs, options)
    print(f"{len(found)} {'song fits' if len(found) == 1 else 'songs fit'}" + (f", showing {options.limit}" if len(found) > options.limit else "") + ":")

    for song in found[: options.limit]:
        print(describe(song))


def show(songs, library, options):
    for song, _ in picks(options.numbers, songs):
        print(describe(song))
        print(f"  length {clock(song['duration'] or 0)}, playlists: {', '.join(song['playlists']) or 'none'}")

        for copy in versions(song) if len(versions(song)) > 1 else []:
            print(
                f"  #{song['id']}/{copy['id']} {copy['title']} | {copy['service'] or 'file'}"
                f" | {clock(copy['duration'] or 0)} | played {copy['rekordbox_plays']} in Rekordbox"
            )


def suggest(songs, library, options):
    path = [song for song, _ in picks(options.after, songs)]
    shift = 0
    runs = {}

    for index, song in enumerate(path):
        shift = mix(path[index - 1], song, options, shift)["key_shift"] if index else 0
        runs = runs_after(runs, song)

    used = {song["id"] for song in path}
    rated = []

    for song in matching(songs, options):
        if song["id"] in used:
            continue

        result = mix(path[-1], song, options, shift)
        too_many = options.max_artist_run and max(runs_after(runs, song).values(), default=0) > options.max_artist_run
        rank = max(RANKS[result["rating"]], RANKS["run"] if too_many else 0)
        rated.append((rank, song, result, too_many))

    # Keeps the favoured order within each rank
    rated.sort(key=lambda option: option[0])
    usable = sum(1 for option in rated if option[0] <= RANKS["ok"])
    length = sum(play_time(song, options) for song in path)
    print(f"So far: {len(path)} {'song' if len(path) == 1 else 'songs'}, {clock(length)}.")
    print(f"{usable} {'song mixes' if usable == 1 else 'songs mix'} well after #{path[-1]['id']} {path[-1]['title']}. Run again for others:")

    for rank, song, result, too_many in rated[: options.count]:
        print(describe(song))
        print(f"  {describe_mix(result)}" + (", TOO MANY IN A ROW by the same artist" if too_many else ""))


def check(songs, library, options):
    chosen = picks(options.numbers, songs)

    if not chosen:
        fail("give the songs in the order they're played.")

    path = [song for song, _ in chosen]
    problems = []
    mixes = []
    runs = {}
    shift = 0
    starts_at = 0
    lines = []

    for index, song in enumerate(path):
        if index:
            result = mix(path[index - 1], song, options, shift)
            shift = result["key_shift"]
            mixes.append(result)
            lines.append(f"      {describe_mix(result)}")

            if result["rating"] == "clash":
                problems.append(f"#{path[index - 1]['id']} into #{song['id']} clashes: {describe_mix(result)}.")

        runs = runs_after(runs, song)
        lines.append(f"{index + 1:>3}. {clock(starts_at)} {describe(song)}")
        starts_at += play_time(song, options)

        # Only as the limit is passed, or a long run would be listed once for each song
        if options.max_artist_run and options.max_artist_run + 1 in runs.values():
            problems.append(f"{song['artist']} has more than {options.max_artist_run} songs in a row at #{song['id']}.")

    numbers = [song["id"] for song in path]
    problems += [f"#{number} is in it {count} times." for number, count in Counter(numbers).items() if count > 1]
    problems += [f"#{song['id']} {song['title']} is missing." for song, _ in picks(options.must, songs) if song["id"] not in numbers]

    for given, place, word in ((options.start, 0, "start"), (options.end, -1, "end")):
        for song, _ in picks([given] if given else [], songs):
            if numbers[place] != song["id"]:
                problems.append(f"It doesn't {word} with #{song['id']} {song['title']}.")

    typical = starts_at / len(path)

    if options.minutes and abs(options.minutes * 60 - starts_at) >= typical / 2:
        over = starts_at - options.minutes * 60
        problems.append(f"It's about {clock(abs(over))} too {'long' if over > 0 else 'short'}: {'take out' if over > 0 else 'add'} about {max(1, round(abs(over) / typical))}.")

    if options.songs and len(path) != options.songs:
        problems.append(f"It has {len(path)} songs, not {options.songs}.")

    if options.json:
        print(json.dumps({"mixes": mixes, "length": starts_at, "problems": problems}))

        return

    ratings = Counter(result["rating"] for result in mixes)
    print("\n".join(lines))
    print(f"\n{len(path)} songs, {clock(starts_at)}. Mixes: " + ", ".join(f"{ratings[rating]} {rating}" for rating in ("good", "ok", "unknown", "clash")))
    print("Problems:\n" + "\n".join(f"- {problem}" for problem in problems) if problems else "No problems.")
    print("\nTo paste into the setlist builder:\n\n```")

    for song, copy in chosen:
        number = f"#{song['id']}/{copy['id']}" if copy else f"#{song['id']}"
        print(" | ".join(filter(None, [f"{number} {(copy or song)['title']}", song["artist"]])))

    print("```")


def arguments():
    parser = argparse.ArgumentParser(description="Works with a song library exported from the admin.")
    parser.add_argument("library", help="the exported JSON file")
    commands = parser.add_subparsers(dest="command", required=True)

    filters = argparse.ArgumentParser(add_help=False)
    group = filters.add_argument_group("which songs")
    group.add_argument("--text", default="", help="words in the title or artist")
    group.add_argument("--tag", action="append", default=[], help="a tag, once for each")
    group.add_argument("--tag-match", choices=["any", "each-kind", "all"], default="any", help="which of several tags a song needs (default: any)")
    group.add_argument("--energy", nargs="+", type=int, choices=range(1, 6), default=[], help="levels, e.g. 3 4")
    group.add_argument("--bpm-min", type=float)
    group.add_argument("--bpm-max", type=float)
    group.add_argument("--artist", action="append", default=[], help="an artist, with their collaborations, once for each")
    group.add_argument("--playlist", action="append", default=[], help="a playlist's name, once for each")
    group.add_argument("--not-played-days", type=int, help="leave out songs played in this many days")
    group.add_argument("--exclude", nargs="+", default=[], help="song numbers to leave out")
    group.add_argument("--include-hidden", action="store_true", help="include songs hidden from requests, e.g. intros and sound effects")
    group.add_argument("--prefer", choices=["fresh", "most-played", "rarely-played"], default="fresh", help="which come first; fresh is a random mix (default)")

    rules = argparse.ArgumentParser(add_help=False)
    group = rules.add_argument_group("mixing rules")
    group.add_argument("--key-rule", choices=["fuzzy", "harmonic", "off"], default="fuzzy", help="default: fuzzy")
    group.add_argument("--key-required", action="store_true", help="keys that don't match are a clash")
    group.add_argument("--key-shift", type=int, choices=[0, 1, 2], default=0, help="semitones a song can be moved to match (default: 0)")
    group.add_argument("--max-bpm-change", type=float, default=6.0, help="percent (default: 6)")
    group.add_argument("--no-half-time", dest="half_time", action="store_false", help="don't go between half and double time")
    group.add_argument("--max-artist-run", type=int, default=2, help="songs in a row by an artist, 0 for no limit (default: 2)")
    group.add_argument("--play-percent", type=int, default=65, help="how much of each song is played (default: 65)")
    group.add_argument("--play-seconds", type=int, help="the same time for every song instead")

    commands.add_parser("info", help="what's in the library: tags, playlists, BPMs").set_defaults(run=info)

    command = commands.add_parser("search", parents=[filters], help="find songs")
    command.add_argument("--limit", type=int, default=40, help="default: 40")
    command.set_defaults(run=search)

    command = commands.add_parser("show", help="a song's details and versions")
    command.add_argument("numbers", nargs="+")
    command.set_defaults(run=show)

    command = commands.add_parser("next", parents=[filters, rules], help="what mixes well after a song, or a set so far")
    command.add_argument("--after", nargs="+", required=True, help="the set so far, in order")
    command.add_argument("--count", type=int, default=5, help="default: 5")
    command.set_defaults(run=suggest)

    command = commands.add_parser("check", parents=[rules], help="check a finished setlist, and write it out to paste")
    command.add_argument("numbers", nargs="+", help="every song in order")
    command.add_argument("--minutes", type=int, help="how long it should be")
    command.add_argument("--songs", type=int, help="how many songs it should have")
    command.add_argument("--must", nargs="+", default=[], help="songs it must have")
    command.add_argument("--start", help="the song it should start with")
    command.add_argument("--end", help="the song it should end with")
    command.add_argument("--json", action="store_true", help="only the ratings, as JSON")
    command.set_defaults(run=check)

    return parser.parse_args()


if __name__ == "__main__":
    options = arguments()
    options.run(*load(options.library), options)
