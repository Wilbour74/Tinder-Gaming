<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserMatches;
use App\Enum\AgeRange;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPasswordHash($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    public function findInAgeRange(User $user, AgeRange $ageRange): array
    {
        return $this->createAgeRangeQuery($user, $ageRange)->getQuery()->getResult();
    }

    public function findUnseenProfiles(User $user, AgeRange $ageRange): array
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
        $qb
            ->leftJoin(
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

        return $qb->getQuery()->getResult();
    }

    private function createAgeRangeQuery(User $user, AgeRange $ageRange): QueryBuilder
    {
        $today = new \DateTime('today');
        $qb = $this->createQueryBuilder('candidate')
            ->distinct()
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
}
