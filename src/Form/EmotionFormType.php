<?php

namespace App\Form;

use App\Entity\Emotion;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class EmotionFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $scaleChoices = array_combine(range(1, 10), range(1, 10));

        $builder
            ->add('humeur', ChoiceType::class, [
                'label' => 'Humeur (1-10)',
                'choices' => $scaleChoices,
                'placeholder' => 'Choisir',
                'required' => true,
            ])
            ->add('stress', ChoiceType::class, [
                'label' => 'Stress (1=calme, 10=très stressé)',
                'choices' => $scaleChoices,
                'placeholder' => 'Choisir',
                'required' => true,
            ])
            ->add('sommeil', ChoiceType::class, [
                'label' => 'Qualité du sommeil (1-10)',
                'choices' => $scaleChoices,
                'placeholder' => 'Choisir',
                'required' => true,
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Notes / Journal',
                'required' => false,
                'attr' => ['rows' => 4, 'placeholder' => 'Comment vous sentez-vous aujourd\'hui ?'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Emotion::class,
        ]);
    }
}
