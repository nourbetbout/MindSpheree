<?php

namespace App\Controller;

use App\Entity\ForumCategory;
use App\Form\ForumCategoryType;
use App\Repository\ForumCategoryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Repository\ReportRepository;
use App\Entity\User;

#[Route('/admin/forum')]
#[IsGranted('ROLE_ADMIN')]
class AdminForumController extends AbstractController
{
    #[Route('/categories', name: 'app_admin_forum_categories')]
    public function index(ForumCategoryRepository $categoryRepository): Response
    {
        return $this->render('admin_forum/index.html.twig', [
            'categories' => $categoryRepository->findAll(),
        ]);
    }

    #[Route('/reports', name: 'app_admin_forum_reports')]
    public function reports(ReportRepository $reportRepository): Response
    {
        $reports = $reportRepository->findPending();

        return $this->render('admin_forum/reports.html.twig', [
            'reports' => $reports,
        ]);
    }

    #[Route('/reports/ban/{userId}', name: 'app_admin_forum_ban_user', methods: ['POST'])]
    public function banUser(int $userId, Request $request, EntityManagerInterface $entityManager): Response
    {
        $user = $entityManager->getRepository(User::class)->find($userId);
        if (!$user) {
            $this->addFlash('error', 'Utilisateur introuvable.');
            return $this->redirectToRoute('app_admin_forum_reports');
        }

        if (!$this->isCsrfTokenValid('ban_user_'.$user->getId(), $request->request->get('_token'))) {
            $this->addFlash('error', 'Token CSRF invalide.');
            return $this->redirectToRoute('app_admin_forum_reports');
        }

        $user->setAccountActive(false);
        $entityManager->flush();

        $this->addFlash('success', 'L\'utilisateur a été banni (compte désactivé).');

        return $this->redirectToRoute('app_admin_forum_reports');
    }

    #[Route('/categories/new', name: 'app_admin_forum_category_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $category = new ForumCategory();
        $category->setCreatedBy($this->getUser());

        $form = $this->createForm(ForumCategoryType::class, $category);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($category);
            $entityManager->flush();
            $this->addFlash('success', 'Catégorie créée.');
            return $this->redirectToRoute('app_admin_forum_categories');
        }

        return $this->render('admin_forum/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }
}
