<?php

namespace App\Form;

use App\Entity\Role;
use App\Entity\User;
use App\Repository\RoleRepository;
use Gregwar\CaptchaBundle\Type\CaptchaType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

class RegistrationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom complet',
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'attr' => [
                    'autocomplete' => 'email',
                    'placeholder' => 'exemple@domaine.com',
                ],
                'constraints' => [
                    new NotBlank(message: 'L email est obligatoire.'),
                    new Email(mode: 'strict', message: 'Veuillez saisir une adresse email valide.'),
                ],
            ])
            ->add('telephone', TextType::class, [
                'label' => 'Telephone',
                'required' => false,
                'attr' => [
                    'autocomplete' => 'tel',
                    'placeholder' => '+216 12 345 678',
                ],
                'help' => 'Si vous renseignez un telephone, il doit etre unique.',
                'constraints' => [
                    new Regex(
                        pattern: '/^(\\+?[0-9][0-9\\s\\-]{7,19})$/',
                        message: 'Veuillez saisir un numero de telephone valide.',
                    ),
                ],
            ])
            ->add('adresse', TextType::class, [
                'label' => 'Adresse',
                'required' => false,
            ])
            ->add('photoFile', FileType::class, [
                'label' => 'Photo de profil',
                'mapped' => false,
                'required' => false,
                'help' => 'Ajoutez une image JPG, PNG ou WEBP.',
                'attr' => ['accept' => 'image/*'],
                'constraints' => [
                    new File(
                        maxSize: '4M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                        mimeTypesMessage: 'Veuillez choisir une image JPG, PNG ou WEBP.',
                    ),
                ],
            ])
            ->add('role', EntityType::class, [
                'class' => Role::class,
                'choice_label' => fn (Role $role) => $role->getName() === 'PHARMACIST' ? 'PHARMACIEN' : $role->getName(),
                'choice_attr' => static fn (Role $role): array => [
                    'data-role-name' => $role->getName() === 'PHARMACIST' ? 'PHARMACIEN' : $role->getName(),
                ],
                'query_builder' => fn (RoleRepository $roleRepository) => $roleRepository
                    ->createQueryBuilder('r')
                    ->andWhere('r.name != :admin')
                    ->setParameter('admin', 'ADMIN')
                    ->orderBy('r.name', 'ASC'),
                'placeholder' => 'Choisir un role',
                'label' => 'Role',
            ])
            ->add('specialization', TextType::class, [
                'label' => 'Specialisation',
                'required' => false,
                'row_attr' => ['class' => 'practitioner-only is-hidden'],
            ])
            ->add('licenseNumber', TextType::class, [
                'label' => 'Numero de licence',
                'required' => false,
                'row_attr' => ['class' => 'practitioner-only is-hidden'],
            ])
            ->add('verificationDocumentFile', FileType::class, [
                'label' => 'Document de verification',
                'mapped' => false,
                'required' => false,
                'help' => 'Ajoutez une image JPG, PNG ou WEBP de votre justificatif.',
                'row_attr' => ['class' => 'practitioner-only is-hidden'],
                'attr' => ['accept' => 'image/*'],
                'constraints' => [
                    new File(
                        maxSize: '4M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                        mimeTypesMessage: 'Veuillez choisir une image JPG, PNG ou WEBP.',
                    ),
                ],
            ])
            ->add('plainPassword', PasswordType::class, [
                'label' => 'Mot de passe',
                'attr' => [
                    'autocomplete' => 'new-password',
                    'placeholder' => 'Au moins 8 caracteres, avec majuscule, minuscule, chiffre et symbole',
                ],
                'help' => 'Le mot de passe doit contenir au moins 8 caracteres, avec une majuscule, une minuscule, un chiffre et un caractere special.',
                'mapped' => false,
                'constraints' => [
                    new NotBlank(message: 'Le mot de passe est obligatoire.'),
                    new Length(min: 8, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caracteres.'),
                    new Regex(
                        pattern: '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\\d)(?=.*[^A-Za-z\\d]).{8,}$/',
                        message: 'Le mot de passe doit contenir une majuscule, une minuscule, un chiffre et un caractere special.',
                    ),
                ],
            ])
            ->add('consent', CheckboxType::class, [
                'label' => 'J accepte la collecte et le traitement des donnees necessaires.',
                'constraints' => [
                    new IsTrue(message: 'Le consentement est obligatoire.'),
                ],
            ])
            ->add('captcha', CaptchaType::class, [
                'label' => 'Verification captcha',
                'width' => 180,
                'height' => 48,
                'length' => 5,
                'invalid_message' => 'Le code captcha est incorrect.',
                'attr' => [
                    'autocomplete' => 'off',
                    'placeholder' => 'Recopiez le code affiche',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}
