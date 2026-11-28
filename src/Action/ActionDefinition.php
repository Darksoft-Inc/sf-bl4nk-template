<?php

namespace App\Action;

/**
 * One action as the compiler pass validated it, the record the registry
 * serves. The service id is the class name of the action service.
 */
final class ActionDefinition
{
    /**
     * @param class-string|null                                               $subject the entity class an attached action runs against, null for a global action
     * @param class-string                                                    $input   the input class, instantiable without constructor arguments
     * @param class-string<\Symfony\Component\Form\FormTypeInterface<object>> $form    the FormType class
     * @param list<string>                                                    $rules   the cited rule ids, in evaluation order
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $service,
        public readonly string $role,
        public readonly ?string $subject,
        public readonly string $input,
        public readonly string $form,
        public readonly string $icon,
        public readonly string $costSource,
        public readonly bool $callback,
        public readonly array $rules,
    ) {
    }
}
