<?php

namespace App\DataFixtures;

use App\Entity\Photo;
use App\Entity\Subscription;
use App\Entity\User;
use App\Enum\AgeRange;
use App\Enum\Gender;
use App\Enum\GenderPreference;
use App\Enum\Passion;
use App\Enum\Subscription as SeedPlan;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use RuntimeException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public function __construct(
        private UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create();
        $uploadDirectory = __DIR__ . '/../../public/uploads/profiles';

        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0775, true) && !is_dir($uploadDirectory)) {
            throw new RuntimeException(sprintf('Unable to create the upload directory "%s".', $uploadDirectory));
        }

        $subscriptions = $manager->getRepository(Subscription::class);
        $offers = [];
        foreach (SeedPlan::cases() as $plan) {
            $subscription = $subscriptions->findOneBy(['plan' => $plan->value])
                ?? new Subscription($plan->value, $plan->dailyViewLimit(), $plan->priceInCents());
            $manager->persist($subscription);
            $offers[$plan->value] = $subscription;
        }

        for ($userIndex = 1; $userIndex <= 500; ++$userIndex) {
            $user = new User($this->passwordHasher);
            $user->setSubscription($offers[SeedPlan::Free->value]);
            $user->setUsername($faker->unique()->userName());
            $user->setPassword('password');
            $user->setRoles(['ROLE_USER']);
            $user->setDescription($faker->text(200));
            $user->setSeriousRelationship($faker->boolean());
            $user->setPassions($faker->randomElements(Passion::cases(), $faker->numberBetween(1, 3)));
            $user->setBirthdate($faker->dateTimeBetween('-50 years', '-18 years'));
            $user->setGender($faker->randomElement(Gender::cases())->value);
            $user->setPreferences($faker->randomElements(
                array_map(static fn (GenderPreference $preference): string => $preference->value, GenderPreference::cases()),
                $faker->numberBetween(1, count(GenderPreference::cases())),
            ));
            $user->setAgePreference($faker->randomElement(AgeRange::cases()));
            $manager->persist($user);

            for ($photoIndex = 1; $photoIndex <= 2; ++$photoIndex) {
                $photoUserIndex = (($userIndex - 1) % 100) + 1;
                $fileName = sprintf('user-%s-photo-%s.jpg', $photoUserIndex, $photoIndex);
                $path = $uploadDirectory . '/' . $fileName;
                if (!is_file($path)) {
                    $url = sprintf('https://picsum.photos/seed/%s-%s/640/480', $photoUserIndex, $photoIndex);
                    $image = file_get_contents($url, false, stream_context_create([
                        'http' => [
                            'timeout' => 20,
                            'user_agent' => 'Tinder-Gaming fixture photo downloader',
                        ],
                    ]));

                    if (false === $image) {
                        throw new RuntimeException(sprintf('Unable to download fixture photo from "%s".', $url));
                    }

                    if (false === file_put_contents($path, $image)) {
                        throw new RuntimeException(sprintf('Unable to write photo file "%s".', $path));
                    }
                }

                $photo = new Photo();
                $photo->setPath('uploads/profiles/' . $fileName);
                $user->addPhoto($photo);
                $manager->persist($photo);
            }
        }

        $manager->flush();
    }
}
