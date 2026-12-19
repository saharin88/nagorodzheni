<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class ProfileGenerationException extends RuntimeException
{
    public function __construct(
        string $message = 'Unable to generate the profile.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
