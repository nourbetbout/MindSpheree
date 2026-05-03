<?php

namespace App\Repository;

use App\Entity\Pharmacy;
use App\Entity\PharmacyOrder;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<PharmacyOrder> */
class PharmacyOrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PharmacyOrder::class);
    }

    /** @return PharmacyOrder[] */
    public function findByPatientOrdered(User $patient): array
    {
        return $this->createQueryBuilder('o')
            ->leftJoin('o.pharmacy', 'p')->addSelect('p')
            ->leftJoin('o.prescription', 'rx')->addSelect('rx')
            ->andWhere('o.patient = :patient')
            ->setParameter('patient', $patient)
            ->orderBy('o.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** @return PharmacyOrder[] */
    public function findForPharmacyOrdered(Pharmacy $pharmacy): array
    {
        return $this->createQueryBuilder('o')
            ->leftJoin('o.patient', 'u')->addSelect('u')
            ->leftJoin('o.prescription', 'rx')->addSelect('rx')
            ->leftJoin('o.items', 'i')->addSelect('i')
            ->andWhere('o.pharmacy = :pharmacy')
            ->setParameter('pharmacy', $pharmacy)
            ->orderBy('o.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** @return PharmacyOrder[] */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('o')
            ->leftJoin('o.pharmacy', 'p')->addSelect('p')
            ->leftJoin('o.patient', 'u')->addSelect('u')
            ->leftJoin('o.prescription', 'rx')->addSelect('rx')
            ->orderBy('o.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
