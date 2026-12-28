---
name: "fix-code"
description: "Диагностика и исправление бага"
triggers: [баг, ошибка, fix, не работает, сломалось, regression]
modes: [sequential, team]
capture: partial
user_prompts: true
error_routing:
  test_fail: {max_retries: 2, action: stop}
  review_block: retry_current
phases:
  - id: 1
    name: DIAGNOSIS
    needs: []
    gate: review
    artifact: plans/{task-slug}.md
  - id: 2
    name: FIX
    needs: [1]
    gate: silent
  - id: 3
    name: TESTS
    needs: [2]
    gate: silent
  - id: 4
    name: REVIEW
    needs: [3]
    gate: confirm
    artifact: reviews/{task-slug}-php.md
agents:
  analyst:
    phases: [1]
    input: [description, memory/facts.md, memory/issues.md]
    output: plans/{task-slug}.md
  "php-developer":
    phases: [2]
    input: ["plans/{task-slug}.md"]
    output: fixed files
    notify: "php-test-developer"
  "php-test-developer":
    phases: [3]
    after: "php-developer"
    input: [fixed files, bug description]
    output: regression test
    notify: "php-reviewer"
  "php-reviewer":
    phases: [4]
    after: "php-test-developer"
    input: [git diff]
    output: reviews/{task-slug}-php.md
    notify: lead
    on_block:
      target: "php-developer"
      max_retries: 2
---

### [team]

# Phase 1: DIAGNOSIS
Agent(name="analyst")
  → SendMessage(to="main", summary="done + diagnosis path", message="done + diagnosis path")
Gate: review

# Phase 2-4: FIX → TESTS → REVIEW
Agent(name="php-developer")
Agent(name="php-test-developer")
Agent(name="php-reviewer")
  php-developer → SendMessage(to="php-test-developer", summary="done", message="done")
  php-test-developer → SendMessage(to="php-reviewer", summary="done", message="done")
  php-reviewer: BLOCK → SendMessage(to="php-developer", summary="fix + comments", message="fix + comments")
                   PASS → SendMessage(to="main", summary="verdict", message="verdict")
Gate: confirm

### [sequential]

Пути `plans/` и `reviews/` — от `.claude/output/`; `skills/`, `memory/`, `database/schema.sql` — от `.claude/`; `database/migrations/` — каталог проекта.

# Phase 1: DIAGNOSIS
Agent(.claude/agents/analyst.md, subagent_type: "general-purpose"):
  Вход: описание бага, memory/facts.md, memory/issues.md
  Выход: .claude/output/plans/{task-slug}.md
  Ограничение: read-only
  Верни: summary (причина с файлом и строкой, план исправления, путь к диагнозу)
Gate: review

# Phase 2: FIX
Agent(.claude/agents/php-developer.md, subagent_type: "general-purpose"):
  Вход: .claude/output/plans/{task-slug}.md
  Выход: исправленные файлы кода
  Ограничение: project-write
  Верни: summary (файлы, суть исправления, статус make lint)
Gate: silent

# Phase 3: TESTS
Agent(.claude/agents/php-test-developer.md, subagent_type: "general-purpose"):
  Вход: исправленные файлы, описание бага
  Выход: регрессионный тест, который падает без исправления
  Ограничение: project-write (tests/, database/factories/)
  Верни: summary (файл теста, результат make check)
Gate: silent

# Phase 4: REVIEW
Agent(.claude/agents/php-reviewer.md, subagent_type: "general-purpose"):
  Вход: git diff и новые файлы
  Выход: .claude/output/reviews/{task-slug}-php.md
  Ограничение: read-only
  Верни: summary (verdict, число замечаний, путь к отчёту)
On BLOCK: php-developer исправляет → php-reviewer повторно (максимум 2 раза)
Gate: confirm

### Требования проекта (оба режима)

- PHP есть только в сервисе `app`: команды — `make …` или `docker-compose exec -T -e XDEBUG_MODE=off app …`, не на хосте.
- Агентов запускай в основном дереве проекта, без worktree-изоляции: контейнеры видят только его, из `.worktrees/*` нельзя запускать `make` и `docker-compose`.
- На рабочей БД запрещены `elasticsearch:createIndex`, `migrate:fresh`, `db:seed`.
- Scope — только этот репозиторий; `../social-frontend` не трогать, граница — `docs/openapi.json`.
- Диагностика не меняет рабочие данные: только чтение кода, логов и `SELECT`.

После исправления:
- изменён маршрут, FormRequest, Resource или миграция → `make openapi`; новая миграция → `make test-db-install`;
- изменены джобы, события broadcasting, слушатели → `docker-compose restart queue reverb`;
- перед REVIEW → `make check` зелёный; иначе это `test_fail`.
