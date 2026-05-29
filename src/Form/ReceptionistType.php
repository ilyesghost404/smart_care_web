<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

class ReceptionistType extends AbstractType
{
    private \App\Repository\ServiceRepository $serviceRepository;

    public function __construct(\App\Repository\ServiceRepository $serviceRepository)
    {
        $this->serviceRepository = $serviceRepository;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $services = $this->serviceRepository->findAll();
        $serviceChoices = [];
        foreach ($services as $service) {
            $serviceChoices[$service->getName()] = (string) $service->getId();
        }

        $builder
            ->add('first_name', TextType::class, [
                'label' => 'Prénom',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('last_name', TextType::class, [
                'label' => 'Nom',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('phone', TextType::class, [
                'label' => 'Téléphone',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('serviceId', \Symfony\Component\Form\Extension\Core\Type\ChoiceType::class, [
                'label' => 'Service assigné (Optionnel)',
                'required' => false,
                'choices' => $serviceChoices,
                'placeholder' => '-- Choisir un service --',
                'attr' => ['class' => 'form-control'],
            ]);

        $builder->get('serviceId')->addModelTransformer(new \Symfony\Component\Form\CallbackTransformer(
            function ($id) {
                return $id !== null ? (string) $id : null;
            },
            function ($string) {
                return $string !== null && $string !== '' ? (int) $string : null;
            }
        ));

        $passwordConstraints = [
            new Length([
                'min' => 6,
                'minMessage' => 'Votre mot de passe doit comporter au moins {{ limit }} caractères',
                'max' => 4096,
            ])
        ];

        if ($options['require_password']) {
            $passwordConstraints[] = new NotBlank([
                'message' => 'Veuillez saisir un mot de passe',
            ]);
        }

        $builder->add('plainPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'mapped' => false,
            'required' => $options['require_password'],
            'first_options' => [
                'label' => 'Mot de passe',
                'attr' => ['autocomplete' => 'new-password', 'class' => 'form-control'],
            ],
            'second_options' => [
                'label' => 'Confirmer le mot de passe',
                'attr' => ['autocomplete' => 'new-password', 'class' => 'form-control'],
            ],
            'constraints' => $passwordConstraints,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'require_password' => false,
        ]);
    }
}
