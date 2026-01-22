# Changelog

All notable changes to the AIIndex Schema Manager plugin will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Planned
- Schema validation before save
- Bulk schema management
- Schema preview in admin
- Import/export functionality

---

## [1.0.0] - 2025-01-15

### Added
- Initial release
- REST API endpoints for schema management
  - POST /schema - Receive and store schemas
  - DELETE /schema - Remove schemas
  - GET /schemas - List all schemas
  - GET /health - Health check endpoint
- HMAC-SHA256 signature verification for secure API access
- Automatic JSON-LD output in wp_head
- Page targeting with wildcard pattern support
- WordPress admin interface
  - Schema list view with expandable JSON preview
  - Settings page for API configuration
  - Activity logging (optional)
- GitHub-based auto-updater for easy updates
- Support for all standard schema types:
  - Article, Product, Organization, WebPage
  - FAQPage, HowTo, Recipe, Event
  - Person, Review, BreadcrumbList, VideoObject
  - Custom schemas

### Security
- Request timestamp validation (5-minute window)
- HMAC signature verification
- Input sanitization on all fields
- Escaped output in admin pages

### Documentation
- User manual (README.md)
- Developer/owner manual (DEVELOPER.md)
- MIT License

---

## Version History Summary

| Version | Date | Highlights |
|---------|------|------------|
| 1.0.0 | 2025-01-15 | Initial release |

---

## Upgrade Notes

### Upgrading to 1.x

This is the initial release. No upgrade notes required.

### Future Upgrades

When upgrading between versions:
1. Always backup your site first
2. Check the changelog for breaking changes
3. Test on a staging site if possible
4. Clear any caching after update

---

## Deprecation Notices

None at this time.

---

## Breaking Changes

None at this time. This section will document any changes that require user action when upgrading.
