<?php

namespace App\Controller;

use App\Entity\User;
use App\Entity\Photo;
use App\Form\PhotoType;
use App\Form\UserType;
use App\Services\UserService;
use App\Services\PhotoService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UserController extends AbstractController
{
    public function __construct(
        private UserService $userService,
        private PhotoService $photoService,
    ) {
    }
    #[Route('/register', name: 'app_user')]
    public function index(UserPasswordHasherInterface $passwordHasher, Request $request): Response
    {
        $user = new User($passwordHasher);
        $form = $this->createForm(UserType::class, $user, [
            'state' => 'create',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plainPassword = $form->get('password')->getData();
            if (!is_string($plainPassword) || '' === $plainPassword) {
                throw new \LogicException('A password is required to register a user.');
            }
            $this->userService->registerUser($user, $plainPassword);

            return $this->redirectToRoute('show_profiles');
        }

        return $this->render('user/form.html.twig', [
            'userForm' => $form->createView(),
            'state' => 'create',
        ]);
    }

    #[Route('/user/edit/{id}', name: 'app_user_edit')]
    public function edit(Request $request, User $user): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $currentUser = $this->getUser();
        if (!$currentUser instanceof User || $currentUser->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        $userForm = $this->createForm(UserType::class, $user, [
            'state' => 'update',
        ]);

        $photoForm = $this->createForm(PhotoType::class);
        $photoForm->handleRequest($request);
        $userForm->handleRequest($request);

        if ($userForm->isSubmitted() && $userForm->isValid()) {
            $plainPassword = $userForm->get('password')->getData();
            $this->userService->updateUser($user, $plainPassword);

            return $this->redirectToRoute('show_profiles');
        }

        if ($photoForm->isSubmitted() && $photoForm->isValid()) {
            $uploadedFile = $photoForm->get('photoFile')->getData();
            if ($uploadedFile instanceof UploadedFile) {
                $uploadDirectory = $this->getParameter('kernel.project_dir').'/public/uploads/profiles';
                if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0775, true) && !is_dir($uploadDirectory)) {
                    throw new \RuntimeException(sprintf('Unable to create the photo upload directory "%s".', $uploadDirectory));
                }

                $newFilename = $this->photoService->uploadPhoto($uploadedFile);
                $photo = new Photo();
                $this->photoService->addPhoto($photo, $user, $newFilename);

                return $this->redirectToRoute('app_user_edit', ['id' => $user->getId()]);
            }
        }

        return $this->render('user/form.html.twig', [
            'userForm' => $userForm->createView(),
            'photoForm' => $photoForm->createView(),
            'photos' => $user->getPhotos(),
            'state' => 'update',
        ]);
    }

    #[Route('/account/delete', name: 'app_user_delete', methods: ['POST'])]
    public function deleteAccount(Request $request, Security $security): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('delete-account', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $this->userService->deleteUser($user);
        $security->logout(false);
        $this->addFlash('account_deleted', 'Ton compte a été supprimé.');

        return $this->redirectToRoute('login', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/delete/photo/{id}', name: 'app_photo_delete', methods: ['POST'])]
    public function deletePhoto(Request $request, Photo $photo): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $currentUser = $this->getUser();
        if (!$currentUser instanceof User || $photo->getUser()?->getId() !== $currentUser->getId()) {
            throw $this->createAccessDeniedException('Vous ne pouvez supprimer que vos propres photos.');
        }

        if (!$this->isCsrfTokenValid('delete-photo-'.$photo->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $this->photoService->deletePhoto($photo);

        return $this->redirectToRoute('app_user_edit', ['id' => $currentUser->getId()]);
    }
}
