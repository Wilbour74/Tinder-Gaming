<?php

namespace App\Services;

use App\Entity\User;
use App\Entity\UserMatches;
use App\Entity\UserPassion;
use App\Enum\AgeRange;
use App\Enum\Passion;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

final class ProfileService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ProfileViewQuota $viewQuota,
    ) {
    }

    /**
     * Returns an unseen profile, prioritizing shared passions and then incoming likes.
     */
    public function findNextUserInPreferred(User $user): ?User
    {
        $ageRange = $user->getAgePreference();
        $userPreferences = $user->getPreferences();
        if ($ageRange === null || $user->getId() === null || $userPreferences === []) {
            return null;
        }

        return $this->viewQuota->spendOnProfile($user, fn (): ?User =>
            $this->entityManager->wrapInTransaction(fn (): ?User => $this->selectAndMarkNextProfile($user, $ageRange))
        );
    }

    public function remainingViewsToday(User $user): int
    {
        return $this->viewQuota->remaining($user);
    }

    private function selectAndMarkNextProfile(User $user, AgeRange $ageRange): ?User
    {
        $qb = $this->createAgeRangeQuery($user, $ageRange);
        $notSeenByUserOne = $qb->expr()->andX(
            'seenMatch.userOne = :user',
            'seenMatch.seenByUserOne = false',
        );
        $notSeenByUserTwo = $qb->expr()->andX(
            'seenMatch.userTwo = :user',
            'seenMatch.seenByUserTwo = false',
        );
        $qb->leftJoin(
                UserMatches::class,
                'seenMatch',
                'WITH',
                '((seenMatch.userOne = :user AND seenMatch.userTwo = candidate) OR (seenMatch.userTwo = :user AND seenMatch.userOne = candidate))',
            )
            ->andWhere($qb->expr()->orX(
                'seenMatch.id IS NULL',
                $notSeenByUserOne,
                $notSeenByUserTwo,
            ))
            ->andWhere('candidate.gender IN (:preferredGenders)')
            ->setParameter('user', $user)
            ->setParameter('preferredGenders', $user->getPreferences());

        $candidates = $qb->getQuery()->getResult();
        if ($candidates === []) {
            return null;
        }

        $likedUserIds = $this->findIncomingLikeIds($user);
        $passionScores = $this->commonPassionScores($user, $candidates);
        shuffle($candidates);
        usort($candidates, static fn (User $first, User $second): int =>
            [$passionScores[$second->getId()] ?? 0, isset($likedUserIds[$second->getId()])]
            <=> [$passionScores[$first->getId()] ?? 0, isset($likedUserIds[$first->getId()])]
        );
        $candidate = $candidates[0];

        $viewedMatch = $this->findMatchBetween($user, $candidate);
        if ($viewedMatch === null) {
            $viewedMatch = new UserMatches();
            $viewedMatch->setUserOne($user);
            $viewedMatch->setUserTwo($candidate);
        }
        $this->markProfileSeen($viewedMatch, $user);
        $this->entityManager->persist($viewedMatch);
        return $candidate;
    }

    /** @param list<User> $candidates
     * @return array<int, int>
     */
    private function commonPassionScores(User $user, array $candidates): array
    {
        $passions = $user->getPassions();
        if ($passions === []) {
            return [];
        }

        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(link.user) AS candidateId', 'COUNT(link.passion) AS shared')
            ->from(UserPassion::class, 'link')
            ->where('IDENTITY(link.user) IN (:candidates)')
            ->andWhere('link.passion IN (:passions)')
            ->groupBy('link.user')
            ->setParameter('candidates', array_map(static fn (User $candidate): int => $candidate->getId(), $candidates))
            ->setParameter('passions', array_map(static fn (Passion $passion): string => $passion->value, $passions))
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'shared', 'candidateId');
    }

    public function generateIncomingLikes(User $user, AgeRange $ageRange, int $percentage): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($user, $ageRange, $percentage): int {
            $candidates = $this->createAgeRangeQuery($user, $ageRange)->getQuery()->getResult();
            $likedUserIds = $this->findIncomingLikeIds($user);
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

    private function createAgeRangeQuery(User $user, AgeRange $ageRange): QueryBuilder
    {
        $today = new \DateTime('today');
        $qb = $this->entityManager->createQueryBuilder()
            ->select('DISTINCT candidate')
            ->from(User::class, 'candidate')
            ->where('candidate.id != :userId')
            ->andWhere('candidate.birthdate <= :latestBirthdate')
            ->setParameter('userId', $user->getId())
            ->setParameter('latestBirthdate', (clone $today)->modify(sprintf('-%d years', $ageRange->minimumAge())));

        $maximumAge = $ageRange->maximumAge();
        if ($maximumAge !== null) {
            $qb->andWhere('candidate.birthdate > :oldestExclusiveBirthdate')
                ->setParameter('oldestExclusiveBirthdate', $today->modify(sprintf('-%d years', $maximumAge + 1)));
        }

        return $qb;
    }

    /** @return array<int, true> */
    private function findIncomingLikeIds(User $user): array
    {
        $repository = $this->entityManager->getRepository(UserMatches::class);
        $likedAsUserOne = $repository->createQueryBuilder('match')
            ->select('IDENTITY(match.userTwo) AS likedId')
            ->where('match.userOne = :user')
            ->andWhere('match.userTwoLiked = true')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleColumnResult();
        $likedAsUserTwo = $repository->createQueryBuilder('match')
            ->select('IDENTITY(match.userOne) AS likedId')
            ->where('match.userTwo = :user')
            ->andWhere('match.userOneLiked = true')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleColumnResult();
        return array_fill_keys(
            array_map('intval', [...$likedAsUserOne, ...$likedAsUserTwo]),
            true,
        );
    }

    public function hasSeenProfile(User $user, User $profile): bool
    {
        $userMatch = $this->findMatchBetween($user, $profile);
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
        $userMatch = $this->findMatchBetween($liker, $liked);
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

    private function findMatchBetween(User $userOne, User $userTwo): ?UserMatches
    {
        $repository = $this->entityManager->getRepository(UserMatches::class);

        return $repository->findOneBy(['userOne' => $userOne, 'userTwo' => $userTwo])
            ?? $repository->findOneBy(['userOne' => $userTwo, 'userTwo' => $userOne]);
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
