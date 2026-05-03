<?php

namespace App\Controller;

use App\Entity\Report;
use App\Form\SearchPostType;
use App\Entity\Comment;
use App\Entity\Post;
use App\Entity\Vote;
use App\Form\CommentType;
use App\Form\PostType;
use App\Entity\ForumCategory;       // ← THIS WAS MISSING
use App\Repository\CommentRepository;
use App\Repository\ForumCategoryRepository;
use App\Repository\PostRepository;
use App\Repository\VoteRepository;
use App\Service\ForumNotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/forum')]
class ForumController extends AbstractController
{
    #[Route('', name: 'app_forum_index')]
    public function index(ForumCategoryRepository $categoryRepository): Response
    {
        return $this->render('forum/index.html.twig', [
            'categories' => $categoryRepository->findAll(),
        ]);
    }

    #[Route('/c/{id}', name: 'app_forum_category', requirements: ['id' => '\d+'])]
    public function category(ForumCategory $category, PostRepository $postRepository): Response
    {
        $posts = $postRepository->findBy(
            ['category' => $category],
            ['createdAt' => 'DESC']
        );

        return $this->render('forum/category.html.twig', [
            'category' => $category,
            'posts' => $posts,
        ]);
    }

    #[Route('/post/{id}', name: 'app_forum_post_show', requirements: ['id' => '\d+'])]
    public function showPost(Post $post, Request $request, EntityManagerInterface $entityManager, CommentRepository $commentRepository, ForumNotificationService $notificationService): Response
    {
        $comment = new Comment();
        $form = $this->createForm(CommentType::class, $comment);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $comment->setAuthor($this->getUser());
            $comment->setPost($post);
            $entityManager->persist($comment);
            $entityManager->flush();
            $notificationService->notifyComment($post, $comment);
            $entityManager->flush();

            return $this->redirectToRoute('app_forum_post_show', ['id' => $post->getId()]);
        }

        $topLevelComments = $commentRepository->findTopLevelByPost($post);

        return $this->render('forum/post_show.html.twig', [
            'post' => $post,
            'comments' => $topLevelComments,
            'commentForm' => $form->createView(),
        ]);
    }


    
   #[Route('/c/{id}/new-post', name: 'app_forum_post_new', requirements: ['id' => '\d+'])]
#[IsGranted('ROLE_USER')]
public function newPost(ForumCategory $category, Request $request, EntityManagerInterface $entityManager): Response
{
    $post = new Post();
    $post->setCategory($category);
    $post->setAuthor($this->getUser());

    $form = $this->createForm(PostType::class, $post);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
        /** @var UploadedFile|null $mediaFile */
        $mediaFile = $form->get('mediaFile')->getData();
        if ($mediaFile) {
        }

        $entityManager->persist($post);
        $entityManager->flush();

        return $this->redirectToRoute('app_forum_post_show', ['id' => $post->getId()]);
    }

    return $this->render('forum/post_new.html.twig', [
        'category' => $category,
        'postForm' => $form->createView(),
    ]);
}

#[Route('/search', name: 'app_forum_search', methods: ['GET'])]
public function search(Request $request, PostRepository $postRepository, EntityManagerInterface $entityManager): Response
{
    $form = $this->createForm(SearchPostType::class);
    $form->handleRequest($request);

    $posts = [];

    if ($form->isSubmitted() && $form->isValid()) {
        $data = $form->getData();
        $keyword = $data['keyword'] ?? null;
        $category = $data['category'] ?? null;
        $sort = $data['sort'] ?? 'recent';

        if ($keyword || $category) {
            $posts = $postRepository->searchByQuery($keyword, $category, $sort);
        }
    }

    return $this->render('forum/search.html.twig', [
        'searchForm' => $form->createView(),
        'posts' => $posts,
    ]);
}
#[Route('/comment/{id}/report', name: 'app_forum_comment_report', methods: ['POST'])]
#[IsGranted('ROLE_USER')]
public function reportComment(Comment $comment, Request $request, EntityManagerInterface $entityManager): Response
{
    $user = $this->getUser();
    $reason = $request->request->get('reason', 'contenu abusif');

    $report = new Report();
    $report->setReporter($user);
    $report->setComment($comment);
    $report->setReason($reason);
    $report->setStatus('en_attente');
    $entityManager->persist($report);
    $entityManager->flush();

    $this->addFlash('success', 'Le commentaire a été signalé. Un modérateur examinera votre signalement.');

    return $this->redirectToRoute('app_forum_post_show', ['id' => $comment->getPost()->getId()]);
}
 #[Route('/vote/post/{id}', name: 'app_forum_post_vote', methods: ['POST'])]
