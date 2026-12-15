<?php

namespace App\Services;

use App\Entity\User;
use App\Entity\UserMatches;
use App\Enum\AgeRange;
use App\Repository\UserMatchesRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

final class ProfileService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ProfileViewQuota $viewQuota,
        private UserRepository $users,
        private UserMatchesRepository $matches,
    ) {
    }

    /**
     * Resumes the current profile or selects one based on shared passions and incoming likes.
     */
    public function findNextUserInPreferred(User $user): ?User
    {
        $ageRange = $user->getAgePreference();
        $userPreferences = $user->getPreferences();
        if ($ageRange === null || $user->getId() === null || $userPreferences === []) {
            return null;
        }

        return $this->viewQuota->spendOnProfile(
            $user,
            fn (): ?User => $this->entityManager->wrapInTransaction(fn (): ?User => $this->selectAndMarkNextProfile($user, $ageRange)),
            fn (int $id): ?User => $this->users->find($id),
        );
    }

    public function finishViewingProfile(User $viewer, User $profile): void
    {
        $this->viewQuota->clearCurrentProfile($viewer, $profile->getId());
    }

    public function remainingViewsToday(User $user): int
    {
        return $this->viewQuota->remaining($user);
    }

    private function selectAndMarkNextProfile(User $user, AgeRange $ageRange): ?User
    {
        $candidates = $this->users->findUnseenProfiles($user, $ageRange);
        if ($candidates === []) {
            return null;
        }

        $likedUserIds = $this->matches->findIncomingLikeIds($user);
        $passions = array_column($user->getPassions(), 'value');
        $passionScores = [];
        foreach ($candidates as $candidate) {
            $passionScores[$candidate->getId()] = count(array_intersect($passions, array_column($candidate->getPassions(), 'value')));
        }
        shuffle($candidates);
        usort($candidates, static fn (User $first, User $second): int =>
            [$passionScores[$second->getId()] ?? 0, isset($likedUserIds[$second->getId()])]
            <=> [$passionScores[$first->getId()] ?? 0, isset($likedUserIds[$first->getId()])]
        );
        $candidate = $candidates[0];

        $viewedMatch = $this->matches->findMatchBetween($user, $candidate);
        if ($viewedMatch === null) {
            $viewedMatch = new UserMatches();
            $viewedMatch->setUserOne($user);
            $viewedMatch->setUserTwo($candidate);
        }
        $this->markProfileSeen($viewedMatch, $user);
        $this->entityManager->persist($viewedMatch);
        return $candidate;
    }

    public function generateIncomingLikes(User $user, AgeRange $ageRange, int $percentage): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($user, $ageRange, $percentage): int {
            $candidates = $this->users->findInAgeRange($user, $ageRange);
            $likedUserIds = $this->matches->findIncomingLikeIds($user);
            $remainingCandidates = array_filter(
                $candidates,
                static fn (User $candidate): bool => !isset($likedUserIds[$candidate->getId()]),
            );

            $target = (int) round(count($candidates) * $percentage / 100);
            $existing = count($candidates) - count($remainingCandidates);
            $toCreate = max(0, $target - $existing);
            shuffle($remainingCandidates);

            foreach (array_slice($remainingCandidates, 0, $toCreate) as $liker) {
                $this->recordLike($liker, $user);
            }

            return $toCreate;
        });
    }

    public function hasSeenProfile(User $user, User $profile): bool
    {
        $userMatch = $this->matches->findMatchBetween($user, $profile);
        if ($userMatch === null) {
            return false;
        }

        return $this->isUserOne($userMatch, $user)
            ? $userMatch->isSeenByUserOne()
            : $userMatch->isSeenByUserTwo();
    }

    public function likeUser(User $liker, User $liked): bool
    {
        $newMatch = $this->recordLike($liker, $liked);
        $this->entityManager->flush();

        return $newMatch;
    }

    private function recordLike(User $liker, User $liked): bool
    {
        $userMatch = $this->matches->findMatchBetween($liker, $liked);
        $likerIsUserOne = $userMatch === null || $this->isUserOne($userMatch, $liker);

        if ($userMatch === null) {
            $userMatch = new UserMatches();
            $userMatch->setUserOne($liker);
            $userMatch->setUserTwo($liked);
        }

        if ($likerIsUserOne) {
            $userMatch->setUserOneLiked(true);
        } else {
            $userMatch->setUserTwoLiked(true);
        }

        $newMatch = !$userMatch->getStatus() && $userMatch->isUserOneLiked() && $userMatch->isUserTwoLiked();
        if ($newMatch) {
            $userMatch->setStatus(true);
        }

        $this->markProfileSeen($userMatch, $liker);
        $this->entityManager->persist($userMatch);

        return $newMatch;
    }

    private function markProfileSeen(UserMatches $userMatch, User $viewer): void
    {
        if ($this->isUserOne($userMatch, $viewer)) {
            $userMatch->setSeenByUserOne(true);

            return;
        }

        $userMatch->setSeenByUserTwo(true);
    }

    private function isUserOne(UserMatches $userMatch, User $user): bool
    {
        return $userMatch->getUserOne() === $user
            || ($user->getId() !== null && $userMatch->getUserOne()?->getId() === $user->getId());
    }
}
