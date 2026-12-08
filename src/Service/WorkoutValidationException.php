<?php

namespace App\Service;

class WorkoutValidationException extends \InvalidArgumentException
{
    /**
     * @param array<string, string> $fieldErrors
     * @param list<array{
     *     target: string,
     *     label_key: string,
     *     label_params: array<string, mixed>,
     *     message_key: string
     * }> $summaryItems
     */
    public function __construct(
        public readonly array $fieldErrors,
        public readonly array $summaryItems = []
    ) {
        parent::__construct('form.invalid_fields');
    }
}
