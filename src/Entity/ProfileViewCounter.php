<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class ProfileViewCounter
{
    #[ORM\Id]
    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $profileViewDay = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $dailyProfileViews = 0;

    public function __construct(User $user)
    {
        $this->user = $user;
    }

    public function viewsOn(string $day): int
    {
        return $this->profileViewDay === $day ? $this->dailyProfileViews : 0;
    }

    public function recordView(string $day): void
    {
        $this->dailyProfileViews = $this->viewsOn($day) + 1;
        $this->profileViewDay = $day;
    }
}
