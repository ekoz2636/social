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
    gate: silent
    artifact: plans/{task-slug}.md
  - id: 3
    name: RED_TEAM_PLAN
    needs: [2]
    gate: review
    artifact: ["plans/{task-slug}.md", "reviews/{task-slug}-redteam-plan.md"]
  - id: 4
    name: STORAGE
    needs: [3]
    condition: has_db
    gate: silent
  - id: 5
    name: CODE
    needs: [3]
    gate: silent
  - id: 6
    name: TESTS
    needs: [5]
    gate: silent
  - id: 7
    name: RED_TEAM_TESTS
    needs: [6]
    gate: silent
    artifact: reviews/{task-slug}-redteam-tests.md
  - id: 8
    name: REVIEW
    needs: [7]
    gate: confirm
    artifact: reviews/{task-slug}-php.md
  - id: 9
    name: API_DOCS
    needs: [8]
    condition: has_api_endpoints
    gate: silent
  - id: 10
    name: QA_DOCS
    needs: [9]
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
  "red-team-plan":
    file: "red-team"
    phases: [3]
    after: "php-architect"
    input: [task text, "plans/{task-slug}-spec.md", "plans/{task-slug}.md"]
    output: reviews/{task-slug}-redteam-plan.md
    notify: lead
    on_block:
      target: "php-architect"
      max_retries: 2
  storage-architect:
    phases: [4]
    condition: has_db
    input: ["plans/{task-slug}.md", skills/storage/SKILL.md, database/schema.sql]
    output: migrations
  "php-developer":
    phases: [5, 9]
    input: ["plans/{task-slug}.md", skills/code-style/SKILL.md]
    output: plans/{task-slug}-impl-php.md
    notify: "php-test-developer"
  "php-test-developer":
    phases: [6]
    after: "php-developer"
    input: ["plans/{task-slug}-impl-php.md", skills/testing/SKILL.md]
    output: plans/{task-slug}-tests-php.md
    notify: "red-team-tests"
  "red-team-tests":
    file: "red-team"
    phases: [7]
    after: "php-test-developer"
    input: [task text, git diff, "plans/{task-slug}.md"]
    output: reviews/{task-slug}-redteam-tests.md
    notify: "php-reviewer"
    on_block:
      target: "php-test-developer"
      max_retries: 2
  "php-reviewer":
    phases: [8]
    after: "red-team-tests"
    input: [git diff, skills/code-style/SKILL.md]
    output: reviews/{task-slug}-php.md
    notify: lead
    on_block:
      target: "php-developer"
      max_retries: 2
  qa-engineer:
    phases: [10]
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
Gate: silent

# Phase 3: RED_TEAM_PLAN
Agent(name="red-team-plan")  # .claude/agents/red-team.md, mode: plan
  red-team-plan: BLOCK → SendMessage(to="php-architect", summary="fix the plan", message="findings + report path")
                    PASS → SendMessage(to="main", summary="verdict + report path", message="verdict + report path")
  php-architect: fixed → SendMessage(to="red-team-plan", summary="plan fixed", message="plan fixed")
Gate: review (the plan, the remaining findings and the questions)

# Phase 4: STORAGE (if has_db)
Agent(name="storage-architect")
  → SendMessage(to="main", summary="done", message="done")
Gate: silent

# Phase 5-8: CODE → TESTS → RED_TEAM_TESTS → REVIEW
Agent(name="php-developer")
Agent(name="php-test-developer")
Agent(name="red-team-tests")  # .claude/agents/red-team.md, mode: tests
Agent(name="php-reviewer")
  php-developer → SendMessage(to="php-test-developer", summary="done + impl path", message="done + impl path")
  php-test-developer → SendMessage(to="red-team-tests", summary="done + tests path", message="done + tests path")
  red-team-tests: BLOCK → SendMessage(to="php-test-developer", summary="fix the tests", message="table + report path")
                     PASS → SendMessage(to="php-reviewer", summary="tests checked", message="tests path + report path")
  php-reviewer: BLOCK → SendMessage(to="php-developer", summary="fix + comments", message="fix + comments")
                   PASS → SendMessage(to="main", summary="verdict + review path", message="verdict + review path")
Gate: confirm

