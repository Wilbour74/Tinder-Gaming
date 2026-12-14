<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserMatches;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserMatches>
 */
class UserMatchesRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserMatches::class);
    }

    /** @return list<UserMatches> */
    public function findMutualLikes(User $user): array
    {
        return $this->createQueryBuilder('m')
            ->addSelect('firstUser', 'secondUser')
            ->join('m.userOne', 'firstUser')
            ->join('m.userTwo', 'secondUser')
            ->where('(m.userOne = :user OR m.userTwo = :user)')
            ->andWhere('m.userOneLiked = true')
            ->andWhere('m.userTwoLiked = true')
            ->setParameter('user', $user)
            ->orderBy('m.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<int> $userIds
     *
     * @return array<int, array{likes: int, matches: int}>
     */
    public function countInteractionsByUser(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $statistics = [];
        foreach (['userOne' => 'userTwoLiked', 'userTwo' => 'userOneLiked'] as $side => $receivedLike) {
            $rows = $this->createQueryBuilder('m')
                ->select("IDENTITY(m.$side) AS userId")
                ->addSelect("SUM(CASE WHEN m.$receivedLike = true THEN 1 ELSE 0 END) AS likes")
                ->addSelect('SUM(CASE WHEN m.status = true THEN 1 ELSE 0 END) AS matches')
                ->where("IDENTITY(m.$side) IN (:userIds)")
                ->setParameter('userIds', $userIds)
                ->groupBy("m.$side")
                ->getQuery()
                ->getArrayResult();

            foreach ($rows as $row) {
                $id = (int) $row['userId'];
                $statistics[$id] ??= ['likes' => 0, 'matches' => 0];
                $statistics[$id]['likes'] += (int) $row['likes'];
                $statistics[$id]['matches'] += (int) $row['matches'];
            }
        }

        return $statistics;
    }
}
