<?php

namespace App\Form;

use App\Entity\Appointment;
use App\Entity\Service;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AppointmentType extends AbstractType
{
    private \App\Repository\UsersRepository $usersRepository;
    private Security $security;

    public function __construct(\App\Repository\UsersRepository $usersRepository, Security $security)
    {
        $this->usersRepository = $usersRepository;
        $this->security = $security;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($this->security->isGranted('ROLE_STAFF')) {
            $builder->add('patient', EntityType::class, [
                'class' => User::class,
                'choice_label' => 'fullName',
                'choices' => $this->usersRepository->findByRole('ROLE_PATIENT'),
                'placeholder' => 'Select a Patient',
                'label' => 'form.label.patient',
                'attr' => ['class' => 'form-control select2'],
            ]);
        }

        $builder->add('doctor', EntityType::class, [
            'class' => User::class,
            'choice_label' => 'fullName',
            'choices' => $this->usersRepository->findByRole('ROLE_DOCTOR'),
            'placeholder' => 'Select a Doctor',
            'label' => 'form.label.doctor',
            'attr' => ['class' => 'form-control select2'],
            'disabled' => $this->security->isGranted('ROLE_DOCTOR') && !$this->security->isGranted('ROLE_ADMIN'),
        ])
            ->add('service', EntityType::class, [
                'class' => Service::class,
                'choice_label' => 'name',
                'placeholder' => 'Select a Service (Optional)',
                'required' => false,
                'label' => 'form.label.service',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('appointmentDate', DateType::class, [
                'widget' => 'single_text',
                'label' => 'form.label.date',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('appointmentTime', TimeType::class, [
                'widget' => 'single_text',
                'label' => 'form.label.time',
                'attr' => ['class' => 'form-control'],
            ]);

        if (!$this->security->isGranted('ROLE_STAFF')) {
            $builder
                ->add('symptoms', TextareaType::class, [
                    'label' => 'form.label.symptoms',
                    'required' => true,
                    'attr' => ['class' => 'form-control', 'rows' => 3, 'placeholder' => 'form.placeholder.symptoms'],
                ]);
        }

        $builder->add('description', TextareaType::class, [
            'label' => 'form.label.notes',
            'required' => false,
            'attr' => ['class' => 'form-control', 'rows' => 2],
        ]);

        if ($options['is_edit']) {
            $builder->add('status', ChoiceType::class, [
                'choices' => Appointment::STATUSES,
                'attr' => ['class' => 'form-control'],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Appointment::class,
            'is_edit' => false,
        ]);
    }
}
