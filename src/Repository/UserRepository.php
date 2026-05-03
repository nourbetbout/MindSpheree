<?php

namespace App\Repository;

use App\Entity\Consultation;
use App\Entity\RendezVous;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            return;
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * @return User[]
     */
    public function findPendingPractitioners(): array
    {
        return $this->createQueryBuilder('u')
            ->innerJoin('u.role', 'r')
            ->andWhere('u.verified = :verified')
            ->andWhere('r.name IN (:roles)')
            ->setParameter('verified', false)
            ->setParameter('roles', ['PSYCHOLOGUE', 'PSYCHIATRE', 'PHARMACIST', 'PHARMACIEN'])
            ->orderBy('u.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return User[]
     */
    public function findFacialLoginCandidates(): array
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.faceAuthEnabled = :enabled')
            ->andWhere('u.faceDescriptor IS NOT NULL')
            ->setParameter('enabled', true)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return User[]
     */
    public function findVerifiedPractitioners(): array
    {
        return $this->createQueryBuilder('u')
            ->innerJoin('u.role', 'r')
            ->andWhere('u.verified = :verified')
            ->andWhere('r.name IN (:roles)')
            ->setParameter('verified', true)
            ->setParameter('roles', ['PSYCHOLOGUE', 'PSYCHIATRE'])
            ->orderBy('u.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return User[]
     */
    public function findPatientsLinkedToPractitioner(User $practitioner): array
    {
        $consultationSubquery = $this->getEntityManager()->createQueryBuilder()
            ->select('1')
            ->from(Consultation::class, 'c')
            ->where('c.user = u')
            ->andWhere('c.medecin = :practitioner')
            ->getDQL();

        $rendezVousSubquery = $this->getEntityManager()->createQueryBuilder()
            ->select('1')
            ->from(RendezVous::class, 'r')
            ->where('r.user = u')
            ->andWhere('r.medecin = :practitioner')
            ->getDQL();

        return $this->createQueryBuilder('u')
            ->andWhere(sprintf('EXISTS(%s) OR EXISTS(%s)', $consultationSubquery, $rendezVousSubquery))
            ->setParameter('practitioner', $practitioner)
            ->orderBy('u.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return User[]
     */
    public function findPractitionersLinkedToPatient(User $patient): array
    {
        $consultationSubquery = $this->getEntityManager()->createQueryBuilder()
            ->select('1')
            ->from(Consultation::class, 'c')
            ->where('c.medecin = u')
            ->andWhere('c.user = :patient')
            ->getDQL();

        $rendezVousSubquery = $this->getEntityManager()->createQueryBuilder()
            ->select('1')
            ->from(RendezVous::class, 'r')
            ->where('r.medecin = u')
            ->andWhere('r.user = :patient')
            ->getDQL();

        return $this->createQueryBuilder('u')
            ->innerJoin('u.role', 'role')
            ->andWhere('role.name IN (:roles)')
            ->andWhere(sprintf('EXISTS(%s) OR EXISTS(%s)', $consultationSubquery, $rendezVousSubquery))
            ->setParameter('roles', ['PSYCHOLOGUE', 'PSYCHIATRE'])
            ->setParameter('patient', $patient)
            ->orderBy('u.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return User[]
     */
    public function findCrisisFallbackRecipients(): array
    {
        return $this->createQueryBuilder('u')
            ->innerJoin('u.role', 'role')
            ->andWhere('role.name IN (:roles)')
            ->setParameter('roles', ['PSYCHOLOGUE', 'PSYCHIATRE', 'ADMIN'])
            ->orderBy('role.name', 'ASC')
            ->addOrderBy('u.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
