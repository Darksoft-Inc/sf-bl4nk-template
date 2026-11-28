<?php

namespace App\Action;

/**
 * One shared rule an action cites by id in its attribute. Rules register
 * through the app.action_rule tag, which carries the id in its
 * attributes. The failure reason is a key of the actions domain.
 */
interface ActionRuleInterface
{
    /**
     * Null when the rule passes in this context.
     */
    public function evaluate(ActionContext $context): ?Refusal;
}
