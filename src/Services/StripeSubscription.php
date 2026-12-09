<?php

namespace App\Services;

use App\Entity\Subscription;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Stripe\StripeClient;
use Stripe\Webhook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class StripeSubscription
{
    /** @param array<string, string> $prices */
    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Autowire(env: 'STRIPE_SECRET_KEY')]
        private string $secretKey,
        #[Autowire(env: 'STRIPE_WEBHOOK_SECRET')]
        private string $webhookSecret,
        #[Autowire([
            'premium' => '%env(STRIPE_PRICE_PREMIUM)%',
            'extra' => '%env(STRIPE_PRICE_EXTRA)%',
            'hard' => '%env(STRIPE_PRICE_HARD)%',
        ])]
        private array $prices,
    ) {
    }

    public function hasPlan(string $plan): bool
    {
        return isset($this->prices[$plan]);
    }

    public function hasWebhookSecret(): bool
    {
        return $this->webhookSecret !== '';
    }

    public function createCheckout(User $user, string $plan, string $successUrl, string $cancelUrl): string
    {
        $price = $this->prices[$plan] ?? '';
        if ($this->secretKey === '' || $this->webhookSecret === '' || !str_starts_with($price, 'price_')) {
            throw new \DomainException('Cette formule est temporairement indisponible.');
        }

        $stripe = new StripeClient($this->secretKey);
        $session = $stripe->checkout->sessions->create([
            'mode' => 'subscription',
            'allowed_payment_method_types' => ['card'],
            'line_items' => [['price' => $price, 'quantity' => 1]],
            'metadata' => ['user_id' => (string) $user->getId(), 'plan' => $plan],
            'success_url' => $successUrl.'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
        ]);

        return $session->url ?? throw new \DomainException('Stripe n’a pas fourni de lien de paiement.');
    }

    public function handleWebhook(string $payload, string $signature): void
    {
        $event = Webhook::constructEvent($payload, $signature, $this->webhookSecret);
        if ($event->type !== 'checkout.session.completed') {
            return;
        }

        $session = $event->data->object;
        $userId = filter_var($session->metadata->user_id ?? null, FILTER_VALIDATE_INT);
        $plan = $session->metadata->plan ?? '';
        if ($session->mode !== 'subscription' || $session->payment_status !== 'paid'
            || $userId === false || !$this->hasPlan($plan)) {
            return;
        }

        $subscriptions = $this->entityManager->getRepository(Subscription::class);
        $offer = $subscriptions->findOneBy(['plan' => $plan]);
        $free = $subscriptions->findOneBy(['plan' => 'free']);
        if ($offer === null || $free === null || $session->currency !== 'eur'
            || $session->amount_total !== $offer->getPriceInCents()) {
            throw new \DomainException('Le paiement ne correspond pas au catalogue.');
        }

        // Stripe peut renvoyer le même événement. Seul un compte Free peut être activé.
        $this->entityManager->createQuery(
            'UPDATE App\\Entity\\User u SET u.subscription = :offer WHERE u.id = :user AND u.subscription = :free'
        )
            ->setParameter('offer', $offer)
            ->setParameter('user', $userId)
            ->setParameter('free', $free)
            ->execute();
    }
}
