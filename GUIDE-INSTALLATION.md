# LinkBay : guide d'installation et d'utilisation

Merci d'avoir choisi **LinkBay**, le connecteur eBay pour PrestaShop.
Ce guide vous accompagne de l'installation jusqu'à la synchronisation de vos stocks et de vos prix.

---

## 1. Présentation

LinkBay **importe vos annonces eBay** dans PrestaShop et **synchronise vos stocks** dans les deux sens, en continu grâce au cron intégré. Il gère aussi vos **commandes eBay** (client, adresse, produits), les **déclinaisons**, les **taxes**, le **multi-marketplace**, un **stock tampon** et des **prix dynamiques**.

> **Aucun compte développeur eBay n'est requis.** L'application eBay et le service d'activation sont fournis par Beassisted : il suffit de cliquer sur **« Se connecter à eBay »** et d'autoriser votre compte vendeur.

---

## 2. Prérequis

| Élément | Prérequis |
|---|---|
| PrestaShop | 1.7.8 ou supérieur |
| PHP | 7.4 ou supérieur |
| eBay | Un compte **vendeur** actif |

---

## 3. Installation

1. Dans le back-office PrestaShop : **Modules → Module Manager**.
2. Cliquez **« Ajouter un module »** puis déposez le fichier `linkbay.zip`.
3. Cliquez **« Installer »**. Le module crée ses propres tables et son menu **LinkBay** (aucune table PrestaShop modifiée).

---

## 4. Connexion à eBay

1. Allez dans **LinkBay → Configuration**.
2. Cliquez **« Se connecter à eBay »**.
3. Connectez-vous à votre compte **vendeur eBay** et **autorisez** l'application.
4. La boutique récupère automatiquement ses jetons d'accès : aucun code n'est à saisir.

> ⚠️ **Mode maintenance** : désactivez le mode maintenance pendant la connexion (**Paramètres de la boutique → Général → Maintenance → « Activer la boutique »**). Le retour d'eBay passe par une URL de la boutique, bloquée tant que la maintenance est active.

> 💬 Besoin d'aide ? **contact@beassistnow.com**

---

## 5. Réglages recommandés

Dans **LinkBay → Configuration** :

- **Identifiant eBay** : votre nom d'utilisateur vendeur (ex. `bridgefurb`). Il est détecté automatiquement à partir de votre première commande eBay.
- **Places de marché eBay** : cochez le ou les sites eBay où vous vendez (France, Allemagne, Royaume-Uni…).
- **Règle de taxe pour les produits importés** : choisissez la règle PrestaShop à appliquer **aux produits importés**. eBay inclut la TVA ; le module convertit en prix HT.
  - ⚠️ Si vous utilisez un **module de TVA tiers**, sélectionnez **« Aucune règle de taxe »** pour éviter tout conflit.
- **Catégorie PrestaShop par défaut** : la catégorie de destination.
- **Stock tampon** : gardez une marge de sécurité (ex. envoyer 80 % du stock réel).
- **Règles de prix compétitives (prix dynamiques)** : créez vos règles (ex. « si stock > 50, baisse de 5 % ; si stock < 5, hausse de 10 % »).
- **Mode démo** : désactivé par défaut. Activez-le pour tester le module avec un catalogue simulé, sans compte eBay.

---

## 6. Utilisation

### Import automatique
Le **cron intégré** importe vos annonces actives et synchronise les stocks. La fréquence est configurable (défaut : 15 min) et aucun cron serveur n'est nécessaire. Le premier import peut prendre plusieurs minutes selon le nombre de produits (plus de 2 heures pour certaines boutiques dépassant 500 produits).

### Import manuel
**LinkBay → Import** : parcourez les catégories eBay via la **liste déroulante**, cochez les annonces, puis **« Importer la sélection »**.

### Commandes eBay
Le module recrée vos commandes eBay dans PrestaShop (client, adresse, produits), les marque comme payées et met à jour le stock automatiquement.

### Tableau de bord
**LinkBay → Tableau de bord** : une checklist des problèmes à corriger, avec **« Réparer automatiquement »** (ex. combinaisons obsolètes, échecs d'import, images manquantes). Un clic suffit.

---

## 7. Compatibilité avec vos autres modules

- LinkBay ne gère **que les produits mappés vers eBay**. Il ne modifie pas les produits que vous gérez ailleurs.
- Il ne change **jamais** les réglages de TVA globaux de la boutique.
- La carte **« Compatibilité & conflits »** de la configuration liste les modules actifs qui réagissent aussi aux modifications de produit.
- **TVA** : si un module tiers gère la TVA, choisissez **« Aucune règle de taxe »** dans LinkBay : le module tiers continue de fonctionner, sans conflit.

---

## 8. Dépannage

| Problème | Solution |
|---|---|
| « invalid_grant » au retour d'eBay | Connexion déjà réussie (double appel du callback). Rechargez le back-office. |
| Annonces non trouvées | Vérifiez votre **identifiant eBay** et vos **places de marché** cochées. |
| Prix inchangés | Assurez-vous qu'une règle de prix correspond bien au stock actuel. |
| Connexion perdue | Cliquez à nouveau **« Se connecter à eBay »** dans la configuration. |

---

## 9. Support

📧 **contact@beassistnow.com** : Beassisted se tient à votre disposition pour la configuration et toute question.

---

*LinkBay · © Beassisted*
