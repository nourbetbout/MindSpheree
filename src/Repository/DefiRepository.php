<?php

namespace App\Repository;

use App\Entity\Defi;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Defi>
 */
class DefiRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Defi::class);
    }

    /**
     * @return Defi[]
     */
    public function findByUserId(int $userId): array
    {
        return $this->createQueryBuilder('d')
            ->andWhere('d.userId = :userId')
            ->setParameter('userId', $userId)
            ->orderBy('d.date', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
