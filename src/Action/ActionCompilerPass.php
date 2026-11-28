<?php

namespace App\Action;

use App\Reference\Reference;
use Doctrine\ORM\Mapping\Entity;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Form\FormTypeInterface;

/**
 * Collects the Action attributes of the container services into the
 * action registry. Every problem fails the build naming the action: a
 * slug that breaks the pattern or that another action carries, a
 * second Action attribute on one class, a role outside the rule, a
 * missing reference page under the same slug, a subject class that
 * does not exist or is no entity, an input class that does not exist
 * or needs constructor arguments, a form that is no FormType, an empty
 * icon, a cost source or rule id no service carries, and an action
 * service that does not implement the contract. The pass also tags
 * every action service with app.action, so the runner receives them as
 * a tagged iterator keyed by the class name the definition cites.
 */
final class ActionCompilerPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $rules = $this->collectIds($container, 'app.action_rule', ActionRuleInterface::class);
        $costSources = $this->collectIds($container, 'app.action_cost', CostSourceInterface::class);

        $definitions = [];
        $slugs = [];

        foreach ($container->getDefinitions() as $definition) {
            $class = $definition->getClass();

            if (null === $class || '' === $class || $definition->isAbstract()) {
                continue;
            }

            try {
                if (!class_exists($class)) {
                    continue;
                }

                $attributes = (new \ReflectionClass($class))->getAttributes(Action::class);
            } catch (\Throwable) {
                // A class that fails to load carries no readable metadata.
                // The container could not instantiate it either: this
                // project ships without optional packages that some
                // vendor classes reference.
                continue;
            }

            if ([] === $attributes) {
                continue;
            }

            if (\count($attributes) > 1) {
                throw new \InvalidArgumentException(\sprintf('The class "%s" declares more than one Action attribute.', $class));
            }

            $action = $attributes[0]->newInstance();

            $this->assertDeclaration($action, $class, $slugs, $rules, $costSources);

            $slugs[$action->slug] = $class;

            $definitions[] = [
                'slug' => $action->slug,
                'service' => $class,
                'role' => $action->role,
                'subject' => $action->subject,
                'input' => $action->input,
                'form' => $action->form,
                'icon' => $action->icon,
                'costSource' => $action->costSource,
                'callback' => $action->callback,
                'rules' => $action->rules,
            ];

            $definition->addTag('app.action');
        }

        $container->register(ActionRegistry::class, ActionRegistry::class)
            ->addArgument($definitions);
    }

    /**
     * Validates the tag shape and returns the registered ids.
     *
     * @return array<string, string> id => service id
     */
    private function collectIds(ContainerBuilder $container, string $tag, string $contract): array
    {
        $ids = [];

        foreach ($container->findTaggedServiceIds($tag) as $serviceId => $tagList) {
            $class = $container->getDefinition($serviceId)->getClass();
            $tagAttributes = $tagList[0] ?? [];
            \assert(\is_array($tagAttributes));
            $id = $tagAttributes['id'] ?? null;

            if (!\is_string($id) || '' === $id) {
                throw new \InvalidArgumentException(\sprintf('The service "%s" carries the tag "%s" without an id attribute, so no action can cite it.', $serviceId, $tag));
            }

            if (isset($ids[$id])) {
                throw new \InvalidArgumentException(\sprintf('The services "%s" and "%s" register the same %s id "%s".', $ids[$id], $serviceId, $tag, $id));
            }

            if (!\is_string($class) || !is_a($class, $contract, true)) {
                throw new \InvalidArgumentException(\sprintf('The service "%s" carries the tag "%s" but is no %s.', $serviceId, $tag, $contract));
            }

            $ids[$id] = $serviceId;
        }

        return $ids;
    }

    /**
     * @param array<string, string> $slugs       the slugs already collected, keyed by slug
     * @param array<string, string> $rules       the registered rule ids
     * @param array<string, string> $costSources the registered cost source ids
     */
    private function assertDeclaration(Action $action, string $class, array $slugs, array $rules, array $costSources): void
    {
        if (!preg_match(Action::SLUG_PATTERN, $action->slug)) {
            throw new \InvalidArgumentException(\sprintf('The action of "%s" carries the slug "%s", which breaks the slug rule.', $class, $action->slug));
        }

        if (isset($slugs[$action->slug])) {
            throw new \InvalidArgumentException(\sprintf('The actions of "%s" and "%s" carry the same slug "%s".', $slugs[$action->slug], $class, $action->slug));
        }

        if (!preg_match('/^ROLE_[A-Z0-9_]+$/', $action->role)) {
            throw new \InvalidArgumentException(\sprintf('The action "%s" of "%s" carries the role "%s", which breaks the role rule.', $action->slug, $class, $action->role));
        }

        if (!is_a($class, ActionContract::class, true)) {
            throw new \InvalidArgumentException(\sprintf('The action "%s" sits on "%s", which does not implement %s.', $action->slug, $class, ActionContract::class));
        }

        // The popup links the reference page of the action, so a
        // missing page would break the link; the declaration and the
        // validation both live on the same class.
        $references = (new \ReflectionClass($class))->getAttributes(Reference::class);

        if (1 !== \count($references) || $references[0]->newInstance()->slug !== $action->slug) {
            throw new \InvalidArgumentException(\sprintf('The action "%s" of "%s" needs one Reference attribute with the same slug, because the popup links that page as its documentation.', $action->slug, $class));
        }

        if (null !== $action->subject && !class_exists($action->subject)) {
            throw new \InvalidArgumentException(\sprintf('The action "%s" of "%s" cites the subject "%s", which does not exist.', $action->slug, $class, $action->subject));
        }

        if (null !== $action->subject && [] === (new \ReflectionClass($action->subject))->getAttributes(Entity::class)) {
            throw new \InvalidArgumentException(\sprintf('The action "%s" of "%s" cites the subject "%s", which is no entity.', $action->slug, $class, $action->subject));
        }

        if (!class_exists($action->input)) {
            throw new \InvalidArgumentException(\sprintf('The action "%s" of "%s" cites the input "%s", which does not exist.', $action->slug, $class, $action->input));
        }

        $inputConstructor = (new \ReflectionClass($action->input))->getConstructor();

        if (null !== $inputConstructor && 0 !== $inputConstructor->getNumberOfRequiredParameters()) {
            throw new \InvalidArgumentException(\sprintf('The action "%s" of "%s" cites the input "%s", which needs constructor arguments. A display fills it with defaults only.', $action->slug, $class, $action->input));
        }

        if (!is_a($action->form, FormTypeInterface::class, true)) {
            throw new \InvalidArgumentException(\sprintf('The action "%s" of "%s" cites the form "%s", which is no FormType.', $action->slug, $class, $action->form));
        }

        if ('' === $action->icon) {
            throw new \InvalidArgumentException(\sprintf('The action "%s" of "%s" names no icon.', $action->slug, $class));
        }

        if ('' !== $action->costSource && !isset($costSources[$action->costSource])) {
            throw new \InvalidArgumentException(\sprintf('The action "%s" of "%s" cites the cost source "%s", which no service carries.', $action->slug, $class, $action->costSource));
        }

        foreach ($action->rules as $rule) {
            if (!isset($rules[$rule])) {
                throw new \InvalidArgumentException(\sprintf('The action "%s" of "%s" cites the rule "%s", which no service carries.', $action->slug, $class, $rule));
            }
        }
    }
}
