<?php

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class GameController extends AbstractController
{
    #[Route('/game/breathing', name: 'game_breathing', methods: ['GET'])]
    public function breathing(): Response
    {
        return $this->renderCitizenGame('game/breathing.html.twig');
    }

    #[Route('/game/memory', name: 'game_memory', methods: ['GET'])]
    public function memory(): Response
    {
        return $this->renderCitizenGame('game/memory.html.twig');
    }

    #[Route('/game/humeur', name: 'game_humeur', methods: ['GET'])]
    public function humeur(): Response
    {
        return $this->renderCitizenGame('game/humeur.html.twig');
    }

    #[Route('/game/zen-garden', name: 'game_zen_garden', methods: ['GET'])]
    public function zenGarden(): Response
    {
        return $this->renderCitizenGame('game/zen_garden.html.twig');
    }

    #[Route('/game/mandala', name: 'game_mandala', methods: ['GET'])]
    public function mandala(): Response
    {
        return $this->renderCitizenGame('game/mandala.html.twig');
    }

    #[Route('/game/soundscape', name: 'game_soundscape', methods: ['GET'])]
    public function soundscape(): Response
    {
        return $this->renderCitizenGame('game/soundscape.html.twig');
    }

    #[Route('/game/mask-emotions', name: 'game_mask_emotions', methods: ['GET'])]
    public function maskEmotions(): Response
    {
        return $this->renderCitizenGame('game/mask_emotions.html.twig');
    }

    #[Route('/game/zen-book', name: 'game_zen_book', methods: ['GET'])]
    public function zenBook(): Response
    {
        return $this->renderCitizenGame('game/zen_book.html.twig');
    }

    #[Route('/game/emotion-hut', name: 'game_emotion_hut', methods: ['GET'])]
    public function emotionHut(): Response
    {
        return $this->renderCitizenGame('game/emotion_hut.html.twig');
    }

    #[Route('/game/community-garden', name: 'game_community_garden', methods: ['GET'])]
    public function communityGarden(): Response
    {
        return $this->renderCitizenGame('game/community_garden.html.twig');
    }

    private function renderCitizenGame(string $template): Response
    {
        /** @var User|null $user */
        $user = $this->getUser();

        if ($user?->isPractitioner()) {
            throw $this->createAccessDeniedException('Cette page est reservee aux citoyens.');
        }

        return $this->render($template);
    }
}
