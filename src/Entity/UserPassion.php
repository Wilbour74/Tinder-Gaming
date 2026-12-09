<?php

namespace App\Entity;

use App\Enum\Passion;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class UserPassion
{
    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(inversedBy: 'userPassions')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Id]
        #[ORM\Column(length: 20, enumType: Passion::class)]
        private Passion $passion,
    ) {
    }

    public function getPassion(): Passion
    {
        return $this->passion;
    }
}
