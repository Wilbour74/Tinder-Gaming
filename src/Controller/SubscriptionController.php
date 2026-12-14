<?php

namespace App\Controller;

use App\Entity\Subscription;
use App\Entity\User;
use App\Services\StripeSubscription;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\SignatureVerificationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SubscriptionController extends AbstractController
{
    public function __construct(private StripeSubscription $stripe)
    {
    }

    #[Route('/abonnements', name: 'subscription_plans', methods: ['GET'])]
    public function plans(EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('subscription/plans.html.twig', [
            'plans' => $entityManager->getRepository(Subscription::class)->findBy([], ['priceInCents' => 'ASC']),
            'currentPlan' => $user->getSubscription()->getPlan(),
            'canChangePlan' => $user->getStripeSubscriptionId() !== null,
        ]);
    }

    #[Route('/stripe/checkout/{plan}', name: 'stripe_checkout', methods: ['POST'])]
    public function checkout(
        string $plan,
        Request $request,
        LoggerInterface $logger,
    ): Response {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('subscribe_'.$plan, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if (!$this->stripe->hasPlan($plan)) {
            throw $this->createNotFoundException('Formule introuvable.');
        }

        if ($user->getStripeSubscriptionId() === null && $user->getSubscription()->getPlan() !== 'free') {
            throw $this->createAccessDeniedException('Ton abonnement doit être rattaché à Stripe pour changer de formule.');
        }

        try {
            $url = $user->getStripeSubscriptionId() !== null ? $this->stripe->changePlan(
                $user,
                $plan,
                $this->generateUrl('stripe_plan_return', referenceType: UrlGeneratorInterface::ABSOLUTE_URL),
            ) : $this->stripe->createCheckout(
                $user,
                $plan,
                $this->generateUrl('stripe_success', referenceType: UrlGeneratorInterface::ABSOLUTE_URL),
                $this->generateUrl('stripe_cancel', referenceType: UrlGeneratorInterface::ABSOLUTE_URL),
            );

            return $this->redirect($url, Response::HTTP_SEE_OTHER);
        } catch (\DomainException $exception) {
            $this->addFlash('subscription_error', $exception->getMessage());
        } catch (ApiErrorException $exception) {
            $logger->warning('Stripe Checkout session creation failed.', [
                'plan' => $plan,
                'status' => $exception->getHttpStatus(),
                'stripe_code' => $exception->getStripeCode(),
                'stripe_request_id' => $exception->getRequestId(),
            ]);
            $this->addFlash('subscription_error', 'Impossible d’ouvrir le paiement pour cette formule.');
        }

        return $this->redirectToRoute('subscription_plans', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/stripe/plan-return', name: 'stripe_plan_return', methods: ['GET'])]
    public function planReturn(LoggerInterface $logger): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        try {
            $this->stripe->syncPlan($user);
        } catch (ApiErrorException|\DomainException $exception) {
            $logger->warning('Stripe plan synchronization failed.', ['exception_type' => $exception::class]);
            $this->addFlash('subscription_error', 'La formule Stripe n’a pas pu être synchronisée.');
        }

        return $this->redirectToRoute('subscription_plans');
    }

    #[Route('/stripe/success', name: 'stripe_success', methods: ['GET'])]
    public function success(Request $request, LoggerInterface $logger): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $confirmed = false;
        try {
            $confirmed = $this->stripe->confirmCheckout($user, $request->query->getString('session_id'));
        } catch (ApiErrorException|\DomainException $exception) {
            $logger->warning('Stripe Checkout confirmation failed.', ['exception_type' => $exception::class]);
        }

        $this->addFlash('subscription_info', $confirmed
            ? 'Paiement confirmé. Tu peux consulter ta formule ci-dessous.'
            : 'Ta formule s’affichera ici après confirmation du paiement.');

        return $this->redirectToRoute('subscription_plans');
    }

    #[Route('/stripe/cancel', name: 'stripe_cancel', methods: ['GET'])]
    public function cancel(): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $this->addFlash('subscription_info', 'Paiement annulé.');

        return $this->redirectToRoute('subscription_plans');
    }

    #[Route('/stripe/webhook', name: 'stripe_webhook', methods: ['POST'], stateless: true)]
    public function webhook(Request $request, LoggerInterface $logger): Response
    {
        if (!$this->stripe->hasWebhookSecret()) {
            return new Response(status: Response::HTTP_SERVICE_UNAVAILABLE);
        }

        try {
            $this->stripe->handleWebhook($request->getContent(), $request->headers->get('Stripe-Signature', ''));
        } catch (SignatureVerificationException|\UnexpectedValueException) {
            $logger->warning('Stripe webhook rejected: invalid signature or payload.');
            return new Response(status: Response::HTTP_BAD_REQUEST);
        } catch (\DomainException $exception) {
            $logger->warning($exception->getMessage());
            return new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
