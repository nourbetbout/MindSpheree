<?php

namespace App\Entity;

use App\Repository\NotificationPreferenceRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: NotificationPreferenceRepository::class)]
#[ORM\Table(name: 'notification_preferences')]
class NotificationPreference
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Column(name: 'email_enabled', options: ['default' => true])]
    private bool $emailEnabled = true;

    #[ORM\Column(name: 'in_app_enabled', options: ['default' => true])]
    private bool $inAppEnabled = true;

    #[ORM\Column(name: 'daily_reminder_enabled', options: ['default' => true])]
    private bool $dailyReminderEnabled = true;

    #[ORM\Column(name: 'streak_reminder_enabled', options: ['default' => true])]
    private bool $streakReminderEnabled = true;

    public function getId(): ?int { return $this->id; }

    public function getUser(): ?User { return $this->user; }
    public function setUser(?User $user): static { $this->user = $user; return $this; }

    public function isEmailEnabled(): bool { return $this->emailEnabled; }
    public function setEmailEnabled(bool $emailEnabled): static { $this->emailEnabled = $emailEnabled; return $this; }

    public function isInAppEnabled(): bool { return $this->inAppEnabled; }
    public function setInAppEnabled(bool $inAppEnabled): static { $this->inAppEnabled = $inAppEnabled; return $this; }

    public function isDailyReminderEnabled(): bool { return $this->dailyReminderEnabled; }
    public function setDailyReminderEnabled(bool $dailyReminderEnabled): static { $this->dailyReminderEnabled = $dailyReminderEnabled; return $this; }

    public function isStreakReminderEnabled(): bool { return $this->streakReminderEnabled; }
    public function setStreakReminderEnabled(bool $streakReminderEnabled): static { $this->streakReminderEnabled = $streakReminderEnabled; return $this; }
}
