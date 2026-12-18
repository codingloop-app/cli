<?php

namespace CodingLoop\Cli;

use CodingLoop\Cli\Http\HttpClient;

/**
 * The CodingLoop REST API (/api/v1) with a personal API token.
 */
class ApiClient
{
    public const VERSION = '1.0.0';

    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl,
        private readonly ?string $token,
    ) {}

    /**
     * @param  array<string, scalar|null>  $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        $query = array_filter($query, fn ($value) => $value !== null && $value !== '');
        $url = $this->url($path).($query === [] ? '' : '?'.http_build_query($query));

        return $this->send('GET', $url);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function post(string $path, array $body = []): array
    {
        return $this->send('POST', $this->url($path), json_encode((object) $body, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function send(string $method, string $url, ?string $body = null): array
    {
        if ($this->token === null || $this->token === '') {
            throw new CliException('Not logged in. Run "codingloop login" or set CODINGLOOP_TOKEN.');
        }

        $headers = [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$this->token,
            'User-Agent' => 'codingloop-cli/'.self::VERSION,
        ];

        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }

        $response = $this->http->send($method, $url, $headers, $body);
        $data = json_decode($response['body'], true);
        $data = is_array($data) ? $data : [];

        if ($response['status'] >= 200 && $response['status'] < 300) {
            return $data;
        }

        $message = match ($response['status']) {
            401 => 'The API token is missing, expired or revoked. Run "codingloop login" again.',
            403 => $data['message'] ?? 'This token is not allowed to do that (check its scopes and your project role).',
            404 => 'Not found, or you do not have access to it.',
            429 => 'Too many requests. Wait a minute and try again.',
            default => $data['message'] ?? "The API returned HTTP {$response['status']}.",
        };

        if ($response['status'] === 422 && isset($data['errors']) && is_array($data['errors'])) {
            $first = array_values($data['errors'])[0] ?? null;
            $message = is_array($first) ? (string) ($first[0] ?? $message) : $message;
        }

        throw new CliException($message, 1);
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/').'/api/v1/'.ltrim($path, '/');
    }
}
