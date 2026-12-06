<?php

namespace App\Services;

use App\Entity\Photo;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;


final class PhotoService
{
    private string $uploadDirectory = __DIR__ . '/../../public/uploads/profiles';
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function addPhoto(Photo $photo, User $user, string $fileName): void
    {
       $photo->setPath($fileName);
       $photo->setUser($user);
       $this->entityManager->persist($photo);
       $this->entityManager->flush();
    }

    public function uploadPhoto(UploadedFile $file): string
    {
        $extension = $file->guessExtension();
        $validExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];

        if (!in_array($extension, $validExtensions)) {
            throw new \InvalidArgumentException('Invalid file extension');
        }

        // Process the uploaded file
        $fileName = uniqid() . '.' . $extension;
        $file->move($this->uploadDirectory, $fileName);
        return "uploads/profiles/" . $fileName;
    }

    public function deletePhoto(Photo $photo): void
    {
        $filePath = __DIR__ . '/../../public/' . $photo->getPath();
        if (file_exists($filePath)) {
            unlink($filePath);
        }
        $this->entityManager->remove($photo);
        $this->entityManager->flush();
    }
}
