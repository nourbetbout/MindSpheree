<?php

namespace App\Repository;

use App\Entity\Message;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Message>
 */
class MessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Message::class);
    }

    /**
     * @return Message[]
     */
    public function findConversation(User $patient, User $practitioner): array
    {
        return $this->createQueryBuilder('m')
            ->andWhere('m.user = :patient')
            ->andWhere('m.medecin = :practitioner')
            ->setParameter('patient', $patient)
            ->setParameter('practitioner', $practitioner)
            ->orderBy('m.date', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Message[]
     */
    public function findUnreadByUser(User $user): array
    {
        $qb = $this->createQueryBuilder('m')
            ->andWhere('m.lu = :lu')
            ->setParameter('lu', false)
            ->orderBy('m.date', 'DESC');

        if ($user->isPractitioner()) {
            $qb
                ->andWhere('m.medecin = :user')
                ->andWhere('m.isFromPatient = :fromPatient');
        } else {
            $qb
                ->andWhere('m.user = :user')
                ->andWhere('m.isFromPatient = :fromPatient');
        }

        return $qb
            ->setParameter('user', $user)
            ->setParameter('fromPatient', $user->isPractitioner())
            ->getQuery()
            ->getResult();
    }

    public function countUnreadForConversation(User $currentUser, User $partner): int
    {
        $patient = $currentUser->isPractitioner() ? $partner : $currentUser;
        $practitioner = $currentUser->isPractitioner() ? $currentUser : $partner;

        return (int) $this->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->andWhere('m.user = :patient')
            ->andWhere('m.medecin = :practitioner')
            ->andWhere('m.lu = :lu')
            ->andWhere('m.isFromPatient = :fromPatient')
            ->setParameter('patient', $patient)
            ->setParameter('practitioner', $practitioner)
            ->setParameter('lu', false)
            ->setParameter('fromPatient', $currentUser->isPractitioner())
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function markConversationAsRead(User $currentUser, User $partner): void
    {
        $patient = $currentUser->isPractitioner() ? $partner : $currentUser;
        $practitioner = $currentUser->isPractitioner() ? $currentUser : $partner;

        $this->createQueryBuilder('m')
            ->update()
            ->set('m.lu', ':lu')
            ->where('m.user = :patient')
            ->andWhere('m.medecin = :practitioner')
            ->andWhere('m.isFromPatient = :fromPatient')
            ->setParameter('lu', true)
            ->setParameter('patient', $patient)
            ->setParameter('practitioner', $practitioner)
            ->setParameter('fromPatient', $currentUser->isPractitioner())
            ->getQuery()
            ->execute();
    }
}
