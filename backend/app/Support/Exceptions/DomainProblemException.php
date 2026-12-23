<?php

declare(strict_types=1);

namespace App\Support\Exceptions;

use RuntimeException;

class DomainProblemException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        public readonly string $detail,
        public readonly ?string $title = null,
        public readonly array $errors = [],
        public readonly array $headers = [],
        public readonly array $details = [],
    ) {
        parent::__construct($detail);
    }
}
