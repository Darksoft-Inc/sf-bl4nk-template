<?php

namespace App\Action\Demo;

use App\Action\Action;
use App\Action\ActionContext;
use App\Action\ActionContract;
use App\Action\Refusal;
use App\Reference\Reference;
use App\Reference\ReferenceDetail;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The global demo action: a member sends one short message and the run
 * log records it. It exists to prove the contract with the smallest
 * possible behavior, and a derived application replaces it.
 */
#[Action(
    slug: 'demo.ping',
    input: PingInput::class,
    form: \App\Form\Action\PingFormType::class,
    icon: 'bi:activity',
    costSource: 'demo-points',
)]
#[Reference(
    slug: 'demo.ping',
    title: 'Demo ping',
    summary: 'The smallest action: a member sends one short message for one point.',
    group: 'Actions',
    details: [
        new ReferenceDetail('Cost', PingAction::COST.' point(s).'),
        new ReferenceDetail('Message', 'At most 200 characters.'),
    ],
    related: ['demo.map-survey'],
)]
final class PingAction implements ActionContract
{
    public const COST = 1;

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
        return self::COST;
    }

    public function preview(ActionContext $context, object $input): string
    {
        \assert($input instanceof PingInput);

        return $this->translator->trans('demo.ping.preview', ['%message%' => $input->message], 'actions');
    }

    public function execute(ActionContext $context, object $input): string
    {
        \assert($input instanceof PingInput);

        return 'Pong: '.$input->message;
    }
}
