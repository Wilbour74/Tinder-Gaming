# StripeSubscription — gérer les abonnements payants

[Code PHP](../../src/Services/StripeSubscription.php) · [SubscriptionController](../../src/Controller/SubscriptionController.php) · [Parcours complet](../../WORKFLOW.md)

Le service crée les liens de paiement et de changement de formule. Il vérifie ensuite les informations de Stripe avant de mettre à jour le compte dans la base de l’application.

## `__construct()`

[Constructeur public](../../src/Services/StripeSubscription.php#L16)

Symfony injecte l’EntityManager de Doctrine, la clé d’API Stripe, le secret de signature des notifications, les tarifs par formule et la configuration du portail. Les attributs `#[Autowire]` indiquent quelles variables d’environnement utiliser. Le tableau en fin de fiche récapitule leur rôle.

## `hasPlan(string $plan): bool`

[Méthode publique](../../src/Services/StripeSubscription.php#L33)

Vérifie si `$plan` figure dans le tableau des tarifs. Par exemple, `hasPlan('premium')` renvoie `true` et `hasPlan('free')` renvoie `false`. Une clé présente avec une chaîne vide passe ce test. La création du paiement vérifie ensuite le format du tarif.

## `hasWebhookSecret(): bool`

[Méthode publique](../../src/Services/StripeSubscription.php#L38)

Renvoie `true` si le secret de signature est renseigné. Le contrôleur s’en sert avant de traiter une notification Stripe. La vérification de la signature elle-même intervient dans `handleWebhook()`.

## `createCheckout(User $user, string $plan, string $successUrl, string $cancelUrl): string`

[Méthode publique](../../src/Services/StripeSubscription.php#L43)

Crée une page de paiement pour le premier abonnement de `$user` à la formule `$plan`.

1. Elle vérifie que la clé d’API est renseignée et que le tarif commence par `price_`.
2. Elle demande à Stripe une session d’abonnement pour une unité de ce tarif. Elle ajoute l’identifiant utilisateur et la formule aux métadonnées pour les retrouver après le paiement.
3. Elle indique à Stripe où renvoyer la personne après réussite ou annulation. Elle ajoute à `$successUrl` un emplacement que Stripe remplacera par l’identifiant de session.

Elle renvoie l’URL de paiement. La formule locale reste inchangée à cette étape. Une configuration manquante, un tarif mal formé ou une URL de paiement absente déclenche une `DomainException`.

## `changePlan(User $user, string $plan, string $returnUrl): string`

[Méthode publique](../../src/Services/StripeSubscription.php#L63)

Prépare un changement vers `$plan` pour un utilisateur déjà abonné. La méthode vérifie la présence de l’identifiant d’abonnement, de la clé d’API, de la configuration du portail et d’un tarif au format attendu.

Elle récupère ensuite l’abonnement chez Stripe. Il doit être actif, comporter un seul article et utiliser un tarif différent de celui demandé. Si un contrôle échoue, elle lève une `DomainException`.

Elle renvoie l’URL du portail où la personne confirme le changement. Stripe utilise `$returnUrl` pour la redirection vers l’application.

## `syncPlan(User $user): void`

[Méthode publique](../../src/Services/StripeSubscription.php#L95)

Relit l’abonnement chez Stripe pour mettre à jour la formule locale de `$user`. Sans identifiant d’abonnement ou clé d’API, elle s’arrête immédiatement. Elle ignore aussi les abonnements inactifs ou qui ne comportent pas exactement un article.

Elle cherche la formule correspondant au tarif Stripe. Si le tarif est inconnu ou la formule déjà à jour, elle s’arrête. Sinon, elle charge la formule dans le catalogue local, l’attribue au compte et enregistre le changement. Une formule configurée mais absente du catalogue déclenche une `DomainException`.

**Conséquence** — Cette méthode ne rétablit pas automatiquement la formule Free après une résiliation.

## `handleWebhook(string $payload, string $signature): void`

[Méthode publique](../../src/Services/StripeSubscription.php#L121)

Reçoit le corps brut de la requête dans `$payload` et la valeur de l’en-tête `Stripe-Signature` dans `$signature`. La bibliothèque Stripe vérifie la signature avec le secret configuré. Une signature invalide interrompt le traitement par une exception.

| Événement reçu | Action |
| --- | --- |
| `checkout.session.completed` | Transmet la session à `activatePaidSession()` pour vérifier le paiement. |
| `customer.subscription.updated` | Recherche le compte par son identifiant d’abonnement Stripe et appelle `syncPlan()` si elle le trouve. |
| Autre événement | Aucune modification. |

La méthode ne renvoie pas de valeur. Le contrôleur prépare la réponse HTTP.

## `confirmCheckout(User $user, string $sessionId): bool`

[Méthode publique](../../src/Services/StripeSubscription.php#L140)

Au retour du navigateur, vérifie que la clé d’API est renseignée et que `$sessionId` commence par `cs_test_` ou `cs_live_`, suivi de caractères alphanumériques. Elle récupère ensuite la session chez Stripe et compare l’identifiant de ses métadonnées à celui de `$user`.

Si l’un de ces contrôles échoue, elle renvoie `false`. Sinon, elle renvoie le résultat de `activatePaidSession()`. La simple visite de la page de succès ne suffit donc pas à activer la formule.

## `activatePaidSession(Session $session): bool`

[Méthode privée](../../src/Services/StripeSubscription.php#L155)

Cette méthode privée regroupe les vérifications communes au retour du navigateur et à la notification Stripe.

1. Elle exige une session d’abonnement terminée et payée, un identifiant utilisateur entier, une formule connue et un identifiant d’abonnement commençant par `sub_`. Si une condition manque, elle renvoie `false`.
2. Elle charge la formule achetée et la formule Free. Si l’une manque, si la devise diffère de l’euro ou si le total ne correspond pas au prix en centimes, elle lève une `DomainException`.
3. Elle enregistre la formule et l’identifiant Stripe uniquement si le compte n’a pas encore d’identifiant Stripe et se trouve en Free ou déjà sur la formule achetée.

Elle renvoie `true` si la mise à jour a réussi ou si le même abonnement est déjà rattaché à ce compte. Dans les autres cas, elle renvoie `false`.

**Exemple** — Stripe confirme Premium avant que la personne revienne sur le site. La notification active Premium. Au retour, la méthode reconnaît le même abonnement et peut confirmer le succès une seconde fois sans réécrire le compte.

## Configuration

| Variable | Utilisation |
| --- | --- |
| `STRIPE_SECRET_KEY` | Appels à l’API Stripe |
| `STRIPE_PRICE_PREMIUM`, `STRIPE_PRICE_EXTRA`, `STRIPE_PRICE_HARD` | Correspondance entre chaque formule et son tarif Stripe `price_…` |
| `STRIPE_WEBHOOK_SECRET` | Vérification de la signature des notifications. `hasWebhookSecret()` indique si la valeur est renseignée. |
| `STRIPE_PORTAL_CONFIGURATION` | Configuration du portail de changement de formule |

Voir le [README](../../README.md) pour la mise en place de Stripe.
