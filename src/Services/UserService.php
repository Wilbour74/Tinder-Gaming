<?php

namespace App\Services;

use App\Entity\Photo;
use App\Entity\Subscription;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UserService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private PhotoService $photoService,
    ) {
    }

    public function registerUser(User $user, string $plainPassword): void
    {
        $subscription = $this->entityManager->getRepository(Subscription::class)->findOneBy(['plan' => 'free']);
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

    public function deleteUser(User $user): void
    {
        $paths = $user->getPhotos()->map(static fn (Photo $photo): ?string => $photo->getPath())->toArray();
        $this->entityManager->remove($user);
        $this->entityManager->flush();

        foreach (array_unique($paths) as $path) {
            $this->photoService->removeUnusedFile($path);
        }
    }
}
