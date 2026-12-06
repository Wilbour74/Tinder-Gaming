<?php

namespace App\Services;

use App\Entity\Subscription;
use App\Entity\User;
use App\Entity\UserMatches;
use App\Enum\AgeRange;
use App\Exception\DailyProfileViewLimitReached;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class ProfileService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        #[Autowire(service: 'cache.remaining_profile_views')]
        private CacheItemPoolInterface $remainingProfileViews,
    ) {
    }

    /**
     * Returns a random unseen profile, prioritizing users who already liked this user.
     */
    public function findNextUserInPreferred(User $user): ?User
    {
        $ageRange = $user->getAgePreference();
        $userPreferences = $user->getPreferences();
        if ($ageRange === null || $user->getId() === null || $userPreferences === []) {
            return null;
        }

        $subscriptionId = $user->getSubscription()->getId();
        $day = $this->profileViewDay()->format('Y-m-d');
        $limit = $user->getSubscription()->getPlan()->dailyViewLimit();

        // Reserve the view before selecting a profile to serialize discoveries for this user.
        $candidate = $this->entityManager->wrapInTransaction(function () use ($user, $ageRange, $subscriptionId, $day, $limit): User|null|false {
            $reserved = $this->entityManager->createQuery(
                'UPDATE App\Entity\Subscription viewer
                 SET viewer.dailyProfileViews = CASE WHEN viewer.profileViewDay = :day THEN viewer.dailyProfileViews + 1 ELSE 1 END,
                     viewer.profileViewDay = :day
                 WHERE viewer.id = :id
                   AND (viewer.profileViewDay IS NULL OR viewer.profileViewDay < :day
                        OR (viewer.profileViewDay = :day AND viewer.dailyProfileViews < :limit))'
            )
                ->setParameter('day', $day)
                ->setParameter('id', $subscriptionId)
                ->setParameter('limit', $limit)
                ->execute();

            if (0 === $reserved) {
                return false;
            }

            $candidate = $this->selectAndMarkNextProfile($user, $ageRange);
            if (null === $candidate) {
                $this->entityManager->createQuery(
                    'UPDATE App\Entity\Subscription viewer SET viewer.dailyProfileViews = viewer.dailyProfileViews - 1 WHERE viewer.id = :id'
                )
                    ->setParameter('id', $subscriptionId)
                    ->execute();
            }

            return $candidate;
        });

        if (false === $candidate) {
            throw new DailyProfileViewLimitReached();
        }

        if (null !== $candidate) {
            $this->remainingProfileViews->deleteItem($this->remainingViewsCacheKey($user->getSubscription(), $day));
        }

        return $candidate;
    }

    public function remainingViewsToday(User $user): int
    {
        $subscription = $user->getSubscription();
        $today = $this->profileViewDay();
        $day = $today->format('Y-m-d');
        $item = $this->remainingProfileViews->getItem($this->remainingViewsCacheKey($subscription, $day));

        if (!$item->isHit()) {
            $usedToday = $this->entityManager->createQuery(
                'SELECT views.dailyProfileViews FROM App\Entity\Subscription views
                 WHERE views.id = :id AND views.profileViewDay = :day'
            )
                ->setParameter('id', $subscription->getId())
                ->setParameter('day', $day)
                ->getSingleColumnResult();

            // Bound the lifetime of a display value if a concurrent read overlaps a committed view.
            $item->set((int) ($usedToday[0] ?? 0))->expiresAt(min(
                $today->modify('+1 day'),
                $this->clock->now()->modify('+30 seconds'),
            ));
            $this->remainingProfileViews->save($item);
        }

        return max(0, $subscription->getPlan()->dailyViewLimit() - $item->get());
    }

    private function profileViewDay(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('Europe/Paris'))->setTime(0, 0);
    }

    private function remainingViewsCacheKey(Subscription $subscription, string $day): string
    {
        return sprintf('%d.%s', $subscription->getId(), $day);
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
        $priorityCandidates = [];
        $otherCandidates = [];

        foreach ($candidates as $candidate) {
            if (!$candidate instanceof User) {
                continue;
            }

            if (isset($likedUserIds[$candidate->getId()])) {
                $priorityCandidates[] = $candidate;
            } else {
                $otherCandidates[] = $candidate;
            }
        }

        shuffle($priorityCandidates);
        shuffle($otherCandidates);
        $candidate = $priorityCandidates[0] ?? $otherCandidates[0] ?? null;
        if (!$candidate instanceof User) {
            return null;
        }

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
