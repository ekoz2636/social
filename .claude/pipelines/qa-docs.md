---
name: "qa-docs"
description: "QA-чеклисты и Postman-коллекции"
triggers: [чеклист, QA, postman]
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
Определи область (`{module}`: auth, profile, dialogs, messages или фича), найди `.claude/output/contracts/{module}.md`; если его нет — входом служат `routes/api.php`, `docs/openapi.json` и код.

# Phase 2: CHECKLIST
Agent(.claude/agents/qa-engineer.md, subagent_type: "general-purpose"):
  Вход: .claude/output/contracts/{module}.md (если есть), исходный код, tests/Feature/
  Выход: .claude/output/qa/{module}-checklist.md
  Ограничение: read-only (пишет только в .claude/output/qa/)
  Верни: summary (число кейсов, покрытие эндпоинтов, путь)

# Phase 3: AUTOMATION
Agent(.claude/agents/qa-engineer.md, subagent_type: "general-purpose"):
  Вход: .claude/output/qa/{module}-checklist.md, исходный код
  Выход: .claude/output/qa/{module}-postman.json, .claude/output/qa/{module}-smoke.md
  Ограничение: read-only (пишет только в .claude/output/qa/)
  Верни: summary (что в коллекции и smoke-наборе, пути)

### Требования проекта

- Аутентификация — session + CSRF, токенов нет; проверки, пишущие данные, — на стенде e2e (`https://e2e.social.local`).
- `make e2e-up`, `make e2e-reset` и команды, затрагивающие рабочие данные, — только по явной просьбе пользователя.
- Playwright-тесты — в `../social-frontend`, вне scope.
