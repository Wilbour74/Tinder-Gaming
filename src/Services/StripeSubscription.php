<?php

namespace App\Services;

use App\Entity\Subscription;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Stripe\Checkout\Session;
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
        #[Autowire(env: 'STRIPE_PORTAL_CONFIGURATION')]
        private string $portalConfiguration = '',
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
        if ($this->secretKey === '' || !str_starts_with($price, 'price_')) {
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

    public function changePlan(User $user, string $plan, string $returnUrl): string
    {
        $id = $user->getStripeSubscriptionId();
        $price = $this->prices[$plan] ?? '';
        if ($id === null || $this->secretKey === '' || $this->portalConfiguration === '' || !str_starts_with($price, 'price_')) {
            throw new \DomainException('Le changement de formule est indisponible pour ce compte.');
        }

        $stripe = new StripeClient($this->secretKey);
        $subscription = $stripe->subscriptions->retrieve($id);
        $items = $subscription->items->data;
        if ($subscription->status !== 'active' || count($items) !== 1 || $items[0]->price->id === $price) {
            throw new \DomainException('Cette formule ne peut pas être sélectionnée pour cet abonnement.');
        }

        $portal = $stripe->billingPortal->sessions->create([
            'configuration' => $this->portalConfiguration,
            'customer' => $subscription->customer,
            'return_url' => $returnUrl,
            'flow_data' => [
                'type' => 'subscription_update_confirm',
                'subscription_update_confirm' => [
                    'subscription' => $id,
                    'items' => [['id' => $items[0]->id, 'price' => $price]],
                ],
                'after_completion' => ['type' => 'redirect', 'redirect' => ['return_url' => $returnUrl]],
            ],
        ]);

        return $portal->url;
    }

    public function syncPlan(User $user): void
    {
        $id = $user->getStripeSubscriptionId();
        if ($id === null || $this->secretKey === '') {
            return;
        }

        $subscription = (new StripeClient($this->secretKey))->subscriptions->retrieve($id);
        if ($subscription->status !== 'active' || count($subscription->items->data) !== 1) {
            return;
        }

        $plan = array_search($subscription->items->data[0]->price->id, $this->prices, true);
        if ($plan === false || $plan === $user->getSubscription()->getPlan()) {
            return;
        }

        $offer = $this->entityManager->getRepository(Subscription::class)->findOneBy(['plan' => $plan]);
        if ($offer === null) {
            throw new \DomainException('La formule Stripe est introuvable dans le catalogue.');
        }

        $user->setSubscription($offer);
        $this->entityManager->flush();
    }

    public function handleWebhook(string $payload, string $signature): void
    {
        $event = Webhook::constructEvent($payload, $signature, $this->webhookSecret);
        if ($event->type === 'customer.subscription.updated') {
            $user = $this->entityManager->getRepository(User::class)->findOneBy([
                'stripeSubscriptionId' => $event->data->object->id,
            ]);
            if ($user !== null) {
                $this->syncPlan($user);
            }

            return;
        }

        if ($event->type === 'checkout.session.completed') {
            $this->activatePaidSession($event->data->object);
        }
    }

    public function confirmCheckout(User $user, string $sessionId): bool
    {
        if ($this->secretKey === '' || !preg_match('/^cs_(test|live)_[a-zA-Z0-9]+$/D', $sessionId)) {
            return false;
        }

        $stripe = new StripeClient($this->secretKey);
        $session = $stripe->checkout->sessions->retrieve($sessionId);
        if (($session->metadata->user_id ?? '') !== (string) $user->getId()) {
            return false;
        }

        return $this->activatePaidSession($session);
    }

    private function activatePaidSession(Session $session): bool
    {
        $userId = filter_var($session->metadata->user_id ?? null, FILTER_VALIDATE_INT);
        $plan = $session->metadata->plan ?? '';
        $stripeId = $session->subscription ?? '';
        if ($session->mode !== 'subscription' || $session->status !== 'complete' || $session->payment_status !== 'paid'
            || $userId === false || !$this->hasPlan($plan) || !is_string($stripeId) || !str_starts_with($stripeId, 'sub_')) {
            return false;
        }

        $subscriptions = $this->entityManager->getRepository(Subscription::class);
        $offer = $subscriptions->findOneBy(['plan' => $plan]);
        $free = $subscriptions->findOneBy(['plan' => 'free']);
        if ($offer === null || $free === null || $session->currency !== 'eur'
            || $session->amount_total !== $offer->getPriceInCents()) {
            throw new \DomainException('Le paiement ne correspond pas au catalogue.');
        }

        // Une ancienne session payée peut rattacher un compte déjà activé sur la même formule.
        $updated = $this->entityManager->createQuery(
            'UPDATE App\\Entity\\User u SET u.subscription = :offer, u.stripeSubscriptionId = :stripeId
             WHERE u.id = :user AND u.stripeSubscriptionId IS NULL AND (u.subscription = :free OR u.subscription = :offer)'
        )
            ->setParameter('offer', $offer)
            ->setParameter('stripeId', $stripeId)
            ->setParameter('user', $userId)
            ->setParameter('free', $free)
            ->execute();

        return $updated > 0 || $this->entityManager->getRepository(User::class)->count([
            'id' => $userId,
            'stripeSubscriptionId' => $stripeId,
        ]) > 0;
    }
}
