# Huge Media Attachments

Huge Media Attachments helps WordPress site owners find oversized files in the Media Library fast. It scans attachment file sizes, sorts largest-first, supports filtering/search, and can run nightly scans with cached results for better performance on larger sites.

## Features

- Adds **Media > Huge Media Attachments** in WordPress admin
- Scans attachment file sizes from your uploads directory
- Default sort by largest file size first
- Sort by size, title, type, or path
- Filter by minimum size in 5 MB increments
- Search by filename, title, or MIME type
- Optional nightly WP-Cron scan with scheduled refresh
- Cache and scan locking to reduce repeated heavy work

## Requirements

- WordPress 6.1+
- PHP 8.0+

## Installation

1. Download or clone this repository.
2. Copy the `huge-media-attachments` folder into your WordPress plugins directory:
   - `wp-content/plugins/huge-media-attachments`
3. In WordPress admin, go to **Plugins** and activate **Huge Media Attachments**.
4. Open **Media > Huge Media Attachments**.

## Usage

1. Open **Media > Huge Media Attachments**.
2. Click **Rescan Now** to build or refresh results immediately.
3. Use **Search** and **Min size** filters to narrow results.
4. Click column headers to sort results.
5. Use **Edit** or **View** links for each media item.

## Nightly Scan Settings

At the bottom of the admin page, you can:

- Enable nightly scanning
- Choose the scan hour (site local time)

When nightly scanning is enabled:

- Results are refreshed by WP-Cron once daily
- Cache TTL extends to 24 hours to reduce expensive rescans

When nightly scanning is disabled:

- Cache TTL is 5 minutes for fresher manual workflows

## Performance Notes

- Attachment scanning runs in batches
- Results are cached to avoid repeated full scans
- A transient lock prevents overlapping scans
- Cache is invalidated when attachments are added, edited, or deleted

## Security Notes

- Admin page is restricted by capability (`upload_files`)
- Manual actions are protected with nonces
- Input is sanitized and output is escaped
- File reads are restricted to uploads-based attachment paths

## Troubleshooting

- **No results shown**: Confirm media items have readable files in `uploads`.
- **Nightly scans not running**: Ensure WP-Cron is functioning on your host.
- **Old scan data**: Click **Rescan Now** or clear transients/object cache.

## Changelog

### 0.2.0

- Added sortable columns
- Added 5 MB incremental size filters
- Added filename/title/type search
- Added nightly scan scheduling settings
- Added scan lock and cache behavior improvements
- Added admin UI polish updates

## License

GPL-2.0-or-later. See [LICENSE](https://www.gnu.org/licenses/gpl-2.0.html).

## Credits

Built by [Gas Mark 8](https://gasmark8.com).
