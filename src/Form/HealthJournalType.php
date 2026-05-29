<?php

namespace App\Form;

use App\Entity\HealthJournal;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class HealthJournalType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('entryDate', DateType::class, [
                'widget' => 'single_text',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('temperature', NumberType::class, [
                'attr' => ['class' => 'form-control', 'step' => '0.1', 'placeholder' => '36.6'],
                'required' => false,
            ])
            ->add('mood', ChoiceType::class, [
                'choices' => [
                    '😊 Great' => 'great',
                    '🙂 Good' => 'good',
                    '😐 Neutral' => 'neutral',
                    '😔 Low' => 'low',
                    '😫 Very Low' => 'very_low',
                ],
                'attr' => ['class' => 'form-control'],
            ])
            ->add('symptoms', TextareaType::class, [
                'attr' => ['class' => 'form-control', 'rows' => 3, 'placeholder' => 'Any symptoms you are feeling?'],
                'required' => false,
            ])
            ->add('notes', TextareaType::class, [
                'attr' => ['class' => 'form-control', 'rows' => 3, 'placeholder' => 'Additional notes...'],
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => HealthJournal::class,
        ]);
    }
}
