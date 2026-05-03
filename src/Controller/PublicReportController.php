<?php

namespace App\Controller;

use App\Entity\RapportsPublics;
use App\Entity\User;
use App\Repository\RapportsPublicsRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/rapports-publics')]
#[IsGranted('ROLE_USER')]
class PublicReportController extends AbstractController
{
    #[Route('', name: 'app_public_reports_index', methods: ['GET'])]
    public function index(RapportsPublicsRepository $rapportsPublicsRepository): Response
    {
        $this->denyPractitionerAccess();

        return $this->render('public_reports/index.html.twig', [
            'reports' => $rapportsPublicsRepository->findRecent(),
        ]);
    }

    #[Route('/{id}', name: 'app_public_reports_show', methods: ['GET'])]
    public function show(RapportsPublics $report): Response
    {
        $this->denyPractitionerAccess();

        return $this->render('public_reports/show.html.twig', [
            'report' => $report,
            'trends' => $report->getTendances(),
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
