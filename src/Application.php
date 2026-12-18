<?php

namespace CodingLoop\Cli;

use CodingLoop\Cli\Http\HttpClient;

/**
 * The codingloop command: parses arguments, calls the REST API and prints
 * tables (or JSON with --json). run() returns the exit code.
 */
class Application
{
    private const HELP = <<<'TXT'
    CodingLoop CLI

    Usage: codingloop <command> [options]

    Account
      login [--token=TOKEN] [--url=URL]   Save an API token (asks for it when not given)
      logout                              Forget the saved token
      whoami                              Show the signed-in account

    Projects and errors
      projects list                       Projects you can access
      errors list [--project=ID|NAME] [--status=unresolved|resolved|ignored] [--limit=20]
      errors show <error-id>              One error with its details
      errors resolve <error-id> [--comment=TEXT]

    Monitors
      monitors list [--project=ID|NAME] [--status=up|down|paused]
      monitors show <monitor-id>
      uptime status [--project=ID|NAME]   What is down right now

    Assistants
      install-skill [--dir=PATH] [--force]  Write .claude/skills/codingloop/SKILL.md

    Options
      --json        Print the API response as JSON
      --url=URL     CodingLoop address (default: saved login, CODINGLOOP_URL, or https://codingloop.com)
      -h, --help    Show this help
      -V, --version Show the version

    Environment: CODINGLOOP_TOKEN overrides the saved token, CODINGLOOP_URL the address.
    TXT;

    private Output $output;

    private Config $config;

    /** @var list<string> */
    private array $arguments = [];

    /** @var array<string, string|true> */
    private array $options = [];

    /**
     * @param  array<string, string|false>  $env
     * @param  resource  $stdout
     * @param  resource  $stderr
     * @param  resource  $stdin
     */
    public function __construct(
        private readonly HttpClient $http,
        array $env,
        $stdout,
        $stderr,
        private $stdin,
        private readonly string $workingDirectory,
    ) {
        $this->output = new Output($stdout, $stderr);
        $this->config = new Config($env);
    }

    /**
     * @param  list<string>  $argv  arguments after the script name
     */
    public function run(array $argv): int
    {
        $this->parse($argv);

        try {
            return $this->dispatch();
        } catch (CliException $e) {
            $this->output->error('Error: '.$e->getMessage());

            return $e->getCode() > 0 ? $e->getCode() : 1;
        } catch (\JsonException $e) {
            $this->output->error('Error: the API returned a response that is not JSON.');

            return 1;
        }
    }

    private function dispatch(): int
    {
        if (isset($this->options['version']) || isset($this->options['V'])) {
            $this->output->line('codingloop '.ApiClient::VERSION);

            return 0;
        }

        $command = $this->arguments[0] ?? null;
        $action = $this->arguments[1] ?? null;

        if ($command === null || $command === 'help' || isset($this->options['help']) || isset($this->options['h'])) {
            $this->output->line(self::HELP);

            return 0;
        }

        return match ($command) {
            'login' => $this->login(),
            'logout' => $this->logout(),
            'whoami' => $this->whoami(),
            'projects' => match ($action ?? 'list') {
                'list' => $this->projects(),
                default => $this->unknown("projects {$action}"),
            },
            'errors' => match ($action ?? 'list') {
                'list' => $this->errors(),
                'show' => $this->error(),
                'resolve' => $this->resolve(),
                default => $this->unknown("errors {$action}"),
            },
            'monitors' => match ($action ?? 'list') {
                'list' => $this->monitors(),
                'show' => $this->monitor(),
                default => $this->unknown("monitors {$action}"),
            },
            'uptime' => match ($action ?? 'status') {
                'status' => $this->uptimeStatus(),
                default => $this->unknown("uptime {$action}"),
            },
            'install-skill' => $this->installSkill(),
            default => $this->unknown($command),
        };
    }

    // ==================== Account ====================

    private function login(): int
    {
        $url = rtrim($this->option('url') ?? $this->config->url(), '/');
        $token = $this->option('token');

        if ($token === null) {
            $this->output->line("Create an API token at {$url}/api-tokens, then paste it here.");
            $this->output->line('Token: ');
            $token = trim((string) fgets($this->stdin));
        }

        if ($token === '') {
            throw CliException::usage('No token given.');
        }

        $me = (new ApiClient($this->http, $url, $token))->get('me');
        $this->config->save($url, $token);

        $name = $me['user']['name'] ?? 'unknown';
        $email = $me['user']['email'] ?? '';
        $this->output->line("Logged in to {$url} as {$name} {$email}.");
        $this->output->line('Token saved to '.$this->config->path().' (readable by you only).');

        return 0;
    }

    private function logout(): int
    {
        $this->output->line($this->config->forget() ? 'Logged out.' : 'No saved login.');

        return 0;
    }

    private function whoami(): int
    {
        $me = $this->api()->get('me');

        if ($this->wantsJson()) {
            $this->output->json($me);

            return 0;
        }

        $this->output->details([
            'Name' => $me['user']['name'] ?? null,
            'Email' => $me['user']['email'] ?? null,
            'Team' => $me['current_team']['name'] ?? null,
            'Server' => $this->baseUrl(),
        ]);

        return 0;
    }

    // ==================== Projects and errors ====================

    private function projects(): int
    {
        $response = $this->api()->get('projects', ['per_page' => 100]);

        if ($this->wantsJson()) {
            $this->output->json($response);

            return 0;
        }

        $this->output->table(['ID', 'NAME', 'URL'], array_map(
            fn (array $p) => [$p['ulid'] ?? null, $p['name'] ?? null, $p['url'] ?? null],
            $response['data'] ?? [],
        ));

        return 0;
    }

    private function errors(): int
    {
        $limit = max(1, min(100, (int) ($this->option('limit') ?? 20)));
        $response = $this->api()->get('errors', [
            'project_id' => $this->projectId(),
            'status' => $this->option('status') ?? 'unresolved',
            'per_page' => $limit,
        ]);

        if ($this->wantsJson()) {
            $this->output->json($response);

            return 0;
        }

        $this->output->table(['ID', 'PROJECT', 'ERROR', 'EVENTS', 'LAST SEEN'], array_map(
            fn (array $e) => [
                $e['ulid'] ?? null,
                $e['project']['name'] ?? null,
                trim(($e['type'] ?? '').': '.($e['message'] ?? ''), ': '),
                $e['occurrences_count'] ?? null,
                $e['last_seen_at'] ?? null,
            ],
            $response['data'] ?? [],
        ));

        return 0;
    }

    private function error(): int
    {
        $response = $this->api()->get('errors/'.rawurlencode($this->requiredArgument(2, 'error-id')));

        if ($this->wantsJson()) {
            $this->output->json($response);

            return 0;
        }

        $e = $response['data'] ?? $response;
        $this->output->details([
            'ID' => $e['ulid'] ?? null,
            'Project' => $e['project']['name'] ?? null,
            'Type' => $e['type'] ?? null,
            'Message' => $e['message'] ?? null,
            'Location' => isset($e['file']) ? $e['file'].(isset($e['line']) ? ':'.$e['line'] : '') : null,
            'Status' => $e['status'] ?? null,
            'Level' => $e['level'] ?? null,
            'Environment' => $e['environment'] ?? null,
            'Events' => $e['occurrences_count'] ?? null,
            'Users affected' => $e['affected_users'] ?? null,
            'First seen' => $e['first_seen_at'] ?? null,
            'Last seen' => $e['last_seen_at'] ?? null,
            'Assignee' => $e['assignee']['name'] ?? null,
        ]);

        return 0;
    }

    private function resolve(): int
    {
        $id = $this->requiredArgument(2, 'error-id');
        $response = $this->api()->post('errors/'.rawurlencode($id).'/resolve', array_filter([
            'comment' => $this->option('comment'),
        ]));

        if ($this->wantsJson()) {
            $this->output->json($response);

            return 0;
        }

        $this->output->line("Resolved {$id}.");

        return 0;
    }

    // ==================== Monitors ====================

    private function monitors(): int
    {
        $status = $this->option('status');
        $response = $this->api()->get('uptime-monitors', [
            'project_id' => $this->projectId(),
            // "paused" is not a stored status (the monitor is inactive), so it is filtered here
            'status' => $status === 'paused' ? null : $status,
            'per_page' => 100,
        ]);

        if ($status !== null) {
            $response['data'] = array_values(array_filter(
                $response['data'] ?? [],
                fn (array $m) => $this->monitorStatus($m) === $status,
            ));
        }

        if ($this->wantsJson()) {
            $this->output->json($response);

            return 0;
        }

        $this->output->table(['ID', 'NAME', 'URL', 'STATUS', 'UPTIME'], array_map(
            fn (array $m) => [
                $m['ulid'] ?? null,
                $m['name'] ?? null,
                $m['url'] ?? null,
                $this->monitorStatus($m),
                isset($m['uptime_percentage']) ? round((float) $m['uptime_percentage'], 2).'%' : null,
            ],
            $response['data'] ?? [],
        ));

        return 0;
    }

    private function monitor(): int
    {
        $response = $this->api()->get('uptime-monitors/'.rawurlencode($this->requiredArgument(2, 'monitor-id')));

        if ($this->wantsJson()) {
            $this->output->json($response);

            return 0;
        }

        $m = $response['data'] ?? $response;
        $this->output->details([
            'ID' => $m['ulid'] ?? null,
            'Name' => $m['name'] ?? null,
            'URL' => $m['url'] ?? null,
            'Status' => $this->monitorStatus($m),
            'Uptime' => isset($m['uptime_percentage']) ? round((float) $m['uptime_percentage'], 2).'%' : null,
            'Checks' => $m['total_checks'] ?? null,
            'Failed checks' => $m['failed_checks'] ?? null,
            'Interval' => isset($m['check_interval']) ? $m['check_interval'].'s' : null,
            'Last check' => $m['last_check_at'] ?? null,
        ]);

        return 0;
    }

    private function uptimeStatus(): int
    {
        $monitors = $this->api()->get('uptime-monitors', ['project_id' => $this->projectId(), 'per_page' => 100])['data'] ?? [];
        $down = array_values(array_filter($monitors, fn (array $m) => $this->monitorStatus($m) === 'down'));
        $paused = array_filter($monitors, fn (array $m) => $this->monitorStatus($m) === 'paused');
        $summary = [
            'total' => count($monitors),
            'down' => count($down),
            'paused' => count($paused),
            'up' => count($monitors) - count($down) - count($paused),
            'down_monitors' => $down,
        ];

        if ($this->wantsJson()) {
            $this->output->json($summary);

            return 0;
        }

        if ($monitors === []) {
            $this->output->line('No uptime monitors.');

            return 0;
        }

        $this->output->line("{$summary['up']} up, {$summary['down']} down, {$summary['paused']} paused ({$summary['total']} monitors).");

        if ($down !== []) {
            $this->output->line();
            $this->output->table(['ID', 'NAME', 'URL', 'LAST CHECK'], array_map(
                fn (array $m) => [$m['ulid'] ?? null, $m['name'] ?? null, $m['url'] ?? null, $m['last_check_at'] ?? null],
                $down,
            ));
        }

        // A non-zero exit lets scripts react to an outage
        return $down === [] ? 0 : 3;
    }

    /**
     * @param  array<string, mixed>  $monitor
     */
    private function monitorStatus(array $monitor): string
    {
        if (($monitor['is_active'] ?? true) === false) {
            return 'paused';
        }

        return (string) ($monitor['status'] ?? 'pending');
    }

    // ==================== Assistants ====================

    private function installSkill(): int
    {
        $base = rtrim($this->option('dir') ?? $this->workingDirectory, '/');
        $path = $base.'/.claude/skills/codingloop/SKILL.md';

        if (is_file($path) && ! isset($this->options['force'])) {
            throw CliException::usage("{$path} already exists. Add --force to replace it.");
        }

        $template = (string) file_get_contents(dirname(__DIR__).'/resources/SKILL.md');
        $content = str_replace('{{MCP_URL}}', $this->baseUrl().'/mcp', $template);

        if (! is_dir(dirname($path)) && ! mkdir(dirname($path), 0755, true) && ! is_dir(dirname($path))) {
            throw new CliException('Could not create '.dirname($path).'.');
        }

        file_put_contents($path, $content);

        $this->output->line("Wrote {$path}");
        $this->output->line();
        $this->output->line('The same instructions work for other assistants:');
        $this->output->line("  Cursor: copy it to {$base}/.cursor/rules/codingloop.mdc");
        $this->output->line("  Codex:  copy it to ~/.codex/skills/codingloop/SKILL.md, or add it to {$base}/AGENTS.md");
        $this->output->line();
        $this->output->line('MCP server: '.$this->baseUrl().'/mcp');

        return 0;
    }

    // ==================== Helpers ====================

    private function api(): ApiClient
    {
        return new ApiClient($this->http, $this->baseUrl(), $this->config->token());
    }

    private function baseUrl(): string
    {
        return rtrim($this->option('url') ?? $this->config->url(), '/');
    }

    /**
     * --project as given when it is a project id (ULID), else looked up by name.
     */
    private function projectId(): ?string
    {
        $project = $this->option('project');

        if ($project === null || preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $project) === 1) {
            return $project;
        }

        $projects = $this->api()->get('projects', ['per_page' => 100])['data'] ?? [];
        $matches = array_values(array_filter($projects, fn (array $p) => strcasecmp((string) ($p['name'] ?? ''), $project) === 0));

        return match (count($matches)) {
            1 => (string) $matches[0]['ulid'],
            0 => throw new CliException("No project named \"{$project}\". Run \"codingloop projects list\"."),
            default => throw new CliException("More than one project is named \"{$project}\". Use its id."),
        };
    }

