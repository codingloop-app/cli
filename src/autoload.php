<?php

/**
 * Loads the CLI's classes without Composer (a plain clone of the
 * repository). Composer installs use the PSR-4 map in composer.json instead.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'CodingLoop\\Cli\\';

    if (! str_starts_with($class, $prefix)) {
        return;
    }

    $file = __DIR__.'/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

    if (is_file($file)) {
        require $file;
    }
});
