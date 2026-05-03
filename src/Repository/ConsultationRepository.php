<?php

namespace App\Repository;

use App\Entity\Consultation;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Consultation>
 */
class ConsultationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Consultation::class);
    }

    /**
     * @return Consultation[]
     */
    public function findByUserOrderedByDate(User $user): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.user = :user')
            ->setParameter('user', $user)
            ->orderBy('c.date', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function createUserQueryBuilderOrderedByDate(User $user)
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.user = :user')
            ->setParameter('user', $user)
            ->orderBy('c.date', 'DESC');
    }

    /**
     * @return Consultation[]
     */
    public function findByMedecinOrderedByDate(User $medecin): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.medecin = :medecin')
            ->setParameter('medecin', $medecin)
            ->orderBy('c.date', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function createMedecinQueryBuilderOrderedByDate(User $medecin)
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.medecin = :medecin')
            ->setParameter('medecin', $medecin)
            ->orderBy('c.date', 'DESC');
    }

    public function getConsultationStats(User $medecin): array
    {
        $result = $this->createQueryBuilder('c')
            ->select('COUNT(c.id) as total')
            ->addSelect("SUM(CASE WHEN c.statut = 'PLANIFIEE' THEN 1 ELSE 0 END) as planifiees")
            ->addSelect("SUM(CASE WHEN c.statut = 'TERMINEE' THEN 1 ELSE 0 END) as terminees")
            ->andWhere('c.medecin = :medecin')
            ->setParameter('medecin', $medecin)
            ->getQuery()
            ->getSingleResult();

        return [
            'total' => (int) ($result['total'] ?? 0),
            'planifiees' => (int) ($result['planifiees'] ?? 0),
            'terminees' => (int) ($result['terminees'] ?? 0),
        ];
    }
}
