# `poli-page/symfony` example app

Minimal Symfony 7 or 8 app demonstrating every public method of the Poli Page PHP SDK through the Symfony bundle. Its routes and commands follow the steps of the SDK's canonical demo ([`examples/demo.php`](https://github.com/poli-page/sdk-php/blob/main/examples/demo.php)) and add calls that the demo does not have.

## Setup

```bash
cd example-app
composer install
# POLI_PAGE_API_KEY (a pp_sandbox_… key) is sourced from the bundle repo's root .env (one level up)
# via example-app/bootstrap.php — no per-app .env.local needed.

# Option A — PHP's built-in server (no extra install)
composer serve            # → http://127.0.0.1:8000

# Option B — Symfony CLI, if you have it installed
symfony serve
```

## Interactive demo (recommended)

Open **http://127.0.0.1:8000/**: the shared Poli Page demo page (light and Midnight themes). Pick a call in the left column, edit its fields (`project`, `template`, `name`, or the thumbnail `shortSide` and `format`), run it, and read the real code of its handler next to the result.

The calls are grouped into Render, Documents and Errors. Store a document first: until then the calls that need one read "Needs a stored document", and Delete locks them again. Errors renders the template `does-not-exist` and shows the `404 TEMPLATE_NOT_FOUND` payload (`code`, `status`, `message`, `requestId`). Every SDK method is described in the [PHP SDK documentation](https://poli-page.github.io/sdk-php/).

The page lists its calls from `public/demo-manifest.json`; each `code` there is copied from the handler's source, and `tests/Contract/ExampleAppDemoTest.php` checks it. The page itself (`public/poli-demo/`) is vendored, with a `STAMP.json` of the sha256 of each file; it is never edited here. The console commands are not on the page (a browser can't shell out): see Commands below.

If you'd rather drive the routes manually (curl, scripts, integration tests), the JSON / PDF endpoints below are unchanged and still respond.

## Routes

| Demo step | URL | What it does |
|---|---|---|
| 1. `render->pdf()` | `GET /render/pdf` | Returns the PDF as `application/pdf`. |
| 2. `render->pdfStream()` | `GET /render/stream` | Same PDF but via PSR-7 stream + `StreamedResponse`. |
| 3. `renderToFile()` | `POST /render/file` | Writes the PDF to `var/poli-page/welcome.pdf`, returns its `path` and `sizeBytes` as JSON. |
| 4. `render->document()` | `POST /documents` | Stores the document, returns its whole descriptor as JSON (`documentId`, `pageCount`, `metadata`, …), plus `id`. |
| 4b. `render->preview()` | `GET /render/preview` | The rendered HTML, without storing a document. |
| 5. `documents->get(id)` | `GET /documents/{id}` | The descriptor as JSON (`id`, `documentId`, `presignedPdfUrl`, …); a client that sends no `Accept` header or asks for `text/html` (a browser navigation) gets a 302 to the presigned PDF URL instead. |
| 6. `documents->thumbnails(id)` | `GET /documents/{id}/thumbnails` | Page thumbnails as a JSON array, each with its base64 `data`. |
| 7. `documents->preview(id)` | `GET /documents/{id}/preview` | Stored document's HTML preview. |
| 7b. `documents->proof(id)` | `GET /documents/{id}/proof` | The signed proof of the document's generation, as JSON. The SDK does not check its JWS signature. |
| 7c. `documents->verify(sha256)` | `GET /documents/{id}/verify` | Looks up the stored documents whose PDF has this document's SHA-256. A document with no recorded hash answers `409`. |
| 8. `documents->delete(id)` | `DELETE /documents/{id}` | Soft-delete, `204 No Content`. |
| 9. Error handling | `GET /errors/not-found` | Renders `getting-started` / `does-not-exist`. The bundle's exception listener answers `404` with the error's `toPayload()` body: `code` (`TEMPLATE_NOT_FOUND`), `message`, `status` and `requestId`. |
| 10. `auth->whoami()` | `GET /me` | The API key's authentication, the key and its organization, as JSON. |

The render routes (`GET /render/pdf`, `GET /render/stream`, `POST /documents`, `POST /render/file`, `GET /render/preview`) read the optional query parameters `project`, `template` and `name` (the template's `data.name`), defaulting to `getting-started`, `welcome` and `SDK Demo`: `GET /render/pdf?template=does-not-exist` answers the `404 TEMPLATE_NOT_FOUND` payload, `GET /render/pdf?name=Ada` renders for Ada. `GET /documents/{id}/thumbnails` reads `shortSide` (an integer, the short side of each page in pixels; the API checks its bounds) and `format` (`png`, `jpeg` or `webp`); an absent or empty value is not sent, so the API's default applies. An invalid value answers `400` with the JSON body of the other errors (`code` `VALIDATION_ERROR`, `message`, `status`, `requestId` `null`). The PDF routes name the download after the template (`<template>.pdf`).

## Commands

| SDK demo step | Command |
|---|---|
| 3. `renderToFile()` | `bin/console app:demo:render-to-file` |
| (bundle smoke test) | `bin/console poli-page:render --project=getting-started --template=welcome --data='{"name":"World"}'` |

`app:demo:render-to-file` catches the SDK's exceptions, prints the reason and exits with status 1.

## Quick smoke (no browser)

```bash
curl -o welcome.pdf http://127.0.0.1:8000/render/pdf
open welcome.pdf
```

If you see a styled welcome PDF, the bundle + SDK + your API key all work end-to-end.

## Tests

```bash
composer install
vendor/bin/phpunit
```

The tests in `tests/` call no API and need no key: in the `test` environment the bundle's client gets `tests/FakeHttpClient.php` as its HTTP client (`config/packages/test/poli_page.yaml`).

## Architecture notes

- The bundle's README and docs pages take their PHP code from this app: whole files, or the parts the `// #region` comments mark.
- `bootstrap.php` (required by both `public/index.php` and `bin/console` **before** `vendor/autoload_runtime.php`) loads the repo-root `.env`. It deliberately does not include `vendor/autoload.php` — pre-loading the autoloader breaks Symfony Runtime's first-call detection and the kernel silently never boots. There's a `// Why:` comment in the file; preserve it.
- `src/Controller/DemoController.php` answers `/` with `public/poli-demo/index.html` and `/demo-manifest.json` with `public/demo-manifest.json`, verbatim via `file_get_contents` (the web server serves the files of `public/poli-demo/` itself). No Twig dependency, no template compilation.
- `src/EventListener/PoliPageLogger.php` logs each retry and each failure the bundle dispatches as an event.
- The demo routes live in `src/Controller/RenderController.php`, `src/Controller/DocumentController.php` and `src/Controller/AccountController.php`. The interactive demo UI calls them via `fetch()` — it does not duplicate any SDK logic.
