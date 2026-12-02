# WordPress.org review follow-up - 0.0.6

- The contact email column retains 254 characters using ASCII with a case-insensitive full unique index. All other columns retain WordPress's configured charset/collation. A legacy prefix index is replaced atomically. Incompatible historical values are not silently discarded.
- Verify every required table, column, and index before recording schema readiness. If a create or migration fails, mailing is disabled, an administrator notice explains the issue, and historical data is retained. The existing suppression history is not recreated empty when its marker already exists.
- Directory artwork is stored separately in wordpressorg-assets/ and excluded from the installable ZIP. The actual admin branding remains.
- Native activation and migration test on a separate WordPress 7.1.5 database with MariaDB 11.4.14, WP_DEBUG and strict InnoDB COMPACT: the old utf8mb4 index was actually rejected with a 767-byte maximum, then all seven plugin tables were successfully created under that same constraint. No activation output, PHP warnings/notices or outgoing requests. Full-length addresses, unique index, both legacy index migrations, preservation of opt-outs, invalid legacy data, failed table creation, recovery and repeat installation verified.
- PHP and JS contract tests, native permission, Gutenberg, mailing and 20 HTTP checks passed. PHP 7.4 and 8.5 syntax checks passed.
- Plugin Check 2.2.0: zero errors and five warnings. Two existing debug_backtrace calls isolate plugin ownership, two ALTER TABLE statements implement the explicit non-destructive schema migration, and one existing bounded meta_key query supports editorial approvals. WPCS input/escaping/nonce checks: zero errors/warnings. No plugin-specific runtime diagnostics in the last regression suite.
- This reproduces the reported index limit, not every possible older MySQL release. No claim of guaranteed review acceptance.

## Review of the five remaining Plugin Check warnings (same version)

- The two call-stack inspections are used only for runtime authorization, not debugging, logging, or collection of arguments. If the PHP function is disabled, ownership remains unknown and delegated permissions fail closed. An additional PHP test with the function disabled passes.
- The two schema-change statements are required for the versioned, validated, non-destructive migration described above. dbDelta cannot reliably change the column character set and ignores index prefix lengths. The SQL migration is unchanged from the successful COMPACT tests.
- The bounded pending-proposals query uses the indexed metadata key and WordPress's query and post-meta caches, without unnecessary taxonomy queries or a total-count query.
- Each of these five specific, justified findings now has a narrowly scoped PHPCS annotation, following Plugin Check's documented false-positive mechanism. The full analyzer remains enabled. This does not claim that the underlying calls were removed or that human review is guaranteed.
- Plugin Check 2.2.0 reports no findings on the revised installable tree. WPCS input, escaping and nonce checks report zero errors and zero warnings. PHP quick tests, WordPress integration tests, the disabled-backtrace test, and all 20 HTTP checks pass again. The verified SQL and version headers are unchanged.
- The public version, stable tag and internal schema version are unchanged. A new archive replaces the previous pre-release review candidate; Git preserves both revisions.
