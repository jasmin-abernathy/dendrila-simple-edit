# WordPress.org review follow-up — 0.0.5

The 0.0.4 installation on the laboratory WordPress was recovered into a separate branch because main was still labelled 0.0.2. The exact previously submitted ZIP was not available for comparison; the installed 0.0.4 source contains the reported code and the Gutenberg/shortcode/navigation changes. No production installation has been changed.

## Corrections

- Replace the indirect request-array helper in Admin Access with direct, typed WordPress sanitization at the request boundary. Fail closed if sanitization changes a routing identifier; reject arrays and conflicting identifiers. Retain the native ownership, capability and nonce checks.
- Apply the same exact-value rule to native Settings API groups and REQUEST/POST consistency.
- Newsletter HTML is sent as an independent email, not as a WordPress page. Remove the embedded stylesheet; use fluid inline email styling and conditional Outlook table markup instead. WordPress interface CSS/JS continues to use its existing enqueue mechanisms.
- Gutenberg literal text is validated as UTF-8, sanitized using KSES on its escaped representation, then structurally validated and escaped at output. This preserves significant spaces and percent-encoded shortcode attributes, rather than silently changing the page on an unrelated edit.
- Keep the pre-existing type-specific validation of mixed WooCommerce/configured field payloads, with narrowly scoped static-analysis explanations; do not strip existing rich content before the no-change comparison.

## Verification

- WordPress 7.1.5 in an independent installation/database, WP_DEBUG enabled. Outbound mail and HTTP blocked for the integration fixtures.
- Plugin Check 2.2.0: 0 errors, 3 warnings. Two are debug_backtrace() calls used for caller ownership and authorization isolation, not debugging; arguments are excluded. The third is a bounded pending-approval query (100 posts, meta_key).
- WPCS request sanitization, nonce and escaping sniffs: 0 errors, 0 warnings.
- PHP 7.4 syntax validation: 21 plugin PHP files.
- All existing quick PHP and JavaScript contract tests (updated fixtures to reflect 0.0.4 behavior), including navigation conversion with a saved revision.
- Real WordPress permissions, settings, Gutenberg, SQL mailing and 20 native HTTP checks passed. Additional malformed route and conflicting normalized request tests passed.
- All four email templates rendered with content and unsubscribe marker; catalogue has fluid columns and Outlook fallback. No visual verification in external email clients.
- Package excludes repository metadata, test fixtures, documents, build tools and logs.

The remaining review step is to upload the 0.0.5 ZIP to the existing WordPress.org submission and reply to the existing review thread. No guarantee of acceptance is implied.
