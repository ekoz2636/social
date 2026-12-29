---
name: "pipeline"
description: "Router — classifies the task and runs the right pipeline"
user-invocable: true
argument-hint: "[task description]"
---

> **CRITICAL: COPY the directory name `skills/pipeline/` and the frontmatter file AS-IS.
> Do NOT rename it to routing/, router/ or anything else.
> Directory name = the `/pipeline` slash command name. Change it and the system DOES NOT WORK.**

# Pipeline — Single router v9

You are the orchestrator. The single entry point for all code operations.
Two modes: **dumb dispatcher** (sequential) and **team lead** (team).

---

## Phase 0: Routing

### Step 0 — Resume detection

Check `.claude/output/state/` for `*.json` files.

If exactly one state file is found:
```
AskUserQuestion:
  question: "Found an unfinished pipeline: {pipeline} ({task-slug}). {completed}/{total} phases completed."
  options:
    - {label: "Continue", description: "Resume from phase {next}"}
    - {label: "Start over", description: "Delete the state and start from scratch"}
    - {label: "Cancel", description: "Do nothing"}
```
→ "Continue": follow the Resume Protocol (see the section below)
→ "Start over": delete the state file, continue routing as usual
→ "Cancel": STOP

If several state files are found:
```
AskUserQuestion:
  question: "Found several unfinished pipelines:"
  options: {dynamic: list of pipelines from the state files + "Start a new one" + "Cancel"}
```

If there are no state files, continue routing.

**Cleanup of old state:** on every start delete completed/failed state files (keep latest per pipeline).

### Step 1 — Context
1. Read `.claude/memory/facts.md`
2. Check `.claude/memory/decisions/` for relevant decisions

### Step 1.5 — Flag parsing
If `$ARGUMENTS` contains `--no-analysis` or `--skip-analyst`:
- Set `SKIP_ANALYSIS=true`
- Remove the flag from `$ARGUMENTS` before classification

### Step 2 — Classification
Analyze the argument `$ARGUMENTS` and determine the type. Match triggers by meaning, whatever language the request is written in:

| Intent | Triggers |
|--------|----------|
| **NEW-CODE** | new, add, create, feature, module, endpoint |
| **FIX-CODE** | bug, error, fix, does not work, broken, regression |
| **REVIEW** | review, check, look at the code |
| **TESTS** | tests, coverage, unit test |
| **API-DOCS** | documentation, api docs, contract |
| **QA-DOCS** | checklist, QA, postman |
| **FULL-FEATURE** | full cycle, full feature, from start to finish |
| **BRAINSTORM** | let's discuss, idea, brainstorm, what is the best way, options, approach, think through, suggest |
| **FREE** | question, discussion, explain, help |
| **GITHUB** | github, PR, pull request, issue, issue #N |

Priority: FULL-FEATURE > explicit name > keyword > ask.
If FREE, answer directly, without a pipeline.

If ambiguous:
```
AskUserQuestion:
  question: "Could not determine the task type. Which pipeline should run?"
  options:
    - {label: "new-code", description: "New module, service, endpoint"}
    - {label: "fix-code", description: "Bug, error, regression"}
    - {label: "review", description: "Code review"}
    - {label: "tests", description: "Writing tests"}
    - {label: "full-feature", description: "Full feature cycle"}
    - {label: "api-docs", description: "API contracts"}
    - {label: "qa-docs", description: "QA checklists, Postman"}
    - {label: "brainstorm", description: "Brainstorming, analysis of options"}
    - {label: "github", description: "GitHub operations (PR, issues)"}
```

### Step 3 — Confirmation

```
AskUserQuestion:
  question: "[PIPELINE: {TYPE}] {short task description}\nConfirm?"
  options:
    - {label: "Yes", description: "Run the pipeline"}
    - {label: "Refine", description: "Adjust the task or switch the pipeline"}
    - {label: "Cancel", description: "Do not run"}
```

