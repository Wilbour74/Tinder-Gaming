<?php

namespace App\Services;

use App\Entity\Subscription;
use App\Entity\User;
use App\Enum\Subscription as Plan;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UserService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function registerUser(User $user, string $plainPassword): void
    {
        $subscription = $this->entityManager->getRepository(Subscription::class)->findOneBy(['plan' => Plan::Free]);
        $user->setSubscription($subscription ?? throw new \LogicException('La formule Free est absente du catalogue.'));
        $user->setPasswordHash($this->passwordHasher->hashPassword($user, $plainPassword));

        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function updateUser(User $user, ?string $plainPassword): void
    {
        if ($plainPassword !== null && $plainPassword !== '') {
            $user->setPasswordHash($this->passwordHasher->hashPassword($user, $plainPassword));
        }

        $this->entityManager->flush();
    }
}
