<?php

namespace App\Form;

use App\Entity\ForumCategory;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SearchPostType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('keyword', SearchType::class, [
                'label' => 'Mot-clé',
                'required' => false,
                'attr' => ['placeholder' => 'Rechercher…'],
            ])
            ->add('category', EntityType::class, [
                'class' => ForumCategory::class,
                'choice_label' => 'title',
                'label' => 'Catégorie',
                'required' => false,
                'placeholder' => 'Toutes les catégories',
            ])
            ->add('sort', ChoiceType::class, [
                'label' => 'Trier par',
                'choices' => [
                    'Les plus récents' => 'recent',
                    'Les plus populaires' => 'top',
                ],
                'required' => true,
                'data' => 'recent',
            ]);
    }

   public function configureOptions(OptionsResolver $resolver): void
{
    $resolver->setDefaults([
        'method' => 'GET',
        'csrf_protection' => false,
    ]);
}
}