<?php

namespace App\Action\Demo;

use App\Action\ActionCallbackEvent;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * The callback of the demo map survey: the business-oriented processing
 * the attribute opts into. The demo marks the run as processed, which
 * proves the callback runs after the execution, decoupled from the
 * runner. A derived application subscribes its own processing to the
 * event and this listener goes away with the demo action.
 */
#[AsEventListener(event: 'action.demo.map-survey.callback')]
final class MapSurveyCallbackListener
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(ActionCallbackEvent $event): void
    {
        $event->run->markCallbackProcessed($this->clock->now());
        $this->entityManager->flush();
    }
}
