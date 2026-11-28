<?php

namespace App\Form\Action;

use App\Action\Demo\SystemCheckInput;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractType<SystemCheckInput>
 */
final class SystemCheckFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('scope', TextType::class, [
                'label' => 'demo.system-check.field.scope',
                'constraints' => [
                    new NotBlank(),
                    new Length(max: 100),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SystemCheckInput::class,
            'translation_domain' => 'actions',
        ]);
    }
}
