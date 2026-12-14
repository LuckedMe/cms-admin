# Download the live database

[`bin/download-live-dump.sh`](../bin/download-live-dump.sh) downloads the database of the live site (`https://cms.lucked.me`) and can load it into the local project (`https://cms-admin.local`). Run it on your machine, not on the server.

## Requirements

- Tailscale is up and `ssh dad@100.91.57.78` logs in with your key.
- The live stack is running (the dump is made inside its `mysql` container).
- To load a dump: the local stack is running (`docker compose up -d`).

## Usage

```bash
bin/download-live-dump.sh                       # download, then ask whether to load it locally
bin/download-live-dump.sh --import              # download and load without asking
bin/download-live-dump.sh --no-import           # download only
bin/download-live-dump.sh --new                 # also keep the new dump on the server
bin/download-live-dump.sh --import-file var/storage/dump-database/<file>.sql.gz   # load a saved dump
bin/download-live-dump.sh --help
```

Without a terminal (cron, a pipe) the script never asks: it only downloads, unless `--import` is given.

| Variable | Default | Meaning |
|---|---|---|
| `DEPLOY_HOST` | `dad@100.91.57.78` | SSH target of the VPS |
| `DEPLOY_DIR` | `/home/dad/workspace/www/cms` | project folder on the server |
| `SERVER_DUMP_DIR` | `/home/dad/workspace/backups/dump` | folder on the server for `--new` |
| `LOCAL_DB` | the database of the local `mysql` container (`cms_admin`) | load into another database; migrations are then skipped |

## What happens

1. `mysqldump` runs in the live `mysql` container and is streamed, compressed, over SSH. Without `--new` nothing is written on the server.
2. The dump is saved as `var/storage/dump-database/cms-admin-live-<date-time>.sql.gz`. A failed or cut-off download is not kept.
3. When loading:
   - the current local database is saved as `cms-admin-local-before-import-<date-time>.sql.gz` in the same folder;
   - the local database is **dropped, recreated** and filled from the dump;
   - the local Doctrine migrations run, so a schema that is newer locally is applied to the live data.

After loading, log in locally with the **live** accounts and passwords.

## Keep a new dump on the server

`--new` first saves a new dump as `cms-admin-<date-time>.sql.gz` in `SERVER_DUMP_DIR`, readable only by the server user, then downloads that file. It combines with `--import` and `--no-import`.

- The file stays on the server, also when the download breaks afterwards. A dump that failed on the server is removed there.
- The name matches the nightly backups, so the cleanup in the server's `backup-cms.sh` (see [deploy.md](deploy.md), section 12) deletes it after about 7 days.
- Database only: it does not replace the nightly backup, which also saves the uploaded files and JWT keys.

## Undo a load

Load the safety copy:

```bash
bin/download-live-dump.sh --import-file var/storage/dump-database/cms-admin-local-before-import-<date-time>.sql.gz
```

## Not copied

Only the database. Uploaded images and files (`var/storage/images`, `public/uploaded`) and the JWT keys stay on the server, so some images may be missing locally.

## Keep the dumps private

A dump contains live user accounts, password hashes and tokens. The files are readable only by you, `var/storage/` is git-ignored and is left out of the Docker image. Do not share them. Old dumps are not deleted automatically:

```bash
rm var/storage/dump-database/*.sql.gz
```

## Troubleshooting

| Message | What to check |
|---|---|
| `the download failed` | `tailscale status`, `ssh dad@100.91.57.78`, and on the server that the `mysql` container is up |
| `the downloaded dump is incomplete` | the connection dropped or `mysqldump` stopped; read the lines above it and run again |
| `the local mysql container is not running` | `docker compose up -d` |
| `not a complete .sql.gz dump` | the file is damaged or is not a gzipped `mysqldump` output; download it again |
| `the migrations failed` | the data is loaded; see `var/log/dev.log` |
