<?php

namespace App\Action;

use App\Entity\ActionRun;

/**
 * Dispatched after a successful run when the action opts in through its
 * attribute. The event name is action.<slug>.callback. A listener may
 * not run an action: the runner refuses the attempt and records it.
 */
final class ActionCallbackEvent
{
    public function __construct(
        public readonly ActionDefinition $definition,
        public readonly ActionContext $context,
        public readonly ActionRun $run,
    ) {
    }
}