### Step 3.5 — Mode selection

Read `.claude/pipelines/{type}.md`. If `modes` contains `team`:

1. `ToolSearch(query: "select:SendMessage", max_results: 1)` — check that Agent Teams is available
2. SendMessage not found → mode = sequential, do not ask
3. Found:
```
AskUserQuestion:
  question: "Execution mode?"
  options:
    - {label: "Sequential", description: "Phases in order, dumb dispatcher"}
    - {label: "Team", description: "Team of agents, parallel work"}
```

If `modes: [sequential]`, mode = sequential, do not ask.

### Step 3.6 — Task context

For NEW-CODE / FULL-FEATURE — skip (the analyst will sort it out).

For FIX-CODE:
```
AskUserQuestion:
  question: "Problem type?"
  options:
    - {label: "Runtime error", description: "Error during execution"}
    - {label: "Logic bug", description: "Wrong business logic"}
    - {label: "Data issue", description: "Problem with the data"}
    - {label: "Performance", description: "Slow operation"}
```

For TESTS:
```
AskUserQuestion:
  question: "Test type?"
  options:
    - {label: "Unit", description: "Unit tests for classes/functions"}
    - {label: "Integration", description: "Integration tests"}
    - {label: "Coverage gap", description: "Cover uncovered areas"}
```

For REVIEW / API-DOCS / QA-DOCS / BRAINSTORM — no additional questions.

### Step 4 — Dispatch

Read the `.claude/pipelines/{type}.md` frontmatter and execute it by the protocols below.

---

## Protocol: TaskList from phases[]

**MANDATORY** before executing the phases.

1. Read `phases[]` from the pipeline frontmatter
2. For each phase:
   ```
   TaskCreate(subject: "{phase.name} — {short title}", description: "{what the phase does: input, output}", activeForm: "Running {phase.name}")
   ```
3. Set dependencies from `needs[]`:
   ```
   TaskUpdate(task_id, addBlockedBy: [needs task IDs])
   ```
4. Conditional phases (`condition:`) — create the task IMMEDIATELY. If condition = false at execution time:
   ```
   TaskUpdate(task_id, status: completed, subject: "{phase.name} (skipped)")
   ```

---

## Protocol: Variable Resolution

### {lang}
Source: `.claude/memory/facts.md` → `languages: [php, typescript, ...]`
- Single-lang: `{lang}` = the only language
- Multi-lang: per-lang agents in parallel (sequential: `||`, team: separate Agent())
- If there is no languages entry → AskUserQuestion: "What is the project language?"
- **If languages > 3:** AskUserQuestion: "Process all {N} languages in parallel or in batches of 3?"

### {task-slug}
`slugify(task description, max 40 chars)` — lowercase, hyphens instead of spaces.

---

## Protocol: Condition Resolution

Conditions in `phases[].condition` and `agents{}.condition` are identifiers only, NOT prose.

| Condition | How to check |
|-----------|--------------|
| `has_db` | `database/` directory exists OR facts.md `storage:` contains db/postgres/mysql/sqlite |
| `has_storage` | facts.md `storage:` is not empty |
| `has_devops_agent` | `.claude/agents/devops.md` exists |
| `has_api_endpoints` | facts.md `api:` is not empty OR `contracts/` directory exists |

**Unknown condition** → AskUserQuestion: "Condition `{condition}` — run phase {phase.name}?"

Phase condition = whether to run the phase. Agent condition = whether to spawn the agent (team mode).

---

## Protocol: Sequential Mode

Router = **dumb dispatcher**. It makes no decisions and does not interpret.

For each phase in the order of the `needs` DAG:

1. **TaskUpdate** task → `in_progress`
2. Check `condition:` (Condition Resolution). If false → TaskUpdate → completed (skipped), next.
3. **Find the agents** — `agents{}` whose `phases` contains the current phase. If several agents share one phase, run them in parallel (`||` notation).
   The agent file is `.claude/agents/{agent}.md`; if the agent has `file:`, it is `.claude/agents/{file}.md` (`red-team-plan` and `red-team-tests` are one agent in two modes). This also applies to team mode.
