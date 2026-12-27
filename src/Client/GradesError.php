<?php

namespace GradesCom\Bagisto\Client;

/**
 * A message that is safe to show to the store owner. Never contains the API key.
 *
 * $status is the HTTP status (0 when Grades.com could not be reached) and $retry is true when
 * the same call may work later (network trouble, rate limit, server error).
 */
final class GradesError extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0, public readonly bool $retry = false)
    {
        parent::__construct($message, $status);
    }
}
