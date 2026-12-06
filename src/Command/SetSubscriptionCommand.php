<?php

namespace App\Command;

use App\Enum\Subscription;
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
        #[Argument(description: 'Abonnement à attribuer (free, premium, extra, hard).')]
        string $plan,
    ): int {
        $subscription = Subscription::tryFrom($plan);
        if (null === $subscription) {
            $io->error('Choisissez free, premium, extra ou hard.');

            return Command::INVALID;
        }

        $user = $this->users->find($userId);
        if (null === $user) {
            $io->error(sprintf('Utilisateur %d introuvable.', $userId));

            return Command::FAILURE;
        }

        $user->getSubscription()->setPlan($subscription);
        $this->entityManager->flush();
        $io->success(sprintf('Abonnement %s attribué à %s.', $subscription->value, $user->getUsername()));

        return Command::SUCCESS;
    }
}
