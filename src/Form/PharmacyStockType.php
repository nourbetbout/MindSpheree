<?php

namespace App\Form;

use App\Entity\Pharmacy;
use App\Entity\PharmacyStock;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PharmacyStockType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('pharmacy', EntityType::class, [
                'class' => Pharmacy::class,
                'choices' => $options['pharmacies'],
                'choice_label' => 'name',
                'label' => 'Pharmacie',
                'placeholder' => 'Choisir une pharmacie',
            ])
            ->add('medicationName', TextType::class, [
                'label' => 'Medicament',
                'attr' => ['maxlength' => 160, 'placeholder' => 'Exemple: Sertraline'],
            ])
            ->add('dosage', TextType::class, [
                'label' => 'Dosage',
                'required' => false,
                'attr' => ['maxlength' => 60, 'placeholder' => 'Exemple: 50 mg'],
            ])
            ->add('quantity', NumberType::class, [
                'label' => 'Quantite disponible',
                'html5' => true,
                'attr' => ['min' => 0, 'max' => 100000],
            ])
            ->add('price', MoneyType::class, [
                'label' => 'Prix indicatif',
                'currency' => 'TND',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PharmacyStock::class]);
        $resolver->setDefault('pharmacies', []);
        $resolver->setAllowedTypes('pharmacies', 'array');
    }
}
