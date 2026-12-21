# Pagible Backup

Backup and restore for [PagibleAI CMS](https://pagible.com) with per-tenant data export, media files, integrity verification, and cross-tenant restore. Supports SQLite, MySQL, MariaDB, PostgreSQL, and SQL Server.

## Installation

```bash
composer require aimeos/pagible-backup
```

The package requires the PHP `zip` extension (`ext-zip`).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Configuration

The backup package uses these settings from the core configuration (`config/cms.php`):

| Config Key | Default | Description |
|------------|---------|-------------|
| `cms.db` | `CMS_DB_CONNECTION`, then `DB_CONNECTION`, then `sqlite` | Database connection name |
| `cms.disks.public.name` | `public` | Storage disk for public media files |
| `cms.disks.private.name` | `local` | Storage disk for protected media files |

The public and private disk names must be different.

Both commands store and read backups on the `local` disk unless `--disk` is given. As the `local` disk is also the default disk for protected media, configure a dedicated, private disk for backups in `config/filesystems.php` so the archives don't end up next to private uploads, and pass it using `--disk`.

## Commands

### cms:backup

Creates a backup of all CMS data for a tenant.

```bash
php artisan cms:backup [options]
```

| Option | Default | Description |
|--------|---------|-------------|
| `--tenant` | current tenant | Tenant ID to backup (see below) |
| `--disk` | `local` | Storage disk for the backup ZIP file, use a dedicated disk |
| `--keep` | | Number of backups to keep (deletes oldest) |
| `--no-media` | | Skip media files |

Creates a ZIP archive named `pagible-{tenant}-{timestamp}.zip`, e.g.
`pagible-tenant1-2026-01-15T023000.000.zip`, containing NDJSON exports of all `cms_*` tables and the public and protected media owned by the exported File records and their historical versions. Soft-deleted Files remain recoverable. Remote hot-links, orphaned storage objects, and objects belonging to other tenants are not copied.

Only `cms_*` tables are exported. Application tables like `users` (including the `cmsperms` permissions of editors) and Laravel Pulse data aren't part of the backup, and the search index tables (`cms_index*`) are rebuilt after restoring.

Named tenant IDs passed to `--tenant` must contain 1-100 ASCII letters, digits, underscores, or hyphens and must not be UUIDs. The empty ID remains valid for the default tenant.

The signed manifest contains SHA-256 checksums for every database and media entry. Its HMAC signature uses the application's `APP_KEY`, so restoring the archive in another installation requires the same key or `cms:restore --force`, which accepts unauthenticated manifests but still verifies all checksums. Backup ZIPs are not encrypted and can contain protected media; keep the backup disk private or encrypt the archives at rest.

Nothing is scheduled automatically. To create backups regularly, add the command to the Laravel
scheduler, e.g. in `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command( 'cms:backup --tenant=tenant1 --keep=7' )->daily();
```

### cms:restore

Restores CMS data from a backup.

```bash
php artisan cms:restore [file] [options]
```

| Option | Default | Description |
|--------|---------|-------------|
| `file` | | Backup ZIP filename |
| `--tenant` | from manifest | Target tenant ID (enables cross-tenant restore) |
| `--disk` | `local` | Storage disk containing the backup |
| `--merge` | | Merge (upsert) instead of replacing existing data |
| `--no-media` | | Skip media files; fails if files were moved between the public and private disk since the backup |
| `--media-only` | | Only restore media files; require live files to use the archived disks |
| `--list` | | List available backups |
| `--verify` | | Verify backup integrity without restoring |
| `--force` | | Skip confirmation prompts and accept backups from other installations |

Every restore verifies the signed manifest and all database and media checksums before writing anything. `--verify` performs the same verification without restoring. Media from the backup overwrites existing objects on its archived logical disk. If the restore fails, the previous data and media are restored. The previous media is kept in a local temporary directory during the restore, so ensure the application storage directory has enough free space for the media that may be overwritten. Restoring media also removes leftover copies of the restored files from the other disk, so each file is only stored on the public or private disk it belongs to.

CMS UUIDs are global primary keys. A cross-tenant restore therefore fails before writing media when
an archived entity ID still belongs to another tenant. Remove the source records first or remap their
IDs externally when both copies must coexist.

After restoring the data, the command rebuilds the page tree and the search index and flushes the application's default cache store (`Cache::flush()`). This isn't limited to the restored tenant: it clears the cache of all tenants and also removes sessions and rate limits stored in that cache. If sessions use the cache, configure a separate cache store for them (`SESSION_STORE`). `--media-only` skips these steps.

Backups created before the file sizes were stored restore their files with a size of 0, and `--media-only` keeps the stored sizes. Update the sizes of the restored tenant afterwards:

```bash
php artisan cms:sizes --tenant=ID
```

If `aimeos/pagible-cdn` is installed, purge the CDN caches after restoring:

```bash
php artisan cms:cdn:purge --all
```

Restoring has two limits: archives whose entries exceed 10 GB in total are rejected, and NDJSON lines are read in chunks of at most 10 MB, so a single database record larger than that can't be restored.

Examples:

```bash
# List available backups
php artisan cms:restore --list

# Verify backup integrity
php artisan cms:restore pagible-tenant1-2026-01-15T023000.000.zip --verify

# Restore to a different tenant
php artisan cms:restore pagible-tenant1-2026-01-15T023000.000.zip --tenant=tenant2

# Merge without replacing existing data
php artisan cms:restore pagible-tenant1-2026-01-15T023000.000.zip --merge
```

## Events

The events are in the `Aimeos\Cms\Events` namespace:

| Event | Properties | Description |
|-------|------------|-------------|
| `BackupCreated` | `$tenant`, `$path`, `$counts` | Dispatched after successful backup |
| `RestoreCompleted` | `$tenant`, `$file`, `$counts` | Dispatched after successful restore |
| `RestoreFailed` | `$tenant`, `$error` | Dispatched when restore fails |

## License

[MIT](LICENSE)
