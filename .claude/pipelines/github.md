---
name: "github"
description: "GitHub operations via GitHub MCP (mcp__github__*)"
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
1. Determine the operation type from the request
2. Collect the parameters (owner, repo, PR/issue number, branch, etc.)
3. Write the plan to `plans/github-op.md`

## Phase 2: EXECUTE

Agent(.claude/agents/devops.md, subagent_type: "general-purpose"):
  Input: operation parameters + `.claude/skills/github/SKILL.md`
  Output: result of the GitHub MCP call (mcp__github__*), gh CLI is not installed
  Constraint: read-only, except for the operation the user requested: creating a PR/issue, a comment, a review. Closing an issue or PR — only at the user's explicit request; merge, push, creating branches and files are unavailable (the user does them)
  Return: summary (operation, status, URL)

## Phase 3: VERIFY (lead inline)
- If phase 2 changed something on GitHub, check the object's status again via `mcp__github__pull_request_read` / `mcp__github__issue_read`
- If the operation was read-only, skip the check

## Phase 4: REPORT (lead inline)
- Summary with the URL
- Update memory if relevant
