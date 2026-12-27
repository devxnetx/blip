# Kostaa (web)

The website and API behind [kostaa.space](https://kostaa.space): a map of events in 28 Bulgarian cities, with short anonymous notes that disappear. The phone app is in [`blip-app`](https://github.com/devxnetx/blip-app). "Blip" was the project's first name.

## Stack

- Laravel 13 on **PHP 8.4.1 or newer** (the locked Symfony packages need it), with the `gd` and `exif` extensions
- SQLite by default. Set `DB_CONNECTION` for anything else
- MapLibre GL 5.15, served from `public/vendor`, with OpenFreeMap tiles
- Browsers without WebGL (Chrome with graphics acceleration off) get the same map from `public/flat-map.js`, drawn with Leaflet and protomaps-leaflet. `public/map-engine.js` picks one. Add `?map=simple` to `/map` to see it in any browser
- Plain JavaScript in `public/map.js` and `public/embed.js`, with grouping and drawing of pins shared in `public/map-pins.js`. There is no build step for the map

## Run it locally

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve --port 8002
```

Open `http://localhost:8002/map`. A new database has no events. Fill it with one of the import commands below.

## Tests

```bash
php artisan test
```

They use an in-memory database and fake every outside request. GitHub runs them on each pull request.

## Where things are

| Path | What it holds |
|---|---|
| `routes/web.php`, `routes/api.php` | Every page and endpoint |
| `app/Http/Controllers/Api/PinController.php` | The map API used by the site and the app |
| `app/Http/Controllers/Api/V1` | The paid partner API (`Authorization: Bearer kst_…`) |
| `app/Services` | One folder for each event source, plus Discord, Trello, and mail |
| `app/Models/Pin.php` | Pin rules: how long a pin lasts, spacing, and what counts as public |
| `config/blip.php` | Project settings. Secrets stay in `.env` |
| `routes/console.php` | The schedule |

## Event imports

`php artisan pins:import-sporten`, `pins:import-eventibg`, `pins:import-aktualnitenovini`, `pins:import-kupibileti`, and `pins:import-bilet` run on the schedule. The server needs the usual Laravel cron line for `php artisan schedule:run`. The schedule also deletes the photos of expired pins every five minutes (`pins:prune-photos`).

Answers to lead emails go to `RESEND_REPLY_TO`. Set it to an inbox that someone reads. Without it they go to the `RESEND_FROM` address.

## Store badges

The homepage shows an App Store or Google Play badge only when `APP_STORE_URL` or `PLAY_STORE_URL` is set in `.env`.

## Deploying

**Every push to `main` goes straight to the live server** through `.github/workflows/deploy.yml`. Work on a branch and open a pull request.
