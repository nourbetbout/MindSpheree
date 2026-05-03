<?php

namespace App\Entity;

use App\Repository\PostRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\HttpFoundation\File\File;
use Vich\UploaderBundle\Mapping\Attribute as Vich;
#[ORM\Entity(repositoryClass: PostRepository::class)]
#[Vich\Uploadable]
class Post
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200)]
    private ?string $title = null;

    #[ORM\Column(type: 'text')]
    private ?string $content = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $author = null;

    #[ORM\ManyToOne(targetEntity: ForumCategory::class, inversedBy: 'posts')]
    #[ORM\JoinColumn(nullable: false)]
    private ?ForumCategory $category = null;

    #[ORM\OneToMany(mappedBy: 'post', targetEntity: Comment::class, orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $comments;

    #[ORM\OneToMany(mappedBy: 'post', targetEntity: Vote::class, orphanRemoval: true)]
    private Collection $votes;

    #[ORM\Column(type: 'boolean')]
    private bool $isLocked = false;

    // ---------- Media fields (VichUploader) ----------
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $mediaName = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $mediaSize = null;

    #[Vich\UploadableField(mapping: 'post_media', fileNameProperty: 'mediaName', size: 'mediaSize')]
    private ?File $mediaFile = null;
    // -----------------------------------------------

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->comments = new ArrayCollection();
        $this->votes = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }

    public function getTitle(): ?string { return $this->title; }
    public function setTitle(string $title): static { $this->title = $title; return $this; }

    public function getContent(): ?string { return $this->content; }
    public function setContent(string $content): static { $this->content = $content; return $this; }

    public function getCreatedAt(): ?\DateTimeImmutable { return $this->createdAt; }

    public function getUpdatedAt(): ?\DateTimeImmutable { return $this->updatedAt; }
    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): static { $this->updatedAt = $updatedAt; return $this; }

    public function getAuthor(): ?User { return $this->author; }
    public function setAuthor(?User $author): static { $this->author = $author; return $this; }

    public function getCategory(): ?ForumCategory { return $this->category; }
    public function setCategory(?ForumCategory $category): static { $this->category = $category; return $this; }

    public function getComments(): Collection { return $this->comments; }
    public function getVotes(): Collection { return $this->votes; }

    public function isLocked(): bool { return $this->isLocked; }
    public function setLocked(bool $isLocked): static { $this->isLocked = $isLocked; return $this; }

    public function getScore(): int
    {
        $score = 0;
        foreach ($this->votes as $vote) {
            $score += $vote->getValue();
        }
        return $score;
    }

    // ---- Media getters/setters ----
    public function getMediaName(): ?string
    {
        return $this->mediaName;
    }

    public function setMediaName(?string $mediaName): self
    {
        $this->mediaName = $mediaName;
        return $this;
    }

    public function getMediaSize(): ?int
    {
        return $this->mediaSize;
    }

    public function setMediaSize(?int $mediaSize): self
    {
        $this->mediaSize = $mediaSize;
        return $this;
    }

    public function getMediaFile(): ?File
    {
        return $this->mediaFile;
    }

    public function setMediaFile(?File $mediaFile): self
    {
        $this->mediaFile = $mediaFile;
        if ($mediaFile) {
            $this->updatedAt = new \DateTimeImmutable(); // only one $updatedAt
        }
        return $this;
    }
}