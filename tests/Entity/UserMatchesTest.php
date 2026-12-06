<?php

namespace App\Tests\Entity;

use App\Entity\User;
use App\Entity\UserMatches;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UserMatchesTest extends TestCase
{
    public function testStatusDefaultsToFalseAndCanBeUpdated(): void
    {
        $match = new UserMatches();

        self::assertFalse($match->getStatus());
        self::assertFalse($match->isSeenByUserOne());
        self::assertFalse($match->isSeenByUserTwo());
        self::assertSame($match, $match->setStatus(true));
        self::assertSame($match, $match->setSeenByUserOne(true));
        self::assertSame($match, $match->setSeenByUserTwo(true));
        self::assertTrue($match->getStatus());
        self::assertTrue($match->isSeenByUserOne());
        self::assertTrue($match->isSeenByUserTwo());
    }

    public function testUsersCanBeAssignedToTheMatch(): void
    {
        $passwordHasher = $this->createStub(UserPasswordHasherInterface::class);
        $userOne = new User($passwordHasher);
        $userTwo = new User($passwordHasher);
        $match = new UserMatches();

        $match->setUserOne($userOne);
        $match->setUserTwo($userTwo);

        self::assertSame($userOne, $match->getUserOne());
        self::assertSame($userTwo, $match->getUserTwo());
    }
}
