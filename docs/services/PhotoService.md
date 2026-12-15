# PhotoService — gérer les images de profil

[Code PHP](../../src/Services/PhotoService.php) · [UserController](../../src/Controller/UserController.php) · [Parcours complet](../../WORKFLOW.md)

Une photo a deux composantes. Le fichier contient l’image sur le disque. L’entité `Photo` indique en base où la trouver et à quel utilisateur elle appartient.

## `__construct()`

[Constructeur public](../../src/Services/PhotoService.php#L15)

Symfony injecte l’EntityManager de Doctrine pour gérer les lignes en base et un journaliseur pour signaler les échecs de suppression de fichiers. La classe définit le dossier de destination dans `public/uploads/profiles/`.

## `addPhoto(Photo $photo, User $user, string $fileName): void`

[Méthode publique](../../src/Services/PhotoService.php#L21)

Affecte le chemin `$fileName` à l’entité `$photo` et rattache celle-ci à `$user`. Avec `persist()`, Doctrine prend en charge la photo. Avec `flush()`, il écrit les changements en base. Le fichier doit déjà se trouver sur le disque. La méthode ne renvoie rien.

## `uploadPhoto(UploadedFile $file): string`

[Méthode publique](../../src/Services/PhotoService.php#L29)

Reçoit le fichier envoyé par le formulaire. Symfony détermine son extension avec `guessExtension()`. Le service accepte `jpg`, `jpeg`, `png`, `gif`, `webp` et `svg`. Toute autre valeur déclenche une `InvalidArgumentException`.

Il génère un nom avec `uniqid()`, déplace le fichier et renvoie un chemin relatif comme `uploads/profiles/abc123.webp`. Le contrôleur réutilise cette chaîne pour créer la ligne en base.

```php
$path = $photoService->uploadPhoto($uploadedFile);
$photoService->addPhoto($photo, $user, $path);
```

Si le second appel échoue, le fichier peut rester sur le disque.

## `deletePhoto(Photo $photo): void`

[Méthode publique](../../src/Services/PhotoService.php#L44)

Mémorise le chemin de `$photo`, supprime sa ligne en base avec `remove()` et `flush()`, puis appelle `removeUnusedFile()`. Cet ordre évite de compter la photo supprimée parmi les références restantes.

## `removeUnusedFile(?string $path): void`

[Méthode publique](../../src/Services/PhotoService.php#L52)

Ignore un chemin absent ou qui ne correspond ni à un nom de fichier accepté ni à ce nom précédé de `uploads/profiles/`. Elle compte ensuite les photos qui utilisent l’une ou l’autre écriture du chemin.

Si deux photos partagent une image, le fichier reste sur le disque jusqu’à la suppression de la dernière référence. Si le fichier existe, sans référence, la méthode tente de le supprimer et journalise un avertissement en cas d’échec. [UserService](UserService.md) appelle aussi cette méthode lors de la suppression d’un compte.
