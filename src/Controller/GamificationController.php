<?php

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class GamificationController extends AbstractController
{
    #[Route('/gamification', name: 'app_gamification', methods: ['GET'])]
    public function index(): Response
    {
        $this->denyPractitionerAccess();

        return $this->render('gamification/patient.html.twig');
    }

    #[Route('/admin/gamification', name: 'app_admin_gamification', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function admin(): Response
    {
        return $this->render('gamification/admin.html.twig', [
            'isPractitionerMode' => false,
        ]);
    }

    #[Route('/praticien/gamification', name: 'app_practitioner_gamification', methods: ['GET'])]
    #[IsGranted('ROLE_PRACTITIONER')]
    public function practitioner(): Response
    {
        return $this->render('gamification/admin.html.twig', [
            'isPractitionerMode' => true,
        ]);
    }

    private function denyPractitionerAccess(): void
    {
        /** @var User|null $user */
        $user = $this->getUser();

        if ($user?->isPractitioner()) {
            throw $this->createAccessDeniedException('Cette page est reservee aux citoyens.');
        }
    }
}
