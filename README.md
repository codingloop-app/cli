# CodingLoop CLI

Check errors, uptime monitors and projects in [CodingLoop](https://codingloop.com) from your terminal, and give your AI coding assistant the same access.

Plain PHP 8.2+ with the `curl`, `json` and `mbstring` extensions. No other dependencies.

## Install

### Composer (global)

```bash
composer global require codingloop/cli
# make sure Composer's global bin folder is on your PATH:
export PATH="$(composer global config bin-dir --absolute -q):$PATH"
codingloop --version
```

### From source

```bash
git clone https://github.com/codingloop-app/cli.git codingloop-cli
cd codingloop-cli
php codingloop help
# or put it on your PATH:
ln -s "$PWD/codingloop" /usr/local/bin/codingloop
```

The script loads its own classes, so a plain clone works without `composer install`.

## Log in

Create an API token in CodingLoop (**Account → API tokens**, at `https://codingloop.com/api-tokens`), then:

```bash
codingloop login                       # asks for the token
codingloop login --token=YOUR_TOKEN    # or pass it
codingloop login --url=https://monitoring.example.com   # another CodingLoop address
```

The token is checked against the API and saved to `~/.config/codingloop/config.json` (or `$XDG_CONFIG_HOME/codingloop/`), readable by you only (`0600`).
Instead of logging in you can set `CODINGLOOP_TOKEN` (and `CODINGLOOP_URL`) in the environment, which also wins over the saved file. `codingloop logout` deletes the file.

A read-only token (`projects:read`, `errors:read`, `uptime:read`) is enough for everything except `errors resolve`, which needs `errors:write`.

## Commands

```bash
codingloop projects list
codingloop errors list [--project=ID|NAME] [--status=unresolved|resolved|ignored] [--limit=20]
codingloop errors show <error-id>
codingloop errors resolve <error-id> [--comment="Fixed in #123"]
codingloop monitors list [--project=ID|NAME] [--status=up|down|paused]
codingloop monitors show <monitor-id>
codingloop uptime status [--project=ID|NAME]     # exits 3 when something is down
codingloop whoami
codingloop install-skill [--dir=PATH] [--force]
```

Add `--json` to any command to print the API response as JSON, for scripts and AI assistants.

Exit codes: `0` success, `1` an API or network error, `2` a usage error (unknown command, missing argument), `3` from `uptime status` when a monitor is down.

## AI assistants

`codingloop install-skill` writes `.claude/skills/codingloop/SKILL.md` in the current project. It tells Claude Code how to use this CLI and the CodingLoop MCP server, so you can ask "what's broken in production?" and get real data.
It also prints where the same file goes for Cursor (`.cursor/rules/codingloop.mdc`) and Codex (`~/.codex/skills/codingloop/SKILL.md` or `AGENTS.md`).

The MCP server lives at `https://codingloop.com/mcp`. MCP clients that support OAuth sign in with your CodingLoop account; others can send an API token as a Bearer token.

## Development

```bash
composer install
composer test        # or: vendor/bin/phpunit
```

The tests use a fake HTTP layer, so they never call a real server.

## License

MIT. See [LICENSE](LICENSE).
