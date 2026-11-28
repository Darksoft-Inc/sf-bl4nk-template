<?php

namespace App\Action;

use App\Entity\ActionRun;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Runs one action synchronously in the request: the rate limit, the
 * policy, the charge, the execution, the run log, and the callback. The
 * messenger bus stays out on purpose, as docs/DECISIONS.md records: the
 * user needs the feedback of what the action did, and an asynchronous
 * execution carries none.
 */
final class ActionRunner
{
    private bool $inCallback = false;

    public function __construct(
        private readonly ActionResolver $resolver,
        private readonly ActionEvaluator $evaluator,
        private readonly EntityManagerInterface $entityManager,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ClockInterface $clock,
        #[Autowire(service: 'limiter.action_execution')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    /**
     * The event name of the callback of one action.
     */
    public static function callbackEventName(string $slug): string
    {
        return 'action.'.$slug.'.callback';
    }

    public function run(string $slug, User $user, ?object $subject, object $input): ActionOutcome
    {
        $definition = $this->resolver->definition($slug);
        $context = new ActionContext($user, $subject);
        $now = $this->clock->now();

        // A callback may trigger business processing, but a chain that
        // leads back to an action is recursion, whatever the path. The
        // flag covers every transitive case, and the attempt lands in
        // the log like any other run.
        if ($this->inCallback) {
            $run = $this->record($definition, $user, $subject, $input, 0, 'Refused: a callback may not run an action.', $now);

            return ActionOutcome::refused(new Refusal('actions.recursion_refused'));
        }

        $userId = $user->getId();
        \assert(null !== $userId);

        if (!$this->limiter->create($userId.':'.$slug)->consume()->isAccepted()) {
            return ActionOutcome::refused(new Refusal('actions.rate_limited'));
        }

        $refusal = $this->evaluator->refusal($definition, $context, $input);

        if (null !== $refusal) {
            return ActionOutcome::refused($refusal);
        }

        $action = $this->resolver->action($slug);
        $cost = $action->cost($context, $input);
        $costSource = '' !== $definition->costSource ? $this->resolver->costSource($definition->costSource) : null;
        $costSource?->charge($user, $cost);

        try {
            $result = $action->execute($context, $input);
        } catch (\Throwable $failure) {
            $costSource?->refund($user, $cost);

            $run = $this->record(
                $definition,
                $user,
                $subject,
                $input,
                $cost,
                'Failed: '.$failure->getMessage(),
                $now,
            );

            return ActionOutcome::run($run, false);
        }

        $run = $this->record($definition, $user, $subject, $input, $cost, $result, $now);

        if ($definition->callback) {
            $this->inCallback = true;

            try {
                $this->eventDispatcher->dispatch(
                    new ActionCallbackEvent($definition, $context, $run),
                    self::callbackEventName($slug),
                );
            } finally {
                $this->inCallback = false;
            }
        }

        return ActionOutcome::run($run, true);
    }

    /**
     * Writes the run row and flushes it, so the row survives a callback
     * that fails after it.
     */
    private function record(
        ActionDefinition $definition,
        User $user,
        ?object $subject,
        object $input,
        int $cost,
        string $result,
        \DateTimeImmutable $at,
    ): ActionRun {
        $inputJson = json_encode($input, \JSON_THROW_ON_ERROR);

        $subjectId = null;
        if (null !== $subject && method_exists($subject, 'getId')) {
            $id = $subject->getId();
            $subjectId = \is_int($id) ? $id : null;
        }

        $run = new ActionRun($definition->slug, $user, $subjectId, $inputJson, $cost, $result, $at);
        $this->entityManager->persist($run);
        $this->entityManager->flush();

        return $run;
    }
}
