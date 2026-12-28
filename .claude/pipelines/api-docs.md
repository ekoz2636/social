---
name: "api-docs"
description: "Генерация API-контрактов"
triggers: [документация, api docs, контракт]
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
Прочитай `routes/api.php` и `docs/openapi.json`, составь список эндпоинтов по запрошенной области (метод, путь, контроллер@метод, уровень доступа).

# Phase 2: GENERATE
Agent(.claude/agents/php-developer.md, subagent_type: "general-purpose"):
  Вход: список эндпоинтов фазы 1, контроллеры, FormRequest, Resources, docs/openapi.json
  Выход: .claude/output/contracts/{module}.md
  Ограничение: read-only (код проекта и docs/openapi.json не менять; писать только в .claude/output/contracts/)
  Верни: summary (число эндпоинтов, расхождения кода и схемы, путь к файлу)

### Требования проекта

- Источник машинного контракта — `docs/openapi.json`, его генерирует Scramble (`make openapi`), руками не правят; проверка актуальности — `make openapi-check`. Если схема устарела, сообщи пользователю, а не правь файл в этом пайплайне.
- Контракт в `.claude/output/contracts/` дополняет схему тем, чего в ней нет: 401/403 `account_deleted`, 419, 429, ошибки из сервисов (400/403/404), cookie-сессия + CSRF, событие `message-sent` на канале `dialog.<меньший id>.<больший id>`.
- Поведение бери из кода, а не из предположений; `../social-frontend` не трогать.
