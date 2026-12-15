# Comment fonctionne My Tinder

Ce document suit le parcours d’un utilisateur, de l’inscription à la souscription. Pour l’installation, les données de démonstration et la configuration Stripe, voir le [README](README.md).

[Choix techniques, repositories et fonctionnement de `wrapInTransaction()`](docs/choix-techniques.md)

## Les cinq services

| Service | Responsabilité | Appelé par |
| --- | --- | --- |
| [UserService](docs/services/UserService.md) ([PHP](src/Services/UserService.php)) | Crée le compte avec la formule Free, hache le mot de passe et enregistre les modifications du profil. | `UserController` |
| [PhotoService](docs/services/PhotoService.md) ([PHP](src/Services/PhotoService.php)) | Déplace les fichiers envoyés, associe les photos au compte et supprime les photos retirées. | `UserController` |
| [ProfileService](docs/services/ProfileService.md) ([PHP](src/Services/ProfileService.php)) | Sélectionne les profils, mémorise les vues, enregistre les likes et détecte les matchs. | `ProfileController` et la commande `app:generate-likes` |
| [ProfileViewQuota](docs/services/ProfileViewQuota.md) ([PHP](src/Services/ProfileViewQuota.php)) | Initialise et met à jour le nombre de vues restantes dans le cache. | Symfony à la connexion, puis `ProfileService` pendant la découverte |
| [StripeSubscription](docs/services/StripeSubscription.md) ([PHP](src/Services/StripeSubscription.php)) | Crée la session de paiement et active la formule après réception d’une confirmation signée de Stripe. | `SubscriptionController` |

## 1. Inscription et connexion

1. Sur `/register`, [UserController](src/Controller/UserController.php) crée un utilisateur et lui associe le formulaire [UserType](src/Form/UserType.php). Le formulaire collecte les informations du profil, le mot de passe, les passions et les préférences de recherche.
2. Une fois le formulaire validé, `UserService::registerUser()` récupère la formule Free, hache le mot de passe et enregistre l’utilisateur avec Doctrine.
3. Le contrôleur redirige vers la découverte. Symfony demande à l’utilisateur de se connecter sur `/login` si nécessaire.
4. Après une connexion réussie, Symfony émet `LoginSuccessEvent`. `ProfileViewQuota::onLogin()` crée l’entrée de cache du jour si elle manque.

## 2. Modification du profil et des photos

L’écran **Mon profil** utilise `/user/edit/{id}`. `UserController` vérifie que le profil appartient à l’utilisateur connecté. `UserService::updateUser()` enregistre les modifications et hache le nouveau mot de passe seulement si le champ a été renseigné.

Les passions sont enregistrées dans la colonne JSON `user.passions`, par exemple `["sport", "musique"]`. [L’enum Passion](src/Enum/Passion.php) définit les choix et leurs libellés. Les passions du profil servent aussi au classement dans la découverte.

Pour ajouter une photo, le contrôleur valide le [formulaire PhotoType](src/Form/PhotoType.php). Ensuite, `PhotoService::uploadPhoto()` enregistre le fichier sous un nom généré dans `public/uploads/profiles/` et `addPhoto()` enregistre son chemin et son propriétaire en base. Pour la supprimer, le contrôleur vérifie le propriétaire et le jeton CSRF, puis `deletePhoto()` retire le fichier et l’entrée en base.

## 3. Découverte et quota de vues

Sur `/`, [ProfileController](src/Controller/ProfileController.php) appelle `ProfileService::findNextUserInPreferred()`. Le service utilise les préférences d’âge et de genre pour sélectionner les profils compatibles que l’utilisateur n’a pas encore vus. Sans préférences d’âge ou de genre, la sélection est vide.

Le classement se fait selon trois critères, dans cet ordre.

1. Le nombre de passions en commun, calculé avec `array_intersect()`.
2. Un like déjà reçu du profil candidat.
3. Un ordre aléatoire si les deux critères précédents sont à égalité.

`ProfileViewQuota::spendOnProfile()` encadre la sélection. Le quota est enregistré dans `cache.remaining_profile_views` avec une clé par utilisateur et par jour. La valeur comprend le plafond de la formule et le nombre de vues restantes. Un verrou par utilisateur évite que deux requêtes simultanées consomment la même dernière vue.

- **Profil trouvé** — `ProfileService` marque le profil comme vu en base et le quota retire une vue.
- **Aucun profil trouvé** — la page affiche un état vide et le quota ne diminue pas.
- **Quota épuisé** — la découverte répond avec le statut HTTP `429` et affiche la limite atteinte.

La clé expire à minuit, heure de Paris. La prochaine connexion ou consultation initialise le nouveau quota si la clé manque. Lors d’un changement de formule, le service ajuste le plafond en gardant le nombre de vues consommées depuis le début de la journée. Le cache est la seule source du compteur. Un vidage du cache réinitialise donc le quota.

## 4. Likes et matchs

Cliquer sur **Passer** ouvre à nouveau la découverte. Cliquer sur **J’aime** envoie un `POST /profiles/{id}/like`. Le contrôleur vérifie que l’utilisateur est connecté, qu’il a déjà vu le profil, qu’il ne s’agit pas de son propre profil et que le jeton CSRF est valide.

`ProfileService::likeUser()` réutilise la ligne correspondante dans `user_matches`, ou en crée une si le duo n’existe pas encore. Cette ligne distingue les deux sens de consultation et de like. Quand les deux likes sont enregistrés pour la première fois, le statut devient un match. Le contrôleur transmet le message à [profile-like.js](public/js/profile-like.js), qui ouvre la fenêtre de match avant de passer au profil suivant.

La commande `app:generate-likes` utilise la même logique pour simuler des likes reçus sur les profils de démonstration. Elle prend un utilisateur, un pourcentage cible et, en option, une tranche d’âge.

## 5. Souscription et confirmation Stripe

La page `/abonnements` lit le catalogue `subscription`. Chaque compte référence sa formule avec `user.id_subscription`. Le parcours Checkout actuel couvre la première souscription d’un compte Free.

1. **Souscrire** envoie un `POST /stripe/checkout/{plan}`. [SubscriptionController](src/Controller/SubscriptionController.php) vérifie le jeton CSRF, la formule demandée et l’abonnement actuel.
2. `StripeSubscription::createCheckout()` ouvre une session Checkout avec le prix configuré côté serveur et ajoute l’identifiant utilisateur et la formule aux métadonnées. Le navigateur est redirigé vers Stripe.
3. Après paiement, Stripe envoie `checkout.session.completed` à `POST /stripe/webhook`. Le service vérifie la signature, le statut payé, la devise et le montant attendu.
4. Le service met à jour `user.id_subscription` seulement si le compte est encore en Free. Si Stripe livre deux fois la confirmation, la seconde tentative ne modifie plus le compte.
5. Le retour navigateur sur `/stripe/success` affiche un message et redirige vers le catalogue. En cas d’annulation, `/stripe/cancel` affiche le message correspondant. L’activation dépend du webhook signé.

À la prochaine utilisation de la découverte, `ProfileViewQuota` lit le plafond de la nouvelle formule et applique la différence au compteur du jour.

## 6. Données de démonstration

[AppFixtures](src/DataFixtures/AppFixtures.php) prépare un catalogue de formules s’il manque des entrées, crée les profils Free et choisit leurs passions et préférences. Les portraits de test proviennent de l’API Random User et sont réutilisés depuis `public/uploads/profiles/` après téléchargement. Le service `PhotoService` s’occupe des fichiers envoyés par les utilisateurs depuis leur profil.
