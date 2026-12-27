# Client des factures brouillon — 1.0.1

Module externe pour Dolibarr 24.0.5. Aucune modification du cœur ni table supplémentaire.

[Télécharger le ZIP installable depuis les versions GitHub](https://github.com/cmfpmatik/dolibarr-draftcustomer/releases/latest) · [Licence GPL-3.0-or-later](LICENSE)

[Voir la démo de 16 secondes (MP4)](https://github.com/cmfpmatik/dolibarr-draftcustomer/releases/download/v1.0.1/DraftCustomer-demo.mp4) · Interface reconstituée à partir d’un changement de client effectué sur Dolibarr 24.0.5.

## Correctif 1.0.1

Le lien « Changer le client facturé » fournit désormais le jeton CSRF de Dolibarr. Cela évite une erreur 403 lors de l’ouverture du formulaire avec le contrôle strict des requêtes GET. Aucun changement de permission ni de schéma de base de données.

## Installation
1. Dans Accueil > Configuration > Modules/Applications > Déployer/Installer un module externe, déposer le ZIP. Autre possibilité, extraire le répertoire draftcustomer dans htdocs/custom.
2. Activer le module Client des factures brouillon (DraftCustomer). Il requiert Tiers et Factures clients.
3. Dans Utilisateurs et groupes, ouvrir la fiche de la personne ou du groupe, puis Permissions. Accorder « Changer le client d’une facture brouillon » dans le bloc du module. Le droit est désactivé par défaut pour les comptes ordinaires. Les droits de lecture et de création/modification des factures et l’accès au tiers sont aussi nécessaires.
4. Si nécessaire, rouvrir la session. Aucun paramètre dans Configuration > Divers n’est nécessaire.

## Utilisation
Dans le bandeau d’une facture client standard en brouillon, cliquer sur Changer le client facturé. Sélectionner un autre client actif, confirmer et enregistrer. L’identifiant de la facture reste identique. Le module efface la référence client et le RIB du tiers. Il conserve les lignes, les prix, les taxes, la devise, les notes et les conditions de paiement sans les recalculer. Relire ces données et les champs complémentaires avant validation.

Les comptes externes ne peuvent pas utiliser la fonction. Les brouillons liés à un projet, une facture source, un modèle récurrent, un paiement, une remise exceptionnelle, un contact externe, des documents ou des objets liés sont bloqués. En cas de blocage, envisager de cloner vers le bon client. Le module ne supprime pas les fichiers.

Désactiver le module pour retirer la fonction. Les changements de client déjà enregistrés restent en base.
Identifiant local du module 548863. Permission 54886301. Vérifier la disponibilité de ces identifiants avant un déploiement sur une autre instance.
