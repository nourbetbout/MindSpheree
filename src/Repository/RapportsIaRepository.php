<?php
// src/Repository/RapportsIaRepository.php

namespace App\Repository;

use App\Entity\RapportsIa;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RapportsIa>
 */
class RapportsIaRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RapportsIa::class);
    }

    public function findByUserOrderedByDate(User $user): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.user = :user')
            ->setParameter('user', $user)
            ->orderBy('r.date', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findLatestByUser(User $user): ?RapportsIa
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.user = :user')
            ->setParameter('user', $user)
            ->orderBy('r.date', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function getAverageRiskScore(): float
    {
        $result = $this->createQueryBuilder('r')
            ->select('AVG(r.scoreRisque) as avg_risk')
            ->getQuery()
            ->getSingleResult();

        return round((float) ($result['avg_risk'] ?? 0), 1);
    }

    /**
     * @param User[] $users
     *
     * @return RapportsIa[]
     */
    public function findByUsersOrderedByDate(array $users): array
    {
        if ($users === []) {
            return [];
        }

        return $this->createQueryBuilder('r')
            ->andWhere('r.user IN (:users)')
            ->setParameter('users', $users)
            ->orderBy('r.date', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param User[] $users
     *
     * @return RapportsIa[]
     */
    public function findUrgentByUsersOrderedByDate(array $users): array
    {
        if ($users === []) {
            return [];
        }

        return $this->createQueryBuilder('r')
            ->andWhere('r.user IN (:users)')
            ->andWhere('r.status = :status OR r.crisisDetected = true OR r.riskLevel IN (:riskLevels)')
            ->setParameter('users', $users)
            ->setParameter('status', RapportsIa::STATUS_URGENT_REVIEW)
            ->setParameter('riskLevels', [RapportsIa::RISK_HIGH, RapportsIa::RISK_CRITICAL])
            ->orderBy('r.date', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return RapportsIa[]
     */
    public function findUrgentOrderedByDate(): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.status = :status OR r.crisisDetected = true OR r.riskLevel IN (:riskLevels)')
            ->setParameter('status', RapportsIa::STATUS_URGENT_REVIEW)
            ->setParameter('riskLevels', [RapportsIa::RISK_HIGH, RapportsIa::RISK_CRITICAL])
            ->orderBy('r.date', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
