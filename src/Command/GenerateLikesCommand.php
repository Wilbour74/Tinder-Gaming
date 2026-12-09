<?php

namespace App\Command;

use App\Enum\AgeRange;
use App\Repository\UserRepository;
use App\Services\ProfileService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:generate-likes', description: 'Génère des likes reçus par un utilisateur selon une tranche d’âge.')]
final class GenerateLikesCommand
{
    public function __construct(
        private UserRepository $users,
        private ProfileService $profiles,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(name: 'user-id', description: 'Identifiant de l’utilisateur qui recevra les likes.')]
        string $userId,
        #[Argument(description: 'Pourcentage cible de comptes ayant liké (de 0 à 100).')]
        string $percentage,
        #[Option(name: 'age-range', description: 'Tranche d’âge (18-24, 25-34, 35-44, 45+). Par défaut, la préférence enregistrée.')]
        ?string $ageRange = null,
    ): int {
        $id = filter_var($userId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $target = filter_var($percentage, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
        if (false === $id || false === $target) {
            $io->error('Indiquez un identifiant positif et un pourcentage entier entre 0 et 100.');

            return Command::INVALID;
        }

        $user = $this->users->find($id);
        if (null === $user) {
            $io->error(sprintf('Utilisateur %d introuvable.', $id));

            return Command::FAILURE;
        }

        $range = null === $ageRange ? $user->getAgePreference() : AgeRange::tryFrom($ageRange);
        if (null === $range) {
            $io->error('Choisissez une tranche d’âge valide (18-24, 25-34, 35-44, 45+).');

            return Command::INVALID;
        }

        $created = $this->profiles->generateIncomingLikes($user, $range, $target);
        $io->success(sprintf('Likes ajoutés pour l’utilisateur %d dans la tranche %s : %d.', $id, $range->value, $created));

        return Command::SUCCESS;
    }
}
