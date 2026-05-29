<?php

namespace App\Form;

use App\Entity\PatientRecord;
use App\Entity\User;
use App\Repository\UsersRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PatientRecordType extends AbstractType
{
    private UsersRepository $usersRepository;

    public function __construct(UsersRepository $usersRepository)
    {
        $this->usersRepository = $usersRepository;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $users = $this->usersRepository->findAll();
        $patientUsers = array_filter($users, function(User $u) use ($options) {
            if (!$u->hasRole('ROLE_PATIENT')) return false;

            // If editing, allow the currently assigned user to remain in the select list
            if ($options['is_edit'] && $options['data'] && $options['data']->getUser() === $u) {
                return true;
            }
            // Otherwise only show users that do NOT already have a patient record
            return $u->getPatientRecord() === null;
        });

        $builder
            ->add('user', EntityType::class, [
                'class' => User::class,
                'choice_label' => 'fullName',
                'placeholder' => 'Select a User',
                'choices' => $patientUsers,
                'attr' => ['class' => 'form-control'],
                'disabled' => $options['is_edit'],
            ])
            ->add('address', TextareaType::class, [
                'label' => 'Address',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('emergencyContact', TextType::class, [
                'label' => 'Emergency Contact',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('dateOfBirth', DateType::class, [
                'widget' => 'single_text',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('bloodType', TextType::class, [
                'label' => 'Blood Type',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('allergies', TextareaType::class, [
                'label' => 'Allergies',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PatientRecord::class,
            'is_edit' => false,
        ]);
    }
}
