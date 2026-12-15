# Choix techniques, repositories et transactions Doctrine

[Parcours utilisateur](../WORKFLOW.md) · [Méthodes des repositories](#repositories) · [Transactions](#transactions)

## Comment les responsabilités sont-elles réparties ?

Prenons une action concrète. Camille ouvre la page de ses matchs. Le [ProfileController](../src/Controller/ProfileController.php#L60) récupère le compte connecté, demande ses matchs à `UserMatchesRepository` et transmet le résultat à Twig. Pour cette simple lecture, le contrôleur appelle directement le repository.

La découverte d’un nouveau profil demande davantage de décisions. Il faut vérifier le quota, classer les candidats et mémoriser la vue. Le contrôleur délègue ces étapes à [ProfileService](services/ProfileService.md).

| Composant | Rôle dans le projet | Intérêt |
| --- | --- | --- |
| Contrôleur Symfony | Reçoit la requête HTTP et prépare la réponse. | Les règles de sélection peuvent aussi servir en dehors d’une page web. |
| Service | Coordonne les opérations métier, par exemple la création d’un like. | La commande de démonstration et la découverte partagent la logique de `recordLike()`. |
| Entité Doctrine | Représente une donnée et ses relations en PHP. | Une interaction relie directement deux objets `User`. |
| Repository | Regroupe les recherches autour d’une entité. | Le contrôleur peut demander les matchs sans connaître les jointures. |
| EntityManager | Suit les objets, exécute les requêtes et coordonne les écritures. | Plusieurs modifications peuvent être validées ensemble. |

`UserRepository` filtre les candidats et `UserMatchesRepository` recherche les interactions. `ProfileService` utilise leurs résultats pour décider quel profil proposer. La découverte charge ensuite tous les candidats admissibles pour les classer en PHP. Cela facilite le calcul des passions communes, mais la mémoire nécessaire augmente avec le nombre de candidats.

<a id="repositories"></a>

## Les repositories, méthode par méthode

Les trois classes de [src/Repository](../src/Repository/) héritent de `ServiceEntityRepository`. Symfony leur fournit un `ManagerRegistry`, qui permet à Doctrine de retrouver le gestionnaire chargé de l’entité. L’attribut `#[ORM\Entity(repositoryClass: ...)]` sur chaque entité indique quel repository utiliser.

### PhotoRepository

#### [`__construct(ManagerRegistry $registry)`](../src/Repository/PhotoRepository.php#L14)

Transmet le registre et `Photo::class` au constructeur parent. Toutes les recherches héritées portent alors sur les photos. C’est la seule méthode définie et active dans cette classe.

**Exemple** — Avant de supprimer une image, [PhotoService](services/PhotoService.md) compte les références au fichier avec la méthode héritée `count()`.

```php
$references = $this->entityManager->getRepository(Photo::class)->count([
    'path' => [$filename, 'uploads/profiles/'.$filename],
]);
```

Le tableau de valeurs accepte les deux écritures du chemin. Si une ligne contient encore l’une des deux, le service conserve le fichier. Compter les références suffit, sans charger les objets `Photo`.

### UserRepository

#### [`__construct(ManagerRegistry $registry)`](../src/Repository/UserRepository.php#L20)

Transmet le registre et `User::class` au parent. Grâce à cette association, [AdminController](../src/Controller/AdminController.php#L19) peut recevoir directement un `UserRepository` et appeler `count()` puis `findBy()` pour paginer les comptes.

#### [`upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void`](../src/Repository/UserRepository.php#L28)

La classe implémente `PasswordUpgraderInterface`. Cette méthode permet à Symfony de remplacer une ancienne empreinte de mot de passe lorsqu’une mise à niveau est nécessaire à la connexion.

1. Elle vérifie que le compte reçu est une instance de l’entité `User`. Sinon, elle lève `UnsupportedUserException`.
2. Elle affecte à `passwordHash` la nouvelle empreinte déjà calculée par Symfony.
3. Elle appelle `persist()` puis `flush()` pour enregistrer le changement. Elle ne renvoie aucune valeur.

Cette distinction explique pourquoi le code ne hache rien ici. À l’inscription, [UserService](services/UserService.md) reçoit le mot de passe en clair. Ici, un second hachage rendrait l’empreinte inutilisable pour vérifier le mot de passe d’origine.

#### [`findInAgeRange(User $user, AgeRange $ageRange): array`](../src/Repository/UserRepository.php#L40)

Exécute la requête préparée par `createAgeRangeQuery()` et renvoie la liste des autres utilisateurs de la tranche demandée. La génération de likes utilise cette liste complète pour calculer son pourcentage, y compris les profils déjà vus.

#### [`findUnseenProfiles(User $user, AgeRange $ageRange): array`](../src/Repository/UserRepository.php#L46)

Pour la découverte, cette méthode complète le filtre d’âge avec les genres préférés et une jointure gauche sur les interactions dans les deux sens. La jointure gauche conserve les personnes sans interaction. Si une relation existe, seul le champ de vue du visiteur détermine si le profil est encore disponible.

Par exemple, si Alex aime Camille, Camille peut encore découvrir Alex. Une fois la vue de Camille enregistrée, cette requête exclut Alex. La méthode renvoie les candidats sans les classer. Le service calcule ensuite les scores.

#### [`createAgeRangeQuery(User $user, AgeRange $ageRange): QueryBuilder`](../src/Repository/UserRepository.php#L76)

Construit une requête Doctrine qui exclut `$user` et compare les dates de naissance aux bornes de `$ageRange`. Pour une plage de 25 à 34 ans, le candidat doit avoir fêté ses 25 ans et ne pas avoir atteint ses 35 ans. Si aucun âge maximum n’est défini, seule la première condition s’applique.

Elle renvoie un `QueryBuilder`. Le code appelant peut encore ajouter des filtres avant d’exécuter la requête.

Les méthodes `findByExampleField()` et `findOneBySomeField()` visibles dans `PhotoRepository` sont des exemples commentés. PHP les ignore.

### UserMatchesRepository

#### [`__construct(ManagerRegistry $registry)`](../src/Repository/UserMatchesRepository.php#L15)

Associe le repository à [UserMatches](../src/Entity/UserMatches.php). Une ligne représente une interaction entre deux comptes. Elle peut exister dès la première vue, avant tout like. Pour comprendre les deux requêtes suivantes, il faut donc distinguer la personne qui aime et celle qui reçoit le like.

| Position de Camille | Camille a aimé l’autre personne si… | Camille a reçu un like si… |
| --- | --- | --- |
| `userOne` | `userOneLiked` vaut vrai | `userTwoLiked` vaut vrai |
| `userTwo` | `userTwoLiked` vaut vrai | `userOneLiked` vaut vrai |

#### [`findMutualLikes(User $user): array`](../src/Repository/UserMatchesRepository.php#L21)

Renvoie les relations où les deux personnes se sont aimées. [ProfileController](../src/Controller/ProfileController.php#L60) les utilise pour afficher la page des matchs.

1. `createQueryBuilder('m')` démarre une requête sur les interactions. La lettre `m` désigne une ligne de `UserMatches`.
2. Les deux `join()` relient chaque interaction à ses participants. `addSelect()` charge aussi les deux utilisateurs pour éviter de les rechercher individuellement pendant l’affichage.
3. `where()` accepte les deux positions de l’utilisateur. Les parenthèses garantissent que les deux conditions `andWhere()` sur les likes s’appliquent dans les deux cas.
4. `setParameter('user', $user)` fournit la valeur du paramètre `:user`. Doctrine utilise l’identifiant du compte pour la comparaison.
5. `orderBy('m.id', 'DESC')` trie par identifiant de relation décroissant. Une relation créée hier peut devenir un match aujourd’hui. Ce tri ne garantit donc pas l’ordre des derniers likes réciproques.
6. `getQuery()->getResult()` exécute la requête et renvoie une liste d’objets `UserMatches`, éventuellement vide.

#### [`countInteractionsByUser(array $userIds): array`](../src/Repository/UserMatchesRepository.php#L41)

[AdminController](../src/Controller/AdminController.php#L31) transmet les identifiants des comptes visibles sur la page. La méthode calcule pour chacun le nombre de likes reçus et de matchs. Une liste vide renvoie immédiatement `[]`.

Pour une liste non vide, la méthode effectue deux requêtes pour toute la page. La première traite les comptes placés en `userOne`, la seconde ceux placés en `userTwo`. Ce découpage permet de compter les likes du bon côté sans lancer une requête par compte.

- `IDENTITY()` récupère l’identifiant du participant. `IN (:userIds)` limite le calcul aux comptes demandés.
- `SUM(CASE WHEN ... THEN 1 ELSE 0 END)` ajoute un point pour chaque condition vraie. La première somme compte les likes de l’autre personne, la seconde les lignes dont `status` vaut vrai.
- `groupBy()` regroupe les lignes par participant. `getArrayResult()` fournit les totaux sous forme de tableaux.
- La boucle PHP convertit les résultats en entiers et additionne les deux positions pour chaque identifiant.

**Exemple** — Camille (7) et Léa (9) se sont aimées. Sam (12) a aussi aimé Camille, sans réponse. Alex (15) n’a aucune interaction. Pour `[7, 9, 12, 15]`, on obtient les valeurs suivantes, indépendamment de l’ordre des clés.

```php
[
    7  => ['likes' => 2, 'matches' => 1],
    9  => ['likes' => 1, 'matches' => 1],
    12 => ['likes' => 0, 'matches' => 0],
]
```

Alex est absent du tableau car aucune ligne ne le concerne. Sam apparaît avec deux zéros car il a envoyé un like sans en recevoir.

**Point de vigilance** — La page des matchs vérifie les deux indicateurs de like. Les statistiques utilisent `status`. [ProfileService::recordLike()](../src/Services/ProfileService.php#L124) active ce statut au moment du like réciproque. Si ces champs divergent en base, les deux écrans peuvent afficher des résultats différents.

#### [`findIncomingLikeIds(User $user): array`](../src/Repository/UserMatchesRepository.php#L71)

Retrouve les personnes qui ont aimé `$user`. Dans une relation, l’utilisateur peut occuper la première ou la seconde place. La méthode exécute donc deux requêtes, chacune vérifiant le like de l’autre personne.

Elle fusionne les identifiants dans un tableau comme `[12 => true, 37 => true]`. Le classement peut ainsi vérifier rapidement avec `isset($likedUserIds[12])` si le candidat 12 a déjà envoyé un like.

#### [`findMatchBetween(User $userOne, User $userTwo): ?UserMatches`](../src/Repository/UserMatchesRepository.php#L94)

Cherche une ligne `UserMatches` dans l’ordre reçu, puis dans l’ordre inverse si nécessaire. Elle renvoie la relation trouvée ou `null`. Ainsi, quand Léa répond au like de Camille, le service peut compléter la ligne créée par Camille.

### Méthodes héritées utiles dans le projet

| Méthode | Résultat et exemple |
| --- | --- |
| `find($id)` | Renvoie l’entité identifiée ou `null`. Dans la découverte, le service utilise `UserRepository::find($id)` pour rouvrir le profil courant. |
| `findOneBy($criteria)` | Renvoie une entité correspondant aux critères ou `null`. Le service cherche ainsi une relation dans un sens puis dans l’autre. |
| `findBy($criteria, $orderBy, $limit, $offset)` | Renvoie une liste. Dans l’administration, les critères vides acceptent tous les comptes, le tri place les grands identifiants en premier, puis la limite et le décalage sélectionnent une page. |
| `count($criteria)` | Renvoie le nombre de lignes correspondantes. Sans filtre, l’administration obtient le nombre total de comptes. |
| `createQueryBuilder($alias)` | Renvoie une requête en construction. On peut ajouter des jointures, des conditions et des calculs avant de demander les résultats. |

L’entité [Subscription](../src/Entity/Subscription.php) utilise le repository standard de Doctrine. Les recherches par formule et le tri par prix utilisent déjà `findOneBy()` et `findBy()`.

<a id="transactions"></a>

## Comment fonctionne `wrapInTransaction()` ?

Le nom exact dans ce projet est `EntityManager::wrapInTransaction(callable $func): mixed`. Une transaction regroupe plusieurs opérations en base pour les valider ensemble ou les annuler en cas d’échec. Le paramètre `$func` est une fonction que Doctrine exécute à l’intérieur de cette transaction. Le type `mixed` signifie que le résultat dépend de cette fonction.

### Ce que fait Doctrine dans l’ordre

Dans la version installée de Doctrine ORM (3.7.2), la méthode se trouve dans `vendor/doctrine/orm/src/EntityManager.php`.

1. `beginTransaction()` ouvre la transaction sur la connexion.
2. `$func($this)` exécute la fonction en lui passant l’EntityManager et conserve son résultat.
3. `flush()` envoie à la base les changements en attente suivis par cet EntityManager. Cela inclut les éventuels changements préparés avant l’appel.
4. `commit()` valide la transaction. Doctrine renvoie ensuite le résultat conservé à l’étape 2.
5. Si l’exécution, le `flush()` ou le `commit()` échoue, Doctrine ferme l’EntityManager et appelle `rollBack()` si la transaction est encore active. L’exception remonte au code appelant. Il faut un nouvel EntityManager pour poursuivre les écritures après cet échec.

**À retenir** — `persist()` demande à Doctrine de prendre en charge une entité. `flush()` synchronise les changements avec la base. Dans une transaction explicite, `commit()` les valide. Renvoyer `null`, `false` ou `0` est un retour normal et ne provoque aucune annulation.

### Cas 1 — Choisir un profil et mémoriser sa vue

Dans [findNextUserInPreferred()](../src/Services/ProfileService.php#L25), les deux fonctions fléchées imbriquées ont chacune un rôle. Voici la même logique décomposée pour faciliter la lecture.

```php
$select = fn (): ?User => $this->selectAndMarkNextProfile($user, $ageRange);
$findProfile = fn (): ?User => $this->entityManager->wrapInTransaction($select);
$loadProfile = fn (int $id): ?User => $this->users->find($id);

return $this->viewQuota->spendOnProfile($user, $findProfile, $loadProfile);
```

Définir une fonction avec `fn` prépare une action pour plus tard. Le quota décide laquelle appeler.

- Si Camille recharge la page, `$loadProfile` peut retrouver le profil en cours. Dans ce cas, la transaction de sélection ne démarre pas.
- Si Camille a besoin d’un nouveau profil et dispose d’une vue, `$findProfile` ouvre la transaction. `$select` choisit le candidat et prépare l’enregistrement de la vue. Doctrine appelle automatiquement `flush()` puis `commit()` avant de rendre le candidat au quota.
- Si aucun candidat ne convient, `$select` renvoie `null`. Le quota ne retire aucune vue.

### Cas 2 — Générer plusieurs likes en une opération

Dans [generateIncomingLikes()](../src/Services/ProfileService.php#L81), la fonction anonyme capture `$user`, `$ageRange` et `$percentage` avec `use (...)`. Elle calcule le nombre de likes à ajouter, appelle `recordLike()` dans une boucle puis renvoie ce nombre.

Imaginons que quatre likes soient prévus et que le troisième appel lève une exception. La transaction échoue et aucun des quatre likes de cette opération n’est validé. Si tout réussit, Doctrine synchronise les changements à la fin de la boucle et la méthode renvoie `4`.

Cela explique pourquoi `recordLike()` ne contient pas de `flush()`. La génération confie cette étape à `wrapInTransaction()`. Pour un like individuel, [likeUser()](../src/Services/ProfileService.php#L116) appelle lui-même `flush()`.

### Pourquoi utiliser aussi un verrou et un cache ?

| Mécanisme | Ce qu’il garantit dans la découverte |
| --- | --- |
| Transaction Doctrine | Regroupe la sélection et l’écriture de la vue en base. |
| Verrou Symfony | Fait attendre une deuxième requête du même visiteur pendant la lecture et la mise à jour de son quota. |
| Cache journalier | Conserve le solde et le profil courant jusqu’à minuit, heure de Paris, tant que l’entrée reste disponible. |

**Limite concrète** — [ProfileViewQuota](services/ProfileViewQuota.md) sauvegarde le compteur après le retour de la transaction. Si le cache échoue à cet instant, la vue peut déjà être enregistrée dans la base alors que le compteur n’a pas été mis à jour. Le verrou coordonne les requêtes concurrentes, mais il ne permet pas d’annuler ensemble une écriture Doctrine et une écriture dans le cache.
