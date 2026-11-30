<?php

declare(strict_types=1);

namespace App\Modules\Scholarships;

use InvalidArgumentException;

/**
 * Validation exception carrying the specific form field name for inline error display.
 */
final class FieldValidationException extends InvalidArgumentException
{
    public function __construct(
        string $message,
        private readonly string $field = ''
    ) {
        parent::__construct($message);
    }

    public function field(): string
    {
        return $this->field;
    }
}
