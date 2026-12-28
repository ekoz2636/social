---
name: "github"
description: "Операции с GitHub через GitHub MCP (mcp__github__*)"
triggers: [github, PR, pull request, issue, "issue #"]
modes: [sequential]
capture: none
user_prompts: false
error_routing:
  agent_error: stop
  timeout: stop
phases:
  - id: 1
    name: ANALYZE
    needs: []
    agent: lead
    gate: silent
    artifact: plans/github-op.md
  - id: 2
    name: EXECUTE
    needs: [1]
    gate: silent
    artifact: plans/github-result.md
  - id: 3
    name: VERIFY
    needs: [2]
    agent: lead
    gate: silent
  - id: 4
    name: REPORT
    needs: [2]
    agent: lead
    gate: silent
agents:
  devops:
    phases: [2]
    input: [plans/github-op.md, skills/github/SKILL.md]
    output: plans/github-result.md
    on_block: {action: stop, message: "GitHub MCP error"}
---

# Pipeline: GitHub

## Phase 1: ANALYZE (lead inline)
1. Определи тип операции из запроса
2. Собери параметры (owner, repo, PR/issue number, branch, etc.)
3. Запиши план в `plans/github-op.md`

## Phase 2: EXECUTE

Agent(.claude/agents/devops.md, subagent_type: "general-purpose"):
  Вход: параметры операции + `.claude/skills/github/SKILL.md`
  Выход: результат вызова GitHub MCP (mcp__github__*), gh CLI не установлен
  Ограничение: read-only, кроме операции из запроса пользователя: создание PR/issue, комментарий, ревью. Закрытие issue или PR — только по явной просьбе пользователя; merge, push, создание веток и файлов недоступны (их делает пользователь)
  Верни: summary (операция, статус, URL)

## Phase 3: VERIFY (lead inline)
- Если фаза 2 что-то изменила на GitHub — повторно проверь статус объекта через `mcp__github__pull_request_read` / `mcp__github__issue_read`
- Если операция была только на чтение — пропусти проверку

## Phase 4: REPORT (lead inline)
- Summary с URL
- Обнови memory если релевантно
