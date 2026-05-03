<?php

namespace App\Form;

use App\Entity\RendezVous;
use App\Entity\User;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class RendezVousFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('medecin', EntityType::class, [
                'class' => User::class,
                'choice_label' => 'nom',
                'label' => 'Choisir un praticien',
                'placeholder' => 'Selectionnez un praticien',
                'required' => true,
                'constraints' => [
                    new Assert\NotNull(['message' => 'Veuillez choisir un praticien.']),
                ],
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('u')
                        ->innerJoin('u.role', 'r')
                        ->where('r.name IN (:roles)')
                        ->andWhere('u.verified = :verified')
                        ->setParameter('roles', ['PSYCHOLOGUE', 'PSYCHIATRE'])
                        ->setParameter('verified', true)
                        ->orderBy('u.nom', 'ASC');
                },
            ])
            ->add('date', DateTimeType::class, [
                'label' => 'Date et heure',
                'widget' => 'single_text',
                'required' => true,
                'attr' => ['min' => (new \DateTime('+30 minutes'))->format('Y-m-d\TH:i')],
                'constraints' => [
                    new Assert\NotNull(['message' => 'Veuillez choisir une date.']),
                    new Assert\GreaterThan([
                        'value' => 'now',
                        'message' => 'La date du rendez-vous doit etre dans le futur.',
                    ]),
                ],
            ])
            ->add('motif', TextareaType::class, [
                'label' => 'Motif de la consultation',
                'required' => true,
                'attr' => ['rows' => 4],
                'constraints' => [
                    new Assert\NotBlank(['message' => 'Veuillez indiquer le motif de consultation.']),
                    new Assert\Length([
                        'min' => 3,
                        'max' => 500,
                        'minMessage' => 'Le motif doit contenir au moins 3 caracteres.',
                        'maxMessage' => 'Le motif ne peut pas depasser 500 caracteres.',
                    ]),
                ],
            ])
            ->add('type', ChoiceType::class, [
                'label' => 'Type de consultation',
                'choices' => [
                    'En presentiel' => 'presentiel',
                    'En ligne' => 'online',
                ],
                'required' => true,
                'expanded' => true,
                'multiple' => false,
                'data' => 'presentiel',
                'constraints' => [
                    new Assert\NotNull(['message' => 'Veuillez choisir le type de consultation.']),
                    new Assert\Choice([
                        'choices' => ['presentiel', 'online'],
                        'message' => 'Le type de consultation est invalide.',
                    ]),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RendezVous::class,
        ]);
    }
}
