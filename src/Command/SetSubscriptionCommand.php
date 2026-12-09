<?php

namespace App\Command;

use App\Entity\Subscription;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:subscription:set', description: 'Modifie l’abonnement d’un utilisateur.')]
final class SetSubscriptionCommand
{
    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(name: 'user-id', description: 'Identifiant de l’utilisateur.')]
        int $userId,
        #[Argument(description: 'Nom de la formule dans le catalogue.')]
        string $plan,
    ): int {
        $user = $this->users->find($userId);
        if (null === $user) {
            $io->error(sprintf('Utilisateur %d introuvable.', $userId));

            return Command::FAILURE;
        }

        $subscription = $this->entityManager->getRepository(Subscription::class)->findOneBy(['plan' => $plan]);
        if (null === $subscription) {
            $io->error('Cette formule est absente du catalogue.');

            return Command::INVALID;
        }

        $user->setSubscription($subscription);
        $this->entityManager->flush();
        $io->success(sprintf('Abonnement %s attribué à %s.', $subscription->getPlan(), $user->getUsername()));

        return Command::SUCCESS;
    }
}
