<?php

namespace App\Tests\Command;

use App\Entity\Subscription;
use App\Entity\User;
use App\Entity\UserMatches;
use App\Enum\AgeRange;
use App\Enum\Subscription as Plan;
use App\Services\ProfileService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class GenerateLikesCommandTest extends KernelTestCase
{
    public function testCommandCompletesTheTargetAndCanBeRerun(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('Le test utilise une base SQLite en mémoire.');
        }

        $previousUrl = $_SERVER['DATABASE_URL'] ?? null;
        $previousEnvUrl = $_ENV['DATABASE_URL'] ?? null;
        $_SERVER['DATABASE_URL'] = $_ENV['DATABASE_URL'] = 'sqlite:///:memory:';

        try {
            $kernel = self::bootKernel();
            $container = self::getContainer();
            $entityManager = $container->get(EntityManagerInterface::class);
            (new SchemaTool($entityManager))->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

            $today = new \DateTimeImmutable('today');
            $passwordHasher = $container->get(UserPasswordHasherInterface::class);
            $free = new Subscription(Plan::Free);
            $entityManager->persist($free);
            $users = [];
            foreach (['recipient' => 25, 'already-liked' => 25, 'eligible' => 34, 'too-young' => 24, 'too-old' => 35] as $name => $age) {
                $user = (new User($passwordHasher))->setUsername($name)->setPasswordHash('test');
                $user->setSubscription($free);
                $user->setAgePreference(AgeRange::TwentyFiveToThirtyFour);
                $user->setBirthdate(\DateTime::createFromImmutable($today->modify(sprintf('-%d years', $age))));
                $user->setDescription('Description de test');
                $user->setGender('female');
                $user->setSeriousRelationship(false);
                $entityManager->persist($user);
                $users[$name] = $user;
            }
            $entityManager->flush();

            $recipient = $users['recipient'];
            $profiles = $container->get(ProfileService::class);
            self::assertFalse($profiles->likeUser($users['already-liked'], $recipient));
            $profiles->likeUser($recipient, $users['eligible']);

            $application = new Application($kernel);
            $application->setAutoExit(false);
            $tester = new ApplicationTester($application);
            $input = ['command' => 'app:generate-likes', 'user-id' => (string) $recipient->getId(), 'percentage' => '50'];
            self::assertSame(0, $tester->run($input));
            self::assertStringContainsString(': 0.', $tester->getDisplay());

            $input['percentage'] = '100';
            self::assertSame(0, $tester->run($input));
            self::assertStringContainsString(': 1.', $tester->getDisplay());
            self::assertSame(0, $tester->run($input));
            self::assertStringContainsString(': 0.', $tester->getDisplay());

            $repository = $entityManager->getRepository(UserMatches::class);
            self::assertSame(2, $repository->count([]));
            $mutual = $repository->findOneBy(['userOne' => $recipient, 'userTwo' => $users['eligible']]);
            self::assertNotNull($mutual);
            self::assertTrue($mutual->isUserTwoLiked());
            self::assertTrue($mutual->getStatus());
            self::assertFalse($profiles->likeUser($users['eligible'], $recipient));

            self::assertSame(0, $tester->run($input + ['--age-range' => '18-24']));
            self::assertSame(3, $repository->count([]));
            self::assertNotNull($repository->findOneBy(['userOne' => $users['too-young'], 'userTwo' => $recipient]));
        } finally {
            if (null === $previousUrl) {
                unset($_SERVER['DATABASE_URL']);
            } else {
                $_SERVER['DATABASE_URL'] = $previousUrl;
            }
            if (null === $previousEnvUrl) {
                unset($_ENV['DATABASE_URL']);
            } else {
                $_ENV['DATABASE_URL'] = $previousEnvUrl;
            }
        }
    }
}
