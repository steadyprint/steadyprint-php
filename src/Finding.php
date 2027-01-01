<?php

declare(strict_types=1);

namespace Steadyprint;

/** One thing the HTML lacks for an accessible PDF. */
final class Finding
{
    /**
     * @param string $check `language`, `title`, `alt`, `headings`, `tables` or `links`.
     * @param int $count How many were found.
     * @param list<int> $places Which ones, counted from 1 among their kind; at most 20. Empty when it is about
     *     the whole document.
     */
    public function __construct(
        public readonly string $check,
        public readonly int $count,
        public readonly array $places,
    ) {
    }
}
