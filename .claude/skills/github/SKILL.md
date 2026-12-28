---
name: "github"
description: "GitHub integration: issues, PRs and CI status via the official GitHub MCP (mcp__github__*), repository ekoz2636/social"
user-invocable: false
condition: "config.github_mcp"
---

# Skill: GitHub — Operation mapping

## Access

- Repository: `owner = ekoz2636`, `repo = social` (remote `origin`). Account — only `ekoz2636`.
- The tool is the official GitHub MCP server (`github/github-mcp-server`, remote, `https://api.githubcopilot.com/mcp/`),
  server `github` from `.mcp.json`; the tools are named `mcp__github__<name>`.
- The `gh` CLI is **not installed** on the machine — do not use `gh …` commands.
- The tool set is limited by the list in the `X-MCP-Tools` header in `.mcp.json`: only those listed below.
  Tools for push, merge, creating branches and files, and running workflows are absent from the session on purpose.
- The token is fine-grained, for this repository only, Contents — read-only: it cannot push or merge.
- Before the first write operation in a session, call `get_me` and make sure the login is `ekoz2636`.
  A different login → stop and tell the user.
- If the `mcp__github__*` tools are missing or respond with 401, the token is not set in `.mcp.json` or has expired.
  Tell the user and stop; do not ask for the token in the chat.
- If the server fails to start with an unknown tool error, GitHub has renamed a tool:
  check the names in `X-MCP-Tools` against the list in the `github/github-mcp-server` README.

Many tools combine several operations and select one with the `method` parameter — see the allowed
values in the schema of the tool itself.

## Pull Requests
| Operation | Tool |
|----------|------------|
| Create a PR | `create_pull_request` (owner, repo, title, body, head, base) |
| PR, diff, files, check status, reviews, comments | `pull_request_read` (selected via `method`) |
| List PRs | `list_pull_requests` |
| Search PRs | `search_pull_requests` |
| Change the title, description or state of a PR | `update_pull_request` |
| Create / submit a review | `pull_request_review_write`, line comments — `add_comment_to_pending_review` |
| Reply to a review comment | `add_reply_to_pull_request_comment` |
| Comment on a PR | `add_issue_comment` (a PR is an issue) |

## Issues
| Operation | Tool |
|----------|------------|
| Issue, comments, related data | `issue_read` (selected via `method`) |
| List issues | `list_issues` |
| Search issues | `search_issues` |
| Create / edit / close an issue | `issue_write` (selected via `method`) |
| Comment | `add_issue_comment` |

## Actions / CI
| Operation | Tool |
|----------|------------|
| List workflows, runs, jobs | `actions_list` (selected via `method`) |
| Details of a workflow, run, job | `actions_get` |
| Job logs (including a failed one) | `get_job_logs` |

Re-running and manually running a workflow are unavailable — ask the user.

## Repository (read-only)
| Operation | Tool |
|----------|------------|
| A file from a branch on GitHub | `get_file_contents` |
| Commits, a single commit | `list_commits`, `get_commit` |
| Branches | `list_branches` |
| Code search | `search_code` |
| Whose token it is | `get_me` |

## Typical scenarios

### Creating a PR
1. Make sure the user has already pushed the branch (the user does the push)
2. `create_pull_request` → get the URL
3. `pull_request_read` (check status) → if CI failed, `actions_list` → `get_job_logs` for the failed job

### Working with an issue
1. `issue_read` → read the context
2. Implement → code/tests through the pipelines
3. `add_issue_comment` with the outcome; close only after the user confirms

## Error handling

| Error | Cause | Action |
|--------|---------|----------|
| 401 / Bad credentials | No token, or the token has expired or been revoked | Tell the user, stop |
| 403 / Resource not accessible by personal access token | The token has not been granted this permission | Say which permission is missing; do not work around it |
| 404 | Wrong repo/number, or the token is not for this repository | Check the parameters |
| 422 | Invalid data | Show the validation reason |

## Rules
- **The user performs push and merge.** Do not try to get them another way (another tool, git on the host).
- Closing an issue or PR (`issue_write`, `update_pull_request` with state closed) — only after the user confirms.
- PR body format — Markdown with ## Summary and ## Test plan
