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

## Déploiement réalisé

1. Sous-domaine Plesk `christmas.inovixora.com` sous l'abonnement `inovixora.com`.
2. PHP 8.3 FPM dédié, racine web `christmas.inovixora.com/current/public`.
3. Base et utilisateur MariaDB dédiés ; cache, sessions et files utilisent les tables Laravel dédiées.
4. Release versionnée `20261120204407-9018c00`, activée par un lien relatif `current` compatible avec le chroot Plesk.
5. Dépendances Composer de production, build Vite, migrations, seeders et caches Laravel appliqués.
6. Certificat Let's Encrypt actif et redirection HTTPS Plesk activée.
7. Services systemd actifs : `royal-arena-reverb`, `royal-arena-queue` et `royal-arena-scheduler`.
8. Reverb écoute uniquement sur `127.0.0.1:8095` et est exposé par le proxy WSS du sous-domaine.
9. Redis global est resté inactif afin de ne pas modifier le comportement des autres applications du serveur.
10. Le premier compte administrateur reste à créer avec `php artisan admin:create` dès que son adresse est confirmée.

Le planificateur doit tourner avec `schedule:work`, et non uniquement avec un cron par minute, car les échéances de phase sont vérifiées à la seconde. `BROADCAST_CONNECTION=reverb` et les variables `REVERB_*`/`VITE_REVERB_*` doivent être uniques et générées au déploiement. Restreindre `allowed_origins` au domaine de production avant ouverture publique.

## Sauvegarde et retour arrière

- Sauvegarde Plesk de la base et de la release avant chaque migration.
- Releases horodatées et lien `current` pour bascule atomique.
- Retour arrière : maintenance, restauration DB si migration non réversible, repointage vers la release précédente, vidage des caches, contrôle `/up`.

Le script `scripts/deploy_production.py` conserve l'environnement actif, sauvegarde la base avant les migrations suivantes et effectue une bascule atomique. `scripts/verify_production.py` contrôle ensuite la release, les pages publiques, les services, les migrations et le certificat.
