<?php

namespace App\Repository;

use App\Entity\Prescription;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Prescription> */
class PrescriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Prescription::class);
    }

    /** @return Prescription[] */
    public function findVisibleForUser(User $user): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.patient = :user OR p.doctor = :user')
            ->setParameter('user', $user)
            ->orderBy('p.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
