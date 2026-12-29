---
name: "tests"
description: "Writes tests for existing code"
triggers: [tests, coverage, unit test, test]
modes: [sequential, team]
capture: partial
user_prompts: true
error_routing:
  test_fail: {max_retries: 2, action: stop}
  review_block: retry_current
phases:
  - id: 1
    name: ANALYZE
    needs: []
    gate: review
    artifact: plans/{task-slug}.md
  - id: 2
    name: GENERATE
    needs: [1]
    gate: silent
  - id: 3
    name: VERIFY
    needs: [2]
    gate: silent
  - id: 4
    name: RED_TEAM_TESTS
    needs: [3]
    gate: silent
    artifact: reviews/{task-slug}-redteam-tests.md
  - id: 5
    name: REVIEW
    needs: [4]
    gate: confirm
    artifact: reviews/{task-slug}-tests.md
agents:
  analyst:
    phases: [1]
    input: [target files, memory/facts.md]
    output: plans/{task-slug}.md
  "php-test-developer":
    phases: [2, 3]
    input: ["plans/{task-slug}.md", skills/testing/SKILL.md]
    output: test files
    notify: "red-team-tests"
  "red-team-tests":
    file: "red-team"
    phases: [4]
    after: "php-test-developer"
    input: [task text, git diff, "plans/{task-slug}.md"]
    output: reviews/{task-slug}-redteam-tests.md
    notify: "php-reviewer"
    on_block:
      target: "php-test-developer"
      max_retries: 2
  "php-reviewer":
    phases: [5]
    after: "red-team-tests"
    input: [git diff]
    output: reviews/{task-slug}-tests.md
    notify: lead
    on_block:
      target: "php-test-developer"
      max_retries: 2
---

### [team]

# Phase 1: ANALYZE
Agent(name="analyst")
  → SendMessage(to="main", summary="done", message="done")
Gate: review

# Phase 2-5: GENERATE + VERIFY → RED_TEAM_TESTS → REVIEW
Agent(name="php-test-developer")
Agent(name="red-team-tests")  # .claude/agents/red-team.md, mode: tests
Agent(name="php-reviewer")
  php-test-developer → SendMessage(to="red-team-tests", summary="done", message="done")
  red-team-tests: BLOCK → SendMessage(to="php-test-developer", summary="fix the tests", message="table + report path")
                     PASS → SendMessage(to="php-reviewer", summary="tests checked", message="report path")
  php-reviewer: BLOCK → SendMessage(to="php-test-developer", summary="fix", message="fix")
                   PASS → SendMessage(to="main", summary="verdict", message="verdict")
Gate: confirm

### [sequential]

Paths `plans/` and `reviews/` are relative to `.claude/output/`; `skills/`, `memory/`, `database/schema.sql` to `.claude/`; `database/migrations/` is a project directory.

# Phase 1: ANALYZE
Agent(.claude/agents/analyst.md, subagent_type: "general-purpose"):
  Input: target files, memory/facts.md
  Output: .claude/output/plans/{task-slug}.md
  Constraint: read-only
  Return: summary (what is already covered, list of missing scenarios, path to the plan)
Gate: review

# Phase 2: GENERATE
Agent(.claude/agents/php-test-developer.md, subagent_type: "general-purpose"):
  Input: .claude/output/plans/{task-slug}.md, skills/testing/SKILL.md
  Output: test files
  Constraint: project-write (tests/, database/factories/)
  Return: summary (files, number of tests)
Gate: silent

# Phase 3: VERIFY
Agent(.claude/agents/php-test-developer.md, subagent_type: "general-purpose"):
  Input: test files from phase 2
  Output: fixed test files
  Constraint: project-write (tests/, database/factories/)
  Return: summary (result of running the new files and make check)
Gate: silent

# Phase 4: RED_TEAM_TESTS
Agent(.claude/agents/red-team.md, subagent_type: "general-purpose"):
  Mode: tests
  Input: full text of the task, git diff and new files, .claude/output/plans/{task-slug}.md
  Output: .claude/output/reviews/{task-slug}-redteam-tests.md
  Constraint: read-only
  Return: summary (verdict, cases to delete, merge and add, path to the report)
On BLOCK: php-test-developer deletes, merges and adds cases by the table and runs the tests → red-team again (at most 2 times)
Gate: silent

# Phase 5: REVIEW
Agent(.claude/agents/php-reviewer.md, subagent_type: "general-purpose"):
  Input: git diff and new files
  Output: .claude/output/reviews/{task-slug}-tests.md
  Constraint: read-only
  Return: summary (verdict, number of findings, path to the report)
On BLOCK: php-test-developer fixes → php-reviewer again (at most 2 times)
Gate: confirm

### Project requirements (both modes)

- PHP exists only in the `app` service: run commands as `make …` or `docker-compose exec -T -e XDEBUG_MODE=off app …`, not on the host.
- Run agents in the project's main working tree, without worktree isolation: containers see only that tree; `make` and `docker-compose` must not be run from `.worktrees/*`.
- `elasticsearch:createIndex`, `migrate:fresh`, `db:seed` are prohibited on the working database.
- Scope is this repository only; do not touch `../social-frontend`, the boundary is `docs/openapi.json`.
- `db` and `elasticsearch` must be running; `make test-db-install` prepares the `social_test` database and the `messages_test` index.
- One file: `docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit tests/Feature/Api/DialogTest.php`.
- A bug in `app/` found by a test is not fixed here: tell the user and suggest fix-code.
