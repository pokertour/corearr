<div align="center">
  <img src="public/assets/logo/logo.svg" width="128" height="128" alt="CoreArr Logo">
  
  # CoreArr Management Suite
  
  **Une interface premium pour centraliser vos services média.**
  
  *A unified, modern, and high-performance dashboard for your "Arr" ecosystem.*
  
  [![Laravel](https://img.shields.io/badge/Laravel-13.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
  [![PHP](https://img.shields.io/badge/PHP-8.4%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://php.net)
  [![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-v4-06B6D4?style=for-the-badge&logo=tailwind-css&logoColor=white)](https://tailwindcss.com)
  [![Livewire](https://img.shields.io/badge/Livewire-v4-FB70A9?style=for-the-badge&logo=livewire&logoColor=white)](https://livewire.laravel.com)
  [![License](https://img.shields.io/badge/License-MIT-green?style=for-the-badge)](LICENSE)
</div>

<br />

## 🚀 Overview

**CoreArr** is a premium management suite designed to centralize and enhance your media automation experience. Built on the bleeding edge of the Laravel ecosystem, it provides a sleek, responsive, and unified interface for **Sonarr**, **Radarr**, **Prowlarr**, and your download clients.

Gone are the days of switching between multiple tabs. CoreArr brings everything into one beautiful view, optimized for both speed and aesthetics.

---

## ✨ Key Features

### 📊 Consolidated Dashboard
- **Aggregate Telemetry**: Real-time stats from Sonarr, Radarr, and qBittorrent in one place.
- **Unified Calendar**: See upcoming releases and air dates from all services in a single integrated timeline.
- **System Health**: Monitor the status of all your connected services at a glance.

### 🎬 Media Management
- **Unified Library**: Browse your entire movie and TV show library without leaving the app.
- **Deep Integration**: Full support for Sonarr/Radarr v3 API, including monitoring, downloading, and file management.
- **Smart History**: Track events and downloads across all your indexers.

### 📥 Real-time Torrent Control
- **qBittorrent Native**: Full control over your downloads (Pause, Resume, Delete).
- **v5.0+ Compatible**: Ready for the latest qBittorrent versions (Stop/Start API support).
- **Live Sync**: Real-time progress updates via Livewire.

### 🔍 Indexer Integration
- **Prowlarr Support**: Manage your indexers and test connectivity directly within CoreArr.
- **Interactive Search**: Search for releases and trigger downloads instantly.

### 🔔 Push Notifications & Activity Feed
- **Installable PWA**: Add CoreArr to your phone's home screen or your desktop dock (offline page included).
- **Web Push**: Get notified when a download finishes, a release is grabbed or imported, a disk is almost full, an indexer goes down or a health check fails — even when the app is closed.
- **Per-category preferences**: Choose what you want to receive from *Profile & Security → Push notifications*.
- **Real-time webhooks**: Add a *Webhook* connection in Sonarr/Radarr (*Settings → Connect*) with the URL shown in *Settings → Real-time notifications*.
- **Activity page & notification center**: Every event is kept for 30 days and can be filtered by category.

### 📅 Release Calendar
- **Month view** (desktop) and **agenda** (mobile) of upcoming episodes (Sonarr) and movie releases — cinema, digital, physical (Radarr).
- **Jellyseerr requests included**: requested titles are flagged with who asked for them, and requests not yet in Sonarr/Radarr still appear (next episode, release dates).
- Filters (all / requests / movies / series); click a release to open its media details.
- **Release-day notifications**: every morning (`COREARR_RELEASE_NOTIFICATION_TIME`, default 09:00 in `APP_TIMEZONE`), a push for each requested title released that day.

### ▶️ Playback Statistics (Emby / Jellyfin)
- **Now playing**: live streams with user, device, progress, pause state and direct play / transcode.
- **History built automatically**: active sessions are sampled every minute (no plugin required); past plays can be imported from the *Playback Reporting* plugin.
- **Insights** over 7 / 30 / 90 / 365 days: plays and watch time, plays per day, viewing hours, top viewers, most watched titles, apps & devices, direct play vs transcode, movies vs episodes, recent plays.
- History retention is configurable with `COREARR_PLAYBACK_RETENTION_DAYS` (default 365).

### 🍿 Requests (Jellyseerr)
- **Discover**: trending, popular and upcoming movies & series, plus full-text search, with availability badges.
- **Request in one tap**: movies, or series with season selection (already available seasons are greyed out).
- **Moderate**: approve, decline, retry failed requests or delete them, with a pending counter.
- **Notifications**: add a *Webhook* agent in Jellyseerr (*Settings → Notifications*) with the URL from *Settings → Real-time notifications* to be alerted about new, approved, declined, failed and available requests.

### ⚡ Actions Center
- **One-click maintenance** through each tool's API: refresh & rescan libraries (Sonarr, Radarr, Jellyfin/Emby), RSS sync, search missing items or quality upgrades, Prowlarr → apps sync, Jellyseerr availability/download sync, backups and health checks.
- **qBittorrent controls**: pause/resume everything, toggle alternative speed limits.
- **Live task queue** of Sonarr/Radarr/Prowlarr commands and a status board (version, reachability, health warnings).
- **Per-media actions**: "Search now" and "Refresh & rescan" right from the media details panel.
- Every action is also available from the command palette.

### ⌨️ Productivity
- **Command palette**: Press `Ctrl/⌘ + K` to jump to any page, toggle the theme or search your library.
- **Light / dark / system theme** and a fully responsive layout with a mobile tab bar.

### 🛡️ Security
- Registration is disabled: accounts are created by the first-run seeder only.
- API keys and passwords are encrypted at rest and never sent back to the browser.
- The artwork proxy only serves Sonarr/Radarr `MediaCover` images.
- Two-factor authentication (TOTP) with password confirmation, login throttling per account and IP, strict security headers.

---

## 🛠️ Technical Stack

CoreArr is built with the latest technologies to ensure maximum performance and maintainability:

- **Framework**: [Laravel 13](https://laravel.com)
- **Runtime**: [FrankenPHP](https://frankenphp.dev) with [Laravel Octane](https://laravel.com/docs/octane) for ultra-fast response times.
- **UI Components**: [Flux UI](https://fluxui.dev) & [Livewire 4](https://livewire.laravel.com) (Volt).
- **Styling**: [Tailwind CSS v4](https://tailwindcss.com) with a focus on modern "Glassmorphism" and dark mode aesthetics.
- **Testing**: [Pest PHP](https://pestphp.com).

---

## 🏗️ Installation

### 🐳 Docker Deployment (Recommended)

CoreArr is built for performance with **FrankenPHP** and **Laravel Octane**. The easiest way to deploy is using Docker and the provided `docker-compose.yml`.

#### 1. Setup with Docker Compose
The project includes a production-ready `docker-compose.yml` that handles both the application (mapped to port 8080) and a Redis instance for caching.

#### 2. Environment Configuration (.env)
```bash
# Create and enter the directory
mkdir corearr && cd corearr

# Download the configuration
wget https://raw.githubusercontent.com/pokertour/corearr/main/docker-compose.yml && wget https://raw.githubusercontent.com/pokertour/corearr/main/.env.example -O .env

mkdir database
touch database/database.sqlite
```

Your `.env` file must contain these essential variables:

- **`APP_KEY`**: Your application encryption key. You can generate one using [Laravel Key Generator](https://laravel-encryption-key-generator.vercel.app).
- **`APP_URL`**: The full URL where CoreArr is accessible (e.g., `https://corearr.yourdomain.com`).
- **SMTP (Optional)**: If you want to receive email notifications or use the "Forgot Password" feature:
  - `MAIL_MAILER=smtp`
  - `MAIL_HOST=smtp.gmail.com`
  - `MAIL_PORT=587`
  - `MAIL_USERNAME=your-email@gmail.com`
  - `MAIL_PASSWORD=your-app-password`
  - `MAIL_ENCRYPTION=tls`
  - `MAIL_FROM_ADDRESS="noreply@yourdomain.com"`
```bash
# Launch the stack
docker compose up -d
```

Get the default user in the docker log

> 🔔 **Push notifications require HTTPS** (browsers only allow them on secure origins). Put CoreArr behind your usual reverse proxy (Traefik, Caddy, Nginx Proxy Manager…). On iOS/iPadOS, add CoreArr to the home screen first, then enable notifications from the profile page.

#### Optional: ship logs to Logivelle
CoreArr ships with the official [`logivelle/laravel`](https://github.com/pokertour/Logivelle-Laravel) package. Create the streams in [Logivelle](https://github.com/pokertour/Logivelle), then add to `.env`:

```dotenv
LOGIVELLE_URL=https://logs.example.org
LOGIVELLE_KEY_APP=...        # application logs (required to enable forwarding)
LOGIVELLE_KEY_SECURITY=...   # logins, refused logins, lockouts, 2FA and password changes, refused webhooks
# LOGIVELLE_KEY_SCHEDULE=... # optional "schedule" channel
# LOGIVELLE_BUFFER=/var/www/html/storage/logivelle  # optional retry queue during outages (flushed every minute)
```

Restart the container, then check each stream with `docker exec corearr-app php artisan logivelle:test` and `docker exec corearr-app php artisan logivelle:test security`. Local logs stay enabled. Secrets in log context are masked by the package; signed and hybrid stream modes are supported through `LOGIVELLE_MODE_*` / `LOGIVELLE_DIR_*` (see the package documentation).

#### 3. Image Registry (GHCR)
A pre-built, optimized image is available on the **GitHub Container Registry**:

```yaml
image: ghcr.io/pokertour/corearr:latest
```

#### 4. Persistence
Make sure to map the following volumes to ensure your configuration and database are persistent:
- `./storage`: Application logs and cache.
- `./database/database.sqlite`: Your core database file.

---

## 📸 Screenshots

<div align="center">
  <p><b>Tableau de Bord & Activité</b></p>
  <img src="screenshots/dashboard.png" width="800" alt="Dashboard CoreArr">
  <br /><br />
  <p><b>Gestion des Téléchargements & Clients</b></p>
  <img src="screenshots/dl.png" width="800" alt="Torrents CoreArr">
  <br /><br />
  <p><b>Bibliothèques de Médias & Indexeurs</b></p>
  <div style="display: flex; gap: 10px; justify-content: center;">
    <img src="screenshots/medias.png" width="395" alt="Bibliothèque">
    <img src="screenshots/index.png" width="395" alt="Indexeurs">
  </div>
</div>

---

## 📄 License
The CoreArr Management Suite is open-sourced software licensed under the [MIT license](LICENSE).

---

<div align="center">
  Developed with ❤️ by <b>Pokertour</b>
</div>
