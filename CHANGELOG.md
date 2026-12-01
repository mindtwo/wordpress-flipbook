# Changelog

All notable changes to `mindtwo/wordpress-flipbook` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.0.0 - 2026-12-01

### Added

- Block "Flipbook" (media placeholder, preview, title, download toggle, wide/full alignment, margin, additional CSS class) and shortcode `[flipbook]`.
- Conversion of uploaded PDFs in the background via Action Scheduler or WP-Cron; builds are versioned, the previous edition stays online until the new one is complete.
- Action `mindtwo_flipbook_published` after a new build became active, e.g. to purge page caches; the previous build is kept until the next switch, so cached pages keep working.
- Robust conversions: a conversion without progress for 15 minutes (filter `mindtwo_flipbook_stale_after`) is started again, up to three attempts in all, then it is marked as failed with a hint (a job still waiting in the queue keeps its place); every queued conversion supersedes the earlier runs of the PDF (they stop at their next page), a run for an outdated file never replaces a newer edition, and a ready flipbook whose files are missing (database copied without the uploads) is converted again.
- Box *Flipbook* on the edit screen of a PDF: status, shortcode, **Replace PDF** under the same ID and URL (file size and PDF previews are regenerated, the download link is versioned), regenerate. Support for "Enable Media Replace".
- Overview **Media → Flipbooks** with status, progress, errors, accessibility hint and regenerate, 50 PDFs per page; it names missing server requirements (GD, `proc_open`, poppler-utils).
- Viewer files are published to the uploads directory per version (works with Bedrock).
- Filter `mindtwo_flipbook_options` for image widths, format, quality and page limit.
- Filter `mindtwo_flipbook_use_action_scheduler` to run conversions through WP-Cron although Action Scheduler is available.
- Filter `mindtwo_flipbook_convert_on_upload` to convert a PDF only when it is first embedded instead of on upload.
- Deactivation cancels pending conversions; deleting the plugin removes the flipbooks, the viewer files and the conversion status. An admin notice explains a missing `vendor/` directory.
- English and German interface, release ZIP via `bin/build-zip.sh`.
