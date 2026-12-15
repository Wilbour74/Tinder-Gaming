# ProfileService — proposer des profils et détecter les matchs

[Code PHP](../../src/Services/ProfileService.php) · [ProfileController](../../src/Controller/ProfileController.php) · [Parcours complet](../../WORKFLOW.md)

[Choix techniques, repositories et fonctionnement de `wrapInTransaction()`](../choix-techniques.md#transactions)

## `__construct()`

[Constructeur public](../../src/Services/ProfileService.php#L14)

Symfony injecte quatre dépendances. `UserRepository` recherche les candidats et recharge le profil courant. `UserMatchesRepository` retrouve les likes et les relations. L’EntityManager coordonne les écritures et les transactions. [ProfileViewQuota](ProfileViewQuota.md) gère les vues disponibles et le profil en cours.

Dans les signatures, `?User` signifie que la méthode peut renvoyer un utilisateur ou `null`. Une méthode privée sert uniquement à l’intérieur de cette classe.

## `findNextUserInPreferred(User $user): ?User`

[Méthode publique](../../src/Services/ProfileService.php#L25)

Le contrôleur appelle cette méthode pour afficher un profil à `$user`.

1. Sans identifiant, tranche d’âge ou genres préférés, elle renvoie immédiatement `null`.
2. Elle confie à `spendOnProfile()` deux fonctions. L’une recherche un nouveau profil avec `selectAndMarkNextProfile()` dans une transaction Doctrine. L’autre recharge un profil par son identifiant.
3. Le quota essaie d’abord de rouvrir le profil en cours. Si une nouvelle recherche est nécessaire, il vérifie le solde avant de la lancer.

Le résultat est le profil à afficher, ou `null` si la recherche ne donne rien. L’exception `DailyProfileViewLimitReached` indique que le quota empêche une nouvelle recherche.

## `finishViewingProfile(User $viewer, User $profile): void`

[Méthode publique](../../src/Services/ProfileService.php#L40)

Quand `$viewer` passe ou aime `$profile`, le contrôleur appelle cette méthode. Elle transmet l’identifiant du profil à `clearCurrentProfile()` pour le retirer du cache. La vue reste enregistrée en base et le compteur ne remonte pas.

## `remainingViewsToday(User $user): int`

[Méthode publique](../../src/Services/ProfileService.php#L45)

Demande à `ProfileViewQuota::remaining()` combien de nouveaux profils `$user` peut encore consulter aujourd’hui. Le contrôleur utilise cet entier pour afficher le solde. Lire le compteur ne consomme aucune vue.

## `selectAndMarkNextProfile(User $user, AgeRange $ageRange): ?User`

[Méthode privée](../../src/Services/ProfileService.php#L50)

Cette méthode choisit un nouveau profil pour `$user` dans la tranche `$ageRange`.

1. Elle appelle `UserRepository::findUnseenProfiles()` pour filtrer les candidats selon l’âge et les genres recherchés.
2. Le repository consulte [UserMatches](../../src/Entity/UserMatches.php) pour garder les candidats sans interaction ou encore jamais vus par cet utilisateur. Si la liste est vide, elle renvoie `null`.
3. Le service récupère les likes entrants avec `UserMatchesRepository::findIncomingLikeIds()`, compte les passions communes, mélange les candidats puis les trie. Le nombre de passions communes prime. À égalité, les personnes ayant déjà aimé l’utilisateur passent devant. Le mélange départage les égalités restantes.
4. Le service appelle `UserMatchesRepository::findMatchBetween()` et crée si nécessaire la relation avec le premier candidat, marque la vue du bon côté et confie la relation à Doctrine. La transaction englobante enregistre le changement. La méthode renvoie le candidat.

**Exemple** — Camille partage trois passions avec Léa et deux avec Sam. Même si Sam a déjà aimé Camille, Léa passe en premier.

## `generateIncomingLikes(User $user, AgeRange $ageRange, int $percentage): int`

[Méthode publique](../../src/Services/ProfileService.php#L81)

La [commande app:generate-likes](../../src/Command/GenerateLikesCommand.php) utilise cette méthode pour simuler des likes reçus par `$user`. Elle appelle `UserRepository::findInAgeRange()` pour sélectionner les autres utilisateurs de la tranche d’âge, sans filtre de genre ni de vue.

Elle arrondit le nombre de candidats multiplié par `$percentage / 100`, déduit les likes déjà reçus dans la tranche et choisit au hasard les personnes manquantes. Chaque appel à `recordLike($liker, $user)` enregistre un like dirigé vers le compte cible. La transaction regroupe les écritures.

Avec 20 candidats, une cible de 30 % et 2 likes existants, elle ajoute 4 likes et renvoie `4`. Si la cible est dépassée, elle renvoie `0` et conserve les likes existants.

## `hasSeenProfile(User $user, User $profile): bool`

[Méthode publique](../../src/Services/ProfileService.php#L104)

Cherche la relation entre `$user` et `$profile`. Sans relation, elle renvoie `false`. Sinon, elle lit le champ de vue correspondant à `$user`. Le contrôleur vérifie cette valeur avant d’accepter un like. Si Camille a vu Léa, cela ne signifie pas que Léa a vu Camille.

## `likeUser(User $liker, User $liked): bool`

[Méthode publique](../../src/Services/ProfileService.php#L116)

Enregistre le like de `$liker` vers `$liked` avec `recordLike()`, puis appelle `flush()` pour écrire en base. Le résultat indique si ce geste vient de créer un match.

| Appel | Retour | Explication |
| --- | --- | --- |
| `likeUser($camille, $lea)` | `false` | Léa n’a pas encore aimé Camille. |
| `likeUser($lea, $camille)` | `true` | Les deux likes sont désormais présents. |
| `likeUser($lea, $camille)` | `false` | Le match existait déjà. |

## `recordLike(User $liker, User $liked): bool`

[Méthode privée](../../src/Services/ProfileService.php#L124)

Retrouve ou crée la relation entre les deux personnes. Elle positionne `userOneLiked` ou `userTwoLiked` selon la place de `$liker`. Si les deux likes sont présents et que le match était inactif, elle active son statut et renvoie `true`. Dans les autres cas, elle renvoie `false`.

Avant de rendre ce résultat, elle marque aussi le profil comme vu par la personne qui aime et appelle `persist()`. Elle laisse à `likeUser()` ou à la transaction de génération des likes le soin de finaliser l’écriture.

## `markProfileSeen(UserMatches $userMatch, User $viewer): void`

[Méthode privée](../../src/Services/ProfileService.php#L152)

Modifie la relation `$userMatch` en mémoire. Si `$viewer` occupe la première place, elle active `seenByUserOne`. Sinon, elle active `seenByUserTwo`. Elle laisse intacte la vue de l’autre personne et ne renvoie aucune valeur.

## `isUserOne(UserMatches $userMatch, User $user): bool`

[Méthode privée](../../src/Services/ProfileService.php#L163)

Renvoie `true` si `$user` est le même objet PHP que le premier utilisateur de la relation, ou si son identifiant non nul correspond à celui du premier utilisateur. Ce test détermine quels champs de vue et de like utiliser.
