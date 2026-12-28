---
name: "new-code"
description: "Полный цикл создания нового кода"
triggers: [новый, добавь, создай, фича, модуль, эндпоинт]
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
    gate: review
    artifact: plans/{task-slug}.md
  - id: 3
    name: STORAGE
    needs: [2]
    condition: has_db
    gate: silent
  - id: 4
    name: CODE
    needs: [2]
    gate: silent
  - id: 5
    name: TESTS
    needs: [4]
    gate: silent
  - id: 6
    name: REVIEW
    needs: [5]
    gate: confirm
    artifact: reviews/{task-slug}-php.md
agents:
  analyst:
    phases: [1]
    input: [description, memory/facts.md, memory/decisions/, database/schema.sql]
    output: plans/{task-slug}-spec.md
  "php-architect":
    phases: [2]
    input: ["plans/{task-slug}-spec.md", skills/architecture/SKILL.md]
    output: plans/{task-slug}.md
  storage-architect:
    phases: [3]
    condition: has_db
    input: ["plans/{task-slug}.md", skills/storage/SKILL.md, database/schema.sql]
    output: migrations
  "php-developer":
    phases: [4]
    input: ["plans/{task-slug}.md", skills/code-style/SKILL.md]
    output: plans/{task-slug}-impl-php.md
    notify: "php-test-developer"
  "php-test-developer":
    phases: [5]
    after: "php-developer"
    input: ["plans/{task-slug}-impl-php.md", skills/testing/SKILL.md]
    output: plans/{task-slug}-tests-php.md
    notify: "php-reviewer"
  "php-reviewer":
    phases: [6]
    after: "php-test-developer"
    input: [git diff, skills/code-style/SKILL.md]
    output: reviews/{task-slug}-php.md
    notify: lead
    on_block:
      target: "php-developer"
      max_retries: 2
---

### [team]

# Phase 1: ANALYSIS
Agent(name="analyst")
  → SendMessage(to="main", summary="done + path to spec", message="done + path to spec")
Gate: review

# Phase 2: ARCHITECTURE
Agent(name="php-architect")
  → SendMessage(to="main", summary="done + path to plan", message="done + path to plan")
Gate: review

# Phase 3: STORAGE (если has_db)
# (если .claude/agents/storage-architect.md существует И has_db)
Agent(name="storage-architect")
  → SendMessage(to="main", summary="done", message="done")
Gate: silent

# Phase 4-6: CODE → TESTS → REVIEW
Agent(name="php-developer")
Agent(name="php-test-developer")
Agent(name="php-reviewer")
  php-developer → SendMessage(to="php-test-developer", summary="done + impl path", message="done + impl path")
  php-test-developer → SendMessage(to="php-reviewer", summary="done + tests path", message="done + tests path")
  php-reviewer: BLOCK → SendMessage(to="php-developer", summary="fix + comments", message="fix + comments")
                   PASS → SendMessage(to="main", summary="verdict + review path", message="verdict + review path")
Gate: confirm

### [sequential]

Пути `plans/` и `reviews/` — от `.claude/output/`; `skills/`, `memory/`, `database/schema.sql` — от `.claude/`; `database/migrations/` — каталог проекта.

# Phase 1: ANALYSIS
Agent(.claude/agents/analyst.md, subagent_type: "general-purpose"):
  Вход: описание задачи, memory/facts.md, memory/decisions/, database/schema.sql
  Выход: .claude/output/plans/{task-slug}-spec.md
  Ограничение: read-only
  Верни: summary (scope, затронутые файлы, риски, путь к ТЗ)
Gate: review

# Phase 2: ARCHITECTURE
Agent(.claude/agents/php-architect.md, subagent_type: "general-purpose"):
  Вход: .claude/output/plans/{task-slug}-spec.md, skills/architecture/SKILL.md
  Выход: .claude/output/plans/{task-slug}.md
  Ограничение: read-only
  Верни: summary (слои, решения, нужна ли миграция, путь к плану)
Gate: review

# Phase 3: STORAGE (если has_db)
Agent(.claude/agents/storage-architect.md, subagent_type: "general-purpose"):
  Вход: .claude/output/plans/{task-slug}.md, skills/storage/SKILL.md, database/schema.sql
  Выход: новый файл в database/migrations/; если план не меняет схему — ничего не создавать
  Ограничение: project-write (только database/migrations/)
  Верни: summary (миграции или "схема не меняется")
Gate: silent

# Phase 4: CODE
Agent(.claude/agents/php-developer.md, subagent_type: "general-purpose"):
  Вход: .claude/output/plans/{task-slug}.md, миграции фазы 3, skills/code-style/SKILL.md
  Выход: файлы кода + .claude/output/plans/{task-slug}-impl-php.md
  Ограничение: project-write
  Верни: summary (файлы, статус make lint, что выполнено из списка «После кода»)
Gate: silent

# Phase 5: TESTS
Agent(.claude/agents/php-test-developer.md, subagent_type: "general-purpose"):
  Вход: .claude/output/plans/{task-slug}-impl-php.md, skills/testing/SKILL.md
  Выход: файлы тестов + .claude/output/plans/{task-slug}-tests-php.md
  Ограничение: project-write (tests/, database/factories/)
  Верни: summary (файлы, число тестов, результат make check)
Gate: silent

# Phase 6: REVIEW
Agent(.claude/agents/php-reviewer.md, subagent_type: "general-purpose"):
  Вход: git diff и новые файлы, skills/code-style/SKILL.md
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
- В team-режиме php-developer начинает после фазы STORAGE: код и тесты зависят от миграции.

После кода:
- изменён маршрут, FormRequest, Resource или миграция → `make openapi`, `docs/openapi.json` — вместе с кодом;
- новая миграция → `make test-db-install`; к рабочей БД её применяют только с согласия пользователя;
- новая очередь → имя в `--queue` сервиса `queue` в `docker-compose.yml`;
- изменены джобы, события broadcasting, слушатели → `docker-compose restart queue reverb`;
- перед REVIEW → `make check` зелёный; иначе это `test_fail`.
