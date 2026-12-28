---
name: "memory"
description: "Three-level project memory system"
user-invocable: false
---

# Skill: Memory — Three-level project memory system

## Levels

### 1. Facts (`memory/facts.md`)
Current project facts: stack, paths, active decisions, known issues.
- Updated by agents after significant changes
- Read FIRST at the start of any task
- One file, compact, up to date

### 2. Decisions (`memory/decisions/`)
Architectural decisions in ADR-lite format.
- File: `{YYYY-MM-DD}-{slug}.md`
- Contains: context, decision, alternatives, consequences
- Written by the Architect during planning and by pipelines in the CAPTURE phase
- At most 20 active, the rest go to archive

### 3. Archive (`memory/decisions/archive/`)
Outdated decisions (older than 30 days or displaced).
- Rotated automatically by `maintain-memory.sh`
- Available for search when needed

## Decision format

```
# Decision: {title}

**Date:** {YYYY-MM-DD}
**Status:** active | superseded | deprecated
**Author:** {agent}

## Context
{Why the question came up}

## Decision
{What was decided}

## Alternatives
{What was considered}

## Consequences
{What it means for the project}
```

### 4. Patterns (`memory/patterns.md`)
Recurring code patterns found during development: naming, architecture, error handling.
- Updated by the Developer and Architect when they find patterns
- Read by the Developer, Test-Developer, Reviewer for consistency

### 5. Issues (`memory/issues.md`)
Known recurring problems found during review.
- Format: table Date / Issue / Frequency / Resolution
- Updated by the Reviewer when recurring problems are found
- Read by the Analyst (for diagnosis) and the Developer (for avoidance)

## Writing rules
- Write a decision only for architecturally significant choices (not for every bug)
- Update facts.md after every new decision
- Do not duplicate information between facts and decisions
- The slug in the file name is kebab-case, 3-5 words at most

## Reading rules
- An agent ALWAYS reads `facts.md` before starting work
- Decisions are read during planning (Architect) and review (Reviewer)
- Archive is read only when explicitly searching for context

## issues.md — rules
- At most 30 rows in the table
- Same Issue → increase Frequency, do NOT duplicate the row
- When adding: if there are >30 rows, delete resolved ones (Resolution != "")
- If all are resolved and there are >30, delete the oldest

## Anti-patterns
- Recording every small change as a decision
- Duplicating code or configs in facts.md
- Ignoring facts.md at the start of a task
- Leaving outdated facts without an update
