# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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
