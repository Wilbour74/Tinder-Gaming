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

        if ($user->getSubscription()->getPlan() !== 'free') {
            throw $this->createAccessDeniedException('Tu possèdes déjà un abonnement payant.');
        }

        try {
            $url = $this->stripe->createCheckout(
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

    #[Route('/stripe/success', name: 'stripe_success', methods: ['GET'])]
    public function success(): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $this->addFlash('subscription_info', 'Stripe a terminé le paiement. Ta formule s’affichera ici après confirmation.');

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
    public function webhook(Request $request): Response
    {
        if (!$this->stripe->hasWebhookSecret()) {
            return new Response(status: Response::HTTP_SERVICE_UNAVAILABLE);
        }

        try {
            $this->stripe->handleWebhook($request->getContent(), $request->headers->get('Stripe-Signature', ''));
        } catch (SignatureVerificationException|\UnexpectedValueException) {
            return new Response(status: Response::HTTP_BAD_REQUEST);
        } catch (\DomainException) {
            return new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
