<?php

namespace CodingLoop\Cli\Http;

use CodingLoop\Cli\CliException;

/**
 * Sends requests with PHP's curl extension.
 */
class CurlClient implements HttpClient
{
    public function __construct(private readonly int $timeout = 30) {}

    public function send(string $method, string $url, array $headers, ?string $body = null): array
    {
        if (! function_exists('curl_init')) {
            throw new CliException('The PHP curl extension is required.');
        }

        $handle = curl_init($url);
        $lines = [];

        foreach ($headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }

        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $this->timeout,
        ]);

        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        $response = curl_exec($handle);

        if ($response === false) {
            $error = curl_error($handle);

            throw new CliException("Could not reach {$url}: {$error}");
        }

        return ['status' => (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), 'body' => (string) $response];
    }
}
