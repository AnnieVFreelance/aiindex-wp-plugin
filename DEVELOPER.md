# AIIndex Schema Manager: developer notes

## Files

| File | Purpose |
|------|---------|
| `aiindex-schema-manager.php` | Bootstrap, REST routes, settings and original admin screens |
| `includes/class-output.php` | Page targeting, printing schema, Rank Math modes |
| `includes/class-intent.php` | SEO Colour Wheel intents, suggestions and intent node |
| `includes/class-validator.php` | Schema.org checks (`schema-vocab.json`) |
| `includes/class-freshness.php` | Pages changed since the llms files were published |
| `includes/class-admin.php` | Add Schema and Page Intent screens (`schema-templates.json`) |
| `includes/class-updater.php` | Updates from GitHub releases |

## Signing requests

Send `X-AIIndex-Timestamp` (Unix seconds, valid for 5 minutes) and `X-AIIndex-Signature`, an HMAC-SHA256 of `timestamp + raw body` using the site's API secret. Base path: `/wp-json/aiindex/v1`.

## Endpoints added since 1.3.0

- `POST /schema` now also returns `warnings`, a list of plain-English issues. The schema is saved either way.
- `POST /validate` with `{"json_content": {...}}` returns `valid` and `warnings` without saving.
- `POST /intents` with `{"items": [{"url": "/about/", "intent": "brand"}]}` returns `saved` and `skipped`.
- `GET /llms-status` (signed, empty body) returns `published`, `needs_update`, `count` and up to 50 `pages`, each `new`, `updated` or `removed`.
- `GET /health` lists `features`, so the platform can check what an installed version supports.

Intents: `brand`, `product`, `presentation`, `desire`, `application`, `functional`, `informational`, or `none` to leave a page out.

## Filters

- `aiindex_suggested_intent` ($intent, $post)
- `aiindex_site_intent_map` ($list)
- `aiindex_intent_node` ($node, $intent, $post_id)

## Releasing

1. Update the version in the plugin header, `AIINDEX_SCHEMA_VERSION` and `CHANGELOG.md`.
2. Commit, then publish a GitHub release tagged with the version, such as `v1.5.0`. The workflow builds and attaches the zip.
3. Sites running 1.3.0 or later can update from wp-admin, if the repository is public.

**Sites on any version before 1.3.0 must not use one-click update.** The old version's updater moves the plugin out of the plugins folder. Upload the zip in wp-admin and choose "Replace current with uploaded".

## Matching the AiIndex site to 1.5.0

Existing pushes keep working, so these changes can be made one at a time.

1. **Check the version first.** Call `GET /health` and read `features`. If it is missing, the site runs an older plugin: hide the new options and ask the user to update.
2. **Show warnings after a push.** `POST /schema` returns `warnings`. List them beside the schema. An empty list means nothing was found.
3. **Add a "Check schema" button.** Send the JSON to `POST /validate` before pushing.
4. **Add an intent setting for each page.** Send the choices to `POST /intents`. Show any addresses returned in `skipped`, because the plugin could not match them to a published page.
5. **Add more schema types to the form:** Service, OfferCatalog, LocalBusiness, SoftwareApplication and DefinedTermSet. `includes/schema-templates.json` has starting points. The plugin accepts any valid JSON-LD.
6. **Allow several addresses** by sending `address` as a list, and several areas by sending `areaServed` as a list.
7. **Prompt people to refresh llms files.** Call `GET /llms-status` when a site's dashboard opens. If `needs_update` is true, show the count and pages beside the Generate button.
8. **Use the Site Intent Mapper's categories** for step 4, so the site, the mapper and the plugin agree.
9. **Send `*` for every page.** Paths can be sent with or without a trailing slash.

The Rank Math setting is chosen in WordPress. The site cannot change it.

### Schema payload (unchanged)

```json
{
  "schema_id": "unique-id",
  "title": "Name shown in WordPress",
  "schema_type": "Service",
  "json_content": { "@context": "https://schema.org", "@type": "Service", "name": "Example" },
  "target_pages": ["/services/"]
}
```

Sign the exact body that is sent. Never call these endpoints from the browser, because that would expose the API secret.
