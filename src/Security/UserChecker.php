<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof User) {
            return;
        }

        if ($user->isPractitioner() && !$user->isVerified()) {
            throw new CustomUserMessageAccountStatusException('Votre compte praticien n\'est pas encore valide.');
        }

        if ($user->isPharmacist() && !$user->isVerified()) {
            throw new CustomUserMessageAccountStatusException('Votre compte pharmacien n\'est pas encore valide.');
        }

        if ($user->isBlocked()) {
            throw new CustomUserMessageAccountStatusException('Votre compte est temporairement bloque. Reessayez plus tard.');
        }
    }

    public function checkPostAuth(UserInterface $user): void
    {
    }
}
