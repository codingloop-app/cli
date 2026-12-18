<?php

namespace CodingLoop\Cli\Tests;

use CodingLoop\Cli\Http\HttpClient;
use PHPUnit\Framework\Assert;

/**
 * Answers requests from a list of "METHOD path" => [status, body] stubs
 * and records what was sent.
 */
class FakeHttpClient implements HttpClient
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string|null}> */
    public array $sent = [];

    /**
     * @param  array<string, array{0: int, 1: array<string, mixed>}>  $stubs  keyed by "METHOD /api/v1/path" (query ignored)
     */
    public function __construct(private array $stubs = []) {}

    public function send(string $method, string $url, array $headers, ?string $body = null): array
    {
        $this->sent[] = compact('method', 'url', 'headers', 'body');
        $key = $method.' '.parse_url($url, PHP_URL_PATH);

        if (! isset($this->stubs[$key])) {
            Assert::fail("Unexpected request: {$key}");
        }

        [$status, $data] = $this->stubs[$key];

        return ['status' => $status, 'body' => json_encode($data)];
    }

    /**
     * @return array<string, string>
     */
    public function lastQuery(): array
    {
        parse_str((string) parse_url(end($this->sent)['url'], PHP_URL_QUERY), $query);

        return $query;
    }
}
