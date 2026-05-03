<?php

namespace App\Controller;

use App\Entity\Historique;
use App\Entity\User;
use App\Form\HistoriqueFormType;
use App\Repository\HistoriqueRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/historique')]
#[IsGranted('ROLE_USER')]
class HistoriqueController extends AbstractController
{
    #[Route('', name: 'app_historique_index', methods: ['GET'])]
    public function index(HistoriqueRepository $historiqueRepository): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $isAdminView = $this->isGranted('ROLE_ADMIN');
        $historiques = $isAdminView
            ? $historiqueRepository->findAllOrderedByDate()
            : $historiqueRepository->findByUserOrderedByDate($user);

        return $this->render('historique/index.html.twig', [
            'historiques' => $historiques,
            'isAdminView' => $isAdminView,
        ]);
    }

    #[Route('/new', name: 'app_historique_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $historique = new Historique();
        $historique->setDate(new \DateTime());
        $historique->setUser($user);

        $form = $this->createForm(HistoriqueFormType::class, $historique);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($historique);
            $entityManager->flush();

            $this->addFlash('success', 'Activité ajoutée à votre historique.');

            return $this->redirectToRoute('app_historique_index');
        }

        return $this->render('historique/new.html.twig', [
            'historiqueForm' => $form->createView(),
        ]);
    }

    #[Route('/{id}/delete', name: 'app_historique_delete', methods: ['POST'])]
    public function delete(Historique $historique, Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if (!$this->isGranted('ROLE_ADMIN') && $historique->getUser()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if ($this->isCsrfTokenValid('delete_historique_'.$historique->getId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($historique);
            $entityManager->flush();
            $this->addFlash('success', 'Entrée supprimée.');
        }

        return $this->redirectToRoute('app_historique_index');
    }
}
