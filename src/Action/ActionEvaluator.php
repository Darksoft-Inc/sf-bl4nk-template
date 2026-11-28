<?php

namespace App\Action;

use App\Entity\User;

/**
 * The policy of one action as the framework runs it: the subject
 * presence rule, the shared rules in declaration order, the action's own
 * evaluation, and the payment refusal, combined with AND, first
 * refusal wins. The display and the execution both call this, so a
 * popup and a run judge the same context the same way.
 */
final class ActionEvaluator
{
    public function __construct(
        private readonly ActionResolver $resolver,
    ) {
    }

    public function refusal(ActionDefinition $definition, ActionContext $context, object $input): ?Refusal
    {
        if (null !== $definition->subject && null === $context->subject) {
            return new Refusal('actions.needs_subject');
        }

        $action = $this->resolver->action($definition->slug);

        foreach ($definition->rules as $ruleId) {
            $refusal = $this->resolver->rule($ruleId)->evaluate($context);

            if (null !== $refusal) {
                return $refusal;
            }
        }

        $refusal = $action->evaluate($context);

        if (null !== $refusal) {
            return $refusal;
        }

        $cost = $action->cost($context, $input);

        if ('' !== $definition->costSource && 0 !== $cost) {
            return $this->resolver->costSource($definition->costSource)->refuseWhenUnpayable($context->user, $cost);
        }

        return null;
    }

    public function cost(ActionDefinition $definition, ActionContext $context, object $input): int
    {
        return $this->resolver->action($definition->slug)->cost($context, $input);
    }

    /**
     * The unit key of the cost source, or '' when the action is free.
     */
    public function unit(ActionDefinition $definition): string
    {
        return '' !== $definition->costSource ? $this->resolver->costSource($definition->costSource)->unit() : '';
    }

    /**
     * The balance of the cost source, or null when the source shows no
     * balance or the action is free.
     */
    public function balance(ActionDefinition $definition, User $user): ?int
    {
        return '' !== $definition->costSource
            ? $this->resolver->costSource($definition->costSource)->balance($user)
            : null;
    }
}
