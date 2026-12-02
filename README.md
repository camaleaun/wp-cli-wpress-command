camaleaun/wp-cli-wpress-command
===============================

Import an [All-in-One WP Migration](https://wordpress.org/plugins/all-in-one-wp-migration/)
`.wpress` backup with WP-CLI, without the plugin, or just take its database out as SQL.

[![Testing](https://github.com/camaleaun/wp-cli-wpress-command/actions/workflows/testing.yml/badge.svg)](https://github.com/camaleaun/wp-cli-wpress-command/actions/workflows/testing.yml)

Quick links: [Using](#using) | [Installing](#installing) | [How it works](#how-it-works) | [Troubleshooting](#troubleshooting) | [For AI agents](#for-ai-agents) | [Contributing](#contributing)

- **`wp wpress sql`** writes the backup's database to a `.sql` file. It does not touch any site or database.
- **`wp wpress import`** extracts `wp-content` into the current site, imports the database and
  replaces the old URLs with the site's own.

No plugin, no extension, no upload size limit, and no path length limit: every file is written
with its full name.

## Using

~~~
wp wpress sql <file> [<output>] [--prefix=<prefix>] [--force]

wp wpress import <file> [--home=<url>] [--keep-prefix] [--skip-files] [--skip-db] [--yes]
~~~

### `wp wpress sql`

| Option | |
|---|---|
| `<file>` | The `.wpress` file. |
| `[<output>]` | Where to write the SQL. Default: `database.sql` in the current directory. |
| `--prefix=<prefix>` | Table prefix to write. Default: the prefix the exported site had. |
| `--force` | Overwrite `<output>` if it exists. |

### `wp wpress import`

Overwrites files in `wp-content` and the tables that are in the backup. Asks first, unless `--yes`.

| Option | |
|---|---|
| `<file>` | The `.wpress` file. |
| `--home=<url>` | URL the site has afterwards. Default: its current home URL. |
| `--keep-prefix` | Use the backup's table prefix and set it as `$table_prefix` in `wp-config.php`. The tables with the current prefix are left in the database. |
| `--skip-files` | Do not extract `wp-content`. |
| `--skip-db` | Do not import the database. |
| `--yes` | Do not ask for confirmation. |

### Examples

    # The database only, with the exported site's prefix
    $ wp wpress sql backup.wpress
    Success: Wrote database.sql (50.4 MB, prefix Z3eom_).

    # The database with this site's prefix, into another file
    $ wp wpress sql backup.wpress /tmp/site.sql --prefix=wp_

    # Restore a backup into this site, keeping its URL
    $ wp wpress import backup.wpress --yes

    # Only the files
    $ wp wpress import backup.wpress --skip-db --yes

## Installing

    wp package install camaleaun/wp-cli-wpress-command

(WP-CLI resolves the short name on Packagist, then on GitHub.) Or without installing, per run or in the site's `wp-cli.yml` (honored by
[WordPress Studio](https://developer.wordpress.com/studio/)'s `studio wp`):

    wp --require=/path/to/wp-cli-wpress-command/wpress-command.php wpress sql backup.wpress

Requires PHP 7.4+. `wp wpress sql` runs anywhere, without a WordPress site. `wp wpress import` runs in a WordPress site.

## How it works

A `.wpress` file is a list of entries. Each one is a 4377-byte header (name 255 bytes, size 14,
modification time 12, folder 4096) followed by the content, and an empty header ends the file.
Both commands read it as a stream, so a backup of several GB needs no more memory than a small one.

- **Files.** Every entry except `package.json`, `database.sql`, `multisite.json`, `blogs.json` and
  `debug.log` is a file of `wp-content`, written with its full path and its modification time.
  Absolute paths and `..` are skipped with a warning.
- **Table prefix.** The plugin writes `SERVMASK_PREFIX_` instead of the table prefix, in table
  names and in values such as `wp_user_roles` and `wp_capabilities`. It is replaced everywhere,
  including a placeholder split between two read chunks.
- **Active plugins and theme.** The plugin exports `active_plugins`, `template` and `stylesheet`
  empty and keeps them in `package.json`. Three `UPDATE` statements at the end of the SQL set them back.
- **URLs.** `import` replaces `SiteURL`, `HomeURL`, `InternalSiteURL` and `InternalHomeURL` from
  `package.json` with the new home URL, with `wp search-replace` on every table with the prefix
  (`guid` left alone). It does so in two forms: plain, and JSON-escaped (`https:\/\/…`, used by
  Elementor and block data).

### Limits

- Encrypted (password protected) backups are refused.
- Multisite backups are not supported.
- URL variants that the plugin's own importer also replaces are not: `http://` for an `https://`
  site (and the reverse), scheme-less `//host`, `www.`, and the `urlencode`d forms. Run
  `wp search-replace` for those if the site has them.
- On a SQLite site (WordPress Studio), `wp db import` hands the dump to the `sqlite3` binary,
  which skips MySQL `CREATE TABLE` statements and still reports success. So `import` refuses to
  run there, before changing anything, unless `--skip-db` is given. Extract the files with
  `wp wpress import <file> --skip-db`, the database with `wp wpress sql <file>`, and import the
  `.sql` with an importer that understands MySQL dumps (WordPress Studio's `studio import`
  accepts `.sql` files).

## Troubleshooting

- **`Deprecated: Implicitly marking parameter ... as nullable` from `phar:///.../composer/...`** (PHP 8.4 with `wp package install`): the
  old Composer bundled in the WP-CLI phar. It is harmless and not from this package. Hide it with
  `php -d error_reporting='E_ALL & ~E_DEPRECATED' $(which wp) package install camaleaun/wp-cli-wpress-command`
  or `error_reporting = E_ALL & ~E_DEPRECATED` in `php.ini`.
- **`No package.json with a HomeURL in this file: is it a .wpress?`**: the file is not an All-in-One WP Migration backup, or it is incomplete.
- **`The backup does not say which table prefix it had; pass --prefix.`**: an old backup without `Database.Prefix` in `package.json`.

## For AI agents

[`skills/wp-wpress/SKILL.md`](skills/wp-wpress/SKILL.md) teaches an agent (Claude
Code, Codex, Studio's agents…) when and how to use the command. Copy or link it
into the agent's skills directory (e.g. `.claude/skills/wp-wpress` or `.agents/skills/wp-wpress`).

## Contributing

    composer install
    WP_CLI_TEST_DBTYPE=sqlite composer behat

The Behat features build small `.wpress` files with `features/make-wpress.php`. The scenario that
imports a full database runs only on MySQL or MariaDB:

    WP_CLI_TEST_DBHOST=127.0.0.1:3306 composer prepare-tests
    WP_CLI_TEST_DBHOST=127.0.0.1:3306 composer test

## License

MIT, like WP-CLI and its commands.
