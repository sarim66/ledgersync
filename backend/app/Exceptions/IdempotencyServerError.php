<?php

namespace App\Exceptions;

use Symfony\Component\HttpFoundation\Response;
use RuntimeException;

class IdempotencyServerError extends RuntimeException
{
    public function __construct(
        public readonly Response $response
    ) {
        parent::__construct(
            'Server error response; rolling back idempotency transaction.'
        );
    }
}