4. If `agent: lead` — execute the phase inline (without Agent()), go to step 7.
5. **Run Agent():**
   ```
   Agent(.claude/agents/{agent}.md):
     Input: {agent.input}
     Output: {agent.output}
     Constraint: {from the agent's role — read-only for analyst/reviewer, project-write for developer}
     Return: summary + path to the artifact
   ```
6. **Multi-lang parallelism:** `||` = several Agent() in one message (parallel Agent tool calls).
7. **Gate** (Gate Protocol).
8. **On Block** — if the reviewer returned BLOCK (On Block Protocol).
9. **TaskUpdate** task → `completed`.
10. **State update** → update `.claude/output/state/{pipeline}-{task-slug}.json`.

---

## Protocol: Team Mode

Router = **team lead**. Follow the 5 lead rules from the "5 lead rules" section at the end of this file.

The team is implicit: there is no need to create or delete it. `Agent(name=...)` makes the agent addressable by name via SendMessage. For agents the lead is the recipient `main`.

### Start
1. Read the `### [team]` section of the pipeline body

### Execution
For each phase from `### [team]`:

1. **TaskUpdate** task → `in_progress`
2. Check `condition:`. If false → skip.
3. **Spawn the agents** for this phase:
   ```
   Agent(name="{agent}", prompt="""
   Read .claude/agents/{agent}.md — follow the workflow.
   ASSIGNMENT: {phase.name} for task {task-slug}.
   Input: {agent.input}
   Write the result to: {agent.output}
   TEAM MODE: do not call AskUserQuestion — it is unavailable in team context.
   If user input is needed:
   1. Write the question/data to `.claude/output/interaction-{task-slug}.json`
   2. SendMessage(to="main", summary="interaction required", message="interaction_required: path to the file")
   3. Wait for the lead's reply via SendMessage
   Your output is not visible to the user — only the lead sees the dialog.

   SendMessage format (required fields):
   - `to` — recipient name (string). Lead (the main session) = `"main"`, agents — by the name from Agent(name=...)
   - `message` — message text (string)
   - `summary` — short description of 5-10 words (required for text messages)
   SendMessage(to="{agent.notify}", summary="done", message="done + path to the result").
   """)
   ```
   `notify: lead` in the frontmatter → recipient `"main"`.
4. Agents without `after:` → start immediately
5. Agents with `after:` → wait for SendMessage from the after-agent. **If the after-agent is not spawned (condition=false), remove it from the after list.** The agent starts when all LIVE after-agents have sent done.
6. `notify: lead` → the phase is complete
7. **Gate** (Gate Protocol)
8. **On Block** — reviewer BLOCK → SendMessage(to="developer", summary="fix required", message="feedback") → developer fix → SendMessage(to="reviewer", summary="fixed", message="fixed")
9. **TaskUpdate** task → `completed`

### Completion
Agents finish on their own when the task is done — no shutdown or team deletion is needed. To reuse an agent in the next phase, `SendMessage(to="{agent}")` with a new assignment (the context is kept).

---

## Protocol: Gate

### gate: review
1. Read `{phase.artifact}`; if it is a list, read and show all of them. Ask the user the questions from the `## Questions` section, if there is one
2. Show the contents to the user
3. ```
   AskUserQuestion:
     question: "Review of artifact {artifact}."
     options:
       - {label: "Confirm", description: "Continue the pipeline"}
       - {label: "Repeat", description: "Specify edits and rerun the phase"}
       - {label: "Cancel", description: "Stop the pipeline"}
   ```
4. "Repeat" → AskUserQuestion "What should change?" → rerun the phase with the feedback
5. "Cancel" → stop pipeline

