# OctoSize Media Scanner

OctoSize Media Scanner is a WordPress plugin that helps site owners find oversized images, large uploads, and other heavy files in the Media Library.

The scanner adds a sortable, searchable report under **Media > OctoSize Media Scanner** in WordPress. Results are cached to avoid unnecessary full-library scans, and an optional nightly scan can keep the report fresh.

## Features

- Lists Media Library attachments with their file size, title, MIME type, and uploads-relative path
- Sorts results by size, title, type, or path
- Filters attachments by minimum size in 5 MB increments
- Searches by filename, title, or MIME type
- Links directly to each attachment's edit and public views
- Supports manual rescans and optional nightly WP-Cron scans
- Processes attachments in batches and caches scan results
- Clears cached results when attachments are added, edited, or deleted
- Uses a scan lock so overlapping scans can fall back to cached results

## Requirements

- WordPress 6.1 or later
- PHP 8.0 or later

## Installation

1. Download this repository as a ZIP file.
2. In WordPress, go to **Plugins > Add New Plugin > Upload Plugin**.
3. Upload the ZIP file and select **Install Now**.
4. Activate **OctoSize Media Scanner**.
5. Go to **Media > OctoSize Media Scanner** to run the scanner.

You can also install the plugin manually by placing the repository contents in:

```text
wp-content/plugins/octosize-media-scanner/
```

## Usage

Open **Media > OctoSize Media Scanner** in the WordPress admin area. The largest attachments appear first by default.

- Select **Rescan Now** to refresh results immediately.
- Use the search field and minimum-size selector to narrow the report.
- Select a column heading to change the sort order.
- Enable a nightly scan and choose its site-local run time under **Nightly Scan Settings**.

Nightly scans rely on WP-Cron. On sites where WP-Cron is disabled or delayed, scheduled scans may not run at the selected time.

## Performance and security

Attachment queries run in batches, and results are cached to reduce repeated filesystem work. When nightly scanning is disabled, the cache lasts five minutes; when it is enabled, the cache lasts 24 hours.

The admin page requires the WordPress `upload_files` capability. Manual actions use nonces, input is sanitized, output is escaped, and the scanner reads only attachment paths inside the WordPress uploads directory.

## Frequently asked questions

### How do I refresh the results?

Select **Rescan Now** on the plugin page to run a fresh scan immediately.

### Why are nightly scans not running?

Nightly scans depend on WP-Cron. Check whether your host disables WP-Cron or runs it through a separate system task.

### Why are no results shown?

Confirm that Media Library items point to readable files inside the WordPress uploads directory.

## Project structure

```text
octosize-media-scanner.php          Plugin bootstrap and metadata
includes/class-octomesc-plugin.php  Admin screen, filters, settings, and scheduling
includes/class-octomesc-scanner.php Attachment scanning, caching, and locking
readme.txt                           WordPress.org plugin-directory readme
```

## License

OctoSize Media Scanner is licensed under the [GNU General Public License v2.0 or later](https://www.gnu.org/licenses/gpl-2.0.html).

Built by [Gas Mark 8](https://gasmark8.com/).
