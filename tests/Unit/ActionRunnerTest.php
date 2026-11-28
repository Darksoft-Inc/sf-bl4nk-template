<?php

namespace App\Tests\Unit;

use App\Action\ActionCallbackEvent;
use App\Action\ActionContext;
use App\Action\ActionEvaluator;
use App\Action\ActionRegistry;
use App\Action\ActionResolver;
use App\Action\ActionRunner;
use App\Action\Cost\DemoPointsCostSource;
use App\Action\Demo\MapSurveyCallbackListener;
use App\Action\Demo\MapSurveyInput;
use App\Action\Demo\PingInput;
use App\Action\Refusal;
use App\Entity\ActionRun;
use App\Entity\Map;
use App\Entity\MapPoint;
use App\Entity\User;
use App\Repository\ActionRunRepository;
use App\Tests\ResetDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * The execution contract the framework records: the synchronous run,
 * the charge, the refund, and the recursion guard, all through the real
 * services. The runner is rebuilt around a plain dispatcher, because
 * the compiled one of the test container refuses runtime listeners.
 */
final class ActionRunnerTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ResetDatabase;

    public function testACallbackMayNotRunAnAction(): void
    {
        self::mockTime('2026-11-23 12:30:00');

        $client = static::createClient();
        $container = static::getContainer();

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $container->get('doctrine.orm.entity_manager');
        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = $container->get(UserPasswordHasherInterface::class);
        /** @var ActionResolver $resolver */
        $resolver = $container->get(ActionResolver::class);
        /** @var ActionEvaluator $evaluator */
        $evaluator = $container->get(ActionEvaluator::class);
        /** @var ActionRunRepository $runs */
        $runs = $container->get(ActionRunRepository::class);
        /** @var ClockInterface $clock */
        $clock = $container->get(ClockInterface::class);
        /** @var RateLimiterFactoryInterface $limiter */
        $limiter = $container->get('limiter.action_execution');

        $this->resetDatabase($entityManager);

        $user = new User();
        $user->setEmail('runner@example.com');
        $user->setIsVerified(true);
        $user->setPassword($passwordHasher->hashPassword($user, 'guard-password'));
        $entityManager->persist($user);

        $map = new Map('Guard world', new \DateTimeImmutable('now'));
        $entityManager->persist($map);
        $entityManager->persist(new MapPoint($map, 'Gate', 10.0, 20.0));
        $entityManager->flush();

        // The entity manager keeps the instances it just wrote, so the
        // rule would read the stale in-memory collection. Clear and read
        // everything through fresh instances, the way the map tests do.
        $entityManager->clear();
        $user = $entityManager->find(User::class, $user->getId());
        \assert($user instanceof User);
        $map = $entityManager->find(Map::class, $map->getId());
        \assert($map instanceof Map);

        $recursionAttempts = [];

        $dispatcher = new EventDispatcher();

        $runner = new ActionRunner($resolver, $evaluator, $entityManager, $dispatcher, $clock, $limiter);

        $dispatcher->addListener('action.demo.map-survey.callback', new MapSurveyCallbackListener($entityManager, $clock));

        // The rogue listener stands for any business processing that
        // tries to chain back into an action from a callback. It calls
        // the same runner instance the outer run went through, which
        // is what the container serves in a real request.
        $dispatcher->addListener('action.demo.map-survey.callback', static function (ActionCallbackEvent $event) use ($runner, &$recursionAttempts): void {
            $input = new PingInput();
            $input->message = 'from a callback';

            $recursionAttempts[] = $runner->run('demo.ping', $event->context->user, null, $input);
        });

        $survey = new MapSurveyInput();
        $survey->note = 'the gate holds';

        $outcome = $runner->run('demo.map-survey', $user, $map, $survey);

        // The outer run succeeded and paid the cost of one quick
        // survey over a map with one point.
        self::assertTrue($outcome->succeeded);
        self::assertSame(89, $user->getPoints());

        // The runner refused the attempt from inside the callback.
        self::assertCount(1, $recursionAttempts);
        self::assertNotNull($recursionAttempts[0]->refusal);
        self::assertSame('actions.recursion_refused', $recursionAttempts[0]->refusal->reason);

        // The refused attempt landed in the log like any other run.
        $refused = $runs->findOneBy(['action' => 'demo.ping']);
        self::assertInstanceOf(ActionRun::class, $refused);
        self::assertSame('Refused: a callback may not run an action.', $refused->getResult());
        self::assertSame(0, $refused->getCost());

        // The demo callback processed the successful survey run.
        $surveyRun = $runs->findOneBy(['action' => 'demo.map-survey']);
        self::assertInstanceOf(ActionRun::class, $surveyRun);
        self::assertSame('2026-11-23 12:30:00', $surveyRun->getCallbackProcessedAt()?->format('Y-m-d H:i:s'));
        self::assertSame(11, $surveyRun->getCost());
    }

    public function testAFailedExecutionRefundsTheCost(): void
    {
        $client = static::createClient();
        $container = static::getContainer();

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $container->get('doctrine.orm.entity_manager');
        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = $container->get(UserPasswordHasherInterface::class);
        /** @var ActionRunRepository $runs */
        $runs = $container->get(ActionRunRepository::class);
        /** @var ClockInterface $clock */
        $clock = $container->get(ClockInterface::class);
        /** @var RateLimiterFactoryInterface $limiter */
        $limiter = $container->get('limiter.action_execution');

        $this->resetDatabase($entityManager);

        $user = new User();
        $user->setEmail('runner@example.com');
        $user->setIsVerified(true);
        $user->setPassword($passwordHasher->hashPassword($user, 'guard-password'));
        $entityManager->persist($user);
        $entityManager->flush();

        // A stub action whose execution fails, wired through the real
        // registry, resolver, evaluator, and demo cost source, so the
        // refund path runs through the production classes.
        $registry = new ActionRegistry([[
            'slug' => 'demo.failing',
            'service' => FailingAction::class,
            'role' => 'ROLE_USER',
            'subject' => null,
            'input' => FailingInput::class,
            'form' => \App\Form\Action\PingFormType::class,
            'icon' => 'bi:x-circle',
            'costSource' => 'demo-points',
            'callback' => false,
            'rules' => [],
        ]]);
        $resolver = new ActionResolver($registry, [new FailingAction()], [], ['demo-points' => new DemoPointsCostSource()]);
        $evaluator = new ActionEvaluator($resolver);
        $runner = new ActionRunner($resolver, $evaluator, $entityManager, new EventDispatcher(), $clock, $limiter);

        $outcome = $runner->run('demo.failing', $user, null, new FailingInput());

        self::assertFalse($outcome->succeeded);
        self::assertNull($outcome->refusal);

        // The charge came back with the failed run.
        self::assertSame(100, $user->getPoints());

        $run = $runs->findOneBy(['action' => 'demo.failing']);
        self::assertInstanceOf(ActionRun::class, $run);
        self::assertSame(5, $run->getCost());
        self::assertSame('Failed: The warehouse is closed.', $run->getResult());
        self::assertNull($run->getCallbackProcessedAt());
    }
}

final class FailingInput
{
    public string $value = '';
}

final class FailingAction implements \App\Action\ActionContract
{
    public function evaluate(ActionContext $context): ?Refusal
    {
        return null;
    }

    public function cost(ActionContext $context, object $input): int
    {
        return 5;
    }

    public function preview(ActionContext $context, object $input): string
    {
        return 'Fails.';
    }

    public function execute(ActionContext $context, object $input): string
    {
        throw new \RuntimeException('The warehouse is closed.');
    }
}
