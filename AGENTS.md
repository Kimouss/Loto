# Loto — Agent Guide

## Project overview

- Symfony 7.4 application running on PHP 8.3.
- Doctrine ORM manages lottery draw data and migrations.
- Twig renders the UI; Symfony UX Live Components and Stimulus provide interactivity.
- Webpack Encore compiles the JavaScript and SCSS assets.
- Docker Compose is the normal development environment. The PHP container is named `loto_php`.

## Repository layout

- `src/Controller/`: HTTP endpoints.
- `src/Entity/` and `src/Repository/`: Doctrine models and queries.
- `src/Command/`: console commands for importing and retrieving draw results.
- `src/Manager/` and `src/Utils/`: application services and import helpers.
- `src/Twig/Components/`: Symfony UX Live Components.
- `templates/`: Twig templates, including reusable partials and components.
- `assets/`: Encore entry points, Stimulus controllers, and SCSS.
- `migrations/`: Doctrine migration classes.
- `tests/`: PHPUnit tests.
- `archive/`: imported historical draw CSV files; treat as source data, not generated output.

## Common commands

Run project commands through Make/Docker unless the task specifically requires host execution:

- `make install`: build images, start services, install dependencies, publish assets, and initialise the shared PostgreSQL databases.
- `make start` / `make stop`: start or stop the Compose services.
- `make reset`: recreate the local environment (destructive: removes volumes).
- `make database`: safely create and migrate the application and test databases on the shared docker-stack PostgreSQL service.
- `make database-reset`: recreate only the application and test databases (destructive).
- `make migration`: generate a Doctrine migration after an entity/schema change.
- `make import`: import all bundled draw archives.
- `make import_loto`, `make import_euromillions`, `make import_superloto`, `make import_extraloto`: import one game family.
- `make import-world` / `make import-quickdraw`: import the foreign draws of `archive/monde_2026-12-17`.
- `make assets`: build frontend assets once.
- `make npm-watch`: rebuild frontend assets on changes.
- `make test`: run PHPUnit in the PHP container.
- `docker compose exec -T php bin/console <command>`: run a Symfony console command.

## Implementation guidance

- Follow established Symfony conventions: keep controllers thin, place persistence in repositories/managers, and use forms for validation and data binding.
- Make schema changes through a new migration; do not modify an existing migration that may already have run elsewhere.
- Keep Twig presentation logic small. Put reusable interactive behavior in Live Components or Stimulus controllers.
- When changing assets, rebuild them with `make npm_dev` and include the relevant source changes rather than generated build output unless the repository begins tracking it.
- Preserve CSV imports' existing game-specific parsing behavior; verify imports with a representative archive when modifying import code.
- Keep PHP code compatible with PHP 8.1 and dependencies pinned in `composer.json`.

## Validation

- For PHP behavior changes, run the focused PHPUnit test or the full PHPUnit suite when practical.
- For entity changes, generate and inspect the migration, then run it against the local database.
- For template, Live Component, Stimulus, or SCSS changes, run `make npm_dev` and exercise the affected page.
- Do not commit credentials, local environment values, `vendor/`, or `node_modules/`.

## Working-tree safety

- The repository may contain local changes. Inspect `git status` before editing and avoid overwriting unrelated work.
- Treat `make database-reset` and bulk-import targets as destructive or time-consuming; only run them when the requested task needs them.
