<?php

namespace CodingLoop\Cli\Tests;

use CodingLoop\Cli\Application;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../src/autoload.php';
require_once __DIR__.'/FakeHttpClient.php';

/**
 * The codingloop CLI against a fake HTTP layer: login and token storage,
 * each command's request and output, --json, and API errors.
 */
class ApplicationTest extends TestCase
{
    private string $home;

    private string $stdout = '';

    private string $stderr = '';

    protected function setUp(): void
    {
        $this->home = sys_get_temp_dir().'/codingloop-cli-'.bin2hex(random_bytes(6));
        mkdir($this->home, 0700, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->home));
    }

    /**
     * @param  list<string>  $argv
     * @param  array<string, string>  $env
     */
    private function runCli(FakeHttpClient $http, array $argv, array $env = [], string $input = ''): int
    {
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $in = fopen('php://memory', 'w+');
        fwrite($in, $input);
        rewind($in);

        $code = (new Application($http, ['HOME' => $this->home] + $env, $out, $err, $in, $this->home))->run($argv);

        rewind($out);
        rewind($err);
        $this->stdout = (string) stream_get_contents($out);
        $this->stderr = (string) stream_get_contents($err);

        return $code;
    }

    private function loggedIn(): array
    {
        return ['CODINGLOOP_TOKEN' => 'secret-token', 'CODINGLOOP_URL' => 'https://cl.test'];
    }

    private function error(array $overrides = []): array
    {
        return [
            'ulid' => '01JERR0000000000000000000A', 'type' => 'TypeError', 'message' => 'Cannot read total',
            'status' => 'unresolved', 'occurrences_count' => 12, 'last_seen_at' => '2026-12-09T10:00:00Z',
            'project' => ['ulid' => '01JPRJ0000000000000000000A', 'name' => 'Shop'],
            ...$overrides,
        ];
    }

    public function test_login_checks_the_token_and_saves_it_readable_by_the_owner_only(): void
    {
        $http = new FakeHttpClient(['GET /api/v1/me' => [200, ['user' => ['name' => 'Ada', 'email' => 'ada@example.com']]]]);

        $code = $this->runCli($http, ['login', '--url=https://cl.test/'], input: "pasted-token\n");

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Logged in to https://cl.test as Ada', $this->stdout);
        $this->assertSame('Bearer pasted-token', $http->sent[0]['headers']['Authorization']);

        $path = $this->home.'/.config/codingloop/config.json';
        $this->assertSame(['url' => 'https://cl.test', 'token' => 'pasted-token'], json_decode((string) file_get_contents($path), true));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));
    }

    public function test_a_rejected_token_is_not_saved(): void
    {
        $http = new FakeHttpClient(['GET /api/v1/me' => [401, ['message' => 'Unauthenticated.']]]);

        $code = $this->runCli($http, ['login', '--token', 'bad', '--url=https://cl.test']);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('expired or revoked', $this->stderr);
        $this->assertFileDoesNotExist($this->home.'/.config/codingloop/config.json');
    }

    public function test_the_saved_token_is_used_and_the_environment_wins(): void
    {
        $http = new FakeHttpClient(['GET /api/v1/projects' => [200, ['data' => []]]]);
        $this->runCli(new FakeHttpClient(['GET /api/v1/me' => [200, ['user' => []]]]), ['login', '--token=saved', '--url=https://cl.test']);

        $this->runCli($http, ['projects', 'list']);
        $this->runCli($http, ['projects', 'list'], ['CODINGLOOP_TOKEN' => 'from-env']);

        $this->assertSame('https://cl.test/api/v1/projects?per_page=100', $http->sent[0]['url']);
        $this->assertSame('Bearer saved', $http->sent[0]['headers']['Authorization']);
        $this->assertSame('Bearer from-env', $http->sent[1]['headers']['Authorization']);
    }

    public function test_commands_without_a_token_say_how_to_log_in(): void
    {
        $code = $this->runCli(new FakeHttpClient, ['errors', 'list']);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('codingloop login', $this->stderr);
    }

    public function test_projects_list_prints_a_table(): void
    {
        $http = new FakeHttpClient(['GET /api/v1/projects' => [200, ['data' => [
            ['ulid' => '01JPRJ0000000000000000000A', 'name' => 'Shop', 'url' => 'https://shop.test'],
        ]]]]);

        $this->assertSame(0, $this->runCli($http, ['projects', 'list'], $this->loggedIn()));
        $this->assertMatchesRegularExpression('/ID\s+NAME\s+URL/', $this->stdout);
        $this->assertStringContainsString('01JPRJ0000000000000000000A  Shop  https://shop.test', $this->stdout);
    }

    public function test_errors_list_filters_and_looks_projects_up_by_name(): void
    {
        $http = new FakeHttpClient([
            'GET /api/v1/projects' => [200, ['data' => [['ulid' => '01JPRJ0000000000000000000A', 'name' => 'Shop']]]],
            'GET /api/v1/errors' => [200, ['data' => [$this->error()]]],
        ]);

        $this->assertSame(0, $this->runCli($http, ['errors', 'list', '--project', 'shop', '--limit=5'], $this->loggedIn()));

        $this->assertSame(['project_id' => '01JPRJ0000000000000000000A', 'status' => 'unresolved', 'per_page' => '5'], $http->lastQuery());
        $this->assertStringContainsString('TypeError: Cannot read total', $this->stdout);
    }

    public function test_a_numeric_project_is_looked_up_by_name(): void
    {
        $http = new FakeHttpClient([
            'GET /api/v1/projects' => [200, ['data' => [['ulid' => '01JPRJ0000000000000000000B', 'name' => '2026']]]],
            'GET /api/v1/errors' => [200, ['data' => []]],
        ]);

        $this->assertSame(0, $this->runCli($http, ['errors', 'list', '--project=2026'], $this->loggedIn()));
        $this->assertSame('01JPRJ0000000000000000000B', $http->lastQuery()['project_id']);
    }

    public function test_errors_show_and_json_output(): void
    {
        $http = new FakeHttpClient(['GET /api/v1/errors/01JERR0000000000000000000A' => [200, ['data' => $this->error(['file' => 'app/Cart.php', 'line' => 12])]]]);

        $this->runCli($http, ['errors', 'show', '01JERR0000000000000000000A'], $this->loggedIn());
        $this->assertStringContainsString('app/Cart.php:12', $this->stdout);

        $this->runCli($http, ['errors', 'show', '01JERR0000000000000000000A', '--json'], $this->loggedIn());
        $this->assertSame('TypeError', json_decode($this->stdout, true)['data']['type']);
    }

    public function test_errors_resolve_posts_the_comment(): void
    {
        $http = new FakeHttpClient(['POST /api/v1/errors/01JERR0000000000000000000A/resolve' => [200, ['data' => $this->error(['status' => 'resolved'])]]]);

        $this->assertSame(0, $this->runCli($http, ['errors', 'resolve', '01JERR0000000000000000000A', '--comment=Fixed in #12'], $this->loggedIn()));

        $this->assertSame('{"comment":"Fixed in #12"}', $http->sent[0]['body']);
        $this->assertStringContainsString('Resolved 01JERR0000000000000000000A', $this->stdout);
    }

    public function test_api_errors_are_shown_plainly(): void
    {
        $http = new FakeHttpClient(['POST /api/v1/errors/01JERR0000000000000000000A/resolve' => [403, ['message' => 'This token does not have the "errors:write" scope.']]]);

        $this->assertSame(1, $this->runCli($http, ['errors', 'resolve', '01JERR0000000000000000000A'], $this->loggedIn()));
        $this->assertStringContainsString('errors:write', $this->stderr);

        $this->assertSame(2, $this->runCli($http, ['errors', 'show'], $this->loggedIn()));
        $this->assertStringContainsString('Missing <error-id>', $this->stderr);
    }

    public function test_monitors_and_uptime_status(): void
    {
        $monitors = [
            ['ulid' => '01JMON0000000000000000000A', 'name' => 'Home', 'url' => 'https://shop.test', 'status' => 'up', 'is_active' => true, 'uptime_percentage' => 99.987],
            ['ulid' => '01JMON0000000000000000000B', 'name' => 'Checkout', 'url' => 'https://shop.test/pay', 'status' => 'down', 'is_active' => true, 'last_check_at' => '2026-12-09T10:00:00Z'],
            ['ulid' => '01JMON0000000000000000000C', 'name' => 'Old', 'url' => 'https://old.test', 'status' => 'up', 'is_active' => false],
        ];
        $http = new FakeHttpClient([
            'GET /api/v1/uptime-monitors' => [200, ['data' => $monitors]],
            'GET /api/v1/uptime-monitors/01JMON0000000000000000000A' => [200, ['data' => $monitors[0]]],
        ]);

        $this->assertSame(0, $this->runCli($http, ['monitors', 'list'], $this->loggedIn()));
        $this->assertStringContainsString('99.99%', $this->stdout);
        $this->assertStringContainsString('paused', $this->stdout);

        $this->assertSame(0, $this->runCli($http, ['monitors', 'show', '01JMON0000000000000000000A'], $this->loggedIn()));
        $this->assertStringContainsString('Home', $this->stdout);

        // Exit 3 when something is down, so scripts can react
        $this->assertSame(3, $this->runCli($http, ['uptime', 'status'], $this->loggedIn()));
        $this->assertStringContainsString('1 up, 1 down, 1 paused (3 monitors)', $this->stdout);
        $this->assertStringContainsString('Checkout', $this->stdout);

        $this->runCli($http, ['uptime', 'status', '--json'], $this->loggedIn());
        $this->assertSame(1, json_decode($this->stdout, true)['down']);
    }

    public function test_monitors_list_filters_paused_monitors_itself(): void
    {
        $http = new FakeHttpClient(['GET /api/v1/uptime-monitors' => [200, ['data' => [
            ['ulid' => '01JMON0000000000000000000A', 'name' => 'Home', 'status' => 'up', 'is_active' => true],
            ['ulid' => '01JMON0000000000000000000C', 'name' => 'Old', 'status' => 'up', 'is_active' => false],
        ]]]]);

        $this->assertSame(0, $this->runCli($http, ['monitors', 'list', '--status=paused'], $this->loggedIn()));

        // The API has no "paused" status, so it is not sent
        $this->assertArrayNotHasKey('status', $http->lastQuery());
        $this->assertStringContainsString('Old', $this->stdout);
        $this->assertStringNotContainsString('Home', $this->stdout);

        $this->runCli($http, ['monitors', 'list', '--status=up'], $this->loggedIn());
        $this->assertSame('up', $http->lastQuery()['status']);
        $this->assertStringContainsString('Home', $this->stdout);
        $this->assertStringNotContainsString('Old', $this->stdout);
    }

    public function test_install_skill_writes_the_skill_and_prints_other_assistants_paths(): void
    {
        $this->assertSame(0, $this->runCli(new FakeHttpClient, ['install-skill'], ['CODINGLOOP_URL' => 'https://cl.test']));

        $skill = (string) file_get_contents($this->home.'/.claude/skills/codingloop/SKILL.md');
        $this->assertStringStartsWith("---\nname: codingloop", $skill);
        $this->assertStringContainsString('codingloop errors list', $skill);
        $this->assertStringContainsString('https://cl.test/mcp', $skill);
        $this->assertStringContainsString('.cursor/rules/codingloop.mdc', $this->stdout);
        $this->assertStringContainsString('Codex', $this->stdout);

        // Never overwrites without --force
        $this->assertSame(2, $this->runCli(new FakeHttpClient, ['install-skill']));
        $this->assertSame(0, $this->runCli(new FakeHttpClient, ['install-skill', '--force']));
    }

    public function test_help_and_unknown_commands(): void
    {
        $this->assertSame(0, $this->runCli(new FakeHttpClient, []));
        $this->assertStringContainsString('Usage: codingloop', $this->stdout);

        $this->assertSame(2, $this->runCli(new FakeHttpClient, ['deploy']));
        $this->assertStringContainsString('Unknown command "deploy"', $this->stderr);
    }
}
