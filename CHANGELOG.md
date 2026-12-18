# Changelog

All notable changes to `codingloop/cli` are listed here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [1.0.0] - 2026-12-18

First public release.

### Added

- `login` (checks the token, saves it readable by the owner only), `logout` and `whoami`.
- `projects list`.
- `errors list` with `--project` (id or name), `--status` and `--limit`; `errors show`; `errors resolve` with `--comment`.
- `monitors list` with `--project` and `--status=up|down|paused`; `monitors show`.
- `uptime status`, which exits with code 3 when a monitor is down.
- `install-skill`, which writes a Claude Code skill for this CLI and the CodingLoop MCP server.
- `--json` on every command, `CODINGLOOP_TOKEN` and `CODINGLOOP_URL` environment variables.

[1.0.0]: https://github.com/codingloop-app/cli/releases/tag/v1.0.0
