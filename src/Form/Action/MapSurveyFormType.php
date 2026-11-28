<?php

namespace App\Form\Action;

use App\Action\Demo\MapSurveyInput;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractType<MapSurveyInput>
 */
final class MapSurveyFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('note', TextareaType::class, [
                'label' => 'demo.map-survey.field.note',
                'constraints' => [
                    new NotBlank(),
                    new Length(max: 1000),
                ],
            ])
            ->add('depth', ChoiceType::class, [
                'label' => 'demo.map-survey.field.depth',
                'choices' => [
                    'quick' => 'quick',
                    'thorough' => 'thorough',
                ],
                // The choice labels are keys of the actions domain, and
                // the form domain below makes the theme translate them
                // there.
                'choice_label' => static fn (string $value): string => 'demo.map-survey.depth.'.$value,
                'expanded' => true,
                'multiple' => false,
                'constraints' => [
                    new NotBlank(),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MapSurveyInput::class,
            'translation_domain' => 'actions',
        ]);
    }
}
