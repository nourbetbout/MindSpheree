<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class AiQuizType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('key', TextType::class, [
                'label' => 'Cle technique',
                'help' => 'Exemple: burnout_screening',
                'attr' => [
                    'maxlength' => 60,
                    'pattern' => '[a-z0-9_]+',
                    'placeholder' => 'exemple: burnout_screening',
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'La cle technique est obligatoire.'),
                    new Assert\Length(max: 60, maxMessage: 'La cle ne doit pas depasser {{ limit }} caracteres.'),
                    new Assert\Regex(
                        pattern: '/^[a-z0-9_]+$/',
                        message: 'Utilisez seulement des minuscules, chiffres et underscores.'
                    ),
                ],
            ])
            ->add('label', TextType::class, [
                'label' => 'Titre du quiz',
                'attr' => [
                    'maxlength' => 120,
                    'placeholder' => 'Exemple: Epuisement professionnel',
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'Le titre du quiz est obligatoire.'),
                    new Assert\Length(
                        min: 4,
                        max: 120,
                        minMessage: 'Le titre doit contenir au moins {{ limit }} caracteres.',
                        maxMessage: 'Le titre ne doit pas depasser {{ limit }} caracteres.'
                    ),
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => true,
                'attr' => [
                    'rows' => 3,
                    'maxlength' => 280,
                    'placeholder' => 'Expliquez ce que le quiz aide a reperer, sans poser de diagnostic.',
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'La description est obligatoire.'),
                    new Assert\Length(
                        min: 20,
                        max: 280,
                        minMessage: 'La description doit contenir au moins {{ limit }} caracteres.',
                        maxMessage: 'La description ne doit pas depasser {{ limit }} caracteres.'
                    ),
                ],
            ])
            ->add('scoring_profile', ChoiceType::class, [
                'label' => 'Profil de scoring',
                'choices' => [
                    'Generique' => 'generic',
                    'Stress / anxiete' => 'stress',
                    'Sommeil / recuperation' => 'sleep',
                    'Humeur / vie sociale' => 'mood',
                    'Humeur & motivation' => 'mood_18',
                    'Stress & anxiete' => 'stress_21',
                    'Sommeil & fatigue' => 'sleep_15',
                    'Epuisement professionnel' => 'burnout_18',
                    'Regulation emotionnelle' => 'emotion_15',
                    'Situation urgente' => 'urgent',
                ],
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'Quiz actif',
                'required' => false,
            ])
            ->add('questions_json', TextareaType::class, [
                'label' => 'Questions',
                'mapped' => false,
                'attr' => [
                    'rows' => 18,
                    'spellcheck' => 'false',
                    'class' => 'json-editor is-hidden-json',
                ],
                'help' => 'Les questions sont gerees via l editeur visuel ci-dessous.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
        ]);
    }
}
