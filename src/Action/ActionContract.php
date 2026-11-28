<?php

namespace App\Action;

/**
 * The behavior of one action. The Action attribute declares the
 * registration, this contract carries what the action does.
 *
 * The evaluation and the cost run at display time, for the popup and the
 * refusal reasons, and again at execution time, so both sides see the
 * same rules. The input object may hold partial data at display time:
 * the form fills it with defaults, and the preview and the cost must
 * tolerate a partially filled input.
 */
interface ActionContract
{
    /**
     * The policy of this action, evaluated after the shared rules the
     * attribute cites. Null when the context allows the run.
     */
    public function evaluate(ActionContext $context): ?Refusal;

    /**
     * What one run costs in this context. The cost source named in the
     * attribute charges the amount; 0 means the action is free.
     */
    public function cost(ActionContext $context, object $input): int;

    /**
     * The preview body shown in the popup before the user submits, as
     * plain text the template escapes.
     */
    public function preview(ActionContext $context, object $input): string;

    /**
     * Runs the action and returns a short plain-text result recorded in
     * the run log and flashed to the user. The runner records and
     * flushes, so the action itself persists nothing.
     */
    public function execute(ActionContext $context, object $input): string;
}
