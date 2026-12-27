<p align="center">
  <img src="public/images/og-preview.png" alt="مشوار - شبكة المواصلات الحية بغزة" width="600" style="border-radius: 16px; box-shadow: 0 4px 20px rgba(0,0,0,0.15);" />
</p>

<h1 align="center">مشوار | Mishwar</h1>

<p align="center">
  <strong>شبكة المواصلات الحية والرحلات الخاصة في قطاع غزة | Gaza Offline-First Live Transit & Private Charter PWA</strong>
</p>

<p align="center">
  <a href="https://github.com/NabilDawud/meshwar/actions/workflows/ci-cd.yml"><img src="https://github.com/NabilDawud/meshwar/actions/workflows/ci-cd.yml/badge.svg" alt="Checks" /></a>
  <a href="https://meshwar.apps.taqat.academy"><img src="https://img.shields.io/badge/Live%20Demo-meshwar.apps.taqat.academy-0d9488?style=flat-square&logo=googlechrome&logoColor=white" alt="Live Demo" /></a>
  <img src="https://img.shields.io/badge/PHP-8.4-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.4" />
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel 13" />
  <img src="https://img.shields.io/badge/Server-FrankenPHP-00ADD8?style=flat-square&logo=caddy&logoColor=white" alt="FrankenPHP" />
  <img src="https://img.shields.io/badge/PWA-Offline%20First-059669?style=flat-square" alt="PWA Offline First" />
</p>

<p align="center">
  فكرة وتطوير: <a href="https://github.com/NabilDawud"><strong>نبيل داود</strong></a>، صاحب المشروع
  <br />
  Created, developed and owned by <a href="https://github.com/NabilDawud"><strong>Nabil Dawud</strong></a>
</p>

---

## 🌐 Live Application

- **Production URL:** [https://meshwar.apps.taqat.academy](https://meshwar.apps.taqat.academy)
- **Status Endpoint:** `GET /api/health`
- **PWA Manifest:** Supported on mobile Safari & Chrome for full-screen home-screen installation.

---

## 📖 About Mishwar (عن مشوار)

**مشوار (Mishwar)** is an offline-first, high-resilience transit network and private trip charter application designed specifically for the unique infrastructure realities of the **Gaza Strip**. 

Built to handle unstable power, low bandwidth (2G/EDGE), network outages, and mobile SIM swapping, Mishwar empowers riders and drivers to navigate core arterial corridors (طريق صلاح الدين وشارع الرشيد الساحلي) with certainty, privacy, and zero data waste.

---

## 🌟 Key Capabilities

### 1. 🧭 Offline-First Trip Planner (المخطط بدون إنترنت)
- Computes multi-leg transit itineraries locally on the device using an in-memory graph of verified Gaza landmarks and intersections.
- Zero server queries required once cached: works seamlessly during complete internet blackouts.

### 2. 🗺️ Live Corridor Transit & Active Vehicles
- Real-time map pins and status tracking for transit vehicles running daily corridors (Salah al-Din, Al-Rashid Coastal Road).
- Displays last-known GPS coordinates with explicit age indicators (e.g. *"آخر موقع: دوار الكويت، منذ 3 دقائق"*), avoiding algorithmic hallucinations or speculative arrival times.

### 3. 🚕 Special Requests & Direct Messaging (مشاوير خاصة ومراسلة)
- Custom point-to-point charter requests across governorates (Rafah, Khan Yunis, Deir al-Balah, Gaza City, North Gaza).
- Drivers submit binding quotes in shekels (₪ / ILS) with direct chat negotiations and instant offer acceptance.

### 4. 🔒 Privacy-Gated Communication & Tap-to-Call
- **Strict Privacy Rule:** The phone numbers of riders and drivers remain completely hidden from each other until a booking is confirmed or an offer is accepted.
- Instant `tel:` dialer integration for rapid coordination in low-signal environments.

### 5. 🛡️ Gaza-Adaptive Profile Security
- **SIM Resiliency:** Allows up to 3 phone number modifications per rolling 24-hour window (accommodating Jawwal 059 / Ooredoo 056 swaps and typo corrections).
- **In-Ride Lock:** Changes to identity or phone number are strictly prohibited while an active ride or booking is underway.

### 6. 🚗 Diverse Vehicle Types & Trailers ('Ajala)
- Strict 1:1 relationship between Driver and Vehicle.
- Supports cars, microbuses, and **'Ajala (عجلة)** (passenger trailers/carts towed by vehicles) with street photos so riders recognize their vehicle.

---

## 🛠️ Technology Stack

| Layer | Technology |
| :--- | :--- |
| **Backend Framework** | Laravel 13 running on **PHP 8.4** |
| **Web Server / Runtime** | **FrankenPHP** (Caddy-powered) |
| **Database** | MySQL 8.0 (Production) / SQLite in-memory and MySQL 8.0 (Tests) |
| **Frontend & UI** | Blade + Tailwind CSS (RTL logical properties: `ms-*`, `me-*`) + Alpine.js |
| **Maps & Geospatial** | MapLibre GL JS + OpenStreetMap map tiles |
| **Authentication** | Google sign-in only (Laravel Socialite), no passwords |
| **Continuous Integration** | GitHub Actions (Pint, Vite build, Node and PHPUnit tests, package security) |
| **Deployment** | Started by hand from the hosting platform, see [the deployment guide](docs/DEPLOYMENT.md) |

---

## 🚀 Quickstart for Developers

### 1. Prerequisites
- PHP 8.4+
- Composer 2+
- Node.js 24+ & npm

### 2. Setup
```bash
# Clone the repository
git clone https://github.com/NabilDawud/meshwar.git
cd meshwar

# Install dependencies
composer install
npm install

# Setup environment
cp .env.example .env
php artisan key:generate

# Run database migrations
php artisan migrate

# Build frontend assets
npm run build
```

### 3. Running Automated Tests
Mishwar adheres strictly to **Test-Driven Development (TDD)** and evidence-based verification:

```bash
# Run all PHP tests
php artisan test --compact

# Run the tests of the scripts that run on the phone
npm test

# Run the browser tests, on an empty database of their own (the first time: npx playwright install --only-shell chromium)
npm run build && npm run test:browser

# Check code formatting with Laravel Pint
vendor/bin/pint --test
```
