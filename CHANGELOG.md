# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.3.0] - 2026-11-25

### Added
- Moved Web Admin `Administrator` navigation from the left sidebar into an interactive top-right profile dropdown menu (`Lihat Detail Akun Admin`, `Daftar Administrator`, and `Keluar`) in `AdminLayout.vue` (#39).
- Expanded inspection photo upload limit to 5 MB with strict image MIME validation (`jpg, jpeg, png, webp`) and MIME-safe file extension storage (#38).

### Fixed
- Permanently ensured `/var/lib/nginx/tmp/{client_body,proxy,fastcgi}` ownership (`www-data:www-data`) and permissions in `docker/entrypoint.sh` to prevent HTTP 500 multipart upload failures in production (#38).
- Fixed timezone handling (UTC vs WIB), metrics accuracy, query parameter validation, and verification actions across Web Admin (#32).
- Hardened mitra accept/decline authorization, database transaction locking during inspection/status transitions, and re-verification state resets (#31).
- Protected admin account deletion, cascade transaction handling, and session/token revocation on user suspension (#30).

### Security
- Sanitized Leaflet map popup HTML and SVG fallbacks, hardened vehicle photo upload validation, and enforced rate limits on OTP password resets (#29).

## [1.2.0] - 2026-11-24

### Added
- Migrated the Web Admin to an Inertia v3 and Vue 3 SPA across Overview (including Leaflet maps), Order Details, Workshops, Transactions, Users, Notifications, and Administrators.
- Added the `POST /api/service-requests/{id}/cancel` endpoint for rider cancellations.
- Added preset suspension reasons and average workshop-partner ratings in user management.
- Deployed the production Web Admin and API on Azure with Dokploy-managed HTTPS.

### Changed
- Made phone validation nullable where a phone number is optional.
- Limited the service-request radar cache TTL to 60 minutes and filtered declined workshops per partner.

### Fixed
- Prevented duplicate active `mencari_montir` service requests for the same rider.

## [1.1.0] - 2026-11-23

### Added
- Established the Inertia v3 and Vue 3 SPA foundation with the Administrators module and a responsive navigation drawer.

### Changed
- Unified the password-reset OTP routes and email presentation.

## [1.0.0]

### Added
- Initial UTS release with a Sanctum REST API, Blade-based Web Admin, and PostgreSQL persistence.
