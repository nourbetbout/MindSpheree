<?php

namespace App\Controller;

use App\Form\RegistrationFormType;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\AuditLoggerService;
use App\Service\SecurityNotificationService;

class RegistrationController extends AbstractController
{
    #[Route('/register/check-availability', name: 'app_register_check_availability', methods: ['GET'])]
    public function checkAvailability(Request $request, UserRepository $userRepository): JsonResponse
    {
        $email = mb_strtolower(trim((string) $request->query->get('email')));
        $telephone = trim((string) $request->query->get('telephone'));

        return $this->json([
            'emailExists' => $email !== '' && $userRepository->findOneBy(['email' => $email]) instanceof User,
            'telephoneExists' => $telephone !== '' && $userRepository->findOneBy(['telephone' => $telephone]) instanceof User,
        ]);
    }

    #[Route('/register', name: 'app_register')]
    public function register(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
        UserRepository $userRepository,
        AuditLoggerService $auditLogger,
        SecurityNotificationService $notificationService,
    ): Response {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_dashboard');
        }

        $user = new User();
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $existingEmailUser = $userRepository->findOneBy(['email' => $user->getEmail()]);
            if ($existingEmailUser instanceof User) {
                $form->get('email')->addError(new FormError('Cet email est deja utilise.'));
            }

            if ($user->getTelephone() !== null) {
                $existingPhoneUser = $userRepository->findOneBy(['telephone' => $user->getTelephone()]);
                if ($existingPhoneUser instanceof User) {
                    $form->get('telephone')->addError(new FormError('Ce numero de telephone est deja utilise.'));
                }
            }

            $roleName = $user->getRole()?->getName();
            $requiresProfessionalFields = \in_array($roleName, ['PSYCHOLOGUE', 'PSYCHIATRE', 'PHARMACIST', 'PHARMACIEN'], true);

            if ($requiresProfessionalFields) {
                foreach ([
                    'specialization' => 'La specialisation est obligatoire pour ce role.',
                    'licenseNumber' => 'Le numero de licence est obligatoire pour ce role.',
                ] as $field => $message) {
                    $value = $form->get($field)->getData();

                    if (!\is_string($value) || trim($value) === '') {
                        $form->get($field)->addError(new FormError($message));
                    }
                }

                if (!$form->get('verificationDocumentFile')->getData() instanceof UploadedFile) {
                    $form->get('verificationDocumentFile')->addError(new FormError('Le document de verification est obligatoire pour ce role.'));
                }
            } else {
                $user
                    ->setSpecialization(null)
                    ->setLicenseNumber(null)
                    ->setVerificationDocuments(null)
                    ->setVerified(true);
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile|null $photoFile */
            $photoFile = $form->get('photoFile')->getData();

            if ($photoFile instanceof UploadedFile) {
                $originalName = pathinfo($photoFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeName = $slugger->slug($originalName)->lower();
                $extension = $photoFile->guessExtension() ?: $photoFile->getClientOriginalExtension() ?: 'bin';
                $filename = sprintf('%s-%s.%s', $safeName ?: 'photo', bin2hex(random_bytes(6)), $extension);

                $photoFile->move($this->getParameter('kernel.project_dir').'/public/uploads/profiles', $filename);
                $user->setPhotoUrl('/uploads/profiles/'.$filename);
            }

            /** @var UploadedFile|null $verificationDocumentFile */
            $verificationDocumentFile = $form->get('verificationDocumentFile')->getData();

            if ($verificationDocumentFile instanceof UploadedFile) {
                $originalName = pathinfo($verificationDocumentFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeName = $slugger->slug($originalName)->lower();
                $extension = $verificationDocumentFile->guessExtension() ?: $verificationDocumentFile->getClientOriginalExtension() ?: 'bin';
                $filename = sprintf('%s-%s.%s', $safeName ?: 'document', bin2hex(random_bytes(6)), $extension);

                $verificationDocumentFile->move($this->getParameter('kernel.project_dir').'/public/uploads/verifications', $filename);
                $user->setVerificationDocuments('/uploads/verifications/'.$filename);
            }

            $user->setPassword($passwordHasher->hashPassword($user, (string) $form->get('plainPassword')->getData()));
            $user->setCreatedAt(new \DateTime());
            $user->setAccountActive(true);
            $user->setEmailVerified(false);
            $user->setVerified(!$user->isPractitioner() && !$user->isPharmacist());
            $user->setAdvancedSecurityEnabled(true);

            $entityManager->persist($user);
            $auditLogger->log($user, 'REGISTER', ['self_registration' => true]);
            $entityManager->flush();
            $notificationService->send($user, 'Bienvenue sur MindSphere', 'emails/security/welcome.html.twig');

            $message = $user->isPractitioner() || $user->isPharmacist()
                ? 'Inscription terminee. Votre compte professionnel attend une validation administrateur.'
                : 'Inscription terminee. Vous pouvez maintenant vous connecter.';

            $this->addFlash('success', $message);

            return $this->redirectToRoute('app_login');
        }

        if ($form->isSubmitted() && !$form->isValid()) {
            $this->addFlash('error', 'Le compte n a pas ete cree. Verifiez les champs en erreur puis reessayez.');
        }

        return $this->render('registration/register.html.twig', [
            'registrationForm' => $form->createView(),
        ]);
    }
}
