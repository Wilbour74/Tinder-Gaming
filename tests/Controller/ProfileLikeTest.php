<?php

namespace App\Tests\Controller;

use App\Entity\Photo;
use App\Entity\Subscription;
use App\Entity\User;
use App\Entity\UserMatches;
use App\Enum\AgeRange;
use App\Enum\Passion;
use App\Services\ProfileService;
use App\Services\StripeSubscription;
use App\Services\UserService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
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

    public function testSignedStripeWebhookActivatesThePayingAccount(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $container = self::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        $this->createSchema($entityManager);
        $viewer = $this->createUser($container->get(UserPasswordHasherInterface::class), 'Camille');
        $entityManager->persist($viewer);
        $entityManager->flush();

        $secret = 'whsec_test';
        $container->set(StripeSubscription::class, new StripeSubscription(
            $entityManager,
            'sk_test_local',
            $secret,
            ['extra' => 'price_extra', 'hard' => 'price_hard'],
            'bpc_test',
        ));
        $payload = json_encode([
            'object' => 'event',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'object' => 'checkout.session',
                'subscription' => 'sub_test_extra',
                'mode' => 'subscription',
                'status' => 'complete',
                'payment_status' => 'paid',
                'currency' => 'eur',
                'amount_total' => 1000,
                'metadata' => ['user_id' => (string) $viewer->getId(), 'plan' => 'extra'],
            ]],
        ], JSON_THROW_ON_ERROR);

        $client->request('POST', '/stripe/webhook', server: ['HTTP_STRIPE_SIGNATURE' => 'invalid'], content: $payload);
        self::assertResponseStatusCodeSame(400);

        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        $client->request('POST', '/stripe/webhook', server: ['HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$signature"], content: $payload);
        self::assertResponseStatusCodeSame(204);
        $updatedViewer = $entityManager->find(User::class, $viewer->getId());
        self::assertSame('extra', $updatedViewer->getSubscription()->getPlan());
        self::assertSame('sub_test_extra', $updatedViewer->getStripeSubscriptionId());

        $stripePrice = 'price_extra';
        $http = $this->createMock(ClientInterface::class);
        $http->expects(self::exactly(3))->method('request')->willReturnCallback(
            static function ($method, $url, $headers, $params) use (&$stripePrice): array {
                if ($method === 'post') {
                    self::assertSame('/v1/billing_portal/sessions', parse_url($url, PHP_URL_PATH));
                    self::assertSame('cus_test', $params['customer']);
                    self::assertSame('sub_test_extra', $params['flow_data']['subscription_update_confirm']['subscription']);
                    self::assertSame([['id' => 'si_test', 'price' => 'price_hard']], $params['flow_data']['subscription_update_confirm']['items']);

                    return ['{"object":"billing_portal.session","url":"https://billing.stripe.com/p/session/test"}', 200, []];
                }

                self::assertSame('/v1/subscriptions/sub_test_extra', parse_url($url, PHP_URL_PATH));

                return [json_encode([
                    'object' => 'subscription',
                    'id' => 'sub_test_extra',
                    'status' => 'active',
                    'customer' => 'cus_test',
                    'items' => ['object' => 'list', 'data' => [['id' => 'si_test', 'price' => ['id' => $stripePrice]]]],
                ], JSON_THROW_ON_ERROR), 200, []];
            },
        );

        $previousHttp = ApiRequestor::httpClient();
        ApiRequestor::setHttpClient($http);
        try {
            $client->loginUser($updatedViewer);
            $client->request('GET', '/abonnements');
            $client->submitForm('Passer à Hard');
            self::assertResponseRedirects('https://billing.stripe.com/p/session/test', 303);
            self::assertSame('extra', $entityManager->find(User::class, $viewer->getId())->getSubscription()->getPlan());

            $stripePrice = 'price_hard';
            $client->request('GET', '/stripe/plan-return');
            self::assertResponseRedirects('/abonnements');
            $client->followRedirect();
            self::assertSelectorTextContains('header', 'Ton abonnement actuel est Hard');
        } finally {
            ApiRequestor::setHttpClient($previousHttp);
        }
    }

    public function testMatchesShowsOnlyTheViewersMutualLikesInBothDirections(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $container = self::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        $this->createSchema($entityManager);
        $hasher = $container->get(UserPasswordHasherInterface::class);

        $viewer = $this->createUser($hasher, 'Camille');
        $alex = $this->createUser($hasher, 'Alex');
        $sam = $this->createUser($hasher, 'Sam');
        $noa = $this->createUser($hasher, 'Noa');
        $charlie = $this->createUser($hasher, 'Charlie');
        foreach ([$viewer, $alex, $sam, $noa, $charlie] as $user) {
            $entityManager->persist($user);
        }
        $entityManager->flush();

        $client->request('GET', '/matches');
        self::assertResponseRedirects('http://localhost/login');

        $profiles = $container->get(ProfileService::class);
        $profiles->likeUser($viewer, $alex);
        $profiles->likeUser($sam, $viewer);
        $profiles->likeUser($noa, $charlie);
        $profiles->likeUser($charlie, $noa);
        $client->loginUser($viewer);
        $client->request('GET', '/matches');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Tu n’as pas encore de match.');

        $profiles->likeUser($alex, $viewer);
        $profiles->likeUser($viewer, $sam);
        $page = $client->request('GET', '/matches');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('nav [aria-current="page"]', 'Mes matchs');
        self::assertSame(['Sam', 'Alex'], $page->filter('.match-pair h2')->each(static fn ($heading): string => $heading->text()));
        self::assertSame(['Camille', 'Camille'], $page->filter('.match-pair .match-member:first-child .fw-semibold')->each(static fn ($name): string => $name->text()));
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

    public function testAdminCanManageAccountsAndUsersCanDeleteThemselves(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $container = self::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        $entityManager->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        $this->createSchema($entityManager);
        $passwordHasher = $container->get(UserPasswordHasherInterface::class);

        $admin = $this->createUser($passwordHasher, 'Admin');
        $member = $this->createUser($passwordHasher, 'Camille');
        $other = $this->createUser($passwordHasher, 'Alex');
        $photo = (new Photo())->setPath('uploads/profiles/deletion-test.jpg')->setUser($member);
        foreach ([$admin, $member, $other, $photo] as $entity) {
            $entityManager->persist($entity);
        }
        $entityManager->flush();
        $memberId = $member->getId();
        $otherId = $other->getId();

        $profiles = $container->get(ProfileService::class);
        $profiles->likeUser($admin, $member);
        $profiles->likeUser($member, $admin);
        $profiles->likeUser($other, $member);

        $client->loginUser($member);
        $client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/account/delete', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $application = new Application(self::$kernel);
        $grantAdmin = new CommandTester($application->find('app:user:grant-admin'));
        $grantAdmin->execute(['user-id' => (string) $admin->getId()]);
        $grantAdmin->assertCommandIsSuccessful();
        $client->loginUser($entityManager->find(User::class, $admin->getId()));
        $page = $client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        $row = $page->filter('tr')->reduce(static fn ($row): bool => str_contains($row->text(), 'Camille'));
        self::assertSame(['Free', '2', '1'], array_slice($row->filter('td')->each(static fn ($cell): string => $cell->text()), 0, 3));

        $client->clickLink('Modifier Camille');
        self::assertResponseIsSuccessful();
        $client->submitForm('Enregistrer les modifications', ['user[description]' => 'Description modifiée par un administrateur.']);
        self::assertResponseRedirects('/admin', 303);
        self::assertSame('Description modifiée par un administrateur.', $entityManager->find(User::class, $memberId)->getDescription());

        $client->request('POST', '/admin/users/'.$memberId.'/delete', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
        $page = $client->request('GET', '/admin');
        $deleteForm = $page->filter('form[action="/admin/users/'.$memberId.'/delete"]');
        $client->submit($deleteForm->form());
        self::assertResponseRedirects('/admin', 303);
        self::assertNull($entityManager->find(User::class, $memberId));
        self::assertSame(0, $entityManager->getRepository(Photo::class)->count([]));
        self::assertSame(0, $entityManager->getRepository(UserMatches::class)->count([]));

        $client->loginUser($entityManager->find(User::class, $otherId));
        $page = $client->request('GET', '/user/edit/'.$otherId);
        $client->submit($page->selectButton('Supprimer mon compte')->form());
        self::assertResponseRedirects('/login', 303);
        self::assertNull($entityManager->find(User::class, $otherId));
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Ton compte a été supprimé.');
        $client->request('GET', '/abonnements');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testAdminLoginAndUserPagination(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $container = self::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        $this->createSchema($entityManager);
        $hasher = $container->get(UserPasswordHasherInterface::class);
        $admin = $this->createUser($hasher, 'Admin');
        $admin->setRoles(['ROLE_ADMIN'])->setPassword('mot-de-passe-admin');
        $entityManager->persist($admin);

        for ($index = 1; $index <= 25; ++$index) {
            $entityManager->persist($this->createUser($hasher, 'Membre '.$index));
        }
        $entityManager->flush();

        $client->request('GET', '/matches');
        self::assertResponseRedirects('http://localhost/login');
        $client->request('POST', '/login', ['_username' => 'Admin', '_password' => 'mot-de-passe-admin']);
        self::assertResponseRedirects('/admin');
        $page = $client->followRedirect();
        self::assertSelectorTextContains('main header', '26 comptes');
        self::assertCount(25, $page->filter('tbody tr'));
        self::assertSelectorTextContains('tbody tr:first-child th', 'Membre 25');
        self::assertSame(['Utilisateurs', 'Déconnexion'], $page->filter('.site-nav .nav-link')->each(static fn ($link): string => $link->text()));

        $page = $client->clickLink('Suivante');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('nav[aria-label="Pagination des utilisateurs"]', 'Page 2 sur 2');
        self::assertCount(1, $page->filter('tbody tr'));
        self::assertSelectorTextContains('tbody th', 'Admin');
        self::assertSelectorNotExists('a[rel="next"]');

        $client->request('GET', '/');
        self::assertResponseRedirects('/admin');
        foreach (['/matches', '/abonnements', '/register', '/user/edit/'.$admin->getId()] as $memberPage) {
            $client->request('GET', $memberPage);
            self::assertResponseStatusCodeSame(403);
        }
        $client->request('POST', '/account/delete');
        self::assertResponseStatusCodeSame(403);
    }

    public function testDiscoveryFiltersProfilesAndPrioritizesIncomingLikesOnEqualScores(): void
    {
        $client = self::createClient();
        $container = self::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        $this->createSchema($entityManager);
        $hasher = $container->get(UserPasswordHasherInterface::class);

        $viewer = $this->createUser($hasher, 'Camille');
        $viewer->setPassions([Passion::Sport]);
        $incoming = $this->createUser($hasher, 'Alex');
        $other = $this->createUser($hasher, 'Sam');
        $excluded = $this->createUser($hasher, 'Lou');
        $excluded->setGender('homme');
        $excluded->setPassions([Passion::Sport]);
        $seen = $this->createUser($hasher, 'Charlie');
        $seen->setPassions([Passion::Sport]);
        foreach ([$viewer, $incoming, $other, $excluded, $seen] as $user) {
            $entityManager->persist($user);
        }
        $entityManager->flush();

        $profiles = $container->get(ProfileService::class);
        $profiles->likeUser($viewer, $seen);
        $profiles->likeUser($incoming, $viewer);
        $client->loginUser($viewer);
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#profile-name', 'Alex');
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
            $page = $client->request('GET', '/');
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('#profile-like-form');
            $remaining = ($limit - $index - 1)." / $limit";
            self::assertSelectorTextContains('#remaining-profile-views', $remaining);

            if ($index === 0 || $index === $limit - 1) {
                $profileName = $page->filter('#profile-name')->text();
                $client->request('GET', '/matches');
                $page = $client->request('GET', '/');
                self::assertResponseIsSuccessful();
                self::assertSelectorTextSame('#profile-name', $profileName);
                self::assertSelectorTextContains('#remaining-profile-views', $remaining);
                $client->reload();
                self::assertResponseIsSuccessful();
                self::assertSelectorTextSame('#profile-name', $profileName);
                self::assertSelectorTextContains('#remaining-profile-views', $remaining);
            }

            $form = $page->filter('#profile-pass-form');
            $client->request('POST', $form->attr('action'), ['_token' => $form->filter('input[name="_token"]')->attr('value')]);
            self::assertResponseRedirects('/', 303);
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
        $page = $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Abonnement Premium');
        self::assertSelectorTextContains('#remaining-profile-views', '14 / 25');
        self::assertSelectorExists('#profile-like-form');

        $command->execute(['user-id' => $viewer->getId(), 'plan' => 'free']);
        $command->assertCommandIsSuccessful();
        $form = $page->filter('#profile-pass-form');
        $client->request('POST', $form->attr('action'), ['_token' => $form->filter('input[name="_token"]')->attr('value')]);
        self::assertResponseRedirects('/', 303);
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
