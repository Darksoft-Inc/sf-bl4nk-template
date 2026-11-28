<?php

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Tests\ResetDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminHomeControllerTest extends WebTestCase
{
    use ResetDatabase;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private UserPasswordHasherInterface $passwordHasher;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $container = static::getContainer();

        /** @var EntityManagerInterface $em */
        $em = $container->get('doctrine')->getManager();
        $this->em = $em;

        $this->passwordHasher = $container->get(UserPasswordHasherInterface::class);

        $this->resetDatabase($this->em);
    }

    public function testAnonymousVisitorsAreRedirectedToLogin(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('/login');
    }

    public function testMembersAreDenied(): void
    {
        $this->client->loginUser($this->createUser('member@example.com'));

        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    public function testTheNavigationShowsOnlyTheAccessibleSections(): void
    {
        $this->client->loginUser($this->createUser('maintainer@example.com', ['ROLE_MAINTAINER']));

        $crawler = $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Administration');
        self::assertCount(1, $crawler->filter('a[href="/admin/announcements"]'));
        self::assertCount(1, $crawler->filter('a[href="/admin/maps"]'));
        self::assertCount(1, $crawler->filter('a[href="/admin/maintenance/uploads"]'));
        self::assertCount(0, $crawler->filter('a[href="/admin/users"]'));
        self::assertCount(0, $crawler->filter('a[href="/admin/login-audit"]'));
        self::assertCount(0, $crawler->filter('a[href="/admin/action-runs"]'));
    }

    public function testSuperAdminSeesEverySection(): void
    {
        $this->client->loginUser($this->createUser('admin@example.com', ['ROLE_SUPER_ADMIN']));

        $crawler = $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('a[href="/admin/users"]'));
        self::assertCount(1, $crawler->filter('a[href="/admin/announcements"]'));
        self::assertCount(1, $crawler->filter('a[href="/admin/maps"]'));
        self::assertCount(1, $crawler->filter('a[href="/admin/login-audit"]'));
        self::assertCount(1, $crawler->filter('a[href="/admin/action-runs"]'));
        self::assertCount(1, $crawler->filter('a[href="/admin/maintenance/uploads"]'));
    }

    public function testTheBaseAdminRoleOpensThePageWithoutSections(): void
    {
        $this->client->loginUser($this->createUser('admin@example.com', ['ROLE_ADMIN']));

        $crawler = $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('nav.nav a'));
    }

    /**
     * @param list<string> $roles
     */
    private function createUser(string $email, array $roles = []): User
    {
        $user = (new User())
            ->setEmail($email)
            ->setIsVerified(true)
            ->setRoles($roles)
        ;
        $user->setPassword($this->passwordHasher->hashPassword($user, 'CorrectHorseBatteryStaple42!'));

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
