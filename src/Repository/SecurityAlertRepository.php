<?php

namespace App\Repository;

use App\Entity\SecurityAlert;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<SecurityAlert> */
class SecurityAlertRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, SecurityAlert::class); }

    /** @return SecurityAlert[] */
    public function findRecent(int $limit = 50): array
    {
        return $this->createQueryBuilder('a')->orderBy('a.createdAt', 'DESC')->setMaxResults($limit)->getQuery()->getResult();
    }

    public function countOpenSuspicious(): int
    {
        return (int) $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->andWhere('a.status = :status')
            ->setParameter('status', SecurityAlert::STATUS_OPEN)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
