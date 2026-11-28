<?php

namespace App\Action;

/**
 * Why an action cannot run or cannot be paid. The reason is a key of the
 * actions translation domain, and the parameters reach the trans call.
 */
final class Refusal
{
    /**
     * @param array<string, string|number> $parameters
     */
    public function __construct(
        public readonly string $reason,
        public readonly array $parameters = [],
    ) {
    }
}
