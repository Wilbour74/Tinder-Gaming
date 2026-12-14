# Tinder Gaming

Tinder Gaming est une application de rencontre développée avec Symfony 8.1, Twig, Doctrine ORM et MySQL. Elle permet de consulter des profils, d’envoyer des likes et d’obtenir un match lorsque deux personnes se likent.

Pour suivre les parcours et comprendre le rôle de chaque service, consulte le [workflow de l’application](WORKFLOW.md).

## Démarrer en local

Il faut PHP 8.4 ou supérieur avec `pdo_mysql`, Composer et un serveur MySQL. La CLI Symfony permet de lancer le serveur de développement. Pour les tests, active aussi `pdo_sqlite`.

1. Installe les dépendances avec `composer install`.
2. Crée un fichier `.env.local` et définis `DATABASE_URL` avec tes identifiants MySQL locaux. Par exemple, pour un serveur MySQL 8.0 sur le port 3306 :

   ```dotenv
   DATABASE_URL="mysql://app:app@127.0.0.1:3306/tinder_gaming?serverVersion=8.0.32&charset=utf8mb4"
   ```

3. Crée la base, applique les migrations et lance Symfony.

   ```bash
   php bin/console doctrine:database:create --if-not-exists
   php bin/console doctrine:migrations:migrate
   symfony serve -d
   ```

Ouvre l’adresse affichée par Symfony, puis crée un compte via `/register`. Le nouveau compte démarre en **Free**. La découverte s’ouvre sur `/` une fois connecté.

## Profils, passions et matchs

Dans **Mon profil**, tu peux modifier la description, les photos, les passions et les préférences d’âge et de genre. La case « Je recherche une relation sérieuse » est facultative.

La découverte sélectionne les profils encore jamais vus qui correspondent à tes préférences d’âge et de genre. Les profils avec le plus de passions en commun apparaissent en premier. À égalité, les profils qui t’ont déjà liké sont prioritaires, puis l’ordre est aléatoire. **Passer** affiche le profil suivant et **J’aime** enregistre un like. Si l’autre personne t’a déjà liké, l’application affiche le match.

Les passions sont définies dans l’enum [Passion](src/Enum/Passion.php) et stockées sous forme de liste JSON dans `user.passions`. Le classement des profils et les likes sont gérés dans [ProfileService](src/Services/ProfileService.php).

## Abonnements et vues

La page **Abonnements**, à l’adresse `/abonnements`, affiche les prix, les quotas et la formule actuelle. Le champ `user.id_subscription` référence le catalogue `subscription`, partagé par tous les utilisateurs.

| Formule | Prix | Vues par jour |
| --- | ---: | ---: |
| Free | 0 € | 10 |
| Premium | 5 €/mois | 25 |
| Extra | 10 €/mois | 50 |
| Hard | 15 €/mois | 100 |

[ProfileViewQuota](src/Services/ProfileViewQuota.php) crée une entrée dans Symfony Cache à la connexion, si elle manque. La découverte utilise la même clé et retire une vue par profil trouvé. En l’absence de profil à montrer, le quota reste identique. Un verrou Symfony empêche deux requêtes simultanées de consommer la même vue.

Le compteur expire à **minuit, heure de Paris**. En cas de changement de formule dans la journée, les vues déjà consommées restent comptées. Si le cache est effacé, le prochain accès recrée le quota complet.

## Stripe en mode test

### Démonstration pour l’enseignant

Le fichier `stripe.env` remis séparément contient les paramètres du compte Stripe de test. Depuis la racine du projet, ajoute son contenu à ton `.env.local` en conservant la configuration de ta base de données.

```bash
cat /chemin/vers/stripe.env >> .env.local
```

Connecte-toi avec un compte Free, ouvre **Abonnements**, puis choisis une offre. Sur Stripe Checkout, utilise la carte de test `4242 4242 4242 4242`, une date d’expiration future et un CVC à trois chiffres. Termine le paiement et reviens sur le site pour voir la formule activée. Tu peux ensuite essayer **Passer à** sur une autre offre. Le retour depuis Stripe suffit pour cette démonstration.

### Configuration d’un autre compte Stripe

Pour utiliser ton propre compte de test, crée trois tarifs mensuels en euros et renseigne les valeurs suivantes dans `.env.local`.

| Variable | Valeur |
| --- | --- |
| `STRIPE_SECRET_KEY` | Clé secrète de test `sk_test_…` |
| `STRIPE_PRICE_PREMIUM` | Identifiant `price_…` de Premium à 5 €/mois |
| `STRIPE_PRICE_EXTRA` | Identifiant `price_…` d’Extra à 10 €/mois |
| `STRIPE_PRICE_HARD` | Identifiant `price_…` de Hard à 15 €/mois |
| `STRIPE_WEBHOOK_SECRET` | Secret `whsec_…` affiché par la CLI Stripe si tu veux tester le webhook |
| `STRIPE_PORTAL_CONFIGURATION` | Identifiant `bpc_…` de la configuration du portail Stripe qui autorise les changements de tarif |

Pour tester le webhook, laisse la CLI Stripe tourner pendant le paiement et adapte le port à celui de Symfony.

```bash
stripe listen --events checkout.session.completed,customer.subscription.updated --forward-to http://localhost:8000/stripe/webhook
```

Depuis un compte Free, choisis une offre sur **Abonnements**. Le webhook vérifie la signature, le statut du paiement et le montant, puis enregistre la formule et l’identifiant de l’abonnement Stripe. La page de retour peut aussi confirmer le paiement auprès de Stripe pour le compte connecté.

Pour changer entre Premium, Extra et Hard, active la modification des moyens de paiement et des abonnements dans la configuration du portail Stripe, puis autorise les trois tarifs mensuels. Le bouton **Passer à** ouvre une confirmation Stripe pour l’abonnement en cours. Le site synchronise la formule au retour du portail ou à la réception de `customer.subscription.updated`. Un ancien compte payant peut être rattaché à Stripe en rouvrant son lien de confirmation Checkout après la migration. La logique Stripe est dans [StripeSubscription](src/Services/StripeSubscription.php).

## Données de démonstration

Sur une base de développement, la commande suivante remplace les données par 500 comptes Free avec des passions et des portraits [Random User](https://randomuser.me/documentation). Les portraits sont téléchargés dans `public/uploads/profiles/` lors du premier chargement, puis réutilisés.

```bash
php bin/console doctrine:fixtures:load
php bin/console cache:pool:clear cache.remaining_profile_views
```

Pour trouver un identifiant de connexion de test, liste quelques comptes. Le mot de passe des comptes générés est `password`.

```bash
php bin/console dbal:run-sql 'SELECT id, username FROM user ORDER BY id LIMIT 5'
```

## Administration et suppression de compte

Donne le rôle administrateur à un compte existant en indiquant son identifiant numérique. Connecte-toi ensuite avec ce compte pour accéder directement à `/admin`.

```bash
php bin/console app:user:grant-admin 42
```

La page liste les utilisateurs, leur formule, leurs likes reçus et leurs matchs. Un administrateur peut modifier ou supprimer un compte. Chaque membre peut aussi supprimer le sien depuis **Mon profil**. La facturation Stripe se gère séparément.

## Commandes utiles

```bash
php bin/console app:subscription:set 42 premium
php bin/console app:generate-likes 42 30 --age-range=25-34
php bin/phpunit
```

Dans ces exemples, remplace `42` par l’identifiant du compte concerné. La deuxième commande vise 30 % de likes reçus parmi les profils de la tranche d’âge choisie. Sans `--age-range`, elle utilise la préférence du compte.
