---
name: "review"
description: "Reviews existing code"
triggers: [review, check, look at the code]
modes: [sequential]
capture: review
user_prompts: true
error_routing:
  agent_error: stop
phases:
  - id: 1
    name: REVIEW
    needs: []
    gate: silent
  - id: 2
    name: REPORT
    needs: [1]
    gate: confirm
    artifact: reviews/{task-slug}-report.md
    agent: lead
agents:
  "php-reviewer":
    phases: [1]
    input: [diff/files, skills/code-style/SKILL.md]
    output: reviews/{task-slug}-php.md
---


### [sequential]

Paths `plans/` and `reviews/` are relative to `.claude/output/`; `skills/`, `memory/`, `database/schema.sql` to `.claude/`; `database/migrations/` is a project directory.

# Phase 1: REVIEW
Agent(.claude/agents/php-reviewer.md, subagent_type: "general-purpose"):
  Input: diff or the specified files, skills/code-style/SKILL.md
  Output: .claude/output/reviews/{task-slug}-php.md
  Constraint: read-only
  Return: summary (verdict, number of findings by severity, path to the report)
Gate: silent

# Phase 2: REPORT (lead inline)
1. Read .claude/output/reviews/{task-slug}-php.md
2. Write a digest to .claude/output/reviews/{task-slug}-report.md: verdict, BLOCK and WARN findings with file and line, what was verified by running and what only by reading
3. Do not fix the code: fixes are a separate task via /pipeline
Gate: confirm

### Project requirements

- PHP exists only in the `app` service: run commands as `make …` or `docker-compose exec -T -e XDEBUG_MODE=off app …`, not on the host.
- Run agents in the project's main working tree, without worktree isolation: containers see only that tree; `make` and `docker-compose` must not be run from `.worktrees/*`.
- `elasticsearch:createIndex`, `migrate:fresh`, `db:seed` are prohibited on the working database.
- Scope is this repository only; do not touch `../social-frontend`, the boundary is `docs/openapi.json`.
- The reviewer runs only checks that do not change files: `make lint`, `make test`, `make openapi-check`, `make check`.
