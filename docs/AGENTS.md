# AGENTS.md

Guide for AI coding agents working on `cms-admin`: a multi-site CMS back office (Sonata admin at `/admin`) with a JWT-secured JSON API (`/api`) that the public websites read. Read [README.md](../README.md) first for the overview; this file holds the rules for changing the code.

## Stack (verify in `composer.json`, do not assume)

- PHP `>=8.4`, Symfony `8.1.*`, Doctrine ORM 3 + Migrations, MySQL 8.0.
- Sonata Admin 4 (back office), Lexik JWT + Gesdinet refresh tokens (site API), NelmioApiDoc (OpenAPI), Symfony Messenger (command/query/event buses and queues), Twig, Webpack Encore + Sass (admin assets), CKEditor 4 and elFinder, Flysystem, VichUploader, Intervention Image.
- Not installed, do not assume: API Platform, Symfony Lock, Codeception, PHPUnit, DoctrineFixturesBundle. Add a capability with `composer require <package>` and let the Flex recipe configure it; never hand-edit `config/bundles.php`.

## Run and check

The app runs in Docker (see README, "Quick start"). The Symfony CLI is not used. Use `make` targets, or run console commands non-interactively:

```bash
docker compose exec -T php-fpm bin/console <command>     # non-interactive; `make php-console` opens a shell (needs a TTY)
make lint            # PHP-CS-Fixer check (@Symfony ruleset, .php-cs-fixer.dist.php)
make lint-fix        # apply the fixes
make migrate         # Doctrine migrations (dev and test databases)
make cache-clear
```

Before reporting a change as done, run what applies: `make lint`, `bin/console lint:container`, `lint:twig templates/`, `lint:yaml config/ translations/`, and for routes `bin/console debug:router`. When something fails, read `var/log/dev.log` before changing code.

## Project conventions

Namespace `App\` maps to `src/`. Layers (a request flows top to bottom):

| Layer | Directory | Rule |
|---|---|---|
| Controller | `src/Controller/{Admin,Api,General,Web}` | Thin. Extends Symfony's `AbstractController` (or `App\Controller\AbstractController`, which adds `handleFileResponse()`, for the image controllers). Routes are `#[Route]` attributes with `name`, `requirements` and `methods`; API actions carry `#[OA\...]` documentation. |
| Request DTO | `src/ControllerRequest` | A `readonly` class implementing `ControllerRequestInterface`, with `#[Assert\...]` and `#[OA\Property]`. It is resolved by `ArgumentResolver\ControllerRequestResolver`. Use this, not `#[MapRequestPayload]` and not `json_decode()`. Input cleanup goes into `ControllerRequestModifier\*`. |
| Message | `src/Message/{Command,Query,Event}` | Plain data objects. Dispatch them only through `App\Service\MessageBusHandler` (`handleCommand`, `handleQuery`, `handleEvent`). |
| Handler | `src/MessageHandler/{Command,Query,Event}` | A `readonly` class implementing `CommandHandlerInterface`, `QueryHandlerInterface` or `EventHandlerInterface`; `__invoke` takes the message. `config/services.yaml` tags them for the right bus, so no manual wiring. The command bus wraps the handler in a Doctrine transaction. |
| Response | `src/DTO`, `src/DTOFactory` | Response objects and their factories; serialization uses the Serializer. |
| Persistence | `src/Entity`, `src/Repository`, `src/EntityListener` | Entities extend `AbstractEntity` (UUID id, created/updated timestamps). Listeners implement `EntityListenerInterface`. |
| Contracts | `src/Contract` | Interfaces and dictionaries (enum-like value lists). |
| Errors | `src/Exception` | Throw the project exceptions; `ApiExceptionToErrorConverter` turns them into the API error body. Messages are translated: `$translator->trans(id: 'SITE.NOT_FOUND', domain: 'validators')`, with keys in `translations/*.en_GB.yaml`. |

Further rules:

- **Dependency injection**: autowiring and autoconfiguration. Use constructor property promotion and `readonly` for handlers, DTOs and value objects. Where a type-hint is not enough, use `#[Autowire]` or `#[Target]` in the class. The default bus parameters are named `$commandBus`, `$queryBus`, `$eventBus`; Symfony 8.1 deprecates matching by name alone, so add `#[Target]` to new code.
- **Sonata admins** are the one place where services are declared in YAML: `config/admin/{sites,system,user}.yaml` (class, templates, child admins, `sonata.admin` tag). A new admin needs its class in `src/Admin`, its entry there, translation keys for menu and labels, and role constants in `config/packages/security.yaml`.
- **Security**: roles are `ROLE_USER`, `ROLE_API_SITE`, `ROLE_SITE_MANAGER`, `ROLE_ADMIN`, `ROLE_SUPERVISOR` (hierarchy in `config/packages/security.yaml`). Access decisions go through voters in `src/Security/Voter`, not inline role checks. The site API user is `App\Security\User\ApiSiteUser`.
- **CMS embeds** (`src/Service/CmsEmbed`): extend `AbstractCmsEmbed`, set `ID`, `LABEL`, `HELP`, `ACTIVE`, and add the template `templates/cms-embed/<id>/index.html.twig`. Autoconfiguration tags them as `app.cms_embed`.
- **Locales** come from the `LOCALES` / `DEFAULT_LOCALE` env vars (`en_GB`, `uk_UA`, `ru_UA`). Only `en_GB` translation files exist in `translations/`.
- **PHP style**: `declare(strict_types=1);`, `use function` / `use const` imports for global functions as in existing files, PHP attributes for all framework metadata (routing, validation, `#[AsEventListener]`, `#[Autowire]`). No YAML or XML routing. The standard is `@Symfony` via PHP-CS-Fixer; run `make lint-fix` rather than formatting by hand.
- **Frontend**: SCSS and images live in `assets/`, built by Webpack Encore into `public/assets` (`make yarn-dev`, `make yarn-watch`).

