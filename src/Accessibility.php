<?php

declare(strict_types=1);

namespace Steadyprint;

/** What the HTML lacks for an accessible PDF. */
final class Accessibility
{
    /**
     * @param string $verdict `failed`: PDF/UA requires it. `check`: valid, but a reader misses something.
     *     `passed`: nothing was found.
     * @param list<Finding> $findings
     */
    public function __construct(public readonly string $verdict, public readonly array $findings)
    {
    }

    /**
     * Reads `X-Accessibility` and `X-Accessibility-Findings`, as in `alt=3 (2, 5, 9); tables=1 (4)`.
     *
     * @internal
     *
     * @param array<string, string> $headers
     */
    public static function fromHeaders(array $headers): ?self
    {
        if (!isset($headers['x-accessibility'])) {
            return null;
        }
        $pattern = '/([a-z]+)=(\d+)(?: \(([^)]*)\))?/';
        preg_match_all($pattern, $headers['x-accessibility-findings'] ?? '', $found, PREG_SET_ORDER);
        $findings = array_map(static function (array $match): Finding {
            preg_match_all('/\d+/', $match[3] ?? '', $places);

            return new Finding($match[1], (int) $match[2], array_map('intval', $places[0]));
        }, $found);

        return new self($headers['x-accessibility'], $findings);
    }
}
