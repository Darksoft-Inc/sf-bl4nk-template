<?php

namespace App\Action;

use App\Entity\User;

/**
 * Who runs an action and what the action runs against. A global action
 * carries a null subject.
 */
final class ActionContext
{
    public function __construct(
        public readonly User $user,
        public readonly ?object $subject = null,
    ) {
    }

    /**
     * The subject of an attached action. A global action has none.
     */
    public function requireSubject(): object
    {
        if (null === $this->subject) {
            throw new \LogicException('The action requires a subject, but the context carries none.');
        }

        return $this->subject;
    }
}
