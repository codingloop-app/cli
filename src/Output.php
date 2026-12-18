<?php

namespace CodingLoop\Cli;

/**
 * Writes to stdout / stderr: plain lines, simple tables, or JSON.
 */
class Output
{
    /**
     * @param  resource  $stdout
     * @param  resource  $stderr
     */
    public function __construct(private $stdout, private $stderr) {}

    public function line(string $text = ''): void
    {
        fwrite($this->stdout, $text."\n");
    }

    public function error(string $text): void
    {
        fwrite($this->stderr, $text."\n");
    }

    public function json(mixed $data): void
    {
        $this->line((string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<scalar|null>>  $rows
     */
    public function table(array $headers, array $rows): void
    {
        if ($rows === []) {
            $this->line('Nothing to show.');

            return;
        }

        $cells = array_map(fn (array $row) => array_map(fn ($cell) => $this->cell($cell), $row), $rows);
        $widths = array_map('mb_strlen', $headers);

        foreach ($cells as $row) {
            foreach ($row as $i => $cell) {
                $widths[$i] = max($widths[$i] ?? 0, mb_strlen($cell));
            }
        }

        $format = fn (array $row) => rtrim(implode('  ', array_map(
            fn ($cell, $i) => $cell.str_repeat(' ', $widths[$i] - mb_strlen($cell)),
            $row,
            array_keys($row),
        )));

        $this->line($format($headers));
        $this->line($format(array_map(fn ($width) => str_repeat('-', $width), $widths)));

        foreach ($cells as $row) {
            $this->line($format($row));
        }
    }

    /**
     * @param  array<string, scalar|null>  $pairs
     */
    public function details(array $pairs): void
    {
        $width = max(array_map('mb_strlen', array_keys($pairs)));

        foreach ($pairs as $label => $value) {
            $this->line(str_pad($label.':', $width + 2).$this->cell($value));
        }
    }

    private function cell(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }

        $text = preg_replace('/\s+/', ' ', (string) $value) ?? '';

        return mb_strlen($text) > 80 ? mb_substr($text, 0, 77).'...' : $text;
    }
}
