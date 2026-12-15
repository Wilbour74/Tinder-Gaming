# ProfileViewQuota — compter les vues quotidiennes

[Code PHP](../../src/Services/ProfileViewQuota.php) · [ProfileService](ProfileService.md) · [Parcours complet](../../WORKFLOW.md)

Le service compte une vue quand il trouve un nouveau profil. Il garde en mémoire le profil en cours pour qu’un rechargement de page ne coûte aucune vue supplémentaire.

## `__construct()`

[Constructeur public](../../src/Services/ProfileViewQuota.php#L17)

Symfony injecte une horloge pour connaître la date, une `LockFactory` pour créer des verrous et le cache `cache.remaining_profile_views` pour stocker les compteurs. Les opérations sur le quota prennent un verrou propre à l’utilisateur. Deux requêtes du même compte attendent ainsi leur tour. Le bloc `finally` libère le verrou même en cas d’exception.

## `onLogin(LoginSuccessEvent $event): void`

[Méthode publique](../../src/Services/ProfileViewQuota.php#L26)

Symfony appelle automatiquement cette méthode après une connexion réussie grâce à `#[AsEventListener]`. Elle récupère le compte dans `$event`. S’il s’agit d’un utilisateur de l’application, elle appelle `remaining()` pour préparer le compteur du jour. Se reconnecter ne réinitialise pas un compteur existant.

## `remaining(User $user): int`

[Méthode publique](../../src/Services/ProfileViewQuota.php#L34)

Sous verrou, récupère le compteur du jour de `$user` avec `dailyItem()`. Elle renvoie le nombre de vues restantes sans en consommer. Si une baisse de formule rend le solde interne négatif, `max(0, ...)` renvoie zéro à l’écran.

## `spendOnProfile(User $viewer, callable $findProfile, callable $loadProfile): ?User`

[Méthode publique](../../src/Services/ProfileViewQuota.php#L50)

[ProfileService](ProfileService.md) fournit le visiteur et deux fonctions que le quota peut appeler selon la situation.

1. Si le cache contient un identifiant, `$loadProfile($id)` tente de recharger ce profil. S’il existe, la méthode le renvoie immédiatement, même à zéro vue.
2. Sans profil réutilisable, un solde nul ou négatif déclenche `DailyProfileViewLimitReached`.
3. S’il reste des vues, `$findProfile()` cherche un nouveau candidat. Si la recherche renvoie `null`, la méthode renvoie aussi `null` et le solde reste inchangé.
4. Si un candidat est trouvé, la méthode déduit une vue, sauvegarde le solde et l’identifiant du profil, puis renvoie le candidat.

Le verrou couvre ces quatre étapes pour éviter qu’un double chargement consomme deux vues.

## `clearCurrentProfile(User $viewer, int $profileId): void`

[Méthode publique](../../src/Services/ProfileViewQuota.php#L82)

Après un like ou un passage, compare `$profileId` au profil mémorisé pour `$viewer`. Si les identifiants correspondent, elle retire uniquement `profileId` du cache et sauvegarde le compteur. Une ancienne requête concernant le profil 12 ne peut donc pas fermer le profil 15. La vue reste consommée.

## `dailyItem(User $user): CacheItemInterface`

[Méthode privée](../../src/Services/ProfileViewQuota.php#L99)

Construit la clé de cache `remaining.user.<id>.<date>` selon la date à Paris. L’entrée expire à minuit le lendemain, heure de Paris. La méthode renvoie l’objet de cache contenant la limite, le solde et éventuellement le profil en cours.

À la première consultation, le solde correspond à la limite de l’abonnement. Les [formules](../../src/Enum/Subscription.php) prévoient 10 vues pour Free, 25 pour Premium, 50 pour Extra et 100 pour Hard.

Si la formule change, elle applique le calcul `ancien solde + nouvelle limite - ancienne limite`. Les vues déjà consommées restent comptées. Elle sauvegarde l’entrée à sa création ou lors d’un changement de limite.

## `save(CacheItemInterface $item): void`

[Méthode privée](../../src/Services/ProfileViewQuota.php#L117)

Demande au cache d’enregistrer l’entrée `$item`. Si le cache renvoie `false`, la méthode lève une `RuntimeException` pour signaler que le quota n’a pas pu être sauvegardé. En cas de succès, elle ne renvoie rien.

## Exemple avec la formule Free

| Action | Vues restantes | Profil en cours |
| --- | ---: | --- |
| Première connexion du jour | 10 | Aucun |
| Affichage de Léa | 9 | Léa |
| Rechargement de la page | 9 | Léa |
| Passage au profil suivant, avant la recherche | 9 | Aucun |
| Recherche sans résultat | 9 | Aucun |
| Passage à Premium après une vue utilisée | 24 | Aucun |
