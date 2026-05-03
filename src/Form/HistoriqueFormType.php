<?php

namespace App\Form;

use App\Entity\Historique;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class HistoriqueFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('typeActivite', ChoiceType::class, [
                'label' => 'Type d\'activité',
                'choices' => [
                    'Méditation' => 'Méditation',
                    'Exercice physique' => 'Exercice physique',
                    'Lecture' => 'Lecture',
                    'Respiration' => 'Respiration',
                    'Quiz Émotionnel' => 'Quiz Émotionnel',
                    'Consultation' => 'Consultation',
                    'Autre' => 'Autre',
                ],
                'placeholder' => 'Choisir une activité',
            ])
            ->add('resultat', TextareaType::class, [
                'label' => 'Résultat / Description',
                'required' => false,
                'attr' => ['rows' => 3, 'placeholder' => 'Décrivez le résultat ou le déroulement...'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Historique::class,
        ]);
    }
}
