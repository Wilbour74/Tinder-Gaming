<?php

namespace App\Command;

use App\Entity\Subscription;
use App\Enum\Subscription as Plan;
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
        $requestedPlan = Plan::tryFrom($plan);
        if (null === $requestedPlan) {
            $io->error('Choisissez free, premium, extra ou hard.');

            return Command::INVALID;
        }

        $user = $this->users->find($userId);
        if (null === $user) {
            $io->error(sprintf('Utilisateur %d introuvable.', $userId));

            return Command::FAILURE;
        }

        $subscription = $this->entityManager->getRepository(Subscription::class)->findOneBy(['plan' => $requestedPlan]);
        if (null === $subscription) {
            $io->error('Cette formule est absente du catalogue.');

            return Command::FAILURE;
        }

        $user->setSubscription($subscription);
        $this->entityManager->flush();
        $io->success(sprintf('Abonnement %s attribué à %s.', $requestedPlan->value, $user->getUsername()));

        return Command::SUCCESS;
    }
}
