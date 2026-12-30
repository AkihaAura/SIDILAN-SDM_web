<?php

namespace App\Exceptions;

use Exception;

class DomainActionException extends Exception
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 409,
        public readonly array $context = []
    ) {
        parent::__construct($message, $statusCode);
    }
}