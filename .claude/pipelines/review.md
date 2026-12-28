---
name: "review"
description: "Ревью существующего кода"
triggers: [ревью, проверь, review, посмотри код]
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

Пути `plans/` и `reviews/` — от `.claude/output/`; `skills/`, `memory/`, `database/schema.sql` — от `.claude/`; `database/migrations/` — каталог проекта.

# Phase 1: REVIEW
Agent(.claude/agents/php-reviewer.md, subagent_type: "general-purpose"):
  Вход: diff или указанные файлы, skills/code-style/SKILL.md
  Выход: .claude/output/reviews/{task-slug}-php.md
  Ограничение: read-only
  Верни: summary (verdict, число замечаний по severity, путь к отчёту)
Gate: silent

# Phase 2: REPORT (lead inline)
1. Прочитай .claude/output/reviews/{task-slug}-php.md
2. Запиши сводку в .claude/output/reviews/{task-slug}-report.md: verdict, замечания BLOCK и WARN с файлом и строкой, что проверено запуском, а что только чтением
3. Код не исправляй: исправления — отдельная задача через /pipeline
Gate: confirm

### Требования проекта

- PHP есть только в сервисе `app`: команды — `make …` или `docker-compose exec -T -e XDEBUG_MODE=off app …`, не на хосте.
- Агентов запускай в основном дереве проекта, без worktree-изоляции: контейнеры видят только его, из `.worktrees/*` нельзя запускать `make` и `docker-compose`.
- На рабочей БД запрещены `elasticsearch:createIndex`, `migrate:fresh`, `db:seed`.
- Scope — только этот репозиторий; `../social-frontend` не трогать, граница — `docs/openapi.json`.
- Ревьюер запускает только проверки, которые не меняют файлы: `make lint`, `make test`, `make openapi-check`, `make check`.