#[IsGranted('ROLE_USER')]
public function votePost(Post $post, Request $request, EntityManagerInterface $entityManager, VoteRepository $voteRepository): Response
{
    $value = (int) $request->request->get('value');
    $this->handleVote($post, null, $value, $entityManager, $voteRepository);

    // Recharger l'entité pour obtenir le score/votes à jour
    $entityManager->refresh($post);

    $html = $this->renderView('forum/_vote.html.twig', [
        'votable' => $post,
        'type'    => 'post',
    ]);

    return new Response(
        '<script>parent.updateVoteWidget("vote-post-'.$post->getId().'", '.json_encode($html).');</script>',
        200,
        ['Content-Type' => 'text/html']
    );
}
#[Route('/vote/comment/{id}', name: 'app_forum_comment_vote', methods: ['POST'])]
#[IsGranted('ROLE_USER')]
public function voteComment(Comment $comment, Request $request, EntityManagerInterface $entityManager, VoteRepository $voteRepository): Response
{
    $value = (int) $request->request->get('value');
    $this->handleVote(null, $comment, $value, $entityManager, $voteRepository);

    $entityManager->refresh($comment);

    $html = $this->renderView('forum/_vote.html.twig', [
        'votable' => $comment,
        'type'    => 'comment',
    ]);

    return new Response(
        '<script>parent.updateVoteWidget("vote-comment-'.$comment->getId().'", '.json_encode($html).');</script>',
        200,
        ['Content-Type' => 'text/html']
    );
}

private function handleVote(?Post $post, ?Comment $comment, int $value, EntityManagerInterface $entityManager, VoteRepository $voteRepository): void
{
    $user = $this->getUser();
    $value = $value >= 0 ? 1 : -1;

    $existing = $voteRepository->findOneBy([
        'user'    => $user,
        'post'    => $post,
        'comment' => $comment,
    ]);

    if ($existing) {
        if ($existing->getValue() === $value) {
            $entityManager->remove($existing);
        } else {
            $existing->setValue($value);
        }
    } else {
        $vote = new Vote();
        $vote->setUser($user);
        $vote->setValue($value);
        if ($post) {
            $vote->setPost($post);
        }
        if ($comment) {
            $vote->setComment($comment);
        }
        $entityManager->persist($vote);
    }

    $entityManager->flush();
}
   #[Route('/comment/{id}/reply', name: 'app_forum_comment_reply', methods: ['POST'])]
#[IsGranted('ROLE_USER')]
public function replyToComment(Comment $parent, Request $request, EntityManagerInterface $entityManager, ForumNotificationService $notificationService): Response
{
    if ($parent->getPost()->isLocked()) {
        $this->addFlash('error', 'Cette discussion est verrouillée.');
        return $this->redirectToRoute('app_forum_post_show', ['id' => $parent->getPost()->getId()]);
    }

    $content = trim($request->request->get('content', ''));

    if ($content === '') {
        $this->addFlash('error', 'Le commentaire ne peut pas être vide.');
        return $this->redirectToRoute('app_forum_post_show', ['id' => $parent->getPost()->getId()]);
    }

    $reply = new Comment();
    $reply->setContent($content);
    $reply->setAuthor($this->getUser());
    $reply->setPost($parent->getPost());
    $reply->setParent($parent);
    $entityManager->persist($reply);
    $entityManager->flush();
    $notificationService->notifyReply($parent, $reply);
    $entityManager->flush();

    $this->addFlash('success', 'Réponse publiée.');

    return $this->redirectToRoute('app_forum_post_show', ['id' => $parent->getPost()->getId()]);
}
}
