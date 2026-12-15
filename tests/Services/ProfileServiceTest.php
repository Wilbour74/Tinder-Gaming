<?php

namespace App\Tests\Services;

use App\Entity\User;
use App\Entity\UserMatches;
use App\Repository\UserMatchesRepository;
use App\Repository\UserRepository;
use App\Services\ProfileService;
use App\Services\ProfileViewQuota;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ProfileServiceTest extends KernelTestCase
{
    public function testLikeFromUserTwoUpdatesTheExistingMatch(): void
    {
        $passwordHasher = $this->createStub(UserPasswordHasherInterface::class);
        $liker = new User($passwordHasher);
        $liked = new User($passwordHasher);

        $existingMatch = (new UserMatches())
            ->setUserOne($liked)
            ->setUserTwo($liker)
            ->setUserOneLiked(true);

        $repository = $this->createPartialMock(UserMatchesRepository::class, ['findOneBy']);
        $repository->expects(self::exactly(2))
            ->method('findOneBy')
            ->willReturnCallback(static function (array $criteria) use ($liker, $liked, $existingMatch): ?UserMatches {
                if ($criteria === ['userOne' => $liker, 'userTwo' => $liked]) {
                    return null;
                }

                if ($criteria === ['userOne' => $liked, 'userTwo' => $liker]) {
                    return $existingMatch;
                }

                throw new \LogicException('Unexpected match lookup criteria.');
            });

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())
            ->method('persist')
            ->with(self::identicalTo($existingMatch));
        $entityManager->expects(self::once())->method('flush');

        self::assertTrue($this->createService($entityManager, $repository)->likeUser($liker, $liked));

        self::assertTrue($existingMatch->isUserOneLiked());
        self::assertTrue($existingMatch->isUserTwoLiked());
        self::assertTrue($existingMatch->getStatus());
        self::assertTrue($existingMatch->isSeenByUserTwo());
        self::assertFalse($existingMatch->isSeenByUserOne());
    }

    public function testIncomingLikeDoesNotMeanTheViewerHasSeenTheProfile(): void
    {
        $passwordHasher = $this->createStub(UserPasswordHasherInterface::class);
        $viewer = new User($passwordHasher);
        $liker = new User($passwordHasher);
        $incomingLike = (new UserMatches())
            ->setUserOne($liker)
            ->setUserTwo($viewer)
            ->setUserOneLiked(true);

        $repository = $this->createPartialMock(UserMatchesRepository::class, ['findOneBy']);
        $repository->expects(self::exactly(2))
            ->method('findOneBy')
            ->willReturnCallback(static function (array $criteria) use ($viewer, $liker, $incomingLike): ?UserMatches {
                if ($criteria === ['userOne' => $viewer, 'userTwo' => $liker]) {
                    return null;
                }

                if ($criteria === ['userOne' => $liker, 'userTwo' => $viewer]) {
                    return $incomingLike;
                }

                throw new \LogicException('Unexpected match lookup criteria.');
            });

        $entityManager = $this->createStub(EntityManagerInterface::class);

        self::assertFalse($this->createService($entityManager, $repository)->hasSeenProfile($viewer, $liker));
    }

    private function createService(EntityManagerInterface $entityManager, UserMatchesRepository $matches): ProfileService
    {
        return new ProfileService(
            $entityManager,
            new ProfileViewQuota(new MockClock(), new LockFactory(new InMemoryStore()), new ArrayAdapter()),
            $this->createStub(UserRepository::class),
            $matches,
        );
    }
}
