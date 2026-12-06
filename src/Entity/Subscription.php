<?php

namespace App\Entity;

use App\Enum\Subscription as SubscriptionPlan;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Subscription
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(inversedBy: 'subscription')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 7, enumType: SubscriptionPlan::class, options: ['default' => 'free'])]
    private SubscriptionPlan $plan = SubscriptionPlan::Free;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $profileViewDay = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $dailyProfileViews = 0;

    public function __construct(User $user)
    {
        $this->user = $user;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPlan(): SubscriptionPlan
    {
        return $this->plan;
    }

    public function setPlan(SubscriptionPlan $plan): void
    {
        $this->plan = $plan;
    }
}
