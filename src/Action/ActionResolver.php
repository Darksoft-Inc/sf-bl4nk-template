<?php

namespace App\Action;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Serves the services behind the registry: the action a slug names, the
 * rule an id cites, the cost source an id cites. The compiler pass
 * validated every citation, so a miss here is a programming error.
 */
final class ActionResolver
{
    /** @var array<string, ActionContract>|null */
    private ?array $actions = null;

    /**
     * @param iterable<ActionContract>              $actionServices
     * @param iterable<string, ActionRuleInterface> $ruleServices
     * @param iterable<string, CostSourceInterface> $costServices
     */
    public function __construct(
        private readonly ActionRegistry $registry,
        #[AutowireIterator('app.action')]
        private readonly iterable $actionServices,
        #[AutowireIterator('app.action_rule', indexAttribute: 'id')]
        private readonly iterable $ruleServices,
        #[AutowireIterator('app.action_cost', indexAttribute: 'id')]
        private readonly iterable $costServices,
    ) {
    }

    public function registry(): ActionRegistry
    {
        return $this->registry;
    }

    public function definition(string $slug): ActionDefinition
    {
        $definition = $this->registry->get($slug);

        if (null === $definition) {
            throw new \InvalidArgumentException(\sprintf('No action carries the slug "%s".', $slug));
        }

        return $definition;
    }

    public function action(string $slug): ActionContract
    {
        if (null === $this->actions) {
            $actions = [];
            foreach ($this->actionServices as $action) {
                $actions[$action::class] = $action;
            }
            $this->actions = $actions;
        }

        return $this->actions[$this->definition($slug)->service];
    }

    public function rule(string $id): ActionRuleInterface
    {
        foreach ($this->ruleServices as $ruleId => $rule) {
            if ($id === $ruleId) {
                return $rule;
            }
        }

        throw new \InvalidArgumentException(\sprintf('No rule carries the id "%s".', $id));
    }

    public function costSource(string $id): CostSourceInterface
    {
        foreach ($this->costServices as $sourceId => $source) {
            if ($id === $sourceId) {
                return $source;
            }
        }

        throw new \InvalidArgumentException(\sprintf('No cost source carries the id "%s".', $id));
    }
}
