<?php

namespace App\Service;

use App\Entity\Comment;
use App\Entity\Notification;
use App\Entity\Post;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class ForumNotificationService
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function notifyFollow(User $follower, User $followed): void
    {
        if ($follower->getId() === $followed->getId()) {
            return;
        }

        $this->createNotification(
            $followed,
            'forum_follow',
            'Nouveau follower',
            sprintf('%s vous suit maintenant sur le forum.', $follower->getNom() ?? $follower->getEmail()),
            'forum-follow-'.$follower->getId().'-'.$followed->getId(),
            ['followerId' => $follower->getId()]
        );

        $this->entityManager->flush();
    }

    public function notifyComment(Post $post, Comment $comment): void
    {
        $author = $post->getAuthor();
        $commentAuthor = $comment->getAuthor();

        if (!$author instanceof User || !$commentAuthor instanceof User || $author->getId() === $commentAuthor->getId()) {
            return;
        }

        $this->createNotification(
            $author,
            'forum_comment',
            'Nouveau commentaire',
            sprintf('%s a commente votre publication "%s".', $commentAuthor->getNom() ?? $commentAuthor->getEmail(), $post->getTitle()),
            'forum-comment-'.$comment->getId(),
            ['postId' => $post->getId(), 'commentId' => $comment->getId()]
        );
    }

    public function notifyReply(Comment $parent, Comment $reply): void
    {
        $author = $parent->getAuthor();
        $replyAuthor = $reply->getAuthor();

        if (!$author instanceof User || !$replyAuthor instanceof User || $author->getId() === $replyAuthor->getId()) {
            return;
        }

        $this->createNotification(
            $author,
            'forum_reply',
            'Nouvelle reponse',
            sprintf('%s a repondu a votre commentaire.', $replyAuthor->getNom() ?? $replyAuthor->getEmail()),
            'forum-reply-'.$reply->getId(),
            ['postId' => $reply->getPost()?->getId(), 'commentId' => $parent->getId(), 'replyId' => $reply->getId()]
        );
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function createNotification(User $user, string $type, string $title, string $message, string $actionKey, array $metadata): void
    {
        $notification = (new Notification())
            ->setUser($user)
            ->setType($type)
            ->setTitle($title)
            ->setMessage($message)
            ->setChannel('in_app')
            ->setActionKey($actionKey)
            ->setMetadata($metadata)
            ->setStatus(false);

        $this->entityManager->persist($notification);
    }
}
