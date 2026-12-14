<?php

namespace App\Entity;

use App\Repository\UserRepository;
use App\Enum\AgeRange;
use App\Enum\Passion;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;


#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_USERNAME', fields: ['username'])]
#[UniqueEntity(fields: ['username'], message: 'Ce nom d’utilisateur est déjà utilisé.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const array GENDER_CHOICES = [
        'Homme' => 'homme',
        'Femme' => 'femme',
    ];

    public function __construct(private UserPasswordHasherInterface $passwordHasher)
    {
        $this->photos = new ArrayCollection();
    }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'id_subscription', nullable: false)]
    private Subscription $subscription;

    #[ORM\Column(length: 255, unique: true, nullable: true)]
    private ?string $stripeSubscriptionId = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'Indique un nom d’utilisateur.')]
    #[Assert\Length(max: 180)]
    private ?string $username = null;

    #[ORM\Column(type:"text", length: 500)]
    #[Assert\NotBlank(message: 'La description ne peut pas être vide.')]
    #[Assert\Length(min: 10, max: 1000, minMessage: 'La description doit contenir au moins {{ limit }} caractères.', maxMessage: 'La description ne peut pas dépasser {{ limit }} caractères.')]
    private string $description;

    #[ORM\Column]
    #[Assert\Type(type:"bool", message: 'Le champ relation sérieuse doit être un booléen.')]
    private bool $seriousRelationship = false;

    #[ORM\Column(type:"date"), ]
    #[Assert\NotBlank(message: 'La date de naissance ne peut pas être vide.')]
    #[Assert\NotNull(message: 'La date de naissance ne peut pas être vide.')]
    private \DateTimeInterface $birthdate;

    #[ORM\Column(type:"text", length: 20)]
    private string $gender;

    #[ORM\Column]
    private array $preferences = [];

    /** @var list<Passion> */
    #[ORM\Column(type: 'json', enumType: Passion::class)]
    private array $passions = [];

    #[ORM\Column(length: 5, enumType: AgeRange::class)]
    #[Assert\NotNull(message: 'Veuillez choisir une tranche d’âge.')]
    private ?AgeRange $agePreference = null;

    /**
     * @var Collection<int, Photo>
     */
    #[ORM\OneToMany(targetEntity: Photo::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $photos;

    /**
     * @var list<string> The user roles
     */
    #[ORM\Column]
    private array $roles = [];

    /**
     * @var string The hashed password
     */
    #[ORM\Column]
    private ?string $password = null;


    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSubscription(): Subscription
    {
        return $this->subscription;
    }

    public function setSubscription(Subscription $subscription): void
    {
        $this->subscription = $subscription;
    }

    public function getStripeSubscriptionId(): ?string
    {
        return $this->stripeSubscriptionId;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;

        return $this;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return (string) $this->username;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $this->passwordHasher->hashPassword($this, $password);

        return $this;
    }

    public function setPasswordHash(string $passwordHash): static
    {
        $this->password = $passwordHash;

        return $this;
    }

    public function getDescription()
    {
        return $this->description;
    }

    public function setDescription(string $description)
    {
        $this->description = $description;
    }

    public function getSeriousRelationship()
    {
        return $this->seriousRelationship;
    }

    public function setSeriousRelationship(bool $seriousRelationship)
    {
        $this->seriousRelationship = $seriousRelationship;
    }

    public function getBirthdate(): ?\DateTimeInterface
    {
        return $this->birthdate;
    }

    public function setBirthdate(\DateTimeInterface $birthdate): void
    {
        $this->birthdate = $birthdate;
    }

    public function getAge(): ?int
    {
        if (!isset($this->birthdate)) {
            return null;
        }

        $birthdate = \DateTimeImmutable::createFromInterface($this->birthdate);
        $today = new \DateTimeImmutable('today', $birthdate->getTimezone());

        if ($birthdate > $today) {
            return null;
        }

        return $birthdate->diff($today)->y;
    }

    public function getGender()
    {
        return $this->gender;
    }

    public function setGender(string $gender)
    {
        $this->gender = $gender;
    }

    public function getAgePreference(): ?AgeRange
    {
        return $this->agePreference;
    }

    public function setAgePreference(?AgeRange $agePreference): void
    {
        $this->agePreference = $agePreference;
    }

    /** @return list<Passion> */
    public function getPassions(): array
    {
        return $this->passions;
    }

    /** @param list<Passion> $passions */
    public function setPassions(array $passions): void
    {
        $this->passions = array_values(array_unique($passions, SORT_REGULAR));
    }

    public function getPreferences()
    {
        return $this->preferences;
    }

    public function setPreferences(array $preferences)
    {
        $this->preferences = $preferences;
    }

    public function __serialize(): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'roles' => $this->roles,
            'password' => hash('crc32c', (string) $this->password),
        ];
    }

    public function __unserialize(array $data): void
    {
        // Sessions created before the subscription entity used PHP's private property keys.
        $legacy = "\0".self::class."\0";
        $this->id = $data['id'] ?? $data[$legacy.'id'] ?? null;
        $this->username = $data['username'] ?? $data[$legacy.'username'] ?? null;
        $this->roles = $data['roles'] ?? $data[$legacy.'roles'] ?? [];
        $this->password = $data['password'] ?? $data[$legacy.'password'] ?? null;
    }

    /**
     * @return Collection<int, Photo>
     */
    public function getPhotos(): Collection
    {
        return $this->photos;
    }

    public function addPhoto(Photo $photo): static
    {
        if (!$this->photos->contains($photo)) {
            $this->photos->add($photo);
            $photo->setUser($this);
        }

        return $this;
    }

    public function removePhoto(Photo $photo): static
    {
        if ($this->photos->removeElement($photo)) {
            if ($photo->getUser() === $this) {
                $photo->setUser(null);
            }
        }

        return $this;
    }
}
