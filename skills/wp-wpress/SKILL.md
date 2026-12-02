---
name: wp-wpress
description: Use when an All-in-One WP Migration backup (a .wpress file) must be restored into a WordPress site without the plugin or its paid extensions, or when only its database is needed as a .sql file — with `wp wpress` (camaleaun/wp-cli-wpress-command). Covers installing and running it (plain wp and `studio wp`), `wp wpress sql` (read-only), `wp wpress import` (overwrites wp-content and tables), what to check afterwards, and its limits (encrypted backups, URL variants, SQLite sites).
---

# wp wpress

`wp wpress` reads All-in-One WP Migration `.wpress` backups without the plugin. The free
plugin's own WP-CLI commands (`wp ai1wm …`) only point to a paid extension, and its import
from the dashboard has upload limits.

## Install / run

```bash
wp package install camaleaun/wp-cli-wpress-command      # global (Packagist → GitHub fallback)
wp --require=/path/to/wp-cli-wpress-command/wpress-command.php wpress …   # one-off
```

In a WordPress Studio site, run it through Studio's WP-CLI:
`studio wp --require=/path/to/wp-cli-wpress-command/wpress-command.php wpress …`.

## Only the database (read-only)

```bash
wp wpress sql backup.wpress [out.sql] [--prefix=wp_] [--force]
```

No site or database is touched, so it is always safe to run. The table prefix placeholder
(`SERVMASK_PREFIX_`) becomes the exported site's prefix, or `--prefix`. The active plugins and
theme are set back by `UPDATE`s at the end of the file. It refuses to overwrite `out.sql`
without `--force`.

## Restore into a site (destructive)

```bash
wp wpress import backup.wpress [--home=<url>] [--keep-prefix] [--skip-files] [--skip-db] --yes
```

It overwrites files in `wp-content` and every table that is in the backup. **Ask the user
before running it**, and say which site (path, URL) it targets. Without `--yes` it asks for
confirmation, which blocks a non-interactive agent. The site keeps its current URL unless
`--home` is given.

Afterwards, check:

```bash
wp option get home && wp option get siteurl
wp plugin list --status=active
wp option get template
wp user list --role=administrator --fields=user_login
```

Admin users and passwords come from the backup, not from the site that was overwritten.

## Limits

- Encrypted backups are refused; multisite backups are not supported.
- Only the plain and JSON-escaped (`https:\/\/…`) forms of the old URLs are replaced. Check
  for `http://` vs `https://`, `www.` and `//host` leftovers with
  `wp search-replace <old> <new> --dry-run` and replace them if found.
- **SQLite sites (Studio):** `wp db import` cannot read a MySQL dump there, so `import` refuses
  without `--skip-db`. Run `import --skip-db`, then `wpress sql`, then import the `.sql` with a
  MySQL-aware importer (Studio's `studio import` accepts `.sql`; it replaces the site's database,
  so ask first).
