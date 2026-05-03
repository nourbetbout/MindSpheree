<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

class ProfileFormType extends AbstractType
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
            ->add('photoFile', FileType::class, [
                'label' => 'Photo de profil',
                'mapped' => false,
                'required' => false,
                'help' => 'Ajoutez une image JPG, PNG ou WEBP.',
                'constraints' => [
                    new File(
                        maxSize: '4M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                        mimeTypesMessage: 'Veuillez choisir une image JPG, PNG ou WEBP.',
                    ),
                ],
            ])
            ->add('consent', CheckboxType::class, [
                'label' => 'Consentement actif',
                'required' => false,
            ]);

        if ($options['show_practitioner_fields']) {
            $builder
                ->add('specialization', TextType::class, [
                    'label' => 'Specialisation',
                    'required' => false,
                ])
                ->add('licenseNumber', TextType::class, [
                    'label' => 'Numero de licence',
                    'required' => false,
                ])
                ->add('verificationDocumentFile', FileType::class, [
                    'label' => 'Document de verification',
                    'mapped' => false,
                    'required' => false,
                    'help' => 'Ajoutez une image JPG, PNG ou WEBP de votre justificatif.',
                    'constraints' => [
                        new File(
                            maxSize: '4M',
                            mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                            mimeTypesMessage: 'Veuillez choisir une image JPG, PNG ou WEBP.',
                        ),
                    ],
                ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'show_practitioner_fields' => false,
        ]);
    }
}
