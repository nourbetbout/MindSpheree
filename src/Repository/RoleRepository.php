<?php

namespace App\Repository;

use App\Entity\Role;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Role>
 */
class RoleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Role::class);
    }

    /**
     * @return Role[]
     */
    public function findAssignableRoles(): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.name != :admin')
            ->setParameter('admin', 'ROLE_ADMIN')
            ->orderBy('r.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
