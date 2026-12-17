# Loto

Symfony application for importing, browsing, and analysing French and foreign lottery draws.

## Prerequisites

- Docker Desktop or OrbStack with Docker Compose v2.
- The shared Dipli docker-stack started with its `dipli` external network and `dipli_postgres` service available.

The application uses the stack’s PostgreSQL 16 service. It does not start, stop, or remove that shared service or its volumes.

## Start the project

```sh
make install
```

This command verifies the shared network, builds the PHP 8.3/Node 22 images, starts the application, installs dependencies, builds frontend assets, creates the `loto` and `loto_test` databases if needed, and runs migrations.

Open [http://localhost:8080](http://localhost:8080). Set `APP_PORT` before a command if port 8080 is already in use.

Useful commands:

- `make start`, `make stop`, and `make down` manage only Loto’s containers.
- `make database` safely creates/migrates the application and test databases.
- `make database-reset` removes only `loto` and `loto_test`, then recreates them.
- `make import` imports all archived French draw files, except Amigo, after the database is ready. It can be run again: draws already stored are skipped.
- `make import-amigo` imports the Amigo draws (more than a million).
- `make import-world` imports the foreign draws, except Quick Draw. Add `COUNTRY=belgique` (a folder of `archive/monde_2026-12-17`) to import a single country.
- `make import-quickdraw` imports the New York Quick Draw (more than a million draws).
- `make statistics` computes the worldwide statistics and the forecast of each French game (a minute or two). The imports already end with it; run it after `make cache-clear`.
- `make test` migrates the dedicated test database and runs PHPUnit.
- `make lint` checks PHP syntax.
- `make npm-watch` watches and rebuilds frontend assets.

## Import new results

From the PHP container:

```sh
docker compose exec php bin/console app:extract:result-csv
docker compose exec php bin/console app:import:all-csv
```

The result download command may require a VPN, as required by the FDJ website.

For a foreign file, the folder gives the country (see `src/Enum/Country.php`) and the file name gives the game: `belgique/keno_199505.csv`.

## Configuration

`DATABASE_URL` targets `dipli_postgres`. Put the real password in `.env.local`: Docker Compose injects that file into the PHP container, for the tests too. Run `make restart` after changing it.
