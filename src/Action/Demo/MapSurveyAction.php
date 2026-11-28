<?php

namespace App\Action\Demo;

use App\Action\Action;
use App\Action\ActionContext;
use App\Action\ActionContract;
use App\Action\Refusal;
use App\Entity\Map;
use App\Reference\Reference;
use App\Reference\ReferenceDetail;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The attached demo action: a member records one survey note on a map.
 * It exercises every capability the attribute can declare: a shared rule
 * cited by id, a cost that varies with the subject and the input, and
 * the opt-in callback. A derived application replaces it.
 */
#[Action(
    slug: 'demo.map-survey',
    subject: Map::class,
    input: MapSurveyInput::class,
    form: \App\Form\Action\MapSurveyFormType::class,
    icon: 'bi:compass',
    costSource: 'demo-points',
    callback: true,
    rules: ['map-has-points'],
)]
#[Reference(
    slug: 'demo.map-survey',
    title: 'Demo map survey',
    summary: 'A member records one survey note on a map, for a cost that varies with the map and the depth.',
    group: 'Actions',
    details: [
        new ReferenceDetail('Base cost', MapSurveyAction::BASE_COST.' point(s).'),
        new ReferenceDetail('Per map point', MapSurveyAction::PER_POINT_COST.' point(s) each.'),
        new ReferenceDetail('Thorough survey', 'Adds '.MapSurveyAction::THOROUGH_COST.' point(s) over the quick survey.'),
        new ReferenceDetail('Rule', 'The map must carry at least one point; the shared rule map-has-points checks it.'),
    ],
    related: ['demo.ping'],
)]
final class MapSurveyAction implements ActionContract
{
    public const BASE_COST = 10;
    public const PER_POINT_COST = 1;
    public const THOROUGH_COST = 5;

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function evaluate(ActionContext $context): ?Refusal
    {
        return null;
    }

    public function cost(ActionContext $context, object $input): int
    {
        \assert($input instanceof MapSurveyInput);

        $map = $context->requireSubject();
        \assert($map instanceof Map);

        $cost = self::BASE_COST + self::PER_POINT_COST * \count($map->getPoints());

        if ('thorough' === $input->depth) {
            $cost += self::THOROUGH_COST;
        }

        return $cost;
    }

    public function preview(ActionContext $context, object $input): string
    {
        \assert($input instanceof MapSurveyInput);

        $map = $context->requireSubject();
        \assert($map instanceof Map);

        return $this->translator->trans('demo.map-survey.preview', [
            '%depth%' => $this->translator->trans('demo.map-survey.depth.'.$input->depth, domain: 'actions'),
            '%map%' => $map->getName(),
            '%note%' => $input->note,
        ], 'actions');
    }

    public function execute(ActionContext $context, object $input): string
    {
        \assert($input instanceof MapSurveyInput);

        $map = $context->requireSubject();
        \assert($map instanceof Map);

        return 'Survey of "'.$map->getName().'" recorded.';
    }
}
