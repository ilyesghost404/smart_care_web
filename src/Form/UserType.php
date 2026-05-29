<?php

namespace App\Form;

use App\Entity\User;
use App\Entity\Service;
use App\Repository\UsersRepository;
use App\Repository\ServiceRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

class UserType extends AbstractType
{
    private UsersRepository $usersRepository;
    private ServiceRepository $serviceRepository;

    public function __construct(UsersRepository $usersRepository, ServiceRepository $serviceRepository)
    {
        $this->usersRepository = $usersRepository;
        $this->serviceRepository = $serviceRepository;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('first_name', TextType::class, [
                'label' => 'First Name',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('last_name', TextType::class, [
                'label' => 'Last Name',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('phone', TextType::class, [
                'label' => 'Phone',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('roles', ChoiceType::class, [
                'choices'  => [
                    'Patient' => 'ROLE_PATIENT',
                    'Médecin' => 'ROLE_DOCTOR',
                    'Réceptionniste' => 'ROLE_RECEPTIONIST',
                    'Administrateur' => 'ROLE_ADMIN',
                ],
                'multiple' => true,
                'expanded' => false,
                'attr' => ['class' => 'form-control select2'],
            ])
            ->add('assignedDoctor', \Symfony\Bridge\Doctrine\Form\Type\EntityType::class, [
                'class' => User::class,
                'choice_label' => 'fullName',
                'choices' => $this->usersRepository->findByRole('ROLE_DOCTOR'),
                'placeholder' => 'No assigned doctor',
                'required' => false,
                'attr' => ['class' => 'form-control select2'],
                'label' => 'Direct assigned Doctor (Messaging)',
                'row_attr' => ['id' => 'assigned-doctor-container'],
            ]);

        // Fetch the current service object if the user has a serviceId set (for pre-filling on edit)
        $user = $options['data'] ?? null;
        $currentService = null;
        if ($user instanceof User && $user->getServiceId()) {
            $currentService = $this->serviceRepository->find($user->getServiceId());
        }

        $builder->add('serviceSelection', \Symfony\Bridge\Doctrine\Form\Type\EntityType::class, [
            'class' => Service::class,
            'choice_label' => 'name',
            'label' => 'Department/Service (Required for Doctors to show in Java)',
            'placeholder' => 'Select department...',
            'mapped' => false,
            'required' => false,
            'data' => $currentService,
            'attr' => ['class' => 'form-control select2'],
            'help' => 'Link this user to a specific medical service.'
        ]);

        // Add password field only on creation or if requested
        if ($options['require_password']) {
            $builder->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'first_options'  => ['label' => 'Password', 'attr' => ['class' => 'form-control']],
                'second_options' => ['label' => 'Repeat Password', 'attr' => ['class' => 'form-control']],
                'constraints' => [
                    new NotBlank([
                        'message' => 'Please enter a password',
                    ]),
                    new Length([
                        'min' => 6,
                        'minMessage' => 'Your password should be at least {{ limit }} characters',
                        'max' => 4096,
                    ]),
                ],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'require_password' => false,
        ]);
    }
}
