<?php

namespace App\Form;

use App\Entity\Prescription;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PrescriptionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('medication', TextType::class, [
                'attr' => ['class' => 'form-control', 'placeholder' => 'Example: Amoxicillin'],
            ])
            ->add('dosage', TextType::class, [
                'attr' => ['class' => 'form-control', 'placeholder' => 'Example: 500mg'],
            ])
            ->add('instructions', TextareaType::class, [
                'attr' => ['class' => 'form-control', 'rows' => 3],
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Prescription::class,
        ]);
    }
}
