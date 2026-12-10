<?php

namespace App\Form;

use App\Entity\Subscription;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use App\Enum\AgeRange;
use App\Enum\Passion;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class UserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('username', TextType::class)
            ->add('description', TextareaType::class, [
                'attr' => ['rows' => 5],
            ])
            ->add('seriousRelationship', CheckboxType::class, ['required' => false])
            ->add('passions', EnumType::class, [
                'class' => Passion::class,
                'choice_label' => static fn (Passion $passion): string => $passion->label(),
                'label' => 'Mes passions',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ])
            ->add('password', PasswordType::class, [
                'mapped' => false,
                'required' => $options['state'] === 'create',
            ])
            ->add('gender', ChoiceType::class, [
                'choices' => User::GENDER_CHOICES,
                'label' => 'Mon genre',
                'placeholder' => 'Choisir votre genre',
            ])
            ->add('preferences', ChoiceType::class, [
                'choices' => User::GENDER_CHOICES,
                'label' => 'Je souhaite rencontrer',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ])
            ->add('agePreference', EnumType::class, [
                'class' => AgeRange::class,
                'choice_label' => static fn (AgeRange $ageRange): string => match ($ageRange) {
                    AgeRange::EighteenToTwentyFour => '18–24 ans',
                    AgeRange::TwentyFiveToThirtyFour => '25–34 ans',
                    AgeRange::ThirtyFiveToFortyFour => '35–44 ans',
                    AgeRange::FortyFiveAndOver => '45 ans et plus',
                },
                'label' => 'Tranche d’âge recherchée',
                'expanded' => true,
                'required' => true,
            ]);

        if ($options['state'] === 'admin') {
            $builder->add('subscription', EntityType::class, [
                'class' => Subscription::class,
                'choice_label' => 'plan',
                'label' => 'Abonnement',
            ]);
        }

        if ($options['state'] !== 'update') {
            $builder->add('birthdate', DateType::class);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'state' => 'create',
        ]);
        $resolver->setAllowedValues('state', ['create', 'update', 'admin']);
    }
}
