# Rules registry

Rules with an id, so that `red-team` and `php-reviewer` can cite them. A rule is here only if it is not already in `CLAUDE.md` or a skill: those are cited by file and section.

| File | About |
|------|-------|
| `php/code.yaml` | simplicity, layers, comments |
| `php/data.yaml` | access, queries, migrations |
| `php/async.yaml` | queues and logs |
| `php/tests.yaml` | which tests to write and how |

- Shape: `id`, `ask` (the question to check), `rule`, `severity` (`block` or `warn`), optional `except`.
- At most 10 rules per file; beyond that, split by aspect.
- A rule describes the current state. No history, dates or "used to be": that is what git is for.
- Rules apply to new and changed code. Existing code that differs is not a finding.
- On a conflict `CLAUDE.md` wins; report the conflict to the user.
