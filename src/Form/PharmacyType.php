<?php

namespace App\Form;

use App\Entity\Pharmacy;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PharmacyType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom de la pharmacie',
                'attr' => ['maxlength' => 120],
            ])
            ->add('address', TextType::class, [
                'label' => 'Adresse',
                'attr' => ['maxlength' => 255],
            ])
            ->add('city', TextType::class, [
                'label' => 'Ville',
                'required' => false,
                'attr' => ['maxlength' => 100, 'placeholder' => 'Exemple: Tunis'],
            ])
            ->add('phone', TelType::class, [
                'label' => 'Telephone',
                'required' => false,
                'attr' => ['maxlength' => 30],
            ])
            ->add('pharmacist', EntityType::class, [
                'class' => User::class,
                'choices' => $options['pharmacists'],
                'choice_label' => static fn (User $user): string => sprintf('%s - %s', $user->getNom(), $user->getEmail()),
                'placeholder' => 'Associer un pharmacien',
                'required' => false,
                'label' => 'Compte pharmacien',
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'Pharmacie active',
                'required' => false,
            ])
            ->add('partner', CheckboxType::class, [
                'label' => 'Pharmacie partenaire',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Pharmacy::class,
            'pharmacists' => [],
        ]);

        $resolver->setAllowedTypes('pharmacists', 'array');
    }
}
