---
name: "fix-code"
description: "Diagnoses and fixes a bug"
triggers: [bug, error, fix, does not work, broken, regression]
modes: [sequential, team]
capture: partial
user_prompts: true
error_routing:
  test_fail: {max_retries: 2, action: stop}
  review_block: retry_current
phases:
  - id: 1
    name: DIAGNOSIS
    needs: []
    gate: review
    artifact: plans/{task-slug}.md
  - id: 2
    name: FIX
    needs: [1]
    gate: silent
  - id: 3
    name: TESTS
    needs: [2]
    gate: silent
  - id: 4
    name: REVIEW
    needs: [3]
    gate: confirm
    artifact: reviews/{task-slug}-php.md
agents:
  analyst:
    phases: [1]
    input: [description, memory/facts.md, memory/issues.md]
    output: plans/{task-slug}.md
  "php-developer":
    phases: [2]
    input: ["plans/{task-slug}.md"]
    output: fixed files
    notify: "php-test-developer"
  "php-test-developer":
    phases: [3]
    after: "php-developer"
    input: [fixed files, bug description]
    output: regression test
    notify: "php-reviewer"
  "php-reviewer":
    phases: [4]
    after: "php-test-developer"
    input: [git diff]
    output: reviews/{task-slug}-php.md
    notify: lead
    on_block:
      target: "php-developer"
      max_retries: 2
---

### [team]

# Phase 1: DIAGNOSIS
Agent(name="analyst")
  → SendMessage(to="main", summary="done + diagnosis path", message="done + diagnosis path")
Gate: review

# Phase 2-4: FIX → TESTS → REVIEW
Agent(name="php-developer")
Agent(name="php-test-developer")
Agent(name="php-reviewer")
  php-developer → SendMessage(to="php-test-developer", summary="done", message="done")
  php-test-developer → SendMessage(to="php-reviewer", summary="done", message="done")
  php-reviewer: BLOCK → SendMessage(to="php-developer", summary="fix + comments", message="fix + comments")
                   PASS → SendMessage(to="main", summary="verdict", message="verdict")
Gate: confirm

### [sequential]

Paths `plans/` and `reviews/` are relative to `.claude/output/`; `skills/`, `memory/`, `database/schema.sql` to `.claude/`; `database/migrations/` is a project directory.

# Phase 1: DIAGNOSIS
Agent(.claude/agents/analyst.md, subagent_type: "general-purpose"):
  Input: bug description, memory/facts.md, memory/issues.md
  Output: .claude/output/plans/{task-slug}.md
  Constraint: read-only
  Return: summary (cause with file and line, fix plan, path to the diagnosis)
Gate: review

# Phase 2: FIX
Agent(.claude/agents/php-developer.md, subagent_type: "general-purpose"):
  Input: .claude/output/plans/{task-slug}.md
  Output: fixed code files
  Constraint: project-write
  Return: summary (files, essence of the fix, make lint status)
Gate: silent

# Phase 3: TESTS
Agent(.claude/agents/php-test-developer.md, subagent_type: "general-purpose"):
  Input: fixed files, bug description
  Output: a regression test that fails without the fix
  Constraint: project-write (tests/, database/factories/)
  Return: summary (test file, make check result)
Gate: silent

# Phase 4: REVIEW
Agent(.claude/agents/php-reviewer.md, subagent_type: "general-purpose"):
  Input: git diff and new files
  Output: .claude/output/reviews/{task-slug}-php.md
  Constraint: read-only
  Return: summary (verdict, number of findings, path to the report)
On BLOCK: php-developer fixes → php-reviewer again (at most 2 times)
Gate: confirm

### Project requirements (both modes)

- PHP exists only in the `app` service: run commands as `make …` or `docker-compose exec -T -e XDEBUG_MODE=off app …`, not on the host.
- Run agents in the project's main working tree, without worktree isolation: containers see only that tree; `make` and `docker-compose` must not be run from `.worktrees/*`.
- `elasticsearch:createIndex`, `migrate:fresh`, `db:seed` are prohibited on the working database.
- Scope is this repository only; do not touch `../social-frontend`, the boundary is `docs/openapi.json`.
- Diagnosis does not change working data: only read code and logs and run `SELECT`.

After the fix:
- a route, FormRequest, Resource or migration changed → `make openapi`; new migration → `make test-db-install`;
- jobs, broadcasting events or listeners changed → `docker-compose restart queue reverb`;
- before REVIEW → `make check` is green; otherwise it is `test_fail`.
