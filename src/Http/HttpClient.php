<?php

namespace CodingLoop\Cli\Http;

use CodingLoop\Cli\CliException;

/**
 * The HTTP layer the API client uses: curl in real use, a fake in tests.
 */
interface HttpClient
{
    /**
     * @param  array<string, string>  $headers
     * @return array{status: int, body: string}
     *
     * @throws CliException when the request could not be sent
     */
    public function send(string $method, string $url, array $headers, ?string $body = null): array;
}
