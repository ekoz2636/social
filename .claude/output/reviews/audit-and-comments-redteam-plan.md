# audit-and-comments: attack on the plan

| # | Severity | Place in the plan | Problem | Rule | Proof | How to fix |
|---|---|---|---|---|---|---|
| 1 | warn | Part 2, Proof, step 1 | The token comparison prints `same` when the container command fails: both substitutions are empty and equal. The main proof of "no behaviour change" can be green without checking anything. | `tests.strict-assert` | The same `[ "$(…)" = "$(…)" ]` with a failing command in place of `run` printed `same`. | Require a non-empty result: `a=$(git show "master:$f" \| run); b=$(run < "$f"); [ -n "$a" ] && [ "$a" = "$b" ] && echo "same $f" \|\| echo "DIFF $f"`. Also check that the number of lines equals the number of changed PHP files. |

## Checked, no findings

- `composer audit --locked` reports the 5 advisories of the plan in the same 4 packages; every target version is outside the affected range.
- `composer show -a` lists all four target versions. Their PHP requirements allow 8.5, and `^4.0`, `^2.8.1`, `^4.0`, `^3.0` of the dependents allow them. The dry run of the plan was not repeated (`composer update` is forbidden for this phase).
- The `Cache` alias works in tinker; `/api/csrf-cookie` exists; the default cache and session drivers are redis.
- Every hunk of `30cd07d` was compared by reading with the three tables: each one is in "Applies", "Already covered" or "Obsolete". The "current" texts are those of master.
- The obsolete code (`trashed()`, `outboxErrors()`, `ShouldBeUnique`, `$isWaiting`) was searched for in `app/` and `tests/`.
- No new class, method, parameter, endpoint or migration; no contract change.

## Questions

1. The plan deletes four comments with a non-obvious reason, because `30cd07d` did (its "Risks"): `Queue::fake()` in `BrokerQueue::push()`, "nobody has tried to send the rest" in `PublishService::publish()`, "the same connection" and "the third insert" in `MessageSentTest`. Delete them as in the commit, or keep them as one-line comments? The default of the plan is to delete.

## Verdict: PASS WITH WARNINGS
