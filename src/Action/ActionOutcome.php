<?php

namespace App\Action;

use App\Entity\ActionRun;

/**
 * How one run attempt ended: a refusal the page flashes as its reason,
 * or a recorded run that succeeded or failed.
 */
final class ActionOutcome
{
    private function __construct(
        public readonly ?Refusal $refusal,
        public readonly ?ActionRun $run,
        public readonly bool $succeeded,
    ) {
    }

    public static function refused(Refusal $refusal): self
    {
        return new self($refusal, null, false);
    }

    public static function run(ActionRun $run, bool $succeeded): self
    {
        return new self(null, $run, $succeeded);
    }
}
