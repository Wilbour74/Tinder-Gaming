<?php

namespace App\Tests\Controller;

use App\Entity\Subscription;
use App\Entity\User;
use App\Enum\AgeRange;
use App\Enum\Passion;
use App\Services\ProfileService;
use App\Services\UserService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\TraceableAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ProfileLikeTest extends WebTestCase
{
    private Subscription $freeOffer;
    private ?string $previousServer = null;
    private ?string $previousEnv = null;
    private bool $databaseConfigured = false;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('Le test utilise une base SQLite en mémoire.');
        }

        $this->previousServer = $_SERVER['DATABASE_URL'] ?? null;
        $this->previousEnv = $_ENV['DATABASE_URL'] ?? null;
        $_SERVER['DATABASE_URL'] = $_ENV['DATABASE_URL'] = 'sqlite:///:memory:';
        $this->databaseConfigured = true;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        if (!$this->databaseConfigured) {
            return;
        }

        if (null === $this->previousServer) {
            unset($_SERVER['DATABASE_URL']);
        } else {
            $_SERVER['DATABASE_URL'] = $this->previousServer;
        }
        if (null === $this->previousEnv) {
            unset($_ENV['DATABASE_URL']);
        } else {
            $_ENV['DATABASE_URL'] = $this->previousEnv;
        }
    }

    public function testAjaxLikeReturnsAMessageOnlyWhenTheMatchIsCreated(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $container = self::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        $this->createSchema($entityManager);

        $passwordHasher = $container->get(UserPasswordHasherInterface::class);
        $viewer = $this->createUser($passwordHasher, 'Camille');
        $profile = $this->createUser($passwordHasher, 'Alex');
        $entityManager->persist($viewer);
        $entityManager->persist($profile);
        $entityManager->flush();
        $container->get(ProfileService::class)->likeUser($profile, $viewer);

        $client->loginUser($viewer);
        $page = $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        $form = $page->filter('#profile-like-form');
        self::assertCount(1, $form);
        $action = $form->attr('action');
        $token = $form->filter('input[name="_token"]')->attr('value');

        $client->xmlHttpRequest('POST', $action, ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $client->xmlHttpRequest('POST', $action, ['_token' => $token]);
        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString(
            '{"matchMessage":"Vous avez un match avec Alex !","nextUrl":"/"}',
            $client->getResponse()->getContent(),
        );

        $client->xmlHttpRequest('POST', $action, ['_token' => $token]);
        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString(
            '{"matchMessage":null,"nextUrl":"/"}',
            $client->getResponse()->getContent(),
        );
    }

    public function testAccountNavigationAndProfileOwnership(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $container = self::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        $this->createSchema($entityManager);

        $passwordHasher = $container->get(UserPasswordHasherInterface::class);
        $viewer = $this->createUser($passwordHasher, 'Camille');
        $otherUser = $this->createUser($passwordHasher, 'Alex');
        $entityManager->persist($otherUser);
        $container->get(UserService::class)->registerUser($viewer, 'mot-de-passe-de-test');
        self::assertSame($this->freeOffer->getId(), $viewer->getSubscription()->getId());

        $client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('nav a[href="/register"]');
        $client->clickLink('Créer un compte');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h1', 'Créer un compte');

        $client->request('GET', '/wrestlers');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/user/delete/'.$otherUser->getId());
        self::assertResponseStatusCodeSame(404);

        $client->loginUser($viewer);
        $client->request('GET', '/user/edit/'.$viewer->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('nav [aria-current="page"]', 'Mon profil');

        $plans = $client->clickLink('Abonnements');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('nav [aria-current="page"]', 'Abonnements');
        self::assertSame(['Free', 'Premium', 'Extra', 'Hard'], $plans->filter('main article h2')->each(static fn ($heading): string => $heading->text()));
        self::assertSelectorTextContains('main article .plan-label', 'Formule actuelle');
        self::assertSelectorTextContains('main', '15,00 €');
        self::assertSelectorTextContains('main', '100 vues de profil par jour');

        $client->request('GET', '/user/edit/'.$otherUser->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testDiscoveryPrioritizesSharedPassions(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $container = self::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        $this->createSchema($entityManager);
        $passwordHasher = $container->get(UserPasswordHasherInterface::class);

        $viewer = $this->createUser($passwordHasher, 'Camille');
        $viewer->setPassions([Passion::Sport, Passion::Music]);
        $music = $this->createUser($passwordHasher, 'Alex');
        $music->setPassions([Passion::Music]);
        $sport = $this->createUser($passwordHasher, 'Charlie');
        $sport->setPassions([Passion::Sport]);
        $entityManager->persist($viewer);
        $entityManager->persist($music);
        $entityManager->persist($sport);
        $entityManager->flush();

        $container->get(ProfileService::class)->likeUser($sport, $viewer);
        $viewer->setPassions([Passion::Music]);
        $entityManager->flush();
        $client->loginUser($viewer);
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#profile-name', 'Alex');
        self::assertSelectorTextContains('[aria-label="Passions"]', 'Musique');
    }

    public function testDailyQuotaStartsAtLoginAndResetsAtParisMidnight(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $container = self::getContainer();
        $timezone = new \DateTimeZone('Europe/Paris');
        $clock = new MockClock(new \DateTimeImmutable('tomorrow 23:59:59', $timezone));
        $container->set('clock', $clock);
        $cache = new TraceableAdapter(new FilesystemAdapter('profile-quota-'.bin2hex(random_bytes(6))));
        $container->set('cache.remaining_profile_views', $cache);
        $entityManager = $container->get(EntityManagerInterface::class);
        $this->createSchema($entityManager);

        $passwordHasher = $container->get(UserPasswordHasherInterface::class);
        $viewer = $this->createUser($passwordHasher, 'Camille');
        $viewer->setPassword('mot-de-passe-de-test');
        $entityManager->persist($viewer);
        $entityManager->flush();
        $client->request('POST', '/login', ['_username' => 'Camille', '_password' => 'mot-de-passe-de-test']);
        self::assertResponseRedirects('/');
        $key = sprintf('remaining.user.%d.%s', $viewer->getId(), $clock->now()->format('Y-m-d'));
        self::assertSame(['limit' => 10, 'remaining' => 10], $cache->getItem($key)->get());

        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Aucun autre profil');

        $limit = $this->freeOffer->getDailyViewLimit();
        self::assertSelectorTextContains('#remaining-profile-views', "$limit / $limit");
        $this->freeOffer = $entityManager->find(Subscription::class, $this->freeOffer->getId());
        for ($index = 0; $index <= $limit + 1; ++$index) {
            $candidate = $this->createUser($passwordHasher, 'Profil '.$index);
            $entityManager->persist($candidate);
            $anotherViewer = $candidate;
        }
        $entityManager->flush();

        for ($index = 0; $index < $limit; ++$index) {
            $client->request('GET', '/');
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('#profile-like-form');
            self::assertSelectorTextContains('#remaining-profile-views', ($limit - $index - 1)." / $limit");
        }

        $client->loginUser($anotherViewer);
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#remaining-profile-views', ($limit - 1)." / $limit");
        $client->loginUser($viewer);

        self::assertSame(['limit' => 10, 'remaining' => 0], $cache->getItem($key)->get());

        $client->request('GET', '/');
        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('[role="status"]', 'limite de '.$limit.' vues');
        self::assertSelectorTextContains('#remaining-profile-views', "0 / $limit");

        $application = new Application(self::$kernel);
        $command = new CommandTester($application->find('app:subscription:set'));
        $command->execute(['user-id' => $viewer->getId(), 'plan' => 'premium']);
        $command->assertCommandIsSuccessful();
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Abonnement Premium');
        self::assertSelectorTextContains('#remaining-profile-views', '14 / 25');
        self::assertSelectorExists('#profile-like-form');

        $command->execute(['user-id' => $viewer->getId(), 'plan' => 'free']);
        $command->assertCommandIsSuccessful();
        $client->request('GET', '/');
        self::assertResponseStatusCodeSame(429);

        $clock->sleep(1);
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#remaining-profile-views', ($limit - 1)." / $limit");
        self::assertSelectorExists('#profile-like-form');
        $cache->clear();
        self::assertSame($limit, $container->get(ProfileService::class)->remainingViewsToday($viewer));
        $cache->clear();
    }

    private function createSchema(EntityManagerInterface $entityManager): void
    {
        (new SchemaTool($entityManager))->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $this->freeOffer = new Subscription('free', 10, 0);
        $entityManager->persist($this->freeOffer);
        $entityManager->persist(new Subscription('premium', 25, 500));
        $entityManager->persist(new Subscription('extra', 50, 1000));
        $entityManager->persist(new Subscription('hard', 100, 1500));
        $entityManager->flush();
    }

    private function createUser(UserPasswordHasherInterface $passwordHasher, string $username): User
    {
        $user = (new User($passwordHasher))->setUsername($username)->setPasswordHash('test');
        $user->setSubscription($this->freeOffer);
        $user->setDescription('Description de test');
        $user->setBirthdate(new \DateTime('30 years ago'));
        $user->setGender('femme');
        $user->setPreferences(['femme']);
        $user->setAgePreference(AgeRange::TwentyFiveToThirtyFour);
        $user->setSeriousRelationship(false);

        return $user;
    }
}
