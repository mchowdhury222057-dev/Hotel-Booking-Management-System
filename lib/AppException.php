<?php
declare(strict_types=1);

/**
 * A user-safe, expected failure (validation, business rule, conflict).
 * The message is shown to the user; the status maps to an HTTP code for JSON responses.
 */
final class AppException extends RuntimeException
{
    private int $status;
    private array $errors;

    public function __construct(string $message, int $status = 422, array $errors = [])
    {
        parent::__construct($message);
        $this->status = $status;
        $this->errors = $errors;
    }

    public function status(): int
    {
        return $this->status;
    }

    /** Field-level errors: ['field' => 'message'] */
    public function errors(): array
    {
        return $this->errors;
    }
}
