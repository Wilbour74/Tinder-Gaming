# UserService — gérer un compte

[Code PHP](../../src/Services/UserService.php) · [UserController](../../src/Controller/UserController.php) · [Parcours complet](../../WORKFLOW.md)

Le contrôleur traite le formulaire et vérifie les droits de l’utilisateur. Le service reçoit ensuite un objet `User` et enregistre les changements en base avec Doctrine.

## `__construct()`

[Constructeur public](../../src/Services/UserService.php#L13)

Symfony fournit l’EntityManager de Doctrine pour accéder à la base, `UserPasswordHasherInterface` pour calculer les empreintes des mots de passe et [PhotoService](PhotoService.md) pour nettoyer les fichiers après une suppression de compte.

## `registerUser(User $user, string $plainPassword): void`

[Méthode publique](../../src/Services/UserService.php#L20)

Reçoit l’utilisateur rempli par le formulaire et le mot de passe en clair.

1. Elle recherche la formule `free` dans le catalogue. Si elle manque, une `LogicException` interrompt l’inscription.
2. Elle attribue cette formule au compte et calcule l’empreinte du mot de passe avec le service Symfony.
3. Elle place l’empreinte dans `passwordHash`, confie le nouvel utilisateur à Doctrine avec `persist()` et enregistre les changements avec `flush()`.

Le retour `void` signifie que la méthode ne renvoie aucune valeur. Le contrôleur conserve l’objet utilisateur qu’il a fourni.

## `updateUser(User $user, ?string $plainPassword): void`

[Méthode publique](../../src/Services/UserService.php#L30)

Le formulaire a déjà modifié les propriétés de `$user`, suivi par Doctrine. Si `$plainPassword` contient un nouveau mot de passe, la méthode recalcule son empreinte. Avec `null` ou une chaîne vide, elle conserve l’empreinte existante. Dans les deux cas, `flush()` sauvegarde les changements.

Par exemple, après une modification des passions, cet appel conserve le mot de passe actuel.

```php
$userService->updateUser($user, null);
```

## `deleteUser(User $user): void`

[Méthode publique](../../src/Services/UserService.php#L39)

Récupère les chemins des photos de `$user` avant de supprimer le compte avec `remove()` et `flush()`. Elle élimine ensuite les chemins en double et transmet chacun à `PhotoService::removeUnusedFile()`. Ainsi, une image encore utilisée par un autre compte reste disponible.
