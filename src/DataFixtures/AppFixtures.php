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
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AppFixtures extends Fixture
{
    public function __construct(
        private UserPasswordHasherInterface $passwordHasher,
        private HttpClientInterface $httpClient,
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

        $portraitIndexes = ['men' => 0, 'women' => 0];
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
            $gender = $faker->randomElement(Gender::cases());
            $user->setGender($gender->value);
            $user->setPreferences($faker->randomElements(
                array_map(static fn (GenderPreference $preference): string => $preference->value, GenderPreference::cases()),
                $faker->numberBetween(1, count(GenderPreference::cases())),
            ));
            $user->setAgePreference($faker->randomElement(AgeRange::cases()));
            $manager->persist($user);

            $category = $gender === Gender::Homme ? 'men' : 'women';
            $portraitIndex = $portraitIndexes[$category]++ % 32;
            $photo = new Photo();
            $photo->setPath($this->portraitPath($uploadDirectory, $category, $portraitIndex));
            $user->addPhoto($photo);
            $manager->persist($photo);
        }

        $manager->flush();
    }

    private function portraitPath(string $uploadDirectory, string $category, int $index): string
    {
        $filename = sprintf('randomuser-%s-%d.jpg', $category, $index);
        $path = $uploadDirectory.'/'.$filename;

        if (!is_file($path)) {
            $response = $this->httpClient->request('GET', sprintf('https://randomuser.me/api/portraits/%s/%d.jpg', $category, $index), [
                'max_duration' => 10,
            ]);
            $image = $response->getContent();
            if ((getimagesizefromstring($image)[2] ?? null) !== IMAGETYPE_JPEG) {
                throw new RuntimeException('Random User n’a pas renvoyé un portrait JPEG.');
            }

            if (file_put_contents($path, $image, LOCK_EX) === false) {
                throw new RuntimeException(sprintf('Impossible d’enregistrer le portrait %s.', $filename));
            }
        }

        return 'uploads/profiles/'.$filename;
    }
}
