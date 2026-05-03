<?php

namespace App\Controller;

use App\Entity\Emotion;
use App\Entity\Historique;
use App\Entity\Notification;
use App\Entity\User;
use App\Form\EmotionFormType;
use App\Repository\EmotionRepository;
use App\Repository\NotificationRepository;
use App\Repository\StatsUserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/emotions')]
#[IsGranted('ROLE_USER')]
class EmotionController extends AbstractController
{
    #[Route('', name: 'app_emotion_index', methods: ['GET'])]
    public function index(EmotionRepository $emotionRepository): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $emotions = $emotionRepository->findByUserOrderedByDate($user);
        $averages = $emotionRepository->getAveragesByUser($user);

        return $this->render('emotions/index.html.twig', [
            'emotions' => $emotions,
            'averages' => $averages,
        ]);
    }

    #[Route('/new', name: 'app_emotion_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        NotificationRepository $notificationRepository,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $emotion = new Emotion();
        $emotion->setDate(new \DateTime());
        $emotion->setUser($user);

        $form = $this->createForm(EmotionFormType::class, $emotion);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($emotion);

            // Auto-create a historique entry
            $historique = new Historique();
            $historique->setUser($user);
            $historique->setDate(new \DateTime());
            $historique->setTypeActivite('Quiz Émotionnel');
            $historique->setResultat(sprintf(
                'Humeur: %d, Stress: %d, Sommeil: %d',
                $emotion->getHumeur() ?? 0,
                $emotion->getStress() ?? 0,
                $emotion->getSommeil() ?? 0
            ));
            $entityManager->persist($historique);

            // Generate intelligent notification if stress is high
            if (($emotion->getStress() ?? 0) >= 8) {
                $notification = new Notification();
                $notification->setUser($user);
                $notification->setType('Alerte stress');
                $notification->setMessage('Votre niveau de stress est élevé. Pensez à faire un exercice de respiration ou une méditation.');
                $notification->setStatus(false);
                $entityManager->persist($notification);
            }

            if (($emotion->getSommeil() ?? 0) <= 3) {
                $notification = new Notification();
                $notification->setUser($user);
                $notification->setType('Conseil sommeil');
                $notification->setMessage('Votre qualité de sommeil semble faible. Essayez de vous coucher plus tôt et d\'éviter les écrans le soir.');
                $notification->setStatus(false);
                $entityManager->persist($notification);
            }

            $entityManager->flush();

            $this->addFlash('success', 'Votre état émotionnel a été enregistré.');

            return $this->redirectToRoute('app_emotion_index');
        }

        $unreadCount = $notificationRepository->countUnreadByUser($user);

        return $this->render('emotions/new.html.twig', [
            'emotionForm' => $form->createView(),
            'unreadCount' => $unreadCount,
        ]);
    }

    #[Route('/{id}', name: 'app_emotion_show', methods: ['GET'])]
    public function show(Emotion $emotion): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($emotion->getUser()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('emotions/show.html.twig', [
            'emotion' => $emotion,
        ]);
    }

    #[Route('/{id}/delete', name: 'app_emotion_delete', methods: ['POST'])]
    public function delete(Emotion $emotion, Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($emotion->getUser()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if ($this->isCsrfTokenValid('delete_emotion_'.$emotion->getId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($emotion);
            $entityManager->flush();
            $this->addFlash('success', 'Entrée supprimée.');
        }

        return $this->redirectToRoute('app_emotion_index');
    }
}
