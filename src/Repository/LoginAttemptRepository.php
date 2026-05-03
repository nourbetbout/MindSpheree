<?php

namespace App\Repository;

use App\Entity\LoginAttempt;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<LoginAttempt> */
class LoginAttemptRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, LoginAttempt::class); }

    public function countRecentFailures(string $email, ?string $ipAddress = null, int $minutes = 15): int
    {
        $qb = $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->andWhere('a.email = :email')
            ->andWhere('a.success = false')
            ->andWhere('a.createdAt >= :since')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->setParameter('since', (new \DateTime())->modify(sprintf('-%d minutes', $minutes)));

        if ($ipAddress !== null) {
            $qb->andWhere('a.ipAddress = :ip')->setParameter('ip', $ipAddress);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function countFailedToday(): int
    {
        return (int) $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->andWhere('a.success = false')
            ->andWhere('a.createdAt >= :start')
            ->setParameter('start', new \DateTime('today'))
            ->getQuery()
            ->getSingleScalarResult();
    }
}
