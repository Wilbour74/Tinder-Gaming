<?php

namespace App\Services;

use App\Entity\Photo;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;


final class PhotoService
{
    private string $uploadDirectory = __DIR__ . '/../../public/uploads/profiles';
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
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
        $path = $photo->getPath();
        $this->entityManager->remove($photo);
        $this->entityManager->flush();
        $this->removeUnusedFile($path);
    }

    public function removeUnusedFile(?string $path): void
    {
        if ($path === null || !preg_match('~^(?:uploads/profiles/)?([a-zA-Z0-9._-]+)$~D', $path, $matches)) {
            return;
        }

        $filename = $matches[1];
        $references = $this->entityManager->getRepository(Photo::class)->count([
            'path' => [$filename, 'uploads/profiles/'.$filename],
        ]);
        $file = $this->uploadDirectory.'/'.$filename;
        if ($references === 0 && is_file($file) && !@unlink($file)) {
            $this->logger->warning('Impossible de supprimer un fichier de profil.', ['file' => $filename]);
        }
    }
}
