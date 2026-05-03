<?php

namespace App\Repository;

use App\Entity\Pharmacy;
use App\Entity\PharmacyStock;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<PharmacyStock> */
class PharmacyStockRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PharmacyStock::class);
    }

    /** @return PharmacyStock[] */
    public function findAvailableForMedication(string $normalizedMedication): array
    {
        return $this->createQueryBuilder('s')
            ->innerJoin('s.pharmacy', 'p')
            ->addSelect('p')
            ->andWhere('p.active = :active')
            ->andWhere('s.quantity > 0')
            ->andWhere('s.medicationNormalized LIKE :medication OR :medication LIKE CONCAT(\'%\', s.medicationNormalized, \'%\')')
            ->setParameter('active', true)
            ->setParameter('medication', '%'.$normalizedMedication.'%')
            ->orderBy('s.quantity', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** @return PharmacyStock[] */
    public function findByPharmacyOrdered(Pharmacy $pharmacy): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.pharmacy = :pharmacy')
            ->setParameter('pharmacy', $pharmacy)
            ->orderBy('s.medicationName', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
