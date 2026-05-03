<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
#[UniqueEntity(fields: ['email'], message: 'Cet email est deja utilise.')]
#[UniqueEntity(fields: ['telephone'], message: 'Ce numero de telephone est deja utilise.', ignoreNull: true)]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email(mode: 'strict', message: 'Veuillez saisir une adresse email valide.')]
    private ?string $email = null;

    #[ORM\Column(length: 255)]
    private ?string $password = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 100)]
    private ?string $nom = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Regex(
        pattern: '/^(\\+?[0-9][0-9\\s\\-]{7,19})$/',
        message: 'Veuillez saisir un numero de telephone valide.'
    )]
    private ?string $telephone = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $adresse = null;

    #[ORM\Column(name: 'photo_url', length: 255, nullable: true)]
    private ?string $photoUrl = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $consent = false;

    #[ORM\Column(name: 'last_login', type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $lastLogin = null;

    #[ORM\Column(name: 'is_blocked', options: ['default' => false])]
    private bool $blocked = false;

    #[ORM\Column(name: 'blocked_until', type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $blockedUntil = null;

    #[ORM\Column(name: 'failed_login_attempts', options: ['default' => 0])]
    private int $failedLoginAttempts = 0;

    #[ORM\Column(name: 'last_login_ip', length: 45, nullable: true)]
    private ?string $lastLoginIp = null;

    #[ORM\Column(name: 'last_user_agent', type: Types::TEXT, nullable: true)]
    private ?string $lastUserAgent = null;

    #[ORM\Column(name: 'two_factor_code', length: 10, nullable: true)]
    private ?string $twoFactorCode = null;

    #[ORM\Column(name: 'two_factor_code_expires_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $twoFactorCodeExpiresAt = null;

    #[ORM\Column(name: 'two_factor_verified_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $twoFactorVerifiedAt = null;

    #[ORM\Column(name: 'advanced_security_enabled', options: ['default' => false])]
    private bool $advancedSecurityEnabled = false;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(name: 'account_active', type: Types::BOOLEAN, nullable: true, options: ['default' => true])]
    private ?bool $accountActive = true;

    #[ORM\Column(name: 'email_verified', type: Types::BOOLEAN, nullable: true)]
    private ?bool $emailVerified = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $verified = false;

    #[ORM\Column(name: 'license_number', length: 50, nullable: true)]
    private ?string $licenseNumber = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $specialization = null;

    #[ORM\Column(name: 'verification_documents', length: 255, nullable: true)]
    private ?string $verificationDocuments = null;

    #[ORM\Column(name: 'face_descriptor', type: Types::JSON, nullable: true)]
    private ?array $faceDescriptor = null;

    #[ORM\Column(name: 'face_auth_enabled', options: ['default' => false])]
    private bool $faceAuthEnabled = false;

    #[ORM\Column(name: 'face_registered_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $faceRegisteredAt = null;

    #[ORM\ManyToOne(targetEntity: Role::class, inversedBy: 'users')]
    #[ORM\JoinColumn(name: 'role_id', nullable: true)]
    private ?Role $role = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->email ?? '';
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function eraseCredentials(): void
    {
    }

    public function __serialize(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'password' => $this->password,
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->id = $data['id'] ?? null;
        $this->email = $data['email'] ?? null;
        $this->password = $data['password'] ?? null;
        $this->role = null;
    }

    /**
     * @return string[]
     */
    public function getRoles(): array
    {
        $roles = ['ROLE_USER'];

        $roleName = $this->role?->getName();

        if ($roleName === 'ADMIN') {
            $roles[] = 'ROLE_ADMIN';
        }

        if (\in_array($roleName, ['PSYCHOLOGUE', 'PSYCHIATRE'], true)) {
            $roles[] = 'ROLE_PRACTITIONER';
            $roles[] = 'ROLE_MEDECIN';
        }

        if (\in_array($roleName, ['PHARMACIST', 'PHARMACIEN'], true)) {
            $roles[] = 'ROLE_PHARMACIST';
            $roles[] = 'ROLE_PHARMACIEN';
        }

        if ($roleName === null || $roleName === 'PATIENT') {
            $roles[] = 'ROLE_PATIENT';
        }

        return array_values(array_unique($roles));
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        if ($telephone === null) {
            $this->telephone = null;

            return $this;
        }

        $normalized = preg_replace('/\\s+/', ' ', trim($telephone));
        $this->telephone = $normalized !== '' ? $normalized : null;

        return $this;
    }

    public function getAdresse(): ?string
    {
        return $this->adresse;
    }

    public function setAdresse(?string $adresse): static
    {
        $this->adresse = $adresse;

        return $this;
    }

    public function getPhotoUrl(): ?string
    {
        return $this->photoUrl;
    }

    public function setPhotoUrl(?string $photoUrl): static
    {
        $this->photoUrl = $photoUrl;

        return $this;
    }

    public function isConsent(): bool
    {
        return $this->consent;
    }

    public function setConsent(bool $consent): static
    {
        $this->consent = $consent;

        return $this;
    }

    public function getLastLogin(): ?\DateTimeInterface
    {
        return $this->lastLogin;
    }

    public function setLastLogin(?\DateTimeInterface $lastLogin): static
    {
        $this->lastLogin = $lastLogin;

        return $this;
    }

    public function getLastLoginAt(): ?\DateTimeInterface { return $this->lastLogin; }
    public function setLastLoginAt(?\DateTimeInterface $lastLoginAt): static { return $this->setLastLogin($lastLoginAt); }
    public function isBlocked(): bool
    {
        return $this->blocked && ($this->blockedUntil === null || $this->blockedUntil > new \DateTime());
    }
    public function setBlocked(bool $blocked): static { $this->blocked = $blocked; return $this; }
    public function getBlockedUntil(): ?\DateTimeInterface { return $this->blockedUntil; }
    public function setBlockedUntil(?\DateTimeInterface $blockedUntil): static { $this->blockedUntil = $blockedUntil; return $this; }
    public function getFailedLoginAttempts(): int { return $this->failedLoginAttempts; }
    public function setFailedLoginAttempts(int $failedLoginAttempts): static { $this->failedLoginAttempts = max(0, $failedLoginAttempts); return $this; }
    public function incrementFailedLoginAttempts(): static { ++$this->failedLoginAttempts; return $this; }
    public function resetFailedLoginAttempts(): static { $this->failedLoginAttempts = 0; return $this; }
    public function getLastLoginIp(): ?string { return $this->lastLoginIp; }
    public function setLastLoginIp(?string $lastLoginIp): static { $this->lastLoginIp = $lastLoginIp; return $this; }
    public function getLastUserAgent(): ?string { return $this->lastUserAgent; }
    public function setLastUserAgent(?string $lastUserAgent): static { $this->lastUserAgent = $lastUserAgent; return $this; }
    public function getTwoFactorCode(): ?string { return $this->twoFactorCode; }
    public function setTwoFactorCode(?string $twoFactorCode): static { $this->twoFactorCode = $twoFactorCode; return $this; }
    public function getTwoFactorCodeExpiresAt(): ?\DateTimeInterface { return $this->twoFactorCodeExpiresAt; }
    public function setTwoFactorCodeExpiresAt(?\DateTimeInterface $twoFactorCodeExpiresAt): static { $this->twoFactorCodeExpiresAt = $twoFactorCodeExpiresAt; return $this; }
    public function getTwoFactorVerifiedAt(): ?\DateTimeInterface { return $this->twoFactorVerifiedAt; }
    public function setTwoFactorVerifiedAt(?\DateTimeInterface $twoFactorVerifiedAt): static { $this->twoFactorVerifiedAt = $twoFactorVerifiedAt; return $this; }
    public function hasCompletedTwoFactorVerification(): bool { return $this->twoFactorVerifiedAt !== null; }
    public function isAdvancedSecurityEnabled(): bool { return $this->advancedSecurityEnabled; }
    public function setAdvancedSecurityEnabled(bool $advancedSecurityEnabled): static { $this->advancedSecurityEnabled = $advancedSecurityEnabled; return $this; }

    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?\DateTimeInterface $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function isAccountActive(): ?bool
    {
        return $this->accountActive;
    }

    public function setAccountActive(?bool $accountActive): static
    {
        $this->accountActive = $accountActive;

        return $this;
    }

    public function isEmailVerified(): ?bool
    {
        return $this->emailVerified;
    }

    public function setEmailVerified(?bool $emailVerified): static
    {
        $this->emailVerified = $emailVerified;

        return $this;
    }

    public function isVerified(): bool
    {
        return $this->verified;
    }

    public function setVerified(bool $verified): static
    {
        $this->verified = $verified;

        return $this;
    }

    public function getLicenseNumber(): ?string
    {
        return $this->licenseNumber;
    }

    public function setLicenseNumber(?string $licenseNumber): static
    {
        $this->licenseNumber = $licenseNumber;

        return $this;
    }

    public function getSpecialization(): ?string
    {
        return $this->specialization;
    }

    public function setSpecialization(?string $specialization): static
    {
        $this->specialization = $specialization;

        return $this;
    }

    public function getVerificationDocuments(): ?string
    {
        return $this->verificationDocuments;
    }

    public function setVerificationDocuments(?string $verificationDocuments): static
    {
        $this->verificationDocuments = $verificationDocuments;

        return $this;
    }

    public function getFaceDescriptor(): ?array
    {
        return $this->faceDescriptor;
    }

    public function setFaceDescriptor(?array $faceDescriptor): static
    {
        $this->faceDescriptor = $faceDescriptor;
        $this->faceAuthEnabled = $faceDescriptor !== null;
        $this->faceRegisteredAt = $faceDescriptor !== null ? new \DateTime() : null;

        return $this;
    }

    public function isFaceAuthEnabled(): bool
    {
        return $this->faceAuthEnabled && $this->faceDescriptor !== null;
    }

    public function setFaceAuthEnabled(bool $faceAuthEnabled): static
    {
        $this->faceAuthEnabled = $faceAuthEnabled;

        return $this;
    }

    public function getFaceRegisteredAt(): ?\DateTimeInterface
    {
        return $this->faceRegisteredAt;
    }

    public function setFaceRegisteredAt(?\DateTimeInterface $faceRegisteredAt): static
    {
        $this->faceRegisteredAt = $faceRegisteredAt;

        return $this;
    }

    public function getRole(): ?Role
    {
        return $this->role;
    }

    public function setRole(?Role $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function isPractitioner(): bool
    {
        return \in_array($this->role?->getName(), ['PSYCHOLOGUE', 'PSYCHIATRE'], true);
    }

    public function isPharmacist(): bool
    {
        return \in_array($this->role?->getName(), ['PHARMACIST', 'PHARMACIEN'], true);
    }

}
