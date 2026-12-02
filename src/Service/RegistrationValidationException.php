<?php

namespace App\Service;

final class RegistrationValidationException extends \InvalidArgumentException
{
    /**
     * @param array<string, string> $errors
     */
    public function __construct(public readonly array $errors, ?\Throwable $previous = null)
    {
        parent::__construct(reset($errors) ?: 'registration.failed', 0, $previous);
    }
}
