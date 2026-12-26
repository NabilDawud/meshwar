# Meshwar Project Architecture Rules

## Core Stack
- **Backend**: Laravel 13, PHP 8.4, MySQL 8.0
- **Frontend Architecture**: Mobile-first PWA (Blade + Tailwind CSS + Alpine.js)
- **Maps**: MapLibre GL JS with OpenStreetMap map tiles
- **Auth**: Google sign-in only (Laravel Socialite), no passwords
- **Testing**: PHPUnit for the backend, `node --test` for the scripts in `resources/js`, a real browser to look at the screens

## Non-Negotiable Standards
1. **Mobile Native Feel**:
   - Every view must look and act like a native iOS application.
   - Respect `env(safe-area-inset-top)` and `env(safe-area-inset-bottom)`.
   - Prevent elastic bounce on static chrome. People can always zoom with two fingers.
2. **Arabic & RTL by Default**:
   - All components must use CSS logical properties (`ms-`, `me-`, `ps-`, `pe-`, `start-`, `end-`).
   - Line height must accommodate Arabic diacritics (`leading-relaxed`).
3. **Offline Resilience**:
   - Critical read operations and forms must degrade gracefully without network.
   - Cache static assets via our own Service Worker (`public/sw.js`).
4. **Superpower TDD**:
   - Every feature must have an automated test before being marked complete.
