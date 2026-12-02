<?php

namespace App\Service;

// Przechowuje błędy formularza jako pary: nazwa pola → klucz tłumaczenia.
final class FormValidationException extends \InvalidArgumentException
{
    /**
     * @param array<string, string> $errors
     */
    public function __construct(public readonly array $errors, ?\Throwable $previous = null)
    {
        // Ustawia pierwszy błąd jako wiadomość wyjątku.
        // Gdy tablica jest pusta, używa ogólnego komunikatu formularza.
        parent::__construct(reset($errors) ?: 'form.invalid_fields', 0, $previous);
    }
}
