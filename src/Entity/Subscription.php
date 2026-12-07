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

    #[ORM\Column(length: 7, unique: true, enumType: SubscriptionPlan::class)]
    private SubscriptionPlan $plan;

    #[ORM\Column]
    private int $dailyViewLimit;

    public function __construct(SubscriptionPlan $plan)
    {
        $this->plan = $plan;
        $this->dailyViewLimit = $plan->dailyViewLimit();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPlan(): SubscriptionPlan
    {
        return $this->plan;
    }

    public function getDailyViewLimit(): int
    {
        return $this->dailyViewLimit;
    }
}
