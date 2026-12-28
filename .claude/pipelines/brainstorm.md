---
name: "brainstorm"
description: "Мозговой штурм: анализ идеи с нескольких ракурсов"
triggers: [обсудим, идея, brainstorm, брейншторм, побрейнштормим, как лучше, варианты, подход, продумать, предложи]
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
# analyst переиспользуется в Phase 2 через SendMessage — контекст сохраняется

# Phase 2: PERSPECTIVES (parallel)
SendMessage(to="analyst", summary="phase 2 perspectives", message="Phase 2: PERSPECTIVES — дай perspective по frame, результат отправь php-architect")  # reuse from Phase 1
# (если .claude/agents/storage-architect.md существует И has_storage)
Agent(name="storage-architect")
# (если .claude/agents/devops.md существует)
Agent(name="devops")
Agent(name="php-architect")
  # after chain: architect ждёт ТОЛЬКО спавненных агентов.
  # Если storage-architect/devops не спавнены (condition=false) — пропускаются в after list.
  analyst → SendMessage(to="php-architect", summary="perspective", message="perspective")
  storage-architect (если спавнен) → SendMessage(to="php-architect", summary="perspective", message="perspective")
  devops (если спавнен) → SendMessage(to="php-architect", summary="perspective", message="perspective")
  php-architect: consolidate все полученные perspectives → SendMessage(to="main", summary="options path", message="options path")
Gate: review

# Phase 3: DECISION (lead inline)
# Lead консолидирует результаты, формирует финальное решение
Gate: confirm

### [sequential]

# Phase 1: FRAME
Agent(.claude/agents/analyst.md, subagent_type: "general-purpose"):
  Вход: описание идеи, .claude/memory/facts.md, .claude/memory/decisions/
  Выход: .claude/output/plans/{task-slug}-frame.md
  Ограничение: read-only
  Верни: summary (проблема, ограничения, критерии выбора, открытые вопросы)
Gate: review

# Phase 2: PERSPECTIVES
Сначала параллельно (`||`) три перспективы, затем свод архитектором.

Agent(.claude/agents/analyst.md, subagent_type: "general-purpose"):
  Вход: .claude/output/plans/{task-slug}-frame.md
  Выход: .claude/output/plans/{task-slug}-persp-analyst.md
  Ограничение: read-only
  Верни: summary (польза, scope, риски, путь)
||
Agent(.claude/agents/storage-architect.md, subagent_type: "general-purpose"):
  Вход: .claude/output/plans/{task-slug}-frame.md, .claude/skills/storage/SKILL.md
  Выход: .claude/output/plans/{task-slug}-persp-storage.md
  Ограничение: read-only (миграции не создавать)
  Верни: summary (влияние на схему, индекс, очереди, путь)
||
Agent(.claude/agents/devops.md, subagent_type: "general-purpose"):
  Вход: .claude/output/plans/{task-slug}-frame.md
  Выход: .claude/output/plans/{task-slug}-persp-devops.md
  Ограничение: read-only
  Верни: summary (влияние на окружение и CI, путь)

Agent(.claude/agents/php-architect.md, subagent_type: "general-purpose"):
  Вход: .claude/output/plans/{task-slug}-frame.md и все .claude/output/plans/{task-slug}-persp-*.md
  Выход: .claude/output/plans/{task-slug}-options.md
  Ограничение: read-only (это варианты, а не план реализации: decisions не записывать)
  Верни: summary (2–3 варианта с плюсами и минусами, рекомендация, путь)
Gate: review

# Phase 3: DECISION (lead, inline)
Прочитай `{task-slug}-options.md`, сформулируй финальное решение и следующий шаг (какой pipeline запустить).
Gate: confirm

### Требования проекта

- Условия: `has_storage` — да (PostgreSQL, Redis, RabbitMQ, Elasticsearch), `has_devops_agent` — да.
- Код не меняется ни на одной фазе.
- Варианты не должны молча предполагать то, чего в проекте нет: Policies, Sanctum и токены, `Application::configure()`, production-деплой; если вариант это вводит — назвать это отдельным решением.
- `../social-frontend` вне scope; влияние на `docs/openapi.json` отмечать.
