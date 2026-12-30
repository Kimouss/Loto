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
- `make statistics` computes the worldwide statistics, the forecast of each French game and the general loto (5 numbers out of 49 and 1 out of 10, learnt from every draw of the world). It takes a few minutes; the imports already end with it, run it after `make cache-clear`.
- `make test` migrates the dedicated test database and runs PHPUnit.
- `make lint` checks PHP syntax.
- `make npm-watch` watches and rebuilds frontend assets.

## Import new results

Run from the project directory with Docker running.

```sh
make update
make update GAME=loto
make update GAME="euromillions eurodreams" DOWNLOAD_ONLY=1
```

The first command calls `app:fdj:update` for all nine French games. The other examples select one game or only download and validate the files for two games. The command discovers the latest series on the public FDJ history pages. It keeps the CSV files in `archive/fdj_latest/`, separate from the original archives. The files cover the latest published series for each game. Use the original import targets for older series.

All selected archives are checked before any insertion. Existing draws are preserved and gaps in the series are filled. Imports run in one transaction. If a new draw is added, the command recalculates the forecasts. If that computation is interrupted, the next full update retries it. The download-only option leaves the database untouched.

For a foreign file, the folder gives the country (see `src/Enum/Country.php`) and the file name gives the game: `belgique/keno_199505.csv`.

## Configuration

`DATABASE_URL` targets `dipli_postgres`. Put the real password in `.env.local`: Docker Compose injects that file into the PHP container, for the tests too. Run `make restart` after changing it.

## Forecasts

Run `make database` on upgrade, then `make statistics` after importing new results. The dashboard shows ten grids for each French game with archived results under its current rules. Download [all grids](http://localhost:8080/grilles.csv) or [Loto only](http://localhost:8080/grilles/loto.csv). The CSV date is the last result used, not a scheduled draw date.

- Each game has its own model. Loto starts on 2008-10-06 and Keno on 2025-11-03. Older formats remain in the descriptive tables. Changes in the EuroMillions star pool reset the star model independently.
- The model standardises each signal across balls and clips it at three standard deviations. Six rolling windows share one initial weight. The other signals are historical frequency, absence, transitions, co-occurrences with the previous draw and foreign results from earlier months. Foreign pool sizes are inferred from the highest number observed so far, an approximation when rules change.
- After 100 draws, each method earns weight from its standardised excess hits, discounted by 0.995 per draw. The exponent is limited to ±1.5. These are fixed modelling choices. Short series use the initial weights and have no replay score.
- Grid 1 takes the top ranks. The other nine penalise reuse of individual numbers and pairs. The replay scores the best main hit count among the ten, breaking ties by bonus hits on that same grid. The Loto second draw reuses the ten main grids unchanged.
- The first benchmark is the exact expected maximum for ten uniformly sampled distinct main grids. The second uses 200,000 reproducible simulated draws with the actual grid layout. Its approximate 95% margin describes fluctuations of the difference under a uniform draw model, including Monte Carlo error. It is not a simultaneous interval across games.
- The first publication after each game, date and slot is stored in `forecast_snapshot`. A later computation matches it to the first subsequently imported draw in chronological order, even after a batch import. The dashboard shows the six latest snapshots. An import can contain old draws, so a recorded snapshot alone does not establish that the draw had yet to take place.
