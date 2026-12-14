<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\UserType;
use App\Repository\UserMatchesRepository;
use App\Repository\UserRepository;
use App\Services\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin')]
final class AdminController extends AbstractController
{
    #[Route('', name: 'admin_users', methods: ['GET'])]
    public function users(Request $request, UserRepository $users, UserMatchesRepository $matches): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $pageSize = 25;
        $total = $users->count();
        $pageCount = max(1, (int) ceil($total / $pageSize));
        $page = min($pageCount, max(1, $request->query->getInt('page', 1)));
        $accounts = $users->findBy([], ['id' => 'DESC'], $pageSize, ($page - 1) * $pageSize);

        return $this->render('admin/users.html.twig', [
            'users' => $accounts,
            'statistics' => $matches->countInteractionsByUser(array_map(static fn (User $user): int => $user->getId(), $accounts)),
            'total' => $total,
            'page' => $page,
            'pageCount' => $pageCount,
        ]);
    }

    #[Route('/users/{id}/edit', name: 'admin_user_edit', methods: ['GET', 'POST'])]
    public function edit(User $user, Request $request, UserService $users): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $form = $this->createForm(UserType::class, $user, ['state' => 'admin']);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $users->updateUser($user, $form->get('password')->getData());
            $this->addFlash('admin_success', 'Le compte a été modifié.');

            return $this->redirectToRoute('admin_users', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/edit.html.twig', [
            'user' => $user,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/users/{id}/delete', name: 'admin_user_delete', methods: ['POST'])]
    public function delete(User $user, Request $request, UserService $users): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $admin = $this->getUser();
        if (!$admin instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('admin-delete-'.$user->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if ($admin->getId() === $user->getId()) {
            throw $this->createAccessDeniedException('La suppression de ton propre compte nécessite un autre administrateur.');
        }

        $users->deleteUser($user);
        $this->addFlash('admin_success', 'Le compte a été supprimé.');

        return $this->redirectToRoute('admin_users', status: Response::HTTP_SEE_OTHER);
    }
}
