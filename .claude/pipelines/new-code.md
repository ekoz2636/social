---
name: "new-code"
description: "Full cycle of creating new code"
triggers: [new, add, create, feature, module, endpoint]
modes: [sequential, team]
capture: full
user_prompts: true
error_routing:
  test_fail: {max_retries: 2, action: stop}
  review_block: retry_current
phases:
  - id: 1
    name: ANALYSIS
    needs: []
    gate: review
    artifact: plans/{task-slug}-spec.md
  - id: 2
    name: ARCHITECTURE
    needs: [1]
    gate: review
    artifact: plans/{task-slug}.md
  - id: 3
    name: STORAGE
    needs: [2]
    condition: has_db
    gate: silent
  - id: 4
    name: CODE
    needs: [2]
    gate: silent
  - id: 5
    name: TESTS
    needs: [4]
    gate: silent
  - id: 6
    name: REVIEW
    needs: [5]
    gate: confirm
    artifact: reviews/{task-slug}-php.md
agents:
  analyst:
    phases: [1]
    input: [description, memory/facts.md, memory/decisions/, database/schema.sql]
    output: plans/{task-slug}-spec.md
  "php-architect":
    phases: [2]
    input: ["plans/{task-slug}-spec.md", skills/architecture/SKILL.md]
    output: plans/{task-slug}.md
  storage-architect:
    phases: [3]
    condition: has_db
    input: ["plans/{task-slug}.md", skills/storage/SKILL.md, database/schema.sql]
    output: migrations
  "php-developer":
    phases: [4]
    input: ["plans/{task-slug}.md", skills/code-style/SKILL.md]
    output: plans/{task-slug}-impl-php.md
    notify: "php-test-developer"
  "php-test-developer":
    phases: [5]
    after: "php-developer"
    input: ["plans/{task-slug}-impl-php.md", skills/testing/SKILL.md]
    output: plans/{task-slug}-tests-php.md
    notify: "php-reviewer"
  "php-reviewer":
    phases: [6]
    after: "php-test-developer"
    input: [git diff, skills/code-style/SKILL.md]
    output: reviews/{task-slug}-php.md
    notify: lead
    on_block:
      target: "php-developer"
      max_retries: 2
---

### [team]

# Phase 1: ANALYSIS
Agent(name="analyst")
  → SendMessage(to="main", summary="done + path to spec", message="done + path to spec")
Gate: review

# Phase 2: ARCHITECTURE
Agent(name="php-architect")
  → SendMessage(to="main", summary="done + path to plan", message="done + path to plan")
Gate: review

# Phase 3: STORAGE (if has_db)
# (if .claude/agents/storage-architect.md exists AND has_db)
Agent(name="storage-architect")
  → SendMessage(to="main", summary="done", message="done")
Gate: silent

# Phase 4-6: CODE → TESTS → REVIEW
Agent(name="php-developer")
Agent(name="php-test-developer")
Agent(name="php-reviewer")
  php-developer → SendMessage(to="php-test-developer", summary="done + impl path", message="done + impl path")
  php-test-developer → SendMessage(to="php-reviewer", summary="done + tests path", message="done + tests path")
  php-reviewer: BLOCK → SendMessage(to="php-developer", summary="fix + comments", message="fix + comments")
                   PASS → SendMessage(to="main", summary="verdict + review path", message="verdict + review path")
Gate: confirm

### [sequential]

Paths `plans/` and `reviews/` are relative to `.claude/output/`; `skills/`, `memory/`, `database/schema.sql` to `.claude/`; `database/migrations/` is a project directory.

# Phase 1: ANALYSIS
Agent(.claude/agents/analyst.md, subagent_type: "general-purpose"):
  Input: task description, memory/facts.md, memory/decisions/, database/schema.sql
  Output: .claude/output/plans/{task-slug}-spec.md
  Constraint: read-only
  Return: summary (scope, affected files, risks, path to the spec)
Gate: review

# Phase 2: ARCHITECTURE
Agent(.claude/agents/php-architect.md, subagent_type: "general-purpose"):
  Input: .claude/output/plans/{task-slug}-spec.md, skills/architecture/SKILL.md
  Output: .claude/output/plans/{task-slug}.md
  Constraint: read-only
  Return: summary (layers, decisions, whether a migration is needed, path to the plan)
Gate: review

# Phase 3: STORAGE (if has_db)
Agent(.claude/agents/storage-architect.md, subagent_type: "general-purpose"):
  Input: .claude/output/plans/{task-slug}.md, skills/storage/SKILL.md, database/schema.sql
  Output: a new file in database/migrations/; if the plan does not change the schema, create nothing
  Constraint: project-write (only database/migrations/)
  Return: summary (migrations or "schema unchanged")
Gate: silent

# Phase 4: CODE
Agent(.claude/agents/php-developer.md, subagent_type: "general-purpose"):
  Input: .claude/output/plans/{task-slug}.md, migrations from phase 3, skills/code-style/SKILL.md
  Output: code files + .claude/output/plans/{task-slug}-impl-php.md
  Constraint: project-write
  Return: summary (files, make lint status, what was done from the "After the code" list)
Gate: silent

# Phase 5: TESTS
Agent(.claude/agents/php-test-developer.md, subagent_type: "general-purpose"):
  Input: .claude/output/plans/{task-slug}-impl-php.md, skills/testing/SKILL.md
  Output: test files + .claude/output/plans/{task-slug}-tests-php.md
  Constraint: project-write (tests/, database/factories/)
  Return: summary (files, number of tests, make check result)
Gate: silent

# Phase 6: REVIEW
Agent(.claude/agents/php-reviewer.md, subagent_type: "general-purpose"):
  Input: git diff and new files, skills/code-style/SKILL.md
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
- In team mode php-developer starts after the STORAGE phase: code and tests depend on the migration.

After the code:
- a route, FormRequest, Resource or migration changed → `make openapi`, `docs/openapi.json` goes together with the code;
- new migration → `make test-db-install`; it is applied to the working database only with the user's consent;
- new queue → its name in `--queue` of the `queue` service in `docker-compose.yml`;
- jobs, broadcasting events or listeners changed → `docker-compose restart queue reverb`;
- before REVIEW → `make check` is green; otherwise it is `test_fail`.
