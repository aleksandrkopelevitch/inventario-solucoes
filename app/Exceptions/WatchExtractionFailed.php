<?php

namespace App\Exceptions;

use RuntimeException;

/** The model answered a watch scan with something that is not the list it was asked for. */
class WatchExtractionFailed extends RuntimeException
{
    public static function unreadable(): self
    {
        return new self('The model did not return a readable list of items, twice.');
    }
}
