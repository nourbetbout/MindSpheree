<?php

namespace App\Repository;

use App\Entity\EmotionScan;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<EmotionScan>
 */
class EmotionScanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EmotionScan::class);
    }

    public function hasRewardToday(User $user): bool
    {
        $start = new \DateTime('today');
        $end = (clone $start)->modify('+1 day');

        return (int) $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->andWhere('s.user = :user')
            ->andWhere('s.points > 0')
            ->andWhere('s.createdAt >= :start')
            ->andWhere('s.createdAt < :end')
            ->setParameter('user', $user)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function countDistinctScanDays(User $user): int
    {
        return (int) $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(DISTINCT DATE(created_at)) FROM emotion_scans WHERE user_id = :user_id',
            ['user_id' => $user->getId()]
        );
    }

    /**
     * @return EmotionScan[]
     */
    public function findRecentByUser(User $user, int $limit = 8): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.user = :user')
            ->setParameter('user', $user)
            ->orderBy('s.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findLatestTodayByUser(User $user): ?EmotionScan
    {
        $start = new \DateTime('today');
        $end = (clone $start)->modify('+1 day');

        return $this->createQueryBuilder('s')
            ->andWhere('s.user = :user')
            ->andWhere('s.createdAt >= :start')
            ->andWhere('s.createdAt < :end')
            ->setParameter('user', $user)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('s.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
