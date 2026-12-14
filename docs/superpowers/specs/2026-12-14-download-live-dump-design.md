# Design: `bin/download-live-dump.sh`

**Intent:** get the live database (`cms.lucked.me`) onto the local machine and optionally load it into the local project (`cms-admin.local`), to develop against real content.

**Goals**
- Fresh dump streamed over SSH from the live `mysql` container; nothing is written on the server unless `--new` is given.
- Saved as `var/storage/dump-database/cms-admin-live-<date-time>.sql.gz`, readable only by the owner; a failed or cut-off download is never kept.
- `--new`: also save the new dump in the server backups folder, then download that file.
- Loading: ask by default, `--import`, `--no-import`, `--import-file <file>`. It first saves a copy of the local database, replaces the database, then runs local migrations.
- A documentation file, `docs/download-live-dump.md`.

**Non-goals:** uploaded images and files, JWT keys, pushing anything to the server, scheduled downloads, pruning old dumps.

**Constraints:** full commands, no shell aliases; `docker compose exec -T`; no secrets in the script (passwords are read from each container's environment).

**Approaches**
1. Fresh dump streamed over SSH (chosen): current data, no server files.
2. Copy the latest nightly backup: no database load, but up to a day old and dependent on cron.

**Left to the builder:** option parsing, messages, environment overrides.
