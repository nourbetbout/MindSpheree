<?php

namespace App\Controller;

use App\Entity\Consultation;
use App\Entity\Historique;
use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\RendezVous;
use App\Entity\User;
use App\Form\ConsultationNoteType;
use App\Form\MessageType;
use App\Form\RendezVousFormType;
use App\Repository\ConsultationRepository;
use App\Repository\MessageRepository;
use App\Repository\RendezVousRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/consultation')]
#[IsGranted('ROLE_USER')]
class ConsultationController extends AbstractController
{
    #[Route('/rendezvous', name: 'app_consultation_rendezvous_index', methods: ['GET'])]
    public function rendezvousIndex(Request $request, RendezVousRepository $rendezVousRepository, PaginatorInterface $paginator): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $pagination = $paginator->paginate(
            $rendezVousRepository->createUserQueryBuilderOrderedByDate($user),
            $request->query->getInt('page', 1),
            2
        );

        return $this->render('consultation/rendezvous_index.html.twig', [
            'pagination' => $pagination,
            'upcoming' => $rendezVousRepository->findUpcomingByUser($user),
        ]);
    }

    #[Route('/rendezvous/new', name: 'app_consultation_rendezvous_new', methods: ['GET', 'POST'])]
    public function rendezvousNew(Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $rendezvous = new RendezVous();
        $rendezvous->setUser($user);

        $form = $this->createForm(RendezVousFormType::class, $rendezvous);
        $form->handleRequest($request);

        if ($form->isSubmitted() && !$form->isValid()) {
            $this->addFlash('error', 'La demande de rendez-vous contient des informations incompletes ou invalides.');
        }

        if ($form->isSubmitted() && $form->isValid()) {
            if ($rendezvous->getDate() <= new \DateTime()) {
                $this->addFlash('error', 'La date du rendez-vous doit etre dans le futur.');

                return $this->render('consultation/rendezvous_new.html.twig', [
                    'form' => $form->createView(),
                ]);
            }

            if (!$rendezvous->getMedecin() || !$rendezvous->getMedecin()->isVerified()) {
                $this->addFlash('error', 'Le praticien selectionne n\'est pas disponible.');

                return $this->render('consultation/rendezvous_new.html.twig', [
                    'form' => $form->createView(),
                ]);
            }

            if (!in_array($rendezvous->getType(), ['presentiel', 'online'], true)) {
                $this->addFlash('error', 'Le type de consultation est invalide.');

                return $this->render('consultation/rendezvous_new.html.twig', [
                    'form' => $form->createView(),
                ]);
            }

            $entityManager->persist($rendezvous);

            $notification = new Notification();
            $notification->setUser($rendezvous->getMedecin());
            $notification->setType('Nouveau rendez-vous');
            $notification->setMessage(sprintf(
                'Nouvelle demande de rendez-vous de %s pour le %s',
                $user->getNom(),
                $rendezvous->getDate()?->format('d/m/Y H:i')
            ));
            $notification->setStatus(false);
            $entityManager->persist($notification);

            $historique = new Historique();
            $historique->setUser($user);
            $historique->setDate(new \DateTime());
            $historique->setTypeActivite('Prise de rendez-vous');
            $historique->setResultat(sprintf(
                'Rendez-vous avec %s le %s',
                $rendezvous->getMedecin()?->getNom(),
                $rendezvous->getDate()?->format('d/m/Y H:i')
            ));
            $entityManager->persist($historique);

            $entityManager->flush();

            $this->addFlash('success', 'Votre demande de rendez-vous a ete envoyee.');

            return $this->redirectToRoute('app_consultation_rendezvous_index');
        }

        return $this->render('consultation/rendezvous_new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/rendezvous/{id}/annuler', name: 'app_consultation_rendezvous_cancel', methods: ['POST'])]
    public function rendezvousCancel(RendezVous $rendezvous, Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($rendezvous->getUser()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if ($rendezvous->getStatut() === 'ANNULE') {
            $this->addFlash('warning', 'Ce rendez-vous a deja ete annule.');

            return $this->redirectToRoute('app_consultation_rendezvous_index');
        }

        if ($rendezvous->getDate() < new \DateTime()) {
            $this->addFlash('error', 'Impossible d\'annuler un rendez-vous dans le passe.');

            return $this->redirectToRoute('app_consultation_rendezvous_index');
        }

        if ($this->isCsrfTokenValid('cancel_rendezvous_'.$rendezvous->getId(), (string) $request->request->get('_token'))) {
            $rendezvous->setStatut('ANNULE');

            $notification = new Notification();
            $notification->setUser($rendezvous->getMedecin());
            $notification->setType('Rendez-vous annule');
            $notification->setMessage(sprintf(
                'Le rendez-vous de %s prevu pour le %s a ete annule.',
                $user->getNom(),
                $rendezvous->getDate()?->format('d/m/Y H:i')
            ));
            $notification->setStatus(false);
            $entityManager->persist($notification);

            $historique = new Historique();
            $historique->setUser($user);
            $historique->setDate(new \DateTime());
            $historique->setTypeActivite('Annulation de rendez-vous');
            $historique->setResultat(sprintf(
                'Rendez-vous avec %s le %s annule',
                $rendezvous->getMedecin()?->getNom(),
                $rendezvous->getDate()?->format('d/m/Y H:i')
            ));
            $entityManager->persist($historique);

            $entityManager->flush();
            $this->addFlash('success', 'Rendez-vous annule.');
        }

        return $this->redirectToRoute('app_consultation_rendezvous_index');
    }

    #[Route('/rendezvous/{id}/video', name: 'app_consultation_rendezvous_video', methods: ['GET'])]
    public function rendezvousVideo(RendezVous $rendezvous): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($rendezvous->getUser()?->getId() !== $user->getId() &&
            $rendezvous->getMedecin()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if ($rendezvous->getStatut() !== 'CONFIRME' || $rendezvous->getType() !== 'online') {
            $this->addFlash('warning', 'La salle video est disponible uniquement apres confirmation du rendez-vous en ligne.');

            return $this->redirectToRoute(
                $user->isPractitioner() ? 'app_consultation_praticien_rendezvous' : 'app_consultation_rendezvous_index'
            );
        }

        return $this->render('consultation/video.html.twig', [
            'consultation' => $rendezvous,
            'roomName' => sprintf('mindsphere-rdv-%d-%s', $rendezvous->getId(), substr(hash('sha256', 'rdv-'.$rendezvous->getId()), 0, 10)),
            'returnPath' => $this->generateUrl(
                $user->isPractitioner() ? 'app_consultation_praticien_rendezvous' : 'app_consultation_rendezvous_index'
            ),
        ]);
    }

    #[Route('/historique', name: 'app_consultation_historique', methods: ['GET'])]
    public function consultationHistorique(Request $request, ConsultationRepository $consultationRepository, PaginatorInterface $paginator): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $pagination = $paginator->paginate(
            $consultationRepository->createUserQueryBuilderOrderedByDate($user),
            $request->query->getInt('page', 1),
            10
        );

        return $this->render('consultation/historique.html.twig', [
            'pagination' => $pagination,
        ]);
    }

    #[Route('/{id}/show', name: 'app_consultation_show', methods: ['GET'])]
    public function consultationShow(Consultation $consultation): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($consultation->getUser()?->getId() !== $user->getId() &&
            $consultation->getMedecin()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('consultation/show.html.twig', [
            'consultation' => $consultation,
        ]);
    }

    #[Route('/{id}/video', name: 'app_consultation_video', methods: ['GET'])]
    public function consultationVideo(Consultation $consultation): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($consultation->getUser()?->getId() !== $user->getId() &&
            $consultation->getMedecin()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if (!str_contains((string) $consultation->getType(), 'en ligne')) {
            throw $this->createAccessDeniedException('Cette consultation n\'est pas en ligne.');
        }

        if (!in_array($consultation->getStatut(), ['PLANIFIEE', 'EN_COURS'], true)) {
            $this->addFlash('warning', 'La consultation video est disponible uniquement pour une consultation planifiee ou en cours.');

            return $this->redirectToRoute('app_consultation_show', ['id' => $consultation->getId()]);
        }

        $roomName = sprintf('mindsphere-consultation-%d-%s', $consultation->getId(), substr(hash('sha256', (string) $consultation->getId()), 0, 10));

        return $this->render('consultation/video.html.twig', [
            'consultation' => $consultation,
            'roomName' => $roomName,
            'returnPath' => $this->generateUrl('app_consultation_show', ['id' => $consultation->getId()]),
        ]);
    }

    #[Route('/praticien/rendezvous', name: 'app_consultation_praticien_rendezvous', methods: ['GET'])]
    #[IsGranted('ROLE_PRACTITIONER')]
    public function practitionerRendezVous(Request $request, RendezVousRepository $rendezVousRepository, PaginatorInterface $paginator): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $allRendezVousPagination = $paginator->paginate(
            $rendezVousRepository->createMedecinQueryBuilderOrderedByDate($user),
            $request->query->getInt('agenda_page', 1),
            15,
            ['pageParameterName' => 'agenda_page']
        );

        return $this->render('consultation/praticien_rendezvous.html.twig', [
            'pending' => $rendezVousRepository->findPendingByMedecin($user),
            'allRendezVousPagination' => $allRendezVousPagination,
        ]);
    }

    #[Route('/praticien/rendezvous/{id}/confirmer', name: 'app_consultation_praticien_confirm', methods: ['POST'])]
    #[IsGranted('ROLE_PRACTITIONER')]
    public function practitionerConfirmRendezVous(RendezVous $rendezvous, Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($rendezvous->getMedecin()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if ($rendezvous->getStatut() === 'ANNULE') {
            $this->addFlash('warning', 'Impossible de confirmer un rendez-vous annule.');

            return $this->redirectToRoute('app_consultation_praticien_rendezvous');
        }

        if ($rendezvous->getStatut() === 'CONFIRME') {
            $this->addFlash('info', 'Ce rendez-vous a deja ete confirme.');

            return $this->redirectToRoute('app_consultation_praticien_rendezvous');
        }

        if ($this->isCsrfTokenValid('confirm_rendezvous_'.$rendezvous->getId(), (string) $request->request->get('_token'))) {
            $rendezvous->setStatut('CONFIRME');

            $consultation = new Consultation();
            $consultation->setUser($rendezvous->getUser());
            $consultation->setMedecin($user);
            $consultation->setDate($rendezvous->getDate());
            $consultation->setType($rendezvous->getType() === 'online' ? 'Consultation en ligne' : 'Consultation en presentiel');
            $consultation->setStatut('PLANIFIEE');
            $entityManager->persist($consultation);

            $notification = new Notification();
            $notification->setUser($rendezvous->getUser());
            $notification->setType('Rendez-vous confirme');
            $notification->setMessage(sprintf(
                'Votre rendez-vous avec %s du %s a ete confirme',
                $user->getNom(),
                $rendezvous->getDate()?->format('d/m/Y H:i')
            ));
            $notification->setStatus(false);
            $entityManager->persist($notification);

            $entityManager->flush();

            $this->addFlash('success', 'Rendez-vous confirme et consultation creee.');
        }

        return $this->redirectToRoute('app_consultation_praticien_rendezvous');
    }

    #[Route('/praticien/consultations', name: 'app_consultation_praticien_list', methods: ['GET'])]
    #[IsGranted('ROLE_PRACTITIONER')]
    public function practitionerConsultations(Request $request, ConsultationRepository $consultationRepository, PaginatorInterface $paginator): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $pagination = $paginator->paginate(
            $consultationRepository->createMedecinQueryBuilderOrderedByDate($user),
            $request->query->getInt('consult_page', 1),
            12,
            ['pageParameterName' => 'consult_page']
        );

        return $this->render('consultation/praticien_consultations.html.twig', [
            'pagination' => $pagination,
            'stats' => $consultationRepository->getConsultationStats($user),
        ]);
    }

    #[Route('/praticien/consultation/{id}/edit', name: 'app_consultation_praticien_edit', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_PRACTITIONER')]
    public function practitionerEditConsultation(Consultation $consultation, Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($consultation->getMedecin()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if (in_array($consultation->getStatut(), ['ANNULEE', 'TERMINEE'], true)) {
            $this->addFlash('warning', 'Impossible de modifier une consultation annulee ou terminee.');

            return $this->redirectToRoute('app_consultation_praticien_list');
        }

        $form = $this->createForm(ConsultationNoteType::class, $consultation);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $historique = new Historique();
            $historique->setUser($consultation->getUser());
            $historique->setDate(new \DateTime());
            $historique->setTypeActivite('Consultation medicale');
            $historique->setResultat(sprintf('Consultation avec %s', $user->getNom()));
            $entityManager->persist($historique);

            $entityManager->flush();

            $this->addFlash('success', 'Notes de consultation enregistrees.');
            return $this->redirectToRoute('app_consultation_praticien_list');
        }

        return $this->render('consultation/praticien_edit_consultation.html.twig', [
            'form' => $form->createView(),
            'consultation' => $consultation,
        ]);
    }

    #[Route('/messages', name: 'app_consultation_messages', methods: ['GET'])]
    public function messages(MessageRepository $messageRepository, UserRepository $userRepository): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $partners = $user->isPractitioner()
            ? $userRepository->findPatientsLinkedToPractitioner($user)
            : $userRepository->findPractitionersLinkedToPatient($user);

        if (!$user->isPractitioner()) {
            $partners = array_values(array_unique(array_merge($partners, $userRepository->findVerifiedPractitioners()), SORT_REGULAR));
        }

        $conversations = [];
        foreach ($partners as $partner) {
            $participants = $this->resolveConversationParticipants($user, $partner);
            $messages = $messageRepository->findConversation($participants['patient'], $participants['practitioner']);
            $conversations[] = [
                'user' => $partner,
                'lastMessage' => !empty($messages) ? end($messages) : null,
                'unread' => $messageRepository->countUnreadForConversation($user, $partner),
            ];
        }

        return $this->render('consultation/messages.html.twig', [
            'conversations' => $conversations,
        ]);
    }

    #[Route('/messages/{userId}', name: 'app_consultation_message_conversation', methods: ['GET', 'POST'])]
    public function conversation(
        int $userId,
        Request $request,
        EntityManagerInterface $entityManager,
        MessageRepository $messageRepository,
        UserRepository $userRepository
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $partner = $userRepository->find($userId);
        if (!$partner instanceof User || $partner->getId() === $user->getId()) {
            throw $this->createNotFoundException('Utilisateur non trouve');
        }

        $participants = $this->resolveConversationParticipants($user, $partner);
        $messages = $messageRepository->findConversation($participants['patient'], $participants['practitioner']);
        $messageRepository->markConversationAsRead($user, $partner);

        $message = new Message();
        $form = $this->createForm(MessageType::class, $message);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $message
                ->setUser($participants['patient'])
                ->setMedecin($participants['practitioner'])
                ->setIsFromPatient(!$user->isPractitioner());

            $entityManager->persist($message);

            $notification = new Notification();
            $notification->setUser($partner);
            $notification->setType('Nouveau message');
            $notification->setMessage(sprintf('Nouveau message de %s', $user->getNom()));
            $notification->setStatus(false);
            $entityManager->persist($notification);

            $entityManager->flush();

            return $this->redirectToRoute('app_consultation_message_conversation', ['userId' => $userId]);
        }

        return $this->render('consultation/conversation.html.twig', [
            'messages' => $messages,
            'partner' => $partner,
            'form' => $form->createView(),
        ]);
    }

    /**
     * @return array{patient: User, practitioner: User}
     */
    private function resolveConversationParticipants(User $currentUser, User $partner): array
    {
        return $currentUser->isPractitioner()
            ? ['patient' => $partner, 'practitioner' => $currentUser]
            : ['patient' => $currentUser, 'practitioner' => $partner];
    }
}
