<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class WikipediaArticleFetchException extends RuntimeException
{
    public function __construct(
        string $message = 'Unable to load the Wikipedia article.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
