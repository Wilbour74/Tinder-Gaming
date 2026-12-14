<?php

namespace App\Controller;

use App\Entity\User;
use App\Exception\DailyProfileViewLimitReached;
use App\Repository\UserMatchesRepository;
use App\Services\ProfileService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ProfileController extends AbstractController
{
    #[Route('/', name: 'show_profiles', methods: ['GET'])]
    public function profiles(ProfileService $profileService): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        if ($this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('admin_users');
        }

        $currentUser = $this->getUser();
        if (!$currentUser instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $limitReached = false;
        try {
            $profile = $profileService->findNextUserInPreferred($currentUser);
        } catch (DailyProfileViewLimitReached) {
            $profile = null;
            $limitReached = true;
        }

        return $this->render('profile/profiles.html.twig', [
            'profile' => $profile,
            'subscription' => $currentUser->getSubscription(),
            'remainingViews' => $limitReached ? 0 : $profileService->remainingViewsToday($currentUser),
            'limitReached' => $limitReached,
        ], new Response(status: $limitReached ? Response::HTTP_TOO_MANY_REQUESTS : Response::HTTP_OK));
    }

    #[Route('/profiles/{id}/pass', name: 'pass_profile', methods: ['POST'])]
    public function pass(User $profile, Request $request, ProfileService $profileService): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $viewer = $this->getUser();
        if (!$viewer instanceof User || !$this->isCsrfTokenValid('pass-profile-'.$profile->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $profileService->finishViewingProfile($viewer, $profile);

        return $this->redirectToRoute('show_profiles', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/matches', name: 'profile_matches', methods: ['GET'])]
    public function matches(UserMatchesRepository $matches): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('profile/matches.html.twig', [
            'viewer' => $user,
            'matches' => $matches->findMutualLikes($user),
        ]);
    }

    #[Route('/profiles/{id}/like', name: 'like_profile', methods: ['POST'])]
    public function like(User $profile, Request $request, ProfileService $profileService): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $currentUser = $this->getUser();
        if (!$currentUser instanceof User) {
            throw $this->createAccessDeniedException();
        }
        if ($currentUser->getId() === $profile->getId()) {
            throw $this->createAccessDeniedException('Vous ne pouvez pas aimer votre propre profil.');
        }
        if (!$this->isCsrfTokenValid('like-profile-'.$profile->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if (!$profileService->hasSeenProfile($currentUser, $profile)) {
            throw $this->createAccessDeniedException('Ce profil ne fait pas partie de votre sélection actuelle.');
        }

        $newMatch = $profileService->likeUser($currentUser, $profile);
        $profileService->finishViewingProfile($currentUser, $profile);
        $message = $newMatch ? sprintf('Vous avez un match avec %s !', $profile->getUsername()) : null;

        if ($request->isXmlHttpRequest()) {
            return $this->json([
                'matchMessage' => $message,
                'nextUrl' => $this->generateUrl('show_profiles'),
            ]);
        }

        if (null !== $message) {
            $this->addFlash('match', $message);
        }

        return $this->redirectToRoute('show_profiles');
    }
}
