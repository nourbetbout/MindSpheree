<?php

namespace App\Form;

use App\Entity\Prescription;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PrescriptionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('patient', EntityType::class, [
                'class' => User::class,
                'choices' => $options['patients'],
                'choice_label' => static fn (User $user): string => sprintf('%s - %s', $user->getNom(), $user->getEmail()),
                'placeholder' => 'Choisir un citoyen',
                'label' => 'Citoyen',
            ])
            ->add('diagnosticContext', TextType::class, [
                'label' => 'Contexte clinique court',
                'required' => false,
                'attr' => ['maxlength' => 80, 'placeholder' => 'Exemple: anxiete, sommeil, suivi post-consultation'],
            ])
            ->add('content', TextareaType::class, [
                'label' => 'Medicaments, dosage et duree',
                'attr' => [
                    'rows' => 10,
                    'maxlength' => 5000,
                    'placeholder' => "Exemple:\nSertraline 50 mg - 1 comprime le matin pendant 30 jours\nMagnesium - 1 sachet le soir",
                ],
            ])
            ->add('instructions', TextareaType::class, [
                'label' => 'Instructions au patient',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'maxlength' => 2000,
                    'placeholder' => 'Instructions pratiques sans ajouter de conseil medical non prescrit.',
                ],
            ])
            ->add('expiresAt', DateType::class, [
                'label' => 'Valable jusqu au',
                'widget' => 'single_text',
                'required' => false,
            ])
            ->add('status', ChoiceType::class, [
                'label' => 'Statut',
                'choices' => [
                    'Envoyee au patient' => Prescription::STATUS_SENT_TO_PATIENT,
                    'Creee' => Prescription::STATUS_PRESCRIPTION_CREATED,
                    'Annulee' => Prescription::STATUS_CANCELLED,
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Prescription::class,
            'patients' => [],
        ]);

        $resolver->setAllowedTypes('patients', 'array');
    }
}
