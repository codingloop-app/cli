<?php

namespace CodingLoop\Cli;

use RuntimeException;

/**
 * A problem to show the person (bad input, API error, no token). The CLI
 * prints the message and exits with the code.
 */
class CliException extends RuntimeException
{
    public static function usage(string $message): self
    {
        return new self($message, 2);
    }
}
