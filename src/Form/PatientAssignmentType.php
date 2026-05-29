<?php

namespace App\Form;

use App\Entity\DoctorProfile;
use App\Entity\PatientRecord;
use App\Entity\Service;
use App\Entity\User;
use App\Repository\DoctorProfileRepository;
use App\Repository\UsersRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PatientAssignmentType extends AbstractType
{
    private UsersRepository $usersRepository;
    private DoctorProfileRepository $doctorProfileRepository;

    public function __construct(UsersRepository $usersRepository, DoctorProfileRepository $doctorProfileRepository)
    {
        $this->usersRepository = $usersRepository;
        $this->doctorProfileRepository = $doctorProfileRepository;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Get all patients to enable total system assignment flexibility
        $availablePatients = $this->usersRepository->findByRole('ROLE_PATIENT');

        // Get all doctors
        $doctors = $this->doctorProfileRepository->findAll();

        $builder
            ->add('patient', EntityType::class, [
                'class' => User::class,
                'choice_label' => 'fullName',
                'placeholder' => 'Sélectionnez un patient',
                'choices' => $availablePatients,
                'attr' => ['class' => 'form-control'],
                'label' => 'Patient',
                'required' => true,
            ])
            ->add('doctor', EntityType::class, [
                'class' => DoctorProfile::class,
                'choice_label' => fn(DoctorProfile $doc) => $doc->getUser()->getFullName() . ' (' . $doc->getSpecialization() . ')',
                'placeholder' => 'Sélectionnez un médecin',
                'choices' => $doctors,
                'attr' => ['class' => 'form-control'],
                'label' => 'Médecin',
                'required' => true,
            ])
            ->add('service', EntityType::class, [
                'class' => Service::class,
                'choice_label' => 'name',
                'placeholder' => 'Sélectionnez un service',
                'attr' => ['class' => 'form-control'],
                'label' => 'Service',
                'required' => false,
            ])
            ->add('submit', SubmitType::class, [
                'label' => 'Affecter le patient',
                'attr' => ['class' => 'btn btn-primary'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
        ]);
    }
}
