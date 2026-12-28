---
name: "tests"
description: "Написание тестов для существующего кода"
triggers: [тесты, покрытие, unit test, coverage, test]
modes: [sequential, team]
capture: partial
user_prompts: true
error_routing:
  test_fail: {max_retries: 2, action: stop}
  review_block: retry_current
phases:
  - id: 1
    name: ANALYZE
    needs: []
    gate: review
    artifact: plans/{task-slug}.md
  - id: 2
    name: GENERATE
    needs: [1]
    gate: silent
  - id: 3
    name: VERIFY
    needs: [2]
    gate: silent
  - id: 4
    name: REVIEW
    needs: [3]
    gate: confirm
    artifact: reviews/{task-slug}-tests.md
agents:
  analyst:
    phases: [1]
    input: [target files, memory/facts.md]
    output: plans/{task-slug}.md
  "php-test-developer":
    phases: [2, 3]
    input: ["plans/{task-slug}.md", skills/testing/SKILL.md]
    output: test files
    notify: "php-reviewer"
  "php-reviewer":
    phases: [4]
    after: "php-test-developer"
    input: [git diff]
    output: reviews/{task-slug}-tests.md
    notify: lead
    on_block:
      target: "php-test-developer"
      max_retries: 2
---

### [team]

# Phase 1: ANALYZE
Agent(name="analyst")
  → SendMessage(to="main", summary="done", message="done")
Gate: review

# Phase 2-3: GENERATE + VERIFY
Agent(name="php-test-developer")
Agent(name="php-reviewer")
  php-test-developer → SendMessage(to="php-reviewer", summary="done", message="done")
  php-reviewer: BLOCK → SendMessage(to="php-test-developer", summary="fix", message="fix")
                   PASS → SendMessage(to="main", summary="verdict", message="verdict")
Gate: confirm

### [sequential]

Пути `plans/` и `reviews/` — от `.claude/output/`; `skills/`, `memory/`, `database/schema.sql` — от `.claude/`; `database/migrations/` — каталог проекта.

# Phase 1: ANALYZE
Agent(.claude/agents/analyst.md, subagent_type: "general-purpose"):
  Вход: целевые файлы, memory/facts.md
  Выход: .claude/output/plans/{task-slug}.md
  Ограничение: read-only
  Верни: summary (что уже покрыто, список недостающих сценариев, путь к плану)
Gate: review

# Phase 2: GENERATE
Agent(.claude/agents/php-test-developer.md, subagent_type: "general-purpose"):
  Вход: .claude/output/plans/{task-slug}.md, skills/testing/SKILL.md
  Выход: файлы тестов
  Ограничение: project-write (tests/, database/factories/)
  Верни: summary (файлы, число тестов)
Gate: silent

# Phase 3: VERIFY
Agent(.claude/agents/php-test-developer.md, subagent_type: "general-purpose"):
  Вход: файлы тестов из фазы 2
  Выход: исправленные файлы тестов
  Ограничение: project-write (tests/, database/factories/)
  Верни: summary (результат запуска новых файлов и make check)
Gate: silent

# Phase 4: REVIEW
Agent(.claude/agents/php-reviewer.md, subagent_type: "general-purpose"):
  Вход: git diff и новые файлы
  Выход: .claude/output/reviews/{task-slug}-tests.md
  Ограничение: read-only
  Верни: summary (verdict, число замечаний, путь к отчёту)
On BLOCK: php-test-developer исправляет → php-reviewer повторно (максимум 2 раза)
Gate: confirm

### Требования проекта (оба режима)

- PHP есть только в сервисе `app`: команды — `make …` или `docker-compose exec -T -e XDEBUG_MODE=off app …`, не на хосте.
- Агентов запускай в основном дереве проекта, без worktree-изоляции: контейнеры видят только его, из `.worktrees/*` нельзя запускать `make` и `docker-compose`.
- На рабочей БД запрещены `elasticsearch:createIndex`, `migrate:fresh`, `db:seed`.
- Scope — только этот репозиторий; `../social-frontend` не трогать, граница — `docs/openapi.json`.
- Нужны запущенные `db` и `elasticsearch`; база `social_test` и индекс `messages_test` готовит `make test-db-install`.
- Один файл: `docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit tests/Feature/Api/DialogTest.php`.
- Баг в `app/`, найденный тестом, не исправляется здесь: сообщить пользователю и предложить fix-code.