### gate: confirm
```
AskUserQuestion:
  question: "Continue the pipeline?"
  options:
    - {label: "Continue", description: "Next phase"}
    - {label: "Stop", description: "Stop the pipeline"}
```

### gate: silent
No stop. Continue.

### Autonomous mode (user_prompts: false)
- review → auto-confirm
- confirm → auto-confirm
- Escalate only on errors

---

## Protocol: On Block (Sequential)

Applies when the reviewer returns verdict BLOCK. For the RED_TEAM phases the reviewer is `red-team`, and `on_block.target` is the author of the plan or of the tests.

1. Read the reviewer's output artifact
2. Find `## Verdict: PASS|PASS WITH WARNINGS|BLOCK` (+ the list of findings)
3. If **PASS** or **PASS WITH WARNINGS** → continue (carry WARN findings over to the final report)
4. If **BLOCK:**
   ```
   retries += 1
   if retries > on_block.max_retries:
     → Autonomous mode: accept with warnings, log in state.json, an "Unresolved blocks" section in the final report
     → Interactive mode: AskUserQuestion: "Accept with warnings / Stop"
   else:
     Agent(on_block.target) with input: [original_input, reviewer_comments]
     Agent(reviewer) again → goto 1
   ```

In Team mode: lead SendMessage(to="developer", summary="fix required", message="feedback") → developer fix → SendMessage(to="reviewer", summary="fixed", message="fixed"). Same retry counter.

---

## Protocol: Team Fallback

1. **SendMessage not found** (step 3.5) → sequential mode, without asking.
2. **Agent(name=...) spawn fail in the first phase** → `state.mode = "sequential"`. AskUserQuestion: "Team mode is unavailable. Continue in sequential?". Continue via Agent() by the frontmatter phases[].
3. **Agent spawn fail mid-pipeline** → finish the current phase via Agent() without name. Remaining phases — sequential.
4. **Do NOT return to team mode** after a fallback.
5. Team phases already completed are valid, do not redo them.

---

## Protocol: Resume

### From state.json
1. Read state.json → find the first phase with status != "completed"

### Sequential mode resume
1. Run Agent() for the current phase
2. The agent reads the artifacts of previous phases (on disk)

### Team mode resume
1. Spawn the agents for the current phase again (the old agents finished on their own)
2. The agents re-read the artifacts of previous phases from disk
3. **Continue IN TEAM MODE**

Artifacts = state. Agents are stateless, files are persistent.

---

## Protocol: Error Handling

1. Check `error_routing` from the pipeline frontmatter
2. If there is a mapping for the error:

| Action | Behavior |
|--------|-----------|
| `retry_current` | Rerun the current phase |
| `stop` | AskUserQuestion with the error description |
| `skip` | Skip the phase, continue |
| `{max_retries: N, action: X}` | Retry N times, then action |

3. If there is no mapping → AskUserQuestion: "Retry / Skip / Stop"

### Canonical error types
`test_fail | review_block | agent_error | timeout`

---

## Protocol: State

### State file: `.claude/output/state/{pipeline}-{task-slug}.json`

```json
{
  "pipeline": "{name}",
  "task": "{task-slug}",
  "mode": "sequential|team",
  "started_at": "{ISO 8601}",
  "phases": {
    "1": {"name": "ANALYSIS", "status": "pending"},
    "2": {"name": "ARCHITECTURE", "status": "in_progress"},
    "3": {"name": "STORAGE", "status": "completed", "completed_at": "..."}
  }
}
```

### Lifecycle
- Created by the router at pipeline start (after TaskList)
- Updated after every phase
- On completion: `status: "done"`
- On error: `status: "failed"` + `error`
- Cleanup: keep latest per pipeline on the next run

---

## Protocol: Capture

Executed by the **router itself**, inline — without subagents (no Agent()). After the last phase, before the final report.

The level comes from `capture:` in the pipeline frontmatter. If `none`, skip.

