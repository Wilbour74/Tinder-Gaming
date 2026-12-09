<?php

namespace App\Tests\Form;

use App\Entity\User;
use App\Enum\AgeRange;
use App\Enum\Passion;
use App\Form\UserType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UserTypeTest extends KernelTestCase
{
    public function testAgePreferenceIsARequiredSingleChoice(): void
    {
        self::bootKernel();

        $user = new User($this->createStub(UserPasswordHasherInterface::class));
        $formFactory = static::getContainer()->get(FormFactoryInterface::class);
        $form = $formFactory->create(UserType::class, $user);
        $agePreference = $form->createView()->children['agePreference'];

        self::assertInstanceOf(EnumType::class, $form->get('agePreference')->getConfig()->getType()->getInnerType());
        self::assertTrue($agePreference->vars['required']);
        self::assertTrue($agePreference->vars['expanded']);
        self::assertFalse($agePreference->vars['multiple']);
        self::assertCount(count(AgeRange::cases()), $agePreference->vars['choices']);
    }

    public function testSeriousRelationshipIsOptionalAndPassionsAreMultiple(): void
    {
        self::bootKernel();
        $user = new User($this->createStub(UserPasswordHasherInterface::class));
        $form = self::getContainer()->get(FormFactoryInterface::class)->create(UserType::class, $user);

        self::assertFalse($form->get('seriousRelationship')->isRequired());
        $form->submit(['seriousRelationship' => null, 'passions' => ['sport', 'musique']], false);

        self::assertFalse($user->getSeriousRelationship());
        self::assertSame([Passion::Sport, Passion::Music], $user->getPassions());
    }
}
