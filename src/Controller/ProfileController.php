<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\ProfileFormType;
use App\Repository\EmotionRepository;
use App\Repository\HistoriqueRepository;
use App\Repository\NotificationRepository;
use App\Repository\RapportsIaRepository;
use App\Repository\RapportsPublicsRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class ProfileController extends AbstractController
{
    #[Route('/dashboard', name: 'app_dashboard')]
    public function dashboard(
        EmotionRepository $emotionRepository,
        HistoriqueRepository $historiqueRepository,
        NotificationRepository $notificationRepository,
        RapportsIaRepository $rapportsIaRepository,
        RapportsPublicsRepository $rapportsPublicsRepository,
        UserRepository $userRepository,
    ): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $recentEmotions = $emotionRepository->findRecentByUser($user, 7);
        $averages = $emotionRepository->getAveragesByUser($user);
        $recentHistory = $historiqueRepository->findRecentByUser($user, 5);
        $unreadNotificationsCount = $notificationRepository->countUnreadByUser($user);
        $latestNotification = $notificationRepository->findLatestByUser($user);
        $crisisNotifications = array_values(array_filter(
            $notificationRepository->findUnreadByUser($user),
            static fn ($notification): bool => in_array($notification->getType(), ['CRISIS_ALERT', 'HIGH_RISK_ALERT'], true)
        ));
        $latestRapport = $rapportsIaRepository->findLatestByUser($user);
        $latestPublicReport = $user->isPractitioner() ? null : $rapportsPublicsRepository->findLatest();
        $riskTrend = $this->calculateRiskTrend($user, $rapportsIaRepository);
        $urgentCases = [];
        if ($this->isGranted('ROLE_ADMIN')) {
            $urgentCases = $rapportsIaRepository->findUrgentOrderedByDate();
        } elseif ($user->isPractitioner()) {
            $urgentCases = $user->getRole()?->getName() === 'PSYCHIATRE'
                ? $rapportsIaRepository->findUrgentOrderedByDate()
                : $rapportsIaRepository->findUrgentByUsersOrderedByDate($userRepository->findPatientsLinkedToPractitioner($user));
        }

        return $this->render('dashboard/index.html.twig', [
            'user' => $user,
            'recentEmotions' => $recentEmotions,
            'averages' => $averages,
            'recentHistory' => $recentHistory,
            'unreadNotificationsCount' => $unreadNotificationsCount,
            'latestNotification' => $latestNotification,
            'crisisNotifications' => $crisisNotifications,
            'latestRapport' => $latestRapport,
            'latestPublicReport' => $latestPublicReport,
            'riskTrend' => $riskTrend,
            'urgentCases' => $urgentCases,
        ]);
    }

    #[Route('/profile', name: 'app_profile')]
    public function edit(
        Request $request,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $form = $this->createForm(ProfileFormType::class, $user, [
            'show_practitioner_fields' => $user->isPractitioner() || $user->isPharmacist(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile|null $photoFile */
            $photoFile = $form->get('photoFile')->getData();

            if ($photoFile instanceof UploadedFile) {
                $originalName = pathinfo($photoFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeName = $slugger->slug($originalName)->lower();
                $extension = $photoFile->guessExtension() ?: $photoFile->getClientOriginalExtension() ?: 'bin';
                $filename = sprintf('%s-%s.%s', $safeName ?: 'photo', bin2hex(random_bytes(6)), $extension);

                $photoFile->move($this->getParameter('kernel.project_dir').'/public/uploads/profiles', $filename);
                $user->setPhotoUrl('/uploads/profiles/'.$filename);
            }

            /** @var UploadedFile|null $verificationDocumentFile */
            $verificationDocumentFile = $form->has('verificationDocumentFile')
                ? $form->get('verificationDocumentFile')->getData()
                : null;

            if ($verificationDocumentFile instanceof UploadedFile) {
                $originalName = pathinfo($verificationDocumentFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeName = $slugger->slug($originalName)->lower();
                $extension = $verificationDocumentFile->guessExtension() ?: $verificationDocumentFile->getClientOriginalExtension() ?: 'bin';
                $filename = sprintf('%s-%s.%s', $safeName ?: 'document', bin2hex(random_bytes(6)), $extension);

                $verificationDocumentFile->move($this->getParameter('kernel.project_dir').'/public/uploads/verifications', $filename);
                $user->setVerificationDocuments('/uploads/verifications/'.$filename);
            }

            if (!$user->isPractitioner() && !$user->isPharmacist()) {
                $user
                    ->setSpecialization(null)
                    ->setLicenseNumber(null)
                    ->setVerificationDocuments(null);
            }

            $entityManager->flush();

            $this->addFlash('success', 'Profil mis a jour.');

            return $this->redirectToRoute('app_profile');
        }

        return $this->render('profile/edit.html.twig', [
            'profileForm' => $form->createView(),
            'user' => $user,
        ]);
    }

    private function calculateRiskTrend(User $user, RapportsIaRepository $rapportsIaRepository): array
    {
        $rapports = $rapportsIaRepository->findByUserOrderedByDate($user);
        $trend = [];

        foreach (array_reverse(array_slice($rapports, 0, 6)) as $rapport) {
            $trend[] = [
                'date' => $rapport->getDate()->format('d/m'),
                'score' => $rapport->getScoreRisque(),
            ];
        }

        return $trend;
    }
}
