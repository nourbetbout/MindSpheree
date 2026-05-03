<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/validations')]
#[IsGranted('ROLE_ADMIN')]
class ValidationController extends AbstractController
{
    #[Route('', name: 'app_validation_index')]
    public function index(UserRepository $userRepository): Response
    {
        return $this->render('validation/index.html.twig', [
            'pendingPractitioners' => $userRepository->findPendingPractitioners(),
        ]);
    }

    #[Route('/{id}/{status}', name: 'app_validation_update', methods: ['POST'], requirements: ['id' => '\d+', 'status' => 'approved|rejected'])]
    public function update(
        User $user,
        string $status,
        Request $request,
        EntityManagerInterface $entityManager,
    ): RedirectResponse {
        if (!$this->isCsrfTokenValid('validate_'.$user->getId().'_'.$status, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_validation_index');
        }

        if (!\in_array($status, ['approved', 'rejected'], true)) {
            $this->addFlash('error', 'Statut de validation inconnu.');

            return $this->redirectToRoute('app_validation_index');
        }

        $user->setVerified($status === 'approved');
        $entityManager->flush();

        $this->addFlash('success', 'Validation mise a jour pour '.$user->getNom().'.');

        return $this->redirectToRoute('app_validation_index');
    }
}
