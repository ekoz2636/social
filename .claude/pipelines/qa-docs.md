---
name: "qa-docs"
description: "QA checklists and Postman collections"
triggers: [checklist, QA, postman]
modes: [sequential]
capture: none
user_prompts: true
error_routing:
  agent_error: stop
phases:
  - id: 1
    name: INPUT
    needs: []
    gate: silent
    agent: lead
  - id: 2
    name: CHECKLIST
    needs: [1]
    gate: silent
  - id: 3
    name: AUTOMATION
    needs: [2]
    gate: silent
agents:
  qa-engineer:
    phases: [2, 3]
    input: ["contracts/{module}.md", source code]
    output: qa/{module}-checklist.md
---

# Pipeline: QA Docs

### [sequential]

# Phase 1: INPUT (lead, inline)
Determine the area (`{module}`: auth, profile, dialogs, messages or a feature), find `.claude/output/contracts/{module}.md`; if it does not exist, use `routes/api.php`, `docs/openapi.json` and the code as input.

# Phase 2: CHECKLIST
Agent(.claude/agents/qa-engineer.md, subagent_type: "general-purpose"):
  Input: .claude/output/contracts/{module}.md (if it exists), source code, tests/Feature/
  Output: .claude/output/qa/{module}-checklist.md
  Constraint: read-only (writes only to .claude/output/qa/)
  Return: summary (number of cases, endpoint coverage, path)

# Phase 3: AUTOMATION
Agent(.claude/agents/qa-engineer.md, subagent_type: "general-purpose"):
  Input: .claude/output/qa/{module}-checklist.md, source code
  Output: .claude/output/qa/{module}-postman.json, .claude/output/qa/{module}-smoke.md
  Constraint: read-only (writes only to .claude/output/qa/)
  Return: summary (what the collection and the smoke set contain, paths)

### Project requirements

- Authentication is session + CSRF, there are no tokens; checks that write data run on the e2e stand (`https://e2e.social.local`).
- `make e2e-up`, `make e2e-reset` and commands that affect working data — only at the user's explicit request.
- Playwright tests live in `../social-frontend`, out of scope.
