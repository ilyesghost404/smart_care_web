<?php

namespace App\Form;

use App\Entity\DoctorProfile;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AssignServiceToDoctorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('doctors', EntityType::class, [
                'class' => DoctorProfile::class,
                'multiple' => true,
                'expanded' => false,
                'choice_label' => function(DoctorProfile $doctor) {
                    return $doctor->getUser() ? $doctor->getUser()->getFullName() : 'Unknown Doctor';
                },
                'label' => 'Assign to Doctors',
                'attr' => ['class' => 'form-control select2'],
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            // This form doesn't map directly to an entity as it updates many doctors
            'data_class' => null,
        ]);
    }
}