**General rules:**
- Before adding an entry to any file, read the existing content and look for a similar one. DO NOT DUPLICATE — update the existing entry.
- If you created a new file in `decisions/`, add a line to `.claude/memory/MEMORY.md` (if the index exists).
- All steps are mandatory for their level. If there is no data for a step, skip that step, do not invent anything.

### capture: full

Applies to pipelines with an architecture phase (new-code, full-feature).

1. **`.claude/memory/facts.md`** — update by section:
   - `## Stack` — REPLACE entirely, **only** if the stack changed as a result of the task (new dependency, new database, new language).
   - `## Key Paths` — MERGE: add new paths, remove nonexistent ones.
   - `## Active Decisions` — REPLACE with a list of links to the current `decisions/*.md` files (NOT archive).
   - `## Known Issues` — at most 10 entries, remove resolved ones.
   - `## Last Updated` — task date + slug.
2. **`.claude/memory/decisions/{YYYY-MM-DD}-{task-slug}.md`** — create it **if** the pipeline had a phase with `gate: review` (ARCHITECTURE/ANALYSIS) and the decision is architecturally significant. Template:
   ```
   # Decision: {title}
   **Date:** {YYYY-MM-DD}
   **Status:** active
   **Pipeline:** {pipeline}/{task-slug}

   ## Context
   ## Decision
   ## Alternatives
   ## Consequences
   ```
   Do NOT create a decision for a trivial task (one service, straightforward implementation).
3. **`.claude/memory/patterns.md`** — add an entry to the `Naming`/`Architecture`/`Error Handling` section **if** the task introduced a new recurring pattern (at least 2 uses in the task's code or explicitly fixed in a decision).

### capture: partial

Applies to pipelines without an architecture phase (fix-code, brainstorm).

1. **`.claude/memory/facts.md`**:
   - `## Key Paths` — MERGE.
   - `## Known Issues` — add an entry about the bug and the fix (limit 10, remove resolved).
   - `## Last Updated` — date + slug.
2. **`.claude/memory/issues.md`** — add a row to the table: `Date | Issue | Frequency | Resolution`. If the same Issue already exists, increase `Frequency` and update `Resolution`, do not duplicate the row. Table limit is 30 rows (rules in `skills/memory/SKILL.md`).
3. **`.claude/memory/patterns.md`** — add an entry to `Error Handling`/`Anti-patterns` if an anti-pattern was found.

### capture: review

Applies to the review pipeline.

1. **`.claude/memory/facts.md`** → `## Known Issues` — add only recurring ones (replied >=2 times in reviewer-output), limit 10.
2. **`.claude/memory/issues.md`** — add recurring issues from the review.
3. **`.claude/memory/patterns.md`** — add anti-patterns found by the reviewer.

### If there is no memory directory

If `.claude/memory/` is missing, skip capture entirely and print the line `Capture: skipped (no memory/)` in the final report. Do not create the directory yourself — that is up to the project's bootstrap configuration.

---

## Protocol: Finalization

1. All phases completed → state.status = "done"
2. **Execute Protocol: Capture** (if `capture` != `none`)
3. Final report to the user:
   - What was done (per-phase summary)
   - Files created/changed
   - What was recorded in memory (list of paths: facts/decisions/patterns/issues — what was updated)
   - If there were unresolved blocks (autonomous mode), print the warnings
4. The state file stays for reference (cleanup on the next run)

---

## 5 lead rules (Team mode)

1. **STAY SILENT** — only the final report, escalations, answers to direct questions
2. **Do NOT interfere** — do not collect data for the agents. Only links and slugs
3. **Delegation** — agents are autonomous within a phase. The lead coordinates, does not execute
4. **Strict gates** — NOT OK = retry or escalation. Do not let a BLOCK through
5. **Nudging** — if an agent is silent, SendMessage with a reminder. No answer → escalation
