<?php

namespace App\Tests\Controller;

use App\Entity\ActionRun;
use App\Entity\Map;
use App\Entity\MapPoint;
use App\Entity\User;
use App\Repository\ActionRunRepository;
use App\Tests\ResetDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ActionControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ResetDatabase;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private ActionRunRepository $runRepository;
    private UserPasswordHasherInterface $passwordHasher;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();

        $this->entityManager = $container->get('doctrine.orm.entity_manager');
        $this->runRepository = $container->get(ActionRunRepository::class);
        $this->passwordHasher = $container->get(UserPasswordHasherInterface::class);

        $this->resetDatabase($this->entityManager);
    }

    public function testThePageRequiresLogin(): void
    {
        $this->client->request('GET', '/actions');

        self::assertResponseRedirects('/login');
    }

    public function testAMemberSeesTheMemberActions(): void
    {
        $this->client->loginUser($this->createUser('member@example.com'));

        $crawler = $this->client->request('GET', '/actions');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Actions');

        // The global action runs from here and carries its popup.
        $ping = $crawler->filter('[data-action-slug=demo\\.ping]');
        self::assertCount(1, $ping);
        self::assertStringContainsString('Demo ping', $ping->text());
        self::assertStringContainsString('Cost: 1 point.', $ping->text());
        $this->assertInputValue($crawler, 'form[name=ping_form] input[name$="[_token]"]');

        // The attached action appears with its reason and no form.
        $survey = $crawler->filter('[data-action-slug=demo\\.map-survey]');
        self::assertCount(1, $survey);
        self::assertStringContainsString('This action runs on one record', $survey->text());
        self::assertCount(0, $crawler->filter('form[name=map_survey_form]'));

        // The role filter hides the maintenance-only action.
        self::assertCount(0, $crawler->filter('[data-action-slug=demo\\.system-check]'));
    }

    public function testAMaintainerSeesAndRunsTheSystemCheck(): void
    {
        self::mockTime('2026-11-23 11:00:00');

        $maintainer = $this->createUser('maintainer@example.com', role: 'ROLE_MAINTAINER');
        $this->client->loginUser($maintainer);

        $crawler = $this->client->request('GET', '/actions');

        self::assertCount(1, $crawler->filter('[data-action-slug=demo\\.system-check]'));

        $this->client->request('POST', $this->formAction($crawler, 'system_check_form'), [
            'system_check_form' => [
                'scope' => 'wiring',
                '_token' => $this->formToken($crawler, 'system_check_form'),
            ],
        ]);

        self::assertResponseRedirects('/actions');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'System check "wiring" passed.');

        $run = $this->runRepository->findOneBy(['action' => 'demo.system-check']);
        self::assertInstanceOf(ActionRun::class, $run);
        self::assertSame('System check "wiring" passed.', $run->getResult());
        self::assertSame(0, $run->getCost());
        self::assertNull($run->getSubjectId());
        self::assertNull($run->getCallbackProcessedAt());

        // The action is free, so no balance moved.
        self::assertSame(100, $this->refreshed($maintainer)->getPoints());
    }

    public function testAMemberRunsThePingAction(): void
    {
        self::mockTime('2026-11-23 11:30:00');

        $member = $this->createUser('member@example.com');
        $this->client->loginUser($member);

        $crawler = $this->client->request('GET', '/actions');

        $this->client->request('POST', $this->formAction($crawler, 'ping_form'), [
            'ping_form' => [
                'message' => 'hello',
                '_token' => $this->formToken($crawler, 'ping_form'),
            ],
        ]);

        self::assertResponseRedirects('/actions');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Pong: hello');

        self::assertSame(99, $this->refreshed($member)->getPoints());

        $run = $this->runRepository->findOneBy(['action' => 'demo.ping']);
        self::assertInstanceOf(ActionRun::class, $run);
        self::assertSame('Pong: hello', $run->getResult());
        self::assertSame(1, $run->getCost());
        self::assertSame($member->getId(), $run->getUser()?->getId());
        self::assertNull($run->getSubjectId());
        self::assertSame('2026-11-23 11:30:00', $run->getRanAt()->format('Y-m-d H:i:s'));
        self::assertSame('{"message":"hello"}', $run->getInput());
    }

    public function testTheMapPageListsTheAttachedAction(): void
    {
        $this->client->loginUser($this->createUser('member@example.com'));

        $withPoints = $this->createMap('With points', withPoint: true);
        $withoutPoints = $this->createMap('Without points');

        $crawler = $this->client->request('GET', '/maps/'.$withPoints->getId());

        self::assertSelectorTextContains('h2', 'Actions on this map');

        $survey = $crawler->filter('[data-action-slug=demo\\.map-survey]');
        self::assertCount(1, $survey);
        self::assertStringContainsString('Cost: 11 points.', $survey->text());
        self::assertCount(1, $crawler->filter('form[name=map_survey_form]'));

        $crawler = $this->client->request('GET', '/maps/'.$withoutPoints->getId());

        $survey = $crawler->filter('[data-action-slug=demo\\.map-survey]');
        self::assertCount(1, $survey);
        self::assertStringContainsString('The map needs at least one point', $survey->text());
        self::assertCount(0, $crawler->filter('form[name=map_survey_form]'));
    }

    public function testAnAnonymousVisitorSeesNoActionsOnTheMapPage(): void
    {
        $map = $this->createMap('Guard world', withPoint: true);

        $this->client->request('GET', '/maps/'.$map->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextNotContains('main', 'Actions on this map');
    }

    public function testAMemberRunsTheMapSurveyAction(): void
    {
        self::mockTime('2026-11-23 12:00:00');

        $member = $this->createUser('member@example.com');
        $this->client->loginUser($member);

        $map = $this->createMap('Guard world', withPoint: true);

        $crawler = $this->client->request('GET', '/maps/'.$map->getId());

        $this->client->request('POST', $this->formAction($crawler, 'map_survey_form'), [
            'map_survey_form' => [
                'note' => 'the gate holds',
                'depth' => 'thorough',
                '_token' => $this->formToken($crawler, 'map_survey_form'),
            ],
        ]);

        self::assertResponseRedirects('/maps/'.$map->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Survey of "Guard world" recorded.');

        // The base cost, one point per map point, and the thorough
        // surcharge leave the member with 100 - 10 - 1 - 5.
        self::assertSame(84, $this->refreshed($member)->getPoints());

        $run = $this->runRepository->findOneBy(['action' => 'demo.ping']);
        self::assertNull($run);

        $run = $this->runRepository->findOneBy(['action' => 'demo.map-survey']);
        self::assertInstanceOf(ActionRun::class, $run);
        self::assertSame(16, $run->getCost());
        self::assertSame($map->getId(), $run->getSubjectId());

        // The callback of the demo action processed the run.
        self::assertSame('2026-11-23 12:00:00', $run->getCallbackProcessedAt()?->format('Y-m-d H:i:s'));
    }

    public function testTheRuleRefusesAMapWithoutPoints(): void
    {
        $member = $this->createUser('member@example.com');
        $this->client->loginUser($member);

        $map = $this->createMap('Empty map');
        $withPoints = $this->createMap('With points', withPoint: true);

        // The disabled popup renders no form, so the token comes from
        // the page of a map the rule accepts: the token id names the
        // action, not the subject.
        $crawler = $this->client->request('GET', '/maps/'.$withPoints->getId());

        $this->client->request('POST', '/actions/run/demo.map-survey?subject='.$map->getId(), [
            'map_survey_form' => [
                'note' => 'nothing here',
                'depth' => 'quick',
                '_token' => $this->formToken($crawler, 'map_survey_form'),
            ],
        ]);

        self::assertResponseRedirects('/actions');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-warning', 'The map needs at least one point');

        self::assertSame([], $this->runRepository->findAll());
        self::assertSame(100, $this->refreshed($member)->getPoints());
    }

    public function testTheCostRefusesWhenTheBalanceIsTooLow(): void
    {
        $member = $this->createUser('member@example.com');
        $this->client->loginUser($member);

        // The popup of a payable action renders the token first, so the
        // refusal on the run route can be exercised after the balance
        // drops below the cost.
        $crawler = $this->client->request('GET', '/actions');
        $token = $this->formToken($crawler, 'ping_form');

        $member = $this->refreshed($member);
        $member->adjustPoints(-100);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $crawler = $this->client->request('GET', '/actions');

        $ping = $crawler->filter('[data-action-slug=demo\\.ping]');
        self::assertStringContainsString('The balance is too low: this action costs 1.', $ping->text());
        self::assertCount(0, $crawler->filter('form[name=ping_form]'));

        $this->client->request('POST', '/actions/run/demo.ping', [
            'ping_form' => [
                'message' => 'hello',
                '_token' => $token,
            ],
        ]);

        self::assertResponseRedirects('/actions');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-warning', 'The balance is too low');

        self::assertSame([], $this->runRepository->findAll());
    }

    public function testAnInvalidTokenIsRefused(): void
    {
        $this->client->loginUser($this->createUser('member@example.com'));

        $this->client->request('POST', '/actions/run/demo.ping', [
            'ping_form' => [
                'message' => 'hello',
                '_token' => 'not-a-token',
            ],
        ]);

        self::assertResponseRedirects('/actions');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-warning', 'The submitted values are invalid');

        self::assertSame([], $this->runRepository->findAll());
    }

    public function testTheRunAnswersAtTheReturnPathAndRefusesAnOutsideOne(): void
    {
        $member = $this->createUser('member@example.com');
        $this->client->loginUser($member);

        $token = $this->tokenFromPage('ping_form');

        $this->client->request('POST', '/actions/run/demo.ping?return=/profile', [
            'ping_form' => [
                'message' => 'hello',
                '_token' => $token,
            ],
        ]);

        self::assertResponseRedirects('/profile');

        $this->client->request('POST', '/actions/run/demo.ping?return=https://example.org/outside', [
            'ping_form' => [
                'message' => 'again',
                '_token' => $token,
            ],
        ]);

        // An outside value cannot redirect the response: the run
        // answers at the action page instead.
        self::assertResponseRedirects('/actions');
    }

    public function testTheRateLimiterRefusesTheEleventhRun(): void
    {
        $member = $this->createUser('member@example.com');
        $this->client->loginUser($member);

        $token = $this->tokenFromPage('ping_form');
        for ($attempt = 1; $attempt <= 10; ++$attempt) {
            $this->client->request('POST', '/actions/run/demo.ping', [
                'ping_form' => [
                    'message' => 'hello '.$attempt,
                    '_token' => $token,
                ],
            ]);

            self::assertResponseRedirects('/actions');
        }

        self::assertCount(10, $this->runRepository->findAll());

        $this->client->request('POST', '/actions/run/demo.ping', [
            'ping_form' => [
                'message' => 'one too many',
                '_token' => $token,
            ],
        ]);

        self::assertResponseRedirects('/actions');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-warning', 'Too many attempts');

        self::assertCount(10, $this->runRepository->findAll());
    }

    public function testThePreviewFragmentFollowsTheInput(): void
    {
        $this->client->loginUser($this->createUser('member@example.com'));

        $map = $this->createMap('Guard world', withPoint: true);

        $this->client->request('POST', '/actions/preview/demo.map-survey?subject='.$map->getId(), [
            'map_survey_form' => [
                'note' => 'the gate holds',
                'depth' => 'thorough',
            ],
        ]);

        self::assertResponseIsSuccessful();
        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Cost: 16 points.', $body);
        self::assertStringContainsString('Records a Thorough survey note on &quot;Guard world&quot;: the gate holds.', $body);

        $this->client->request('POST', '/actions/preview/demo.map-survey?subject='.$map->getId(), [
            'map_survey_form' => [
                'note' => 'the gate holds',
                'depth' => 'quick',
            ],
        ]);

        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Cost: 11 points.', $body);
        self::assertStringContainsString('Records a Quick survey note', $body);
    }

    public function testAnUnknownActionIsNotFound(): void
    {
        $this->client->loginUser($this->createUser('member@example.com'));

        $this->client->request('POST', '/actions/run/demo.no-such');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('POST', '/actions/preview/demo.no-such');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheAdminListsTheRuns(): void
    {
        $member = $this->createUser('member@example.com');
        $this->client->loginUser($member);

        $crawler = $this->client->request('GET', '/actions');
        $this->client->request('POST', $this->formAction($crawler, 'ping_form'), [
            'ping_form' => [
                'message' => 'hello',
                '_token' => $this->formToken($crawler, 'ping_form'),
            ],
        ]);

        $this->client->loginUser($this->createUser('supervisor@example.com', role: 'ROLE_SUPERVISOR'));
        $this->client->request('GET', '/admin/action-runs');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Action runs');
        self::assertSelectorTextContains('.action-run-row', 'member@example.com');
        self::assertSelectorTextContains('.action-run-row', 'demo.ping');
        self::assertSelectorTextContains('.action-run-row', 'Pong: hello');

        // A member stays out of the supervisor list.
        $this->client->loginUser($this->refreshed($member));
        $this->client->request('GET', '/admin/action-runs');

        self::assertResponseStatusCodeSame(403);
    }

    private function createUser(string $email, ?string $role = null): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setIsVerified(true);
        if (null !== $role) {
            $user->setRoles([$role]);
        }
        $user->setPassword($this->passwordHasher->hashPassword($user, 'guard-password'));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        // The test entity manager keeps the instance it just wrote, so
        // a later rendering request would read the stale in-memory
        // collections instead of the rows. Clear, the way the map tests
        // do, and read everything through fresh instances.
        $this->entityManager->clear();

        return $user;
    }

    private function createMap(string $name, bool $withPoint = false): Map
    {
        $map = new Map($name, new \DateTimeImmutable('now'));
        $this->entityManager->persist($map);

        if ($withPoint) {
            $this->entityManager->persist(new MapPoint($map, 'Gate', 10.0, 20.0));
        }

        $this->entityManager->flush();
        $this->entityManager->clear();

        return $map;
    }

    private function refreshed(User $user): User
    {
        $refreshed = $this->entityManager->find(User::class, $user->getId());
        \assert($refreshed instanceof User);

        return $refreshed;
    }

    private function formAction(Crawler $crawler, string $formName): string
    {
        $action = $crawler->filter('form[name='.$formName.']')->attr('action');
        \assert(\is_string($action));

        return $action;
    }

    private function formToken(Crawler $crawler, string $formName): string
    {
        $token = $crawler->filter('form[name='.$formName.'] input[name$="[_token]"]')->attr('value');
        \assert(\is_string($token));

        return $token;
    }

    private function tokenFromPage(string $formName): string
    {
        $crawler = $this->client->request('GET', '/actions');

        return $this->formToken($crawler, $formName);
    }

    private function assertInputValue(Crawler $crawler, string $selector): void
    {
        $token = $crawler->filter($selector)->attr('value');
        self::assertNotNull($token);
    }
}
