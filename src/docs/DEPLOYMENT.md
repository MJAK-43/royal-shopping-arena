# Préparation du déploiement Plesk

## Audit du 20 novembre 2026

- AlmaLinux 9.9, Plesk Obsidian 18.0.82.4.
- PHP Plesk 8.3.37 disponible et compatible Laravel 13.
- MariaDB 10.5.29 active.
- Nginx et Apache actifs.
- Redis installé mais inactif.
- 356 Go disponibles et environ 36 Go de mémoire disponible.
- `christmas.inovixora.com` absent de l'inventaire Plesk.

Aucun service, domaine, pare-feu ou site existant n'a été modifié pendant l'audit.

## Stratégie proposée

1. Créer le sous-domaine et son abonnement dans Plesk avec une racine dédiée pointant vers `httpdocs/public`.
2. Sélectionner PHP 8.3 FPM dédié pour ce seul domaine.
3. Créer une base et un utilisateur MariaDB dédiés.
4. Déployer une release versionnée hors de `public`, puis lier la racine publique.
5. Installer Composer dans le contexte de l'abonnement ou livrer `vendor` depuis une CI compatible Linux.
6. Définir `.env` hors Git, lancer `php artisan migrate --force`, caches Laravel et build Vite.
7. Créer l'administrateur par `php artisan admin:create` avec saisie masquée.
8. Activer HTTPS avant les cookies Secure.
9. En Phase 2 seulement, ajouter Redis, Reverb et workers sous systemd/Supervisor avec ports locaux et proxy WSS propre au domaine.

## Sauvegarde et retour arrière

- Sauvegarde Plesk de la base et de la release avant chaque migration.
- Releases horodatées et lien `current` pour bascule atomique.
- Retour arrière : maintenance, restauration DB si migration non réversible, repointage vers la release précédente, vidage des caches, contrôle `/up`.

Le déploiement n'est pas autorisé tant que le domaine, la base dédiée, le certificat et la procédure de sauvegarde ne sont pas validés.
