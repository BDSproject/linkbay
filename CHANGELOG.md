# LinkBay: release notes

## Version 1.3.2

**Compliance**

- PrestaShop validator compliance: removed the `.DS_Store` files, dropped an
  unused private method (`AdminLinkBayController::configValue()`), fixed the
  coding standard (blank line after the PHP opening tag, PHPDoc alignment)
  and the static analysis warnings on always-existing array offsets.

## Version 1.3.1

**New features**

- **Duplicate detection**: listings are now deduplicated on the legacy eBay
  item id (`legacyItemId`). A listing published on several marketplaces is
  imported **only once**.
- **Reuse of already imported products**: when the module mapping table is
  lost (reset, reinstall), the re-import **finds the existing product by its
  reference** (legacy item id, item id or SKU) and updates it instead of
  creating a duplicate.
- **Combinations are protected too**: existing combinations are found by
  their reference and reused (stock + price updated) instead of duplicated.

## Version 1.3.0

**New features**

- **Real-time progress bar** on the Import page: percentage, live counters
  (processed / total / created / updated / skipped / remaining), current
  listing and detailed phases (fetching details, creating/updating products,
  waiting for the next run, completed).
- The progress state is stored in the database: it resumes exactly where it
  left off every time the page is opened. Translated into 5 languages
  (FR/EN/DE/ES/IT).

## Version 1.2.9

**Bug fixes**

- **Import is fast again**: images were being re-downloaded on every import
  run (file check fixed).
- **Bounded image repair budget** (3 products per run): missing images are
  repaired progressively, without ever slowing down a request (no timeout
  risk).

## Version 1.2.8

**New features**

- **Queue-based import** (dedicated table) processed in **small background
  batches**: no more **504 errors** on large catalogs. The import continues
  automatically on every cron pass (lazy cron, real cron or Import page
  refresh).
- New `queue` cron type for servers with a real cron job.
- Products whose listing disappeared are only deactivated once the queue has
  been fully processed (no false deactivation during a partial import).

## Version 1.2.7

**New features**

- **Demo products removal**: "Remove demo products" button on the
  configuration page + **automatic cleanup** of demo products when demo mode
  is turned off.
- **Image self-repair**: products without images (failed download, deleted
  files) automatically get their eBay images back on import.
- Image position fixed (1, 2, 3…).
- **Warnings** added to the guide and the configuration page:
  - the eBay connection cannot be set up while the shop is in **maintenance
    mode**;
  - the import can take **several minutes** (5 minutes or more, over 2 hours
    for some shops with more than 500 products).

## Version 1.2.6

**Performance**

- **Faster import**: listings are fetched in **parallel** (6 concurrent
  requests, bounded to respect eBay rate limits) instead of one sequential
  call per listing.
- **Images downloaded in parallel** (4 at a time).
- **In-memory caches** across the whole import: tax rate, category
  resolution, attribute groups/values and languages (hundreds of SQL queries
  saved).

## Version 1.2.5

**New features**

- **"Select all"** button on the Import page (checks/unchecks every listing
  of the displayed list). Translated into 5 languages.

## Version 1.2.4

**Bug fixes**

- **Hardened OAuth callback**: no more blank page or 500 error after
  connecting: if the admin redirect fails, the **success page is always
  shown**; logging can no longer interrupt the callback; the canonical
  redirect is disabled on this endpoint (the `handoff`/`state` parameters can
  no longer be lost).

## Version 1.2.3

**Bug fixes**

- **eBay keyset and RuName aligned** with the values actually registered in
  the developer portal.
- Complete `upgrade()` migration: credentials rewritten, demo mode disabled,
  tokens from the previous keyset purged.

## Version 1.2.2

**Bug fixes**

- **PrestaShop 9 compatibility**: the CSRF mechanism now uses the standard
  PrestaShop flow (`$this->token` + `checkToken()`). This ends the
  "Invalid security token" error on PrestaShop 9.

## Version 1.2.1

**Bug fixes**

- **Demo mode disabled by default**: a fresh install is ready for the real
  connection immediately (demo mode remains available as an option).
- Automatic migration for already installed shops.

## Version 1.2.0

**Bug fixes and improvements**

- "Connect to eBay" button handled correctly when the eBay token is expired
  (the "connected" status reflects the real health of the connection).
- **RuName support**: configurable RuName (`LINKBAY_RUNAME`), embedded
  RuName, automatic redirect URL, with cascading resolution.
- Stronger credentials check (`hasRealCredentials()` / `isPlaceholder()`).
- **OAuth failures logged** in the module logs.

---

## Important upgrade notes

1. **Update via Module Manager → "Update"**: the migration automatically
   rewrites the settings and purges old tokens: you will only need to click
   **"Connect to eBay"** again.
2. The shop **must not be in maintenance mode** during the connection (Shop
   Parameters → General → Maintenance → "Enable shop"), after which
   maintenance can be re-enabled.
3. The **first import can take several minutes** depending on the number of
   products (5 minutes and more, over 2 hours for some shops with more than
   500 products). It runs **in the background in small batches**, with a
   real-time progress bar, and never interrupts the shop.
4. Compatibility: **PrestaShop 1.7.8 → 9.x**, **PHP ≥ 7.4**.
