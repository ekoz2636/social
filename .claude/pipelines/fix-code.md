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
    gate: silent
    artifact: plans/{task-slug}.md
  - id: 2
    name: RED_TEAM_PLAN
    needs: [1]
    gate: review
    artifact: ["plans/{task-slug}.md", "reviews/{task-slug}-redteam-plan.md"]
  - id: 3
    name: FIX
    needs: [2]
    gate: silent
  - id: 4
    name: TESTS
    needs: [3]
    gate: silent
  - id: 5
    name: RED_TEAM_TESTS
    needs: [4]
    gate: silent
    artifact: reviews/{task-slug}-redteam-tests.md
  - id: 6
    name: REVIEW
    needs: [5]
    gate: confirm
    artifact: reviews/{task-slug}-php.md
agents:
  analyst:
    phases: [1]
    input: [description, memory/facts.md, memory/issues.md]
    output: plans/{task-slug}.md
  "red-team-plan":
    file: "red-team"
    phases: [2]
    after: "analyst"
    input: [bug description, "plans/{task-slug}.md"]
    output: reviews/{task-slug}-redteam-plan.md
    notify: lead
    on_block:
      target: "analyst"
      max_retries: 2
  "php-developer":
    phases: [3]
    input: ["plans/{task-slug}.md"]
    output: fixed files
    notify: "php-test-developer"
  "php-test-developer":
    phases: [4]
    after: "php-developer"
    input: [fixed files, bug description]
    output: regression test
    notify: "red-team-tests"
  "red-team-tests":
    file: "red-team"
    phases: [5]
    after: "php-test-developer"
    input: [bug description, git diff, "plans/{task-slug}.md"]
    output: reviews/{task-slug}-redteam-tests.md
    notify: "php-reviewer"
    on_block:
      target: "php-test-developer"
      max_retries: 2
  "php-reviewer":
    phases: [6]
    after: "red-team-tests"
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
Gate: silent

# Phase 2: RED_TEAM_PLAN
Agent(name="red-team-plan")  # .claude/agents/red-team.md, mode: plan
  red-team-plan: BLOCK → SendMessage(to="analyst", summary="fix the plan", message="findings + report path")
                    PASS → SendMessage(to="main", summary="verdict + report path", message="verdict + report path")
  analyst: fixed → SendMessage(to="red-team-plan", summary="plan fixed", message="plan fixed")
Gate: review (the plan, the remaining findings and the questions)

# Phase 3-6: FIX → TESTS → RED_TEAM_TESTS → REVIEW
Agent(name="php-developer")
Agent(name="php-test-developer")
Agent(name="red-team-tests")  # .claude/agents/red-team.md, mode: tests
Agent(name="php-reviewer")
  php-developer → SendMessage(to="php-test-developer", summary="done", message="done")
  php-test-developer → SendMessage(to="red-team-tests", summary="done", message="done")
  red-team-tests: BLOCK → SendMessage(to="php-test-developer", summary="fix the tests", message="table + report path")
                     PASS → SendMessage(to="php-reviewer", summary="tests checked", message="report path")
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
Gate: silent

# Phase 2: RED_TEAM_PLAN
Agent(.claude/agents/red-team.md, subagent_type: "general-purpose"):
  Mode: plan
  Input: bug description with the user's answers, .claude/output/plans/{task-slug}.md
  Output: .claude/output/reviews/{task-slug}-redteam-plan.md
  Constraint: read-only
  Return: summary (verdict, findings with rule ids, questions for the user, path to the report)
On BLOCK: analyst fixes the plan by the findings → red-team again (at most 2 times)
Gate: review (the diagnosis, the remaining findings and the questions)

# Phase 3: FIX
Agent(.claude/agents/php-developer.md, subagent_type: "general-purpose"):
  Input: .claude/output/plans/{task-slug}.md
  Output: fixed code files
  Constraint: project-write
  Return: summary (files, essence of the fix, make lint status)
Gate: silent

# Phase 4: TESTS
Agent(.claude/agents/php-test-developer.md, subagent_type: "general-purpose"):
  Input: fixed files, bug description
  Output: a regression test that fails without the fix
  Constraint: project-write (tests/, database/factories/)
  Return: summary (test file, make check result)
Gate: silent

# Phase 5: RED_TEAM_TESTS
Agent(.claude/agents/red-team.md, subagent_type: "general-purpose"):
  Mode: tests
  Input: bug description, git diff and new files, .claude/output/plans/{task-slug}.md
  Output: .claude/output/reviews/{task-slug}-redteam-tests.md
  Constraint: read-only
  Return: summary (verdict, cases to delete, merge and add, path to the report)
On BLOCK: php-test-developer deletes, merges and adds cases by the table and runs the tests → red-team again (at most 2 times)
Gate: silent

# Phase 6: REVIEW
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
