<?php

namespace App\Repository;

use App\Entity\CrisisAnswer;
use App\Entity\RapportsIa;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<CrisisAnswer> */
class CrisisAnswerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CrisisAnswer::class);
    }

    /** @return CrisisAnswer[] */
    public function findByRapportOrdered(RapportsIa $rapport): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.rapport = :rapport')
            ->setParameter('rapport', $rapport)
            ->orderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
