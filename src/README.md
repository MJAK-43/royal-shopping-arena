# Royal Shopping Arena

Jeu web multijoueur mobile construit avec Laravel 13, Vue 3, TypeScript, Inertia et Tailwind.

## Installation locale

Prérequis : PHP 8.3+, Composer, Node 22+ et npm.

```text
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
php artisan admin:create
php artisan serve
```

## Qualité

```text
php artisan test
node node_modules/vue-tsc/bin/vue-tsc.js --noEmit
npm run build
npm audit --omit=dev
```

Consultez `docs/PROJECT_STATE.md`, `docs/GAME_RULES.md`, `docs/ARCHITECTURE.md` et `docs/DEPLOYMENT.md` avant de poursuivre une phase.
