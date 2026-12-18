<?php

namespace CodingLoop\Cli;

/**
 * The saved login: ~/.config/codingloop/config.json (or $XDG_CONFIG_HOME,
 * or $CODINGLOOP_CONFIG_DIR), readable by the owner only. The
 * CODINGLOOP_TOKEN and CODINGLOOP_URL environment variables win over it.
 */
class Config
{
    public const DEFAULT_URL = 'https://codingloop.com';

    /**
     * @param  array<string, string|false>  $env
     */
    public function __construct(private readonly array $env) {}

    public function directory(): string
    {
        if ($dir = $this->env('CODINGLOOP_CONFIG_DIR')) {
            return rtrim($dir, '/');
        }

        $base = $this->env('XDG_CONFIG_HOME') ?: rtrim((string) $this->env('HOME'), '/').'/.config';

        return rtrim($base, '/').'/codingloop';
    }

    public function path(): string
    {
        return $this->directory().'/config.json';
    }

    /**
     * @return array{url?: string, token?: string}
     */
    public function stored(): array
    {
        $path = $this->path();

        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    public function token(): ?string
    {
        return $this->env('CODINGLOOP_TOKEN') ?: ($this->stored()['token'] ?? null);
    }

    public function url(): string
    {
        $url = $this->env('CODINGLOOP_URL') ?: ($this->stored()['url'] ?? self::DEFAULT_URL);

        return rtrim($url, '/');
    }

    /**
     * Saves the login, readable and writable by the owner only (0600).
     */
    public function save(string $url, string $token): void
    {
        $dir = $this->directory();

        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new CliException("Could not create {$dir}.");
        }

        $path = $this->path();
        $json = json_encode(['url' => rtrim($url, '/'), 'token' => $token], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";

        // Create it private before the token is written
        $previous = umask(0077);

        try {
            if (file_put_contents($path, $json, LOCK_EX) === false) {
                throw new CliException("Could not write {$path}.");
            }
        } finally {
            umask($previous);
        }

        chmod($path, 0600);
    }

    public function forget(): bool
    {
        $path = $this->path();

        return is_file($path) && unlink($path);
    }

    private function env(string $name): ?string
    {
        $value = $this->env[$name] ?? false;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
