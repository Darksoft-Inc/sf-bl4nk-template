<?php

namespace App\Action;

use Symfony\Component\Form\FormView;

/**
 * One action as a page shows it: the definition, why it cannot run when
 * it cannot, what it costs, and the popup form when it can.
 */
final class ActionEntry
{
    public function __construct(
        public readonly ActionDefinition $definition,
        public readonly ?Refusal $refusal,
        public readonly int $cost,
        public readonly string $unit,
        public readonly ?int $balance,
        public readonly ?FormView $form,
        public readonly string $preview,
        public readonly ?int $subjectId,
    ) {
    }
}
