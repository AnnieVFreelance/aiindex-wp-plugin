# Changelog

All notable changes to the AIIndex Schema Manager plugin will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed
- README: download link, schema types, and update steps for versions older than 1.3.0.

---

## [1.5.0] - 2026-12-29

### Added
- Import intents from the Site Intent Mapper CSV (URL and Category columns), and download the site's intents as a CSV for the SEO Colour Wheel.
- Site intent map: an optional homepage schema that groups pages by intent in the wheel's clockwise order. Off by default.
- A check that lists pages added, updated or removed since the llms files were last published, on the LLMs.txt screen, with a reminder on the Dashboard.
- `GET /llms-status`, so the platform can show the same prompt.
- A flag on top-level pages that need a manual intent check.

### Changed
- Intent suggestions and definitions now follow the live Site Intent Mapper. Case studies are Presentation, purchase pages are Product, and Application is for specification-led pages, which you switch on in Settings. Intents you have already saved are not changed.

---

## [1.4.0] - 2026-12-29

### Added
- Rank Math control: keep both, merge into Rank Math's block, or replace it. Set for the whole site or for one page. The default is "keep both", as before.
- Intent schema based on the SEO Colour Wheel: labels pages with their intent (DefinedTerm) and next step (potentialAction). Off by default.
- Page Intent screen with a suggested intent for every published page.
- Add Schema screen with nine templates, including two-address Organization, Service with catalogue and areas served, app, video and glossary.
- Schema checks against the Schema.org 30.0 vocabulary, shown in the Schemas screen and returned to the platform as `warnings`.
- REST endpoints `POST /intents` and `POST /validate`, and a `features` list in `/health`.
- `:name` in target pages, such as `/products/:id`, to match the React package.

### Fixed
- Target pages ending in a slash, such as `/about/`, never matched.
- The homepage could not be targeted by its address or by `/`.
- Path wildcards such as `/blog/*` never matched.
- A schema pushed to `*` was stored as `http://*`, so on https sites it could be missing from inner pages. Existing entries now work without being pushed again.
- Paths now work when WordPress is installed in a subfolder.
- Text containing `</script>` could end the schema block early. It is now escaped.
- The menu icon displayed at full size and covered part of the admin screen.
- Large llms files are no longer loaded into memory on every page view once they are next pushed.
- The release build now includes the `assets` folder.

### Compatibility
- HMAC headers, existing REST paths, payloads, stored schemas and settings are unchanged.
- Fixing page matching means schemas that were silently missing will start to appear. Review the Schemas screen after updating.

---

## [1.3.0] - 2026-12-29

### Changed
- Preserve generated plain-text Markdown exactly, including current page titles, selected agents and subdomain links.
- Explain Save All Settings, Refresh page titles, regeneration and publishing in the WordPress LLMs screen.
- Include a SHA-256 content checksum in successful push and file-list responses.
- Use the public website root when WordPress is installed in a subdirectory.

### Fixed
- A failed file write now returns an error instead of reporting a successful push.
- Atomic replacement keeps the previous published file intact until the complete new file is ready.
- Reject malformed file payloads and filenames outside the two supported LLM files.
- Use the actual WordPress plugin directory during updates and report failed moves without forcing activation.

### Compatibility
- Existing HMAC headers, REST paths, schema payloads and stored settings remain unchanged.
- Crawling, subdomain discovery, saved categories and paced title refresh remain website features; the plugin receives their generated output.

---

## [1.2.0] - 2026-02-07

### Changed
- Updated WordPress admin sidebar icon to official AiIndex brand ICO file
- Replaced inline base64 SVG icon with external asset (`assets/icon.ico`) loaded via `plugins_url()`

---

## [1.1.1] - 2025-01-22

### Changed
- Updated WordPress sidebar icon to official AiIndex brand logo (monochrome version with sparkles, checkboxes, and AIINDEX wordmark)

---

## [1.1.0] - 2025-01-20

### Added
- LLMs.txt file support - receive and serve llms.txt and llms-full.txt files
- New REST endpoints for LLMs file management
  - POST /llms - Receive and store LLMs files
  - GET /llms - List all LLMs files
- LLMs admin page to view and manage pushed files
- Files automatically saved to WordPress root directory

### Changed
- Custom dashboard icon with AI sparkle design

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
| 1.2.0 | 2026-02-07 | Brand ICO icon in sidebar |
| 1.1.1 | 2025-01-22 | Official brand logo in sidebar |
| 1.1.0 | 2025-01-20 | LLMs.txt file support |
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
