<?php

namespace App\Form;

use App\Entity\Role;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;

class AdminUserFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom complet',
            ])
            ->add('email', null, [
                'label' => 'Email',
            ])
            ->add('telephone', TextType::class, [
                'label' => 'Telephone',
                'required' => false,
            ])
            ->add('adresse', TextType::class, [
                'label' => 'Adresse',
                'required' => false,
            ])
            ->add('photoUrl', TextType::class, [
                'label' => 'Photo URL',
                'required' => false,
            ])
            ->add('role', EntityType::class, [
                'class' => Role::class,
                'choice_label' => 'name',
                'placeholder' => 'Choisir un role',
                'label' => 'Role',
                'required' => false,
            ])
            ->add('specialization', TextType::class, [
                'label' => 'Specialisation',
                'required' => false,
            ])
            ->add('licenseNumber', TextType::class, [
                'label' => 'Numero de licence',
                'required' => false,
            ])
            ->add('verificationDocuments', TextType::class, [
                'label' => 'Documents de verification',
                'required' => false,
            ])
            ->add('accountActive', CheckboxType::class, [
                'label' => 'Compte actif',
                'required' => false,
            ])
            ->add('emailVerified', CheckboxType::class, [
                'label' => 'Email verifie',
                'required' => false,
            ])
            ->add('verified', CheckboxType::class, [
                'label' => 'Compte verifie',
                'required' => false,
            ])
            ->add('consent', CheckboxType::class, [
                'label' => 'Consentement',
                'required' => false,
            ])
            ->add('plainPassword', PasswordType::class, [
                'label' => 'Nouveau mot de passe',
                'mapped' => false,
                'required' => $options['require_password'],
                'help' => $options['require_password'] ? null : 'Laisser vide pour conserver le mot de passe actuel.',
                'constraints' => [
                    new Length(min: 8, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caracteres.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'require_password' => false,
        ]);

        $resolver->setAllowedTypes('require_password', 'bool');
    }
}
