<?php
declare(strict_types=1);

/** An expected problem that is safe to show to the user. */
class AppError extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $fields = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }
}

final class ValidationError extends AppError
{
    public function __construct(array $fields, string $message = 'The record could not be saved. Check the marked fields.')
    {
        parent::__construct(422, 'VALIDATION_ERROR', $message, $fields);
    }
}

final class ConflictError extends AppError
{
    public function __construct(string $message = 'Someone else changed this record while you were editing it. Reload the page to see their changes, then make yours again.')
    {
        parent::__construct(409, 'CONFLICT', $message);
    }
}
