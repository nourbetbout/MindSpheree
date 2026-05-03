<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\AdminUserFormType;
use App\Repository\UserRepository;
use App\Service\AccountBlockerService;
use App\Service\AuditLoggerService;
use App\Service\SecurityNotificationService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/users')]
#[IsGranted('ROLE_ADMIN')]
class AdminUserController extends AbstractController
{
    #[Route('', name: 'app_admin_user_index', methods: ['GET'])]
    public function index(UserRepository $userRepository): Response
    {
        return $this->render('admin/user/index.html.twig', [
            'users' => $userRepository->findBy([], ['id' => 'DESC']),
        ]);
    }

    #[Route('/new', name: 'app_admin_user_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        AuditLoggerService $auditLogger,
    ): Response {
        $user = new User();
        $user->setAccountActive(true);
        $user->setEmailVerified(false);
        $user->setVerified(false);
        $user->setAdvancedSecurityEnabled(true);

        $form = $this->createForm(AdminUserFormType::class, $user, [
            'require_password' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plainPassword = (string) $form->get('plainPassword')->getData();
            $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));

            $entityManager->persist($user);
            $auditLogger->log($user, 'REGISTER', ['created_by_admin' => true]);
            $entityManager->flush();

            $this->addFlash('success', 'Utilisateur cree avec succes.');

            return $this->redirectToRoute('app_admin_user_index');
        }

        return $this->render('admin/user/new.html.twig', [
            'userForm' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'app_admin_user_show', methods: ['GET'])]
    public function show(User $user): Response
    {
        return $this->render('admin/user/show.html.twig', [
            'user' => $user,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_admin_user_edit', methods: ['GET', 'POST'])]
    #[Route('/{id}/edit-role', name: 'app_admin_user_edit_role', methods: ['GET', 'POST'])]
    public function edit(
        User $user,
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        AuditLoggerService $auditLogger,
        SecurityNotificationService $notificationService,
    ): Response {
        $previousRole = $user->getRole()?->getName();
        $form = $this->createForm(AdminUserFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plainPassword = $form->get('plainPassword')->getData();
            if (\is_string($plainPassword) && $plainPassword !== '') {
                $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));
                $auditLogger->log($user, 'PASSWORD_CHANGED', ['by_admin' => true]);
                $notificationService->send($user, 'Mot de passe modifié', 'emails/security/password_changed.html.twig');
            }

            if ($previousRole !== $user->getRole()?->getName()) {
                $auditLogger->log($user, 'ROLE_CHANGED', ['from' => $previousRole, 'to' => $user->getRole()?->getName()]);
                $notificationService->send($user, 'Rôle MindSphere modifié', 'emails/security/role_changed.html.twig', [
                    'role' => $user->getRole()?->getName(),
                ]);
            }

            $entityManager->flush();

            $this->addFlash('success', 'Utilisateur mis a jour.');

            return $this->redirectToRoute('app_admin_user_show', ['id' => $user->getId()]);
        }

        return $this->render('admin/user/edit.html.twig', [
            'user' => $user,
            'userForm' => $form->createView(),
        ]);
    }

    #[Route('/{id}/delete', name: 'app_admin_user_delete', methods: ['POST'])]
    public function delete(User $user, Request $request, EntityManagerInterface $entityManager): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('delete_user_'.$user->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_admin_user_index');
        }

        if ($this->getUser() instanceof User && $this->getUser()->getId() === $user->getId()) {
            $this->addFlash('error', 'Vous ne pouvez pas supprimer votre propre compte admin.');

            return $this->redirectToRoute('app_admin_user_index');
        }

        try {
            $entityManager->remove($user);
            $entityManager->flush();
        } catch (ForeignKeyConstraintViolationException) {
            $entityManager->clear();
            $this->addFlash('error', 'Impossible de supprimer cet utilisateur: il est lie a des donnees existantes (defis, consultations, messages, etc.). Vous pouvez le desactiver depuis Modifier.');

            return $this->redirectToRoute('app_admin_user_show', ['id' => $user->getId()]);
        }

        $this->addFlash('success', 'Utilisateur supprime.');

        return $this->redirectToRoute('app_admin_user_index');
    }

    #[Route('/{id}/block', name: 'app_admin_user_block', methods: ['POST'])]
    public function block(User $user, Request $request, AccountBlockerService $blocker, EntityManagerInterface $entityManager): RedirectResponse
    {
        if ($this->isCsrfTokenValid('block_user_'.$user->getId(), (string) $request->request->get('_token'))) {
            $blocker->block($user, 60, 'Blocage administrateur');
            $entityManager->flush();
            $this->addFlash('success', 'Compte bloque temporairement.');
        }

        return $this->redirectToRoute('app_admin_user_show', ['id' => $user->getId()]);
    }

    #[Route('/{id}/unblock', name: 'app_admin_user_unblock', methods: ['POST'])]
    public function unblock(User $user, Request $request, AccountBlockerService $blocker): RedirectResponse
    {
        if ($this->isCsrfTokenValid('unblock_user_'.$user->getId(), (string) $request->request->get('_token'))) {
            $blocker->unblock($user);
            $this->addFlash('success', 'Compte debloque.');
        }

        return $this->redirectToRoute('app_admin_user_show', ['id' => $user->getId()]);
    }
}
