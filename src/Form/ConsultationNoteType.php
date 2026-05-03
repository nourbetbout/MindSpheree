<?php

namespace App\Form;

use App\Entity\Consultation;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class ConsultationNoteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('statut', ChoiceType::class, [
                'label' => 'Statut',
                'choices' => [
                    'Planifiee' => 'PLANIFIEE',
                    'En cours' => 'EN_COURS',
                    'Terminee' => 'TERMINEE',
                    'Annulee' => 'ANNULEE',
                ],
                'constraints' => [
                    new Assert\NotNull(['message' => 'Le statut est obligatoire.']),
                    new Assert\Choice([
                        'choices' => ['PLANIFIEE', 'EN_COURS', 'TERMINEE', 'ANNULEE'],
                        'message' => 'Le statut selectionne est invalide.',
                    ]),
                ],
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Notes de consultation',
                'required' => false,
                'attr' => ['rows' => 6],
                'constraints' => [
                    new Assert\Length([
                        'max' => 3000,
                        'maxMessage' => 'Les notes ne peuvent pas depasser 3000 caracteres.',
                    ]),
                ],
            ])
            ->add('recommandations', TextareaType::class, [
                'label' => 'Recommandations',
                'required' => false,
                'attr' => ['rows' => 4],
                'constraints' => [
                    new Assert\Length([
                        'max' => 2000,
                        'maxMessage' => 'Les recommandations ne peuvent pas depasser 2000 caracteres.',
                    ]),
                ],
            ])
            ->add('duree', IntegerType::class, [
                'label' => 'Duree (minutes)',
                'required' => false,
                'attr' => ['min' => 15, 'max' => 180],
                'constraints' => [
                    new Assert\Range([
                        'min' => 15,
                        'max' => 180,
                        'notInRangeMessage' => 'La duree doit etre entre 15 et 180 minutes.',
                    ]),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Consultation::class,
        ]);
    }
}
