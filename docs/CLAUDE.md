# CLAUDE.md

@AGENTS.md

## Claude Code notes

- The shared rules for all agents are in [AGENTS.md](AGENTS.md), imported above. Keep project rules there, not here.
- The shell has no TTY: use `docker compose exec -T php-fpm bin/console ...`, not `make php-console`.
- Production actions (`bin/deploy.sh`, `--remote`, ssh to the VPS, `make prod-*` on the server) need an explicit request from the user each time. Plain `GET` checks of the public URL are fine.
- Global skills used here: `fix-readme-md`, `fix-dockerfile`, `fix-deploy`, `fix-migrations`. They edit `README.md` (`fix-readme-md` also brings `docs/` and the documentation index in line with the current functionality), `Dockerfile`, `bin/deploy.sh` with `docs/deploy.md`, and `migrations/`.
- Commit and push only when asked. End commit messages with the attribution line given by the session.
