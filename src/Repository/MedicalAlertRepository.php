<?php

namespace App\Repository;

use App\Entity\MedicalAlert;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MedicalAlert>
 */
class MedicalAlertRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MedicalAlert::class);
    }

    /**
     * @return MedicalAlert[]
     */
    public function findByDoctor(User $doctor): array
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.doctor = :doctor')
            ->setParameter('doctor', $doctor)
            ->orderBy('a.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return MedicalAlert[]
     */
    public function findUnreadByDoctor(User $doctor): array
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.doctor = :doctor')
            ->andWhere('a.status = :status')
            ->setParameter('doctor', $doctor)
            ->setParameter('status', MedicalAlert::STATUS_UNREAD)
            ->orderBy('a.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function hasAlertToday(User $patient, string $type): bool
    {
        $start = new \DateTime('today');
        $end = (clone $start)->modify('+1 day');

        return (int) $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->andWhere('a.patient = :patient')
            ->andWhere('a.type = :type')
            ->andWhere('a.createdAt >= :start')
            ->andWhere('a.createdAt < :end')
            ->setParameter('patient', $patient)
            ->setParameter('type', $type)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function findActiveAlert(User $patient, string $type): ?MedicalAlert
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.patient = :patient')
            ->andWhere('a.type = :type')
            ->andWhere('a.status != :resolved')
            ->setParameter('patient', $patient)
            ->setParameter('type', $type)
            ->setParameter('resolved', MedicalAlert::STATUS_RESOLVED)
            ->orderBy('a.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
