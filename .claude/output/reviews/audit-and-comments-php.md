# audit-and-comments: review

Uncommitted changes of the branch `audit-and-comments` against `master` (9a067ce): 15 tracked files.

| # | Area | Severity | File:line | Problem | CWE | Recommendation |
|---|------|----------|-----------|---------|-----|----------------|
| 1 | Comments | INFO | `app/Repositories/QueueMessage/QueueMessageRepositoryInterface.php`, `claim()` and `markFailed()` | "if another process has it" names one reason of several. `claim()` also returns null when the message is not due yet or is already finished; `markFailed()` also returns false when another process has finished the message. The wording is that of the approved table, and the callers handle every case the same way. | - | Optional: `null if it is not due or is taken`, `false if another process has taken or finished it` |
| 2 | Dependencies | INFO | `composer.lock`, league/commonmark 2.12.2 | Published 2026-12-30 00:29 UTC, so it has had almost no public use. | - | Keep it, see below |

## Packages

- Compared as JSON, the lock differs from master only in egulias/email-validator, league/commonmark, nette/utils and predis/predis. No other top-level key changed, `composer.json` is unchanged.
- Sources and dist URLs are the same GitHub repositories as before, only the references changed.
- `vendor/composer/installed.json` has the same versions and dist references as the lock for all packages; `composer install --dry-run` has nothing to do.
- Not checked: the files in `vendor/` were not compared byte by byte with the GitHub archives, and the release pages of the other three packages and the advisory page were not opened. The command that did this was denied and was not retried another way.

### league/commonmark 2.12.2

It looks like a normal release:

- published by `colinodell`, who also published 2.11.3-2.12.1; Packagist and the lock point to the same commit `debac104e9`, "Prepare to release 2.12.2";
- 13 commits since 2.12.1; the last 8 were looked at, all have a verified signature and most refer to a pull request;
- the `src/` changes are small and match the changelog: link, footnote, front matter, table of contents and XML fixes. No `composer.json` change, no new network, file or process calls.

An older fixed version is not a more careful choice. The 2.12.0 notes name the advisory, but 2.12.0 is from 28 December and 2.12.1 from 29 December, so going back gains a day or two of public use and loses fixes, one of them about links blocked by `allow_unsafe_links`. The project has no Markdown rendering of its own in `app/`.

## Comments

- Tokens without comments and whitespace are the same as in master for 13 of 13 changed PHP files, with non-empty output for each. `docker-compose.yml` without comment lines is the same.
- Every row of the "Applies" table is in the diff, read by hand, and so are the four deletions the user chose.
- All 9 comments of "Already covered" are in place.
- The shortened comments were read against the code: none is false, finding 1 is the only incomplete one.

## Tests

No new tests and the skipped RED_TEAM_TESTS phase: agreed. The three changed test files have the same tokens as in master, so there is no new test to attack. No test runs predis (cache and sessions use `array`); a read of a missing key through the `redis` cache store on the running environment returned null without an error. The write round trip and `GET /api/csrf-cookie` from the plan were not repeated.

## Checks

| Check | Result |
|---|---|
| `make lint` | exit 0, PHPStan without errors |
| `make test` | exit 0, 234 tests, 927 assertions |
| `make openapi-check` | exit 0, `docs/openapi.json` unchanged |
| `composer audit --locked --abandoned=report` | exit 0, no advisories |
| `composer validate --strict` | exit 0 |
| `queue`, `reverb` | restarted, up; no errors in the last lines of the logs |

## Verdict: PASS WITH WARNINGS
