<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserAuditLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<UserAuditLog> */
class UserAuditLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, UserAuditLog::class); }

    /** @return UserAuditLog[] */
    public function findRecent(int $limit = 50): array
    {
        return $this->createQueryBuilder('l')->orderBy('l.createdAt', 'DESC')->setMaxResults($limit)->getQuery()->getResult();
    }

    /** @return UserAuditLog[] */
    public function findByUserOrdered(User $user): array
    {
        return $this->createQueryBuilder('l')->andWhere('l.user = :user')->setParameter('user', $user)->orderBy('l.createdAt', 'DESC')->getQuery()->getResult();
    }
}
