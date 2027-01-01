<?php

declare(strict_types=1);

namespace Steadyprint;

/** An answer of the API that is not a PDF, or no answer at all. */
final class SteadyprintException extends \RuntimeException
{
    /** @param int $status The HTTP status; 0 when there was no answer. */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly ?Accessibility $accessibility = null,
    ) {
        parent::__construct("$status: $message", $status);
    }
}
