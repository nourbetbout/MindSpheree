<?php

namespace App\Repository;

use App\Entity\Emotion;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Emotion>
 */
class EmotionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Emotion::class);
    }

    /**
     * @return Emotion[]
     */
    public function findByUserOrderedByDate(User $user): array
    {
        return $this->createQueryBuilder('e')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user)
            ->orderBy('e.date', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Emotion[]
     */
    public function findRecentByUser(User $user, int $limit = 7): array
    {
        return $this->createQueryBuilder('e')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user)
            ->orderBy('e.date', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function getAveragesByUser(User $user): array
    {
        $result = $this->createQueryBuilder('e')
            ->select('AVG(e.humeur) as avg_humeur, AVG(e.stress) as avg_stress, AVG(e.sommeil) as avg_sommeil')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleResult();

        return [
            'humeur' => round((float) ($result['avg_humeur'] ?? 0), 1),
            'stress' => round((float) ($result['avg_stress'] ?? 0), 1),
            'sommeil' => round((float) ($result['avg_sommeil'] ?? 0), 1),
        ];
    }
}