    private function requiredArgument(int $index, string $name): string
    {
        $value = $this->arguments[$index] ?? '';

        if ($value === '') {
            throw CliException::usage("Missing <{$name}>. Run \"codingloop help\".");
        }

        return $value;
    }

    private function option(string $name): ?string
    {
        $value = $this->options[$name] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function wantsJson(): bool
    {
        return isset($this->options['json']);
    }

    private function unknown(string $command): int
    {
        throw CliException::usage("Unknown command \"{$command}\". Run \"codingloop help\".");
    }

    /**
     * @param  list<string>  $argv
     */
    private function parse(array $argv): void
    {
        $valued = ['token', 'url', 'project', 'status', 'limit', 'comment', 'dir'];

        for ($i = 0; $i < count($argv); $i++) {
            $arg = $argv[$i];

            if (str_starts_with($arg, '--')) {
                [$name, $value] = array_pad(explode('=', substr($arg, 2), 2), 2, null);

                if ($value === null && in_array($name, $valued, true) && isset($argv[$i + 1]) && ! str_starts_with($argv[$i + 1], '-')) {
                    $value = $argv[++$i];
                }

                $this->options[$name] = $value ?? true;
            } elseif (preg_match('/^-([a-zA-Z])$/', $arg, $short) === 1) {
                $this->options[$short[1]] = true;
            } else {
                $this->arguments[] = $arg;
            }
        }
    }
}
