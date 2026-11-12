<?php

namespace Datalogix\DataTable\Exceptions;

use RuntimeException;

/**
 * A disk that doesn't throw (Laravel's default) gives no stream for a file it can't read.
 *
 * @phpstan-consistent-constructor
 */
class UnreadableFileException extends RuntimeException
{
    public static function onDisk(string $path, string $disk): static
    {
        return new static("The file [{$path}] on the [{$disk}] disk could not be read.");
    }
}
