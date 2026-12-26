---
name: build-setlist
description: Builds a DJ setlist from a song library exported as JSON from LXST.admin, on this computer. Use when asked to build, plan or change a setlist or DJ set from an exported library (a songs-YYYY-MM-DD.json file), or to find songs in one that mix well together. Not for working on the setlist builder's code.
---

# Build a setlist

Turns a brief, e.g. "an hour of sunset afro house, must have Water", into a setlist that mixes well, from the DJ's own songs.

A script does the searching and the BPM and key maths. **Don't read the JSON file yourself**: it's too big. Don't work out keys or BPM changes yourself either. The script only reads the file, and the library has the DJ's play history in it, so don't send it, or anything from it, anywhere.

```bash
python3 .agents/skills/build-setlist/scripts/setlist.py LIBRARY COMMAND
```

Run it from the repo's root. `LIBRARY` is the path to the exported file, and goes before the command.

| Command                | What it does                                                          |
| ---------------------- | --------------------------------------------------------------------- |
| `info`                 | The tags, playlists and BPMs there are                                |
| `search`               | Finds songs that fit, one per line                                    |
| `show 123 456`         | A song's length, playlists and versions                               |
| `next --after 123 456` | Songs that mix well after the last one, given the set so far in order |
| `check 123 456 789`    | Rates every mix, says what's wrong, and writes the setlist out        |

Add `--help` after a command for all its options.

Songs are known by number. The script writes `#123`, but leave the `#` out when you give it one, as shells ignore what follows it. **Only use numbers the script has given you, and never make a song up.**

## Steps

1. **Find the file.** If you weren't given one, look for the newest `songs-*.json` in the Downloads folder and say which you're using. If there isn't one, ask the DJ to download it from the admin: DJ › Songs › Export.
2. **Read the brief.** Work out the options below. If there's no length, ask for it. Ask one question at a time, and only about what you can't work out: the defaults are fine for the rest.
3. **Run `info`** to see which tags and playlists exist. Only filter by those. If few songs have tags or energy, go by BPM, artists and what you know of the songs.
4. **Find the songs named in the brief** with `search --text "title artist"`. Say if one isn't in the library.
5. **Gather songs that suit the brief** with a few `search` calls. An hour is about 15 to 25 songs, as they aren't played end to end: fewer when they're long, e.g. extended house remixes. Look at 3 or more for each one the set needs.
6. **Put them in order.** Start with the first song, and use `next --after` with the whole set so far, and the same filters as your searches, to choose what follows. It says how long the set is so far, so stop when it's long enough. Think about the brief as well as the mix: how the energy builds, and which songs suit the moment. Two remixes of the same song are different songs to the script, so only use one of them. Work towards the must plays and last song a few songs ahead, so their BPM is in reach.
7. **Run `check`** with every song in order, the mixing rules, and what was asked for (`--minutes` or `--songs`, `--must`, `--start`, `--end`). Fix what it lists by swapping, moving or adding songs, and check again. If a problem can't be fixed after a few tries, keep the best version and say what's left.
8. **Show the DJ** the running order, the length and any mixes that need care, and change what they ask for.
9. **Finish with the code block** `check` writes at the end, copied exactly. Tell them to paste it into the setlist builder in the admin: DJ › Setlists › Build a set, then under "Use your own AI" choose "It isn't connected". "Keep the AI's order" keeps it as it is, and "Let the app order them" mixes it as well as it can.

## Options

These match the builder's, with the same defaults.

**Which songs**, for `search` and `next`:

| Option                        | For                                                                                                                          |
| ----------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| `--tag "Afro House"`          | A tag, once for each. `--tag-match all` needs every one, and `each-kind` needs one of each kind, e.g. a genre and a setting. |
| `--energy 3 4`                | Energy levels, 1 to 5                                                                                                        |
| `--bpm-min 118 --bpm-max 124` | A BPM range                                                                                                                  |
| `--artist "J. Cole"`          | An artist and their collaborations, once for each                                                                            |
| `--playlist "Weddings"`       | A playlist, once for each                                                                                                    |
| `--not-played-days 90`        | Leaves out songs played lately                                                                                               |
| `--exclude 12 34`             | Leaves out songs the DJ has ruled out. Use it on every call.                                                                 |
| `--prefer most-played`        | Crowd favourites first. `rarely-played` is the opposite, and `fresh`, the default, is a different mix each time.             |
| `--include-hidden`            | Includes intros, sound effects and the like. Only if asked for.                                                              |

**How it mixes**, for `next` and `check`. Give both the same ones:

| Option                | For                                                                                      |
| --------------------- | ---------------------------------------------------------------------------------------- |
| `--max-bpm-change 4`  | The biggest BPM change between songs, as a percentage (6)                                |
| `--key-rule harmonic` | Stricter key matching than `fuzzy`, the default. `off` ignores keys.                     |
| `--key-required`      | Counts keys that don't match as a clash                                                  |
| `--key-shift 1`       | Semitones a song can be moved to match, 0 to 2 (0)                                       |
| `--no-half-time`      | Stops 70 BPM going into 140, and back                                                    |
| `--max-artist-run 1`  | Songs in a row by the same artist, or 0 for no limit (2). Use 0 for a set of one artist. |
| `--play-percent 80`   | How much of each song is played (65)                                                     |
| `--play-seconds 60`   | The same time for every song instead                                                     |

Only change the mixing rules if the DJ says how they mix, e.g. "harmonic only" or "a minute of each".

## Reading the results

- **good** mixes as it is. **ok** needs care: half or double time, a key shift, or keys that clash. **clash** breaks a rule, so avoid it. **unknown** means a BPM or key is missing.
- "2 versions" means there's a choice, e.g. an intro edit. `show` lists them as `123/456`. Use that in place of `123` to choose one that suits the set better; otherwise leave it as `123`.
