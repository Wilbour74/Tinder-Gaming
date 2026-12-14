<?php

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:user:grant-admin', description: 'Donne le rôle administrateur à un compte existant.')]
final class GrantAdminCommand
{
    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument(description: 'Nom d’utilisateur.')] string $username): int
    {
        $user = $this->users->findOneBy(['username' => $username]);
        if ($user === null) {
            $io->error('Ce compte est introuvable.');

            return Command::FAILURE;
        }

        $user->setRoles(array_unique([...$user->getRoles(), 'ROLE_ADMIN']));
        $this->entityManager->flush();
        $io->success(sprintf('%s a maintenant accès à /admin.', $username));

        return Command::SUCCESS;
    }
}