# Phase 9: API_DOCS (if has_api_endpoints, reuse php-developer)
# php-developer is reused from Phase 5 via SendMessage — the context is kept
  Lead → SendMessage(to="php-developer", summary="Phase 9: API_DOCS", message="Phase 9: API_DOCS. Generate the contracts.")
  php-developer → SendMessage(to="main", summary="done + contracts path", message="done + contracts path")
Gate: silent

# Phase 10: QA_DOCS (if has_api_endpoints)
# Lead spawns qa-engineer after the Phase 9 gate:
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
Gate: silent

# Phase 3: RED_TEAM_PLAN
Agent(.claude/agents/red-team.md, subagent_type: "general-purpose"):
  Mode: plan
  Input: full text of the task with the user's answers and exclusions, .claude/output/plans/{task-slug}-spec.md, .claude/output/plans/{task-slug}.md
  Output: .claude/output/reviews/{task-slug}-redteam-plan.md
  Constraint: read-only
  Return: summary (verdict, findings with rule ids, questions for the user, path to the report)
On BLOCK: php-architect fixes the plan by the findings → red-team again (at most 2 times)
Gate: review (the plan, the remaining findings and the questions)

# Phase 4: STORAGE (if has_db)
Agent(.claude/agents/storage-architect.md, subagent_type: "general-purpose"):
  Input: .claude/output/plans/{task-slug}.md, skills/storage/SKILL.md, database/schema.sql
  Output: a new file in database/migrations/; if the plan does not change the schema, create nothing
  Constraint: project-write (only database/migrations/)
  Return: summary (migrations or "schema unchanged")
Gate: silent

# Phase 5: CODE
Agent(.claude/agents/php-developer.md, subagent_type: "general-purpose"):
  Input: .claude/output/plans/{task-slug}.md, migrations from phase 4, skills/code-style/SKILL.md
  Output: code files + .claude/output/plans/{task-slug}-impl-php.md
  Constraint: project-write
  Return: summary (files, make lint status, what was done from the "After the code" list)
Gate: silent

# Phase 6: TESTS
Agent(.claude/agents/php-test-developer.md, subagent_type: "general-purpose"):
  Input: .claude/output/plans/{task-slug}-impl-php.md, skills/testing/SKILL.md
  Output: test files + .claude/output/plans/{task-slug}-tests-php.md
  Constraint: project-write (tests/, database/factories/)
  Return: summary (files, number of tests, make check result)
Gate: silent

# Phase 7: RED_TEAM_TESTS
Agent(.claude/agents/red-team.md, subagent_type: "general-purpose"):
  Mode: tests
  Input: full text of the task with the user's answers and exclusions, git diff and new files, .claude/output/plans/{task-slug}.md
  Output: .claude/output/reviews/{task-slug}-redteam-tests.md
  Constraint: read-only
  Return: summary (verdict, cases to delete, merge and add, path to the report)
On BLOCK: php-test-developer deletes, merges and adds cases by the table and runs the tests → red-team again (at most 2 times)
Gate: silent

# Phase 8: REVIEW
Agent(.claude/agents/php-reviewer.md, subagent_type: "general-purpose"):
  Input: git diff and new files, skills/code-style/SKILL.md
  Output: .claude/output/reviews/{task-slug}-php.md
  Constraint: read-only
  Return: summary (verdict, number of findings, path to the report)
On BLOCK: php-developer fixes → php-reviewer again (at most 2 times)
Gate: confirm

# Phase 9: API_DOCS (if has_api_endpoints)
Agent(.claude/agents/php-developer.md, subagent_type: "general-purpose"):
  Input: routes/api.php, affected FormRequest, Resources, controllers, docs/openapi.json
  Output: .claude/output/contracts/{module}.md
  Constraint: read-only (do not change project code)
  Return: summary (endpoints, mismatches with the schema, path to the contract)
Gate: silent

# Phase 10: QA_DOCS (if has_api_endpoints)
Agent(.claude/agents/qa-engineer.md, subagent_type: "general-purpose"):
  Input: .claude/output/contracts/{module}.md, source code
  Output: .claude/output/qa/{module}-checklist.md, {module}-postman.json, {module}-smoke.md
  Constraint: read-only (writes only to .claude/output/qa/)
  Return: summary (number of cases, coverage, paths)
Gate: silent

### Project requirements (both modes)

- Conditions: `has_db` — yes (PostgreSQL). `has_api_endpoints` — yes if the task changes or adds endpoints in `routes/api.php`; otherwise phases 9–10 are skipped.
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
