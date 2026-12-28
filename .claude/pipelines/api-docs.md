---
name: "api-docs"
description: "Generates API contracts"
triggers: [documentation, api docs, contract]
modes: [sequential]
capture: none
user_prompts: true
error_routing:
  agent_error: stop
phases:
  - id: 1
    name: SCAN
    needs: []
    gate: silent
    agent: lead
  - id: 2
    name: GENERATE
    needs: [1]
    gate: silent
agents:
  "php-developer":
    phases: [2]
    input: [endpoint list, source code]
    output: contracts/{module}.md
---

# Pipeline: API Docs

### [sequential]

# Phase 1: SCAN (lead, inline)
Read `routes/api.php` and `docs/openapi.json`, list the endpoints of the requested area (method, path, controller@method, access level).

# Phase 2: GENERATE
Agent(.claude/agents/php-developer.md, subagent_type: "general-purpose"):
  Input: the endpoint list from phase 1, controllers, FormRequest, Resources, docs/openapi.json
  Output: .claude/output/contracts/{module}.md
  Constraint: read-only (do not change project code or docs/openapi.json; write only to .claude/output/contracts/)
  Return: summary (number of endpoints, mismatches between code and schema, file path)

### Project requirements

- The source of the machine-readable contract is `docs/openapi.json`; Scramble generates it (`make openapi`), it is not edited by hand; `make openapi-check` verifies it is up to date. If the schema is stale, tell the user instead of editing the file in this pipeline.
- The contract in `.claude/output/contracts/` adds what the schema lacks: 401/403 `account_deleted`, 419, 429, errors from services (400/403/404), cookie session + CSRF, the `message-sent` event on the `dialog.<smaller id>.<larger id>` channel.
- Take behavior from the code, not from assumptions; do not touch `../social-frontend`.
