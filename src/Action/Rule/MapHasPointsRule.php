<?php

namespace App\Action\Rule;

use App\Action\ActionContext;
use App\Action\ActionRuleInterface;
use App\Action\Refusal;
use App\Entity\Map;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A survey needs something to survey: the map must carry at least one
 * point. The first example of a shared rule an action cites by id
 * instead of judging on its own.
 */
#[AutoconfigureTag('app.action_rule', attributes: ['id' => 'map-has-points'])]
final class MapHasPointsRule implements ActionRuleInterface
{
    public function evaluate(ActionContext $context): ?Refusal
    {
        $map = $context->requireSubject();
        \assert($map instanceof Map);

        if ([] === $map->getPoints()->toArray()) {
            return new Refusal('actions.rule.map-has-points');
        }

        return null;
    }
}