## Database

Schema changes go through migrations only: `bin/console make:migration`, then `make migrate`. Never use `doctrine:schema:update` or edit the schema by hand. Migrations live in `migrations/2026/` and follow the readable style (SQL split over lines with a `/** @lang MySQL */` marker, backticked identifiers, aligned columns, no "auto-generated" comments). The global `fix-migrations` skill applies it; copy the layout of `migrations/2026/Version20261025205802.php`.

## Messenger and queues

- Buses: `command.bus` (default), `query.bus`, `event.bus` in `config/packages/messenger.yaml`.
- To process a message asynchronously, make the message class implement `HighPriorityAsyncMessageInterface`, `StandardPriorityAsyncMessageInterface` or `LowPriorityAsyncMessageInterface`. They route to `queue_high_priority`, `queue_standard_priority`, `queue_low_priority`; failures go to the `failed` transport. `queue_notification` has no routing yet. As of now no message class implements these interfaces, so everything is handled synchronously.
- The transport DSN is Doctrine (`MESSENGER_TRANSPORT_DSN`, `doctrine://default?auto_setup=0`), so the tables are created by `messenger:setup-transports` (part of `make prod-migrate`), not on first use. Transport `options` must be Doctrine options (`queue_name`); AMQP options such as `exchange` and `queues` make `messenger:consume` fail with "Unknown option found".
- Local `.env.local` may use `sync://`, which handles messages immediately and does not exercise the worker.

## Testing

There is no automated PHP test suite yet. `composer.json` defines Codeception scripts and `make test*` targets, but Codeception is not installed, so they do not work. What exists:

- HTTP request examples in `tests/_https` (`*.http` files for the IDE HTTP client, environment in `http-client.env.json`). Keep them in step when an API endpoint changes: add or update the matching file.
- `make lint` and the `lint:*` console commands above.

When adding a test suite, install `symfony/test-pack` (PHPUnit) with `composer require --dev`, extend `WebTestCase` for HTTP behaviour and `KernelTestCase` for services, and add a `make test` target. Do not claim a feature is tested when only the lint commands ran; say what was run.

## Production and deployment

- Deploy only when the user asks. `bin/deploy.sh` runs on the VPS, or from the local machine with `--remote` (it contacts production). Full guide: [deploy.md](deploy.md). The messenger worker is started and updated on every deploy (`--no-worker` skips it).
- On the VPS every compose command uses `-f docker-compose.prod.yaml -f docker-compose.traefik.yaml --env-file .env.prod.local`. `docker-compose.traefik.yaml` exists only on the server (Traefik labels, no published port); without it the site answers Traefik's 404. `bin/deploy.sh` and the `make prod-*` targets add it automatically when the file exists.
- The production `Dockerfile` is maintained with the global `fix-dockerfile` skill; the reasoning is in [main-dockerfile-fix.md](main-dockerfile-fix.md).
- Adding a PHP extension or a Node dependency means updating the dev image under `.docker/` first, then the production `Dockerfile`.

## Secrets and files not to touch

- `.env` is committed and holds defaults only. Real values belong in `.env.local` (dev) and `.env.prod.local` (production, git-ignored); never print or commit them, and never edit `.env.prod.local` from a script. The template is `.env.prod.local.dist` (placeholders `!ChangeMe!`).
- `config/jwt/*.pem` (JWT keys), `var/`, `public/uploaded/`, `public/assets/`, `vendor/` and `node_modules/` are not edited by hand.
- Do not commit or push unless the user asks. Keep unrelated changes out of a commit.

## Discover, do not guess

Framework APIs change between versions. Look things up in the project:

- `bin/console about`, `debug:router`, `debug:container`, `debug:autowiring <name>`, `debug:config <bundle>`, `config:dump-reference <bundle>`, `debug:messenger`.
- Installed source and docblocks under `vendor/`.
- Docs for the installed version: https://symfony.com/doc/current/ (match `composer.json`).
