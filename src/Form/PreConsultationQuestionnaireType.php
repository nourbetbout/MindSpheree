<?php

namespace App\Form;

use App\Entity\ReponsesUser;
use App\Service\AiQuizCatalog;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\RangeType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PreConsultationQuestionnaireType extends AbstractType
{
    public function __construct(
        private readonly AiQuizCatalog $quizCatalog,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('questionnaireId', ChoiceType::class, [
                'label' => 'Choisissez le theme de quiz',
                'choices' => $this->quizCatalog->choices(),
                'placeholder' => 'Selectionnez un theme',
                'required' => true,
            ])
            ->add('reponses', FormType::class, [
                'compound' => true,
                'data_class' => null,
                'empty_data' => [],
            ]);

        $responses = $builder->get('reponses');

        foreach ($this->quizCatalog->all() as $quiz) {
            foreach ($quiz['questions'] as $question) {
                $fieldName = (string) $question['key'];

                if ($responses->has($fieldName)) {
                    continue;
                }

                $type = (string) $question['type'];
                $fieldOptions = [
                    'label' => (string) $question['label'],
                    'required' => false,
                    'help' => $question['help'] ?: null,
                ];

                if ($type === 'choice') {
                    $choices = [];
                    foreach ($question['choices'] ?? [] as $choice) {
                        $choices[(string) $choice['label']] = $choice['value'];
                    }

                    $responses->add($fieldName, ChoiceType::class, $fieldOptions + [
                        'choices' => $choices,
                        'expanded' => true,
                        'multiple' => false,
                        'placeholder' => false,
                    ]);
                    continue;
                }

                if ($type === 'range') {
                    $responses->add($fieldName, RangeType::class, $fieldOptions + [
                        'attr' => [
                            'min' => (int) ($question['min'] ?? 1),
                            'max' => (int) ($question['max'] ?? 10),
                            'class' => 'range-slider',
                        ],
                    ]);
                    continue;
                }

                $responses->add($fieldName, TextareaType::class, $fieldOptions + [
                    'attr' => [
                        'rows' => 4,
                        'placeholder' => (string) ($question['placeholder'] ?? ''),
                    ],
                ]);
            }
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ReponsesUser::class,
        ]);
    }
}
