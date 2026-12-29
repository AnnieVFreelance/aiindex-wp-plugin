# AIIndex Schema Manager - WordPress Plugin

## User Manual

### Overview

The AIIndex Schema Manager plugin allows your WordPress site to receive and display JSON-LD structured data (schema markup) pushed from the AIIndex platform. This helps improve your site's SEO by providing search engines with rich, structured information about your content.

---

## Installation

### Method 1: Upload via WordPress Admin (Recommended)

1. Download the plugin ZIP from the [AiIndex plugin guide](https://ai.answers-hub.club/plugin-guide), or use the supplied version 1.3.0 ZIP. The GitHub download is updated only after a separate release is published.
2. Go to your WordPress Admin → **Plugins** → **Add New**
3. Click **Upload Plugin**
4. Choose the downloaded ZIP file
5. Click **Install Now**
6. Click **Activate Plugin**

### Method 2: Manual FTP Upload

1. Download and extract the plugin ZIP
2. Upload the `aiindex-schema-manager` folder to `/wp-content/plugins/`
3. Go to WordPress Admin → **Plugins**
4. Find "AIIndex Schema Manager" and click **Activate**

---

## Configuration

### Step 1: Get Your API Secret

1. Log in to the AIIndex platform
2. Go to **Site Management**
3. Find your WordPress site and copy the **API Secret**

### Step 2: Configure the Plugin

1. In WordPress Admin, go to **AIIndex Schemas** → **Settings**
2. Paste your API Secret into the **API Secret** field
3. Click **Save Changes**

### Step 3: Verify Connection

1. Go to **AIIndex Schemas** in the WordPress sidebar
2. You should see "✓ Connected and ready to receive schemas"
3. The endpoint URL will be displayed for reference

---

## Usage

### Viewing Active Schemas

1. Go to **AIIndex Schemas** in WordPress Admin
2. You'll see a list of all schemas pushed from AIIndex
3. Each schema shows:
   - Title and type
   - Target pages
   - Last updated time
   - JSON-LD content (expandable)

### How Schemas Are Displayed

- Schemas are automatically added to the `<head>` section of your pages
- Each schema targets specific pages based on URL patterns
- Use `*` to target all pages
- Use wildcards like `/blog/*` to target all blog posts

### Schema Types Supported

- Article
- Product
- Organization
- WebPage
- FAQPage
- HowTo
- Recipe
- Event
- Person
- Review
- BreadcrumbList
- VideoObject
- Custom

---

### Adding a Schema in WordPress

Go to **AIIndex > Add Schema**, choose a template or paste JSON-LD, and list the pages it belongs on. Schemas pushed from the platform are edited on the platform.

### Target Pages

| Target | Matches |
|--------|---------|
| `*` | Every page |
| `/` | The homepage |
| `/about` or `/about/` | That page |
| `/blog/*` | Everything under blog |
| `/products/:id` | One level under products |

### Using AIIndex with Rank Math

Choose what happens in **AIIndex > Settings**, or for one page in **Page Intent**:

- **Keep both:** two separate blocks.
- **Merge into Rank Math:** one block. Items with the same `@id` are combined.
- **Replace Rank Math:** only AIIndex schema, on pages that have their own AIIndex schema. A schema that targets every page never switches Rank Math off.

Rank Math titles, descriptions, canonicals and sitemaps are not affected.

### Page Intent

You can import the CSV from the Site Intent Mapper, accept suggestions, or set pages by hand. **Settings > Site intent map** also publishes the whole map on the homepage.

Schema.org has no official intent type, so the plugin labels pages with standard features: `keywords` holding a `DefinedTerm`, and `potentialAction` for the next step. This describes your pages consistently. It is not a Google rich result.

---

### Knowing When llms Files Are Out of Date

**AIIndex > LLMs.txt** lists pages added, updated or removed since the files were last published. The plugin reads WordPress directly, not the XML sitemap. It does not regenerate the files: do that in your AIIndex dashboard, then push them again.

---

## Automatic Updates

Version 1.3.0 can also be installed using **Plugins → Add New → Upload Plugin**. Choose the new ZIP and confirm replacement of the existing plugin. Existing API secrets, schemas and LLM files are kept. Back up your site first.

The plugin checks for updates from GitHub automatically. When a new version is available:

1. Go to **Plugins** in WordPress Admin
2. You'll see an update notice for AIIndex Schema Manager
3. Click **Update Now** to install the latest version

---

## Troubleshooting

### Publishing refreshed LLM files

1. Use **Save All Settings** in the website dashboard to save categories, page addresses and settings.
2. Use **Scrape Pages** for content. Partial runs resume unfinished pages.
3. Use **Refresh page titles** to check current titles. Progress, automatic rate-limit pauses and page-by-page results appear in the dashboard. Failed checks keep the saved titles and content.
4. Use **Generate LLMs Files**, save the generated files, then push the required file to WordPress. Refreshing titles alone does not change the published file.
5. **Crawl Entire Site**, optionally with **Include subdomains**, supplies full content for `llms-full.txt` only. It does not replace the manually selected `llms.txt` directory.

The plugin preserves the generated text, including selected agents such as OAI-SearchBot. It does not crawl websites, discover subdomains or run metadata checks itself.

### Old text after a push

- Verify that you regenerated and pushed the file after refreshing titles.
- Clear any website or CDN cache for the specific LLM file. External caches are not automatically purged.
- The signed push response and file-list response include a SHA-256 checksum for comparing content.

### File could not be published

- Check that the public website root is writable by WordPress. With a subdirectory installation, this may differ from the WordPress installation directory.
- A failed write returns an error and keeps the previous published file and stored content.

### "API Secret not configured"

- Go to Settings and enter your API Secret from the AIIndex platform

### Schemas not appearing on pages

1. Check that the schema's target pages match the current URL
2. View page source and search for "application/ld+json"
3. Enable logging in Settings to see activity

### "Invalid signature" errors

- Ensure the API Secret in WordPress matches exactly the one shown in AIIndex
- Check that your server time is synchronized (NTP)

### Plugin conflicts

- Disable other SEO or schema plugins temporarily to test
- Check for JavaScript errors in browser console

---

## Debug Mode

Enable logging for troubleshooting:

1. Go to **AIIndex Schemas** → **Settings**
2. Check **Enable Logging**
3. View recent activity in the **Recent Activity Log** section

---

## Support

- **Documentation**: [AiIndex plugin guide](https://ai.answers-hub.club/plugin-guide)
- **Issues**: [GitHub Issues](https://github.com/AnnieVFreelance/aiindex-wp-plugin/issues)

---

## Requirements

- WordPress 5.8 or higher
- PHP 7.4 or higher
- REST API enabled (default in WordPress)

---

## Privacy

This plugin:
- Does not collect any personal data
- Does not send data to external services (except receiving from AIIndex)
- Stores schema data locally in WordPress options table
- Logs (if enabled) are stored locally and contain no personal data


---

## Credits

Schema checks use the [Schema.org](https://schema.org) 30.0 vocabulary, licensed under CC BY-SA 3.0.
