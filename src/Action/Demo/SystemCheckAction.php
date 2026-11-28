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
 * The maintenance demo action: free, attached to nothing, with no rule
 * and no callback. It proves the role filter of discovery, which the
 * two member actions cannot, and the free path, which no cost source
 * charges. A derived application replaces it.
 */
#[Action(
    slug: 'demo.system-check',
    input: SystemCheckInput::class,
    form: \App\Form\Action\SystemCheckFormType::class,
    role: 'ROLE_MAINTAINER',
    icon: 'bi:cpu',
)]
#[Reference(
    slug: 'demo.system-check',
    title: 'Demo system check',
    summary: 'A maintenance-only action that is free: it records one check and nothing else.',
    group: 'Actions',
    details: [
        new ReferenceDetail('Role', 'ROLE_MAINTAINER only: the role filter of discovery hides the action from members.'),
        new ReferenceDetail('Cost', 'Free: no cost source charges this action.'),
    ],
    related: ['demo.ping'],
)]
final class SystemCheckAction implements ActionContract
{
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
        return 0;
    }

    public function preview(ActionContext $context, object $input): string
    {
        \assert($input instanceof SystemCheckInput);

        return $this->translator->trans('demo.system-check.preview', ['%scope%' => $input->scope], 'actions');
    }

    public function execute(ActionContext $context, object $input): string
    {
        \assert($input instanceof SystemCheckInput);

        return 'System check "'.$input->scope.'" passed.';
    }
}
