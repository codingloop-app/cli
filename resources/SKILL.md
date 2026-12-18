---
name: codingloop
description: Look up and act on CodingLoop monitoring data (application errors, uptime monitors, projects) from the terminal with the codingloop CLI or the CodingLoop MCP server. Use when the person asks what is broken or down, about a production error, or to resolve an error.
---

# CodingLoop

CodingLoop monitors this app: application errors, uptime and other monitors, servers and performance.
Use it to answer "what is broken?" with real data instead of guessing, and to close the loop after a fix.

## CLI

The `codingloop` CLI is installed and logged in (`codingloop login`, or the `CODINGLOOP_TOKEN` environment variable).
Add `--json` to any command for machine-readable output; prefer it when you need to read fields.

| Task | Command |
| --- | --- |
| Projects you can access | `codingloop projects list` |
| Unresolved errors | `codingloop errors list --project=<project id or name> [--status=unresolved] [--limit=20]` |
| One error (stack, tags, counts) | `codingloop errors show <error id>` |
| Mark an error resolved after a fix ships | `codingloop errors resolve <error id> --comment="Fixed in <commit or PR>"` |
| Uptime monitors | `codingloop monitors list [--project=<id>]` |
| One monitor | `codingloop monitors show <monitor id>` |
| What is down right now | `codingloop uptime status [--project=<id>]` |
| Signed-in account | `codingloop whoami` |

Error and monitor ids are the `ulid` values in the output.

## MCP server

If an MCP connection named `codingloop` is available, its tools give the same data plus actions:
reading with `list_projects`, `get_project_health`, `list_errors`, `get_error`, `list_monitors`, `get_check_history`,
`list_incidents` and `get_ssl_expiry`; acting with `resolve_error`, `unresolve_error`, `snooze_error`, `assign_error`,
`comment_on_error`, `pause_monitor`, `resume_monitor`, `recheck_uptime_monitor`, `start_maintenance` and `stop_maintenance`.
Server URL: `{{MCP_URL}}` (sign in with OAuth, or send an API token as a Bearer token).

## Rules

- Read before you act: look at an error with `errors show` before resolving it, and only resolve errors whose fix is merged or deployed.
- Say which project and error id you changed.
- A "not found" or "not allowed" answer means the token or role lacks access. Tell the person; do not retry another way.
