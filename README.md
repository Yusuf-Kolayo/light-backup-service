# Backup Services

A small PHP-based database backup utility that:

- dumps multiple MySQL databases
- compresses each SQL dump to `.gz`
- uploads the compressed files to an `rclone` remote
- removes temporary local files after upload

The main entrypoint is `cron_backup_all.php`.

## Project Files

```text
backup-services/
├── cron_backup_all.php
├── .env.example
├── .gitignore
└── README.md
```

Local-only files that should not be committed:

- `.env`
- `rclone.conf`
- `sql_files/`

## How It Works

For each configured database connection, the script:

1. creates a SQL dump with `spatie/db-dumper`
2. compresses the dump into a gzip file
3. uploads the gzip file using `rclone`
4. deletes the temporary dump files

## Requirements

- PHP with CLI access
- Composer dependencies installed
- MySQL/MariaDB access for the target databases
- `rclone` installed on the server
- an `rclone.conf` file with a working remote configured

## Configuration

All sensitive values are read from `.env`.

Create your local env file from the example:

```bash
cp .env.example .env
```

Then fill in:

- `BACKUP_RCLONE_REMOTE`
- `BACKUP_RCLONE_TARGET_DIR`
- `BACKUP_RCLONE_BINARY`
- `BACKUP_RCLONE_CONFIG_PATH`
- `BACKUP_RCLONE_TIMEOUT_BINARY`
- `BACKUP_RCLONE_TIMEOUT_SECONDS`
- `SQL_DIR_PATH`
- `BACKUP_CONNECTIONS`
- each `DB_<NAME>_*` block for every database

## rclone Config

The script expects an `rclone.conf` file and uses the path defined by:

```text
BACKUP_RCLONE_CONFIG_PATH
```

If you keep `rclone.conf` in the project directory, the default relative path works fine.

## Running Manually

```bash
php cron_backup_all.php
```

## Cron Example

```bash
0 2 * * * cd /path/to/backup-services && /usr/bin/php cron_backup_all.php >> backup.log 2>&1
```

## Public Repo Safety

This project is intended to be publishable, so secrets are kept out of Git.

Ignored by `.gitignore`:

- `.env`
- `rclone.conf`
- `sql_files/`

Commit-safe files:

- `cron_backup_all.php`
- `.env.example`
- `README.md`

## Notes

- `.env.example` is a template only. Replace all `replace_me` values in your local `.env`.
- `rclone.conf` should stay private because it may contain sensitive remote credentials or tokens.
- If you add more databases later, append the new connection key to `BACKUP_CONNECTIONS` and add the matching `DB_<NAME>_*` variables.
- The `BACKUP_RCLONE_*` names are intentional. Using plain `RCLONE_*` names in `.env` can leak settings into the `rclone` process and accidentally trigger built-in rclone flags such as `--backup-dir`.
- Uploads are wrapped with `timeout` by default so a stalled `rclone` process cannot block the entire backup job forever.
