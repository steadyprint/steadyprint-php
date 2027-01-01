<?php

declare(strict_types=1);

namespace Steadyprint;

/** A PDF, and for `ua-1` and `ua-2` what the HTML lacks for it. */
final class Result
{
    public function __construct(
        public readonly string $pdf,
        public readonly ?Accessibility $accessibility = null,
    ) {
    }
}
