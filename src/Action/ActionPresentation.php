<?php

namespace App\Action;

use App\Entity\User;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Builds the display list of the actions one user sees: the role decides
 * whether an action appears, the evaluation decides whether it runs or
 * shows its refusal reason, and every enabled action carries its popup
 * form with the preview of what it will do. A page passes the subject
 * class of the entity it shows, or null on the /actions page, where an
 * attached action appears disabled with the reason that it needs its
 * subject.
 */
final class ActionPresentation
{
    public function __construct(
        private readonly ActionRegistry $registry,
        private readonly ActionResolver $resolver,
        private readonly ActionEvaluator $evaluator,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly FormFactoryInterface $formFactory,
    ) {
    }

    /**
     * @param class-string|null $subjectClass the entity class the shown page carries, or null for the /actions page
     * @param object|null       $subject      the entity instance, or null on the /actions page
     *
     * @return list<ActionEntry>
     */
    public function entriesFor(?User $user, ?string $subjectClass, ?object $subject): array
    {
        if (null === $user) {
            return [];
        }

        $definitions = null === $subjectClass
            ? $this->registry->all()
            : $this->registry->forSubject($subjectClass);

        $entries = [];
        foreach ($definitions as $definition) {
            if (!$this->authorizationChecker->isGranted($definition->role)) {
                continue;
            }

            $entries[] = $this->entryFor($definition, $user, $subject);
        }

        return $entries;
    }

    /**
     * Builds one entry. The post parameters, the whole request bag, come
     * from a fragment submit: the form fills the input with the values
     * the user typed so far, keeps the values it does not carry, and
     * renders its validation errors, so the popup re-renders with the
     * entered values. Null renders the entry with the default input.
     *
     * @param array<string, mixed>|null $post
     */
    public function entryFor(ActionDefinition $definition, User $user, ?object $subject, ?array $post = null): ActionEntry
    {
        $input = new $definition->input();
        $form = $this->formFactory->create($definition->form, $input, ['csrf_token_id' => 'action-'.$definition->slug]);

        if (null !== $post) {
            $submitted = $post[$form->getName()] ?? [];
            \assert(\is_array($submitted));
            // The form writes the submitted values into the same input
            // instance, so the evaluation below sees what the user typed.
            $form->submit($submitted, false);
        }

        $context = new ActionContext($user, $subject);
        $refusal = $this->evaluator->refusal($definition, $context, $input);

        $cost = 0;
        $preview = '';
        $formView = null;

        if (null === $refusal) {
            $cost = $this->evaluator->cost($definition, $context, $input);
            $preview = $this->resolver->action($definition->slug)->preview($context, $input);
            $formView = $form->createView();
        }

        return new ActionEntry(
            $definition,
            $refusal,
            $cost,
            $this->evaluator->unit($definition),
            $this->evaluator->balance($definition, $user),
            $formView,
            $preview,
            self::subjectId($subject),
        );
    }

    private static function subjectId(?object $subject): ?int
    {
        if (null === $subject || !method_exists($subject, 'getId')) {
            return null;
        }

        $id = $subject->getId();

        return \is_int($id) ? $id : null;
    }
}
