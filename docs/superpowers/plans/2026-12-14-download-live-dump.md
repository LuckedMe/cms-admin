# Download Live Dump Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** `bin/download-live-dump.sh` downloads the live database and can load it locally.

**Architecture:** one bash script; `mysqldump` in the live `mysql` container piped through `gzip` over SSH; loading goes through the local `mysql` container. Style follows `bin/deploy.sh`.

**Tech Stack:** bash, ssh, Docker Compose, MySQL 8.0.

**Spec:** `docs/superpowers/specs/2026-12-14-download-live-dump-design.md`

## Global Constraints

- Full commands (`docker compose`, `git`), no aliases; `exec -T`.
- No secrets in the script; nothing written on the server unless `--new`.
- Dumps: `var/storage/dump-database/cms-admin-live-<YYYYmmdd-HHMMSS>.sql.gz`, mode 600.
- No commit unless asked.

## Review Focus

- SSH fails or `mysqldump` dies midway: non-zero exit, no dump file left.
- A truncated or corrupt file passed to `--import-file`: refused before the database is touched.
- Run without a terminal and without `--import`: download only, no prompt, database untouched.
- Local `mysql` container stopped: clear error before anything is dropped.
- Unknown option or conflicting options: error before any connection.

### Task 1: Script

**Files:** Create `bin/download-live-dump.sh`; test with a stand-in `ssh` in the scratchpad.

**Interfaces:** options `--import`, `--no-import`, `--import-file <file>`, `-h|--help`; environment `DEPLOY_HOST`, `DEPLOY_DIR`, `LOCAL_DB` (load into another local database; migrations are then skipped).

- [ ] Write the script.
- [ ] `bash -n`, then run each Review Focus case; expect the behaviour listed there.
- [ ] One real download with `--no-import`; expect a file ending in `-- Dump completed`.
- [ ] Load it with `LOCAL_DB=cms_admin_import_test`; expect the live tables there; drop that database.

### Task 2: Documentation

**Files:** Create `docs/download-live-dump.md`; modify `README.md` (documentation index).

- [ ] Usage, options, what is replaced, restoring the safety copy, troubleshooting.
