# Security Policy

## Reporting a vulnerability

Please report security issues by email to **info@mindtwo.de** — do not open a
public issue. We will confirm receipt, investigate, and coordinate a fix and
disclosure timeline with you.

## Design notes

- Replacing a PDF checks the nonce, `edit_post` for the attachment and the real file type
  (`wp_check_filetype_and_ext`, PDF only). Regenerating checks a nonce and `edit_post`.
- Conversion runs through `mindtwo/base-flipbook`, which calls poppler-utils without a shell.
- Shortcode and block attributes are normalised (integer ID, class names and deep link key
  restricted to safe characters); all output is escaped.
- Generated pages are public. Do not use the plugin for documents that must stay private.
