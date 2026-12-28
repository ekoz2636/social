---
name: "brainstorm"
description: "Brainstorming: analyzes an idea from several angles"
triggers: [let's discuss, idea, brainstorm, what is the best way, options, approach, think through, suggest]
modes: [sequential, team]
capture: partial
user_prompts: true
phases:
  - id: 1
    name: FRAME
    needs: []
    gate: review
    artifact: plans/{task-slug}-frame.md
  - id: 2
    name: PERSPECTIVES
    needs: [1]
    gate: review
    artifact: plans/{task-slug}-options.md
  - id: 3
    name: DECISION
    needs: [2]
    gate: confirm
    agent: lead
agents:
  analyst:
    phases: [1, 2]
    input: [description, memory/facts.md, memory/decisions/]
    output: plans/{task-slug}-frame.md
  "php-architect":
    phases: [2]
    after: [analyst, storage-architect, devops]
    input: ["plans/{task-slug}-frame.md"]
    output: plans/{task-slug}-options.md
    notify: lead
  storage-architect:
    phases: [2]
    condition: has_storage
    input: ["plans/{task-slug}-frame.md"]
    notify: "php-architect"
  devops:
    phases: [2]
    condition: has_devops_agent
    input: ["plans/{task-slug}-frame.md"]
    notify: "php-architect"
---

### [team]

# Phase 1: FRAME
Agent(name="analyst")
  → SendMessage(to="main", summary="done + frame path", message="done + frame path")
Gate: review
# analyst is reused in Phase 2 via SendMessage — the context is kept

# Phase 2: PERSPECTIVES (parallel)
SendMessage(to="analyst", summary="phase 2 perspectives", message="Phase 2: PERSPECTIVES — give your perspective on the frame, send the result to php-architect")  # reuse from Phase 1
# (if .claude/agents/storage-architect.md exists AND has_storage)
Agent(name="storage-architect")
# (if .claude/agents/devops.md exists)
Agent(name="devops")
Agent(name="php-architect")
  # after chain: architect waits ONLY for spawned agents.
  # If storage-architect/devops are not spawned (condition=false), they are skipped in the after list.
  analyst → SendMessage(to="php-architect", summary="perspective", message="perspective")
  storage-architect (if spawned) → SendMessage(to="php-architect", summary="perspective", message="perspective")
  devops (if spawned) → SendMessage(to="php-architect", summary="perspective", message="perspective")
  php-architect: consolidate all received perspectives → SendMessage(to="main", summary="options path", message="options path")
Gate: review

# Phase 3: DECISION (lead inline)
# Lead consolidates the results and forms the final decision
Gate: confirm

### [sequential]

# Phase 1: FRAME
Agent(.claude/agents/analyst.md, subagent_type: "general-purpose"):
  Input: idea description, .claude/memory/facts.md, .claude/memory/decisions/
  Output: .claude/output/plans/{task-slug}-frame.md
  Constraint: read-only
  Return: summary (problem, constraints, selection criteria, open questions)
Gate: review

# Phase 2: PERSPECTIVES
First three perspectives in parallel (`||`), then the architect consolidates them.

Agent(.claude/agents/analyst.md, subagent_type: "general-purpose"):
  Input: .claude/output/plans/{task-slug}-frame.md
  Output: .claude/output/plans/{task-slug}-persp-analyst.md
  Constraint: read-only
  Return: summary (benefit, scope, risks, path)
||
Agent(.claude/agents/storage-architect.md, subagent_type: "general-purpose"):
  Input: .claude/output/plans/{task-slug}-frame.md, .claude/skills/storage/SKILL.md
  Output: .claude/output/plans/{task-slug}-persp-storage.md
  Constraint: read-only (do not create migrations)
  Return: summary (impact on the schema, index, queues, path)
||
Agent(.claude/agents/devops.md, subagent_type: "general-purpose"):
  Input: .claude/output/plans/{task-slug}-frame.md
  Output: .claude/output/plans/{task-slug}-persp-devops.md
  Constraint: read-only
  Return: summary (impact on the environment and CI, path)

Agent(.claude/agents/php-architect.md, subagent_type: "general-purpose"):
  Input: .claude/output/plans/{task-slug}-frame.md and all .claude/output/plans/{task-slug}-persp-*.md
  Output: .claude/output/plans/{task-slug}-options.md
  Constraint: read-only (these are options, not an implementation plan: do not record decisions)
  Return: summary (2–3 options with pros and cons, recommendation, path)
Gate: review

# Phase 3: DECISION (lead, inline)
Read `{task-slug}-options.md`, state the final decision and the next step (which pipeline to run).
Gate: confirm

### Project requirements

- Conditions: `has_storage` — yes (PostgreSQL, Redis, RabbitMQ, Elasticsearch), `has_devops_agent` — yes.
- Code is not changed in any phase.
- Options must not silently assume things the project does not have: Policies, Sanctum and tokens, `Application::configure()`, production deployment; if an option introduces one, name it as a separate decision.
- `../social-frontend` is out of scope; note any impact on `docs/openapi.json`.
