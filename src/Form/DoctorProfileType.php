<?php

namespace App\Form;

use App\Entity\DoctorProfile;
use App\Entity\Service;
use App\Entity\User;
use App\Repository\UsersRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class DoctorProfileType extends AbstractType
{
    private UsersRepository $usersRepository;

    public function __construct(UsersRepository $usersRepository)
    {
        $this->usersRepository = $usersRepository;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $users = $this->usersRepository->findAll();
        $doctorUsers = array_filter($users, function(User $u) use ($options) {
            if (!$u->hasRole('ROLE_DOCTOR')) return false;
            
            // If editing, allow the currently assigned user to remain in the select list
            if ($options['is_edit'] && $options['data'] && $options['data']->getUser() === $u) {
                return true;
            }
            // Otherwise only show users that do NOT already have a doctor profile
            return $u->getDoctorProfile() === null;
        });

        $builder
            ->add('user', EntityType::class, [
                'class' => User::class,
                'choice_label' => 'fullName',
                'placeholder' => 'Select a User',
                'choices' => $doctorUsers,
                'attr' => ['class' => 'form-control'],
                'disabled' => $options['is_edit'], 
            ])
            ->add('specialization', TextType::class, [
                'label' => 'Specialization',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('licenseNumber', TextType::class, [
                'label' => 'License Number',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('services', EntityType::class, [
                'class' => Service::class,
                'multiple' => true,
                'expanded' => false,
                'choice_label' => 'name',
                'label' => 'Offered Services',
                'attr' => ['class' => 'form-control select2'],
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => DoctorProfile::class,
            'is_edit' => false,
        ]);
    }
}
