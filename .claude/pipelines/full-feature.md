---
name: "full-feature"
description: "Full feature cycle: code + API docs + QA docs"
triggers: [full cycle, full feature, from start to finish]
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
  - id: 7
    name: API_DOCS
    needs: [6]
    condition: has_api_endpoints
    gate: silent
  - id: 8
    name: QA_DOCS
    needs: [7]
    condition: has_api_endpoints
    gate: silent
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
    phases: [4, 7]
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
  qa-engineer:
    phases: [8]
    condition: has_api_endpoints
    input: ["contracts/{module}.md", source code]
    output: qa/{module}-checklist.md
---

### [team]

# Phase 1: ANALYSIS
Agent(name="analyst")
  → SendMessage(to="main", summary="done + spec path", message="done + spec path")
Gate: review

# Phase 2: ARCHITECTURE
Agent(name="php-architect")
  → SendMessage(to="main", summary="done + plan path", message="done + plan path")
Gate: review

# Phase 3: STORAGE (if has_db)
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

# Phase 7: API_DOCS (if has_api_endpoints, reuse php-developer)
# php-developer is reused from Phase 4 via SendMessage — the context is kept
  Lead → SendMessage(to="php-developer", summary="Phase 7: API_DOCS", message="Phase 7: API_DOCS. Generate the contracts.")
  php-developer → SendMessage(to="main", summary="done + contracts path", message="done + contracts path")
Gate: silent

# Phase 8: QA_DOCS (if has_api_endpoints)
# Lead spawns qa-engineer after the Phase 7 gate:
Agent(name="qa-engineer")
  → SendMessage(to="main", summary="done + checklist path", message="done + checklist path")
Gate: silent

### [sequential]

Paths `plans/`, `reviews/`, `contracts/`, `qa/` are relative to `.claude/output/`; `skills/`, `memory/`, `database/schema.sql` to `.claude/`; `database/migrations/` is a project directory.

# Phase 1: ANALYSIS
Agent(.claude/agents/analyst.md, subagent_type: "general-purpose"):
  Input: task description, memory/facts.md, memory/decisions/, database/schema.sql
  Output: .claude/output/plans/{task-slug}-spec.md
  Constraint: read-only
  Return: summary (scope, affected files, risks, open questions, path to the spec)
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

# Phase 7: API_DOCS (if has_api_endpoints)
Agent(.claude/agents/php-developer.md, subagent_type: "general-purpose"):
  Input: routes/api.php, affected FormRequest, Resources, controllers, docs/openapi.json
  Output: .claude/output/contracts/{module}.md
  Constraint: read-only (do not change project code)
  Return: summary (endpoints, mismatches with the schema, path to the contract)
Gate: silent

# Phase 8: QA_DOCS (if has_api_endpoints)
Agent(.claude/agents/qa-engineer.md, subagent_type: "general-purpose"):
  Input: .claude/output/contracts/{module}.md, source code
  Output: .claude/output/qa/{module}-checklist.md, {module}-postman.json, {module}-smoke.md
  Constraint: read-only (writes only to .claude/output/qa/)
  Return: summary (number of cases, coverage, paths)
Gate: silent

### Project requirements (both modes)

- Conditions: `has_db` — yes (PostgreSQL). `has_api_endpoints` — yes if the task changes or adds endpoints in `routes/api.php`; otherwise phases 7–8 are skipped.
- PHP exists only in the `app` service: run commands as `make …` or `docker-compose exec -T -e XDEBUG_MODE=off app …`, not on the host.
- Run agents in the project's main working tree, without worktree isolation: containers see only that tree; `make` and `docker-compose` must not be run from `.worktrees/*`.
- Commands that affect working data (`make db-install`, `make project-install`, `db:seed`, `migrate:fresh`, `elasticsearch:createIndex`, `make e2e-reset`) — only at the user's explicit request.
- Scope is this repository only; do not touch `../social-frontend`, the boundary is `docs/openapi.json`.
- In team mode php-developer starts after the STORAGE phase.

After the code:
- a route, FormRequest, Resource or migration changed → `make openapi`, `docs/openapi.json` goes together with the code;
- new migration → `make test-db-install`; it is applied to the working database only with the user's consent;
- new queue → its name in `--queue` of the `queue` service in `docker-compose.yml`;
- jobs, broadcasting events or listeners changed → `docker-compose restart queue reverb`;
- before REVIEW → `make check` is green; otherwise it is `test_fail`.
