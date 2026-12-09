<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Subscription
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 7, unique: true)]
        private string $plan,
        #[ORM\Column]
        private int $dailyViewLimit,
        #[ORM\Column]
        private int $priceInCents,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPlan(): string
    {
        return $this->plan;
    }

    public function getDailyViewLimit(): int
    {
        return $this->dailyViewLimit;
    }

    public function getPriceInCents(): int
    {
        return $this->priceInCents;
    }
}
