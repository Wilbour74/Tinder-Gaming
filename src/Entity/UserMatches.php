<?php

namespace App\Entity;

use App\Repository\UserMatchesRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UserMatchesRepository::class)]
#[ORM\Table(name: 'user_matches')]
class UserMatches
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'user_one_id', nullable: false, onDelete: 'CASCADE')]
    private ?User $userOne = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'user_two_id', nullable: false, onDelete: 'CASCADE')]
    private ?User $userTwo = null;

    #[ORM\Column]
    private bool $userOneLiked = false;

    #[ORM\Column]
    private bool $userTwoLiked = false;

    #[ORM\Column]
    private bool $seenByUserOne = false;

    #[ORM\Column]
    private bool $seenByUserTwo = false;

    #[ORM\Column]
    private bool $status = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserOne(): ?User
    {
        return $this->userOne;
    }

    public function setUserOne(User $userOne): static
    {
        $this->userOne = $userOne;

        return $this;
    }

    public function getUserTwo(): ?User
    {
        return $this->userTwo;
    }

    public function setUserTwo(User $userTwo): static
    {
        $this->userTwo = $userTwo;

        return $this;
    }

    public function getStatus(): bool
    {
        return $this->status;
    }

    public function isUserOneLiked(): bool
    {
        return $this->userOneLiked;
    }

    public function setUserOneLiked(bool $userOneLiked): static
    {
        $this->userOneLiked = $userOneLiked;

        return $this;
    }

    public function isUserTwoLiked(): bool
    {
        return $this->userTwoLiked;
    }

    public function setUserTwoLiked(bool $userTwoLiked): static
    {
        $this->userTwoLiked = $userTwoLiked;

        return $this;
    }

    public function isSeenByUserOne(): bool
    {
        return $this->seenByUserOne;
    }

    public function setSeenByUserOne(bool $seenByUserOne): static
    {
        $this->seenByUserOne = $seenByUserOne;

        return $this;
    }

    public function isSeenByUserTwo(): bool
    {
        return $this->seenByUserTwo;
    }

    public function setSeenByUserTwo(bool $seenByUserTwo): static
    {
        $this->seenByUserTwo = $seenByUserTwo;

        return $this;
    }

    public function setStatus(bool $status): static
    {
        $this->status = $status;

        return $this;
    }
}
