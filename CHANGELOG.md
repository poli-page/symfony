# Changelog

All notable changes to `poli-page/symfony` are documented here. Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- Contract tests: the contract repo's `check-consumer.py docs` checks that the README and the docs site name every demo route, and that this section announces a moved `api-contract.pin`.
- Example app: `GET /render/preview` (`render->preview()`), `GET /documents/{id}/proof` (`documents->proof()`), `GET /documents/{id}/verify` (`documents->get()` then `documents->verify()` with the document's SHA-256; 409 `NO_HASH` when it has none) and `GET /me` (`auth->whoami()`), as the API contract's `impl.render-preview`, `impl.documents-proof`, `impl.documents-verify` and `impl.auth-whoami` cases ask.
- Example app: an event listener that logs each retry and failure (`PoliPageLogger`), and its own tests (`vendor/bin/phpunit` in `example-app/`), which call no API. The bundle's test suite runs them too.

### Changed
- Example app: the demo page lists "Who am I" (`GET /me`) under Identity (was Render).
- Example app: `GET /documents/{id}/thumbnails` reads `shortSide`, the short side of each page in pixels, in place of `width`, which it now ignores. It sends any integer to the API, which owns its bounds (50 to 2000); it refused a `width` outside 64 to 1200.
- `poli-page/sdk` moves to sdk-php `main` at commit `bd9136bb8fcdbeb895656ea6698fd66f1a24e0d4` (recorded in the new `sdk.pin`): `composer.json` and `example-app/composer.json` declare sdk-php's repository (`vcs`) and require `dev-main#bd9136b… as 0.33.0`. `api-contract.pin` moves to that commit's contract, `cda6454afbb7144e207c8c151ebd1a42a7f19030 v0.33.0-dev.3` (was `83883283… v0.23.0`). The contract adds the error code `UNSUPPORTED_FEATURE` (422: the document uses something the renderer does not support; not retried), which the SDK raises and names `PoliPageException::UNSUPPORTED_FEATURE`. The contract also adds the diagnostic kinds `ignored-attribute` and `ignored-style`, returned as sent in `DocumentDescriptor::$diagnostics`. The new SDK adds `ThumbnailOptions::$shortSide` and deprecates `$width`, its old name; the API refuses both together. The bundle's own code (`src/`) does not change.
- Contract test harness: reads contract format 6. An expected request may carry `json`, the body the SDK must send, and an expected answer `text` or `base64`. Every `impl.*` case must pass: a missing `POLI_CONTRACT` fails, and `tests/contract-skip.json` is gone. The demo manifest is checked against the contract's demo routes with the contract repo's `check-consumer.py`, which needs `python3` and network access.
- Example app: follows contract v0.33.0-dev.3. `GET /documents/{id}/thumbnails` without `shortSide` sends no option, so the API's default size applies (was a width of 240). An invalid `shortSide` or `format` answers `400` with `code` `VALIDATION_ERROR` (was `BAD_REQUEST`) and `requestId` `null`; a `shortSide` that is not an integer says `shortSide must be an integer`. `GET /errors/not-found` renders with empty `data`.
- Example app: responses follow the contract's shapes. `POST /documents` answers the whole document descriptor, plus `id`; `GET /documents/{id}/thumbnails` answers a JSON array (was `{count, thumbnails}`); `GET /documents/{id}/proof` answers `{proof, jws}`, `GET /documents/{id}/verify` `{matches}` and `GET /me` `{auth, key, org}`.
- Example app: `app:demo:render-to-file` catches the SDK's exceptions, prints the reason and exits with status 1.
- Docs: the PHP snippets of the Install, Quick start, Client access, Responses, Errors, Observability, Testing and API reference pages are embedded from `example-app/`, and the README links to its files. The API reference gives its class signatures as tables, and the Testing page declares the public fake client in `config/services_test.yaml`.
- Example app: `GET /` now serves the shared Poli Page demo page (`public/poli-demo/`), fed by `public/demo-manifest.json`, with the code of each handler shown next to its result. `POST /documents` also answers the stored document as `id`, and each thumbnail's bytes are `data` (was `base64Bytes`), as the page reads them. `GET /documents/{id}` answers the descriptor as JSON (`id`, `documentId`, `presignedPdfUrl`, …) unless the client sends no `Accept` header or asks for `text/html`, which still get the 302 to the presigned URL: the page's `fetch` cannot follow that redirect cross-origin.

## [0.17.0] - 2026-12-01

### Changed
- Requires `poli-page/sdk` 0.17 (`^0.17.0`) and passes the Poli Page API contract v0.17.0. The contract adds the error codes `API_KEY_EXPIRED` (401, not retried: create a new key in the dashboard and update `POLI_PAGE_API_KEY`) and `PROJECT_OUT_OF_SCOPE` (403, not retried: use a key that includes the project), and `INVALID_API_KEY` now also covers a revoked key, a deleted environment and a disabled or deleted service account. The bundle does not map API error codes itself, so it needs no code change; the SDK raises them.

## [0.15.0] - 2026-11-17

### Changed
- Requires `poli-page/sdk` 0.15 (`^0.15.0`) and passes the Poli Page API contract v0.15.0. The contract's integration cases (`impl.*`) are unchanged from v0.13.0.

## [0.13.1] - 2026-11-05

### Added
- `retries.max_retries`: the number of retries after the first attempt (0 to 10), passed to the SDK as `maxRetries`. The container parameter is `poli_page.retries.max_retries`.
- Symfony 8 support: every `symfony/*` requirement now also accepts `^8.0` (PHP 8.4+). Symfony 6.4 and 7.x stay supported.

### Deprecated
- `retries.max_attempts` is renamed `retries.max_retries`. It never counted attempts: it was the SDK's `maxRetries`, so `3` made up to 4 attempts. The old key keeps its meaning and works, with a deprecation; setting both keys to different values throws `InvalidConfigurationException`. The container parameter is now `poli_page.retries.max_retries`; `poli_page.retries.max_attempts` is still set, to the same value, for apps that reference it.

## [0.13.0] - 2026-11-02

First release on Packagist. It requires `poli-page/sdk` 0.13 and passes the Poli Page API contract v0.13.0. The bundle shares its major.minor with the Poli Page API, so its first version is 0.13.0; a 0.11.0 was prepared and never published, and neither was the 0.1.0 development line. The Changed, Removed and Fixed entries below describe changes made during those lines.

### Added
- `retries.max_retries`: the number of retries after the first attempt (0 to 10), passed to the SDK as `maxRetries`. The container parameter is `poli_page.retries.max_retries`.
- Modern `AbstractBundle` with full config tree covering every `PoliPage` constructor option.
- Autowired `PoliPage` client (PSR-18 default: `symfony/http-client`; PSR-17 default: `nyholm/psr7`; PSR-3 default: `logger`).
- `PoliPageResponseFactory` with `bytes` / `stream` / `preview` / `documentRedirect` builders.
- `bin/console poli-page:render` command for end-to-end smoke testing.
- Symfony EventDispatcher integration for the SDK's `onRetry` / `onError` Closure hooks (`PoliPageRetryEvent`, `PoliPageErrorEvent`).
- Symfony Flex recipe source in `recipes/`, to be submitted to `symfony/recipes-contrib` (until it is accepted, register the bundle by hand as the README shows).
- Example Symfony 7 app at `example-app/` covering the SDK demo steps.
- Contract tests: CI runs the integration cases of the Poli Page API contract v0.13.0 (`poli-page/api-contract`), including `impl.invalid-response`, against the example app on every matrix leg, and builds the example app on the Symfony 7 legs.
- Dependabot for Composer (the bundle and the example app) and GitHub Actions; the API contract has its own group and no cooldown.
- Release workflow: the tag's major.minor must be the pinned API contract's (a stable contract tag on the pinned commit, not the comment next to it) and the required `poli-page/sdk`'s (`scripts/check-release-versions.sh`); the error names both versions.
- **Interactive demo UI** at `GET /` in the example app. Single-page editorial-style dashboard with one button per SDK feature, inline PDF/HTML previews via `<iframe>`, pretty-printed JSON for the documents and error endpoints, and copy-buttons for the CLI commands. No new dependencies (no Twig). Files: `example-app/src/Controller/DemoController.php`, `example-app/templates/demo.html`.
- `composer serve` script in `example-app/composer.json` — runs PHP's built-in server on `127.0.0.1:8000`, removing the need for the optional Symfony CLI.
- `tests/RestoresGlobalHandlers.php` trait — snapshots/restores global error/exception handler stack around kernel-booting tests.
- `tests/bootstrap.php` — replaces `vendor/autoload.php` as PHPUnit's bootstrap; loads the repo-root `.env` so integration tests pick up `POLI_PAGE_API_KEY` without a shell export.
- `example-app/bootstrap.php` — loads the repo-root `.env` before Symfony Runtime starts, so the example app uses the same key as the test suite. Deliberately does not require `vendor/autoload.php`: Symfony Runtime must load it.

### Changed
- Requires `poli-page/sdk` `^0.13.0` (`>=0.13.0 <0.14`). With it, a 2xx from the API whose body is not JSON (usually from a proxy) raises `InvalidResponseException`, code `invalid_response` (was `INTERNAL_ERROR`), which the exception listener answers `502`; a `renderToFile()` that cannot write its file raises `io_error` (was `invalid_options`), answered `500` with `"status": null`; and the PDF download is bounded by the `timeout` option (an idle timeout for `pdfStream()`).
- The live API CI job passes the optional `POLI_PAGE_BASE_URL` secret to the integration test (unset: the SDK default), next to the `pp_sandbox_` key in `POLI_PAGE_API_KEY`. The integration test sets `base_url` from `POLI_PAGE_BASE_URL` when it is set.
- CI: the live API job runs on `main` (and on demand) against the production API with the sandbox key from the `POLI_PAGE_API_KEY` secret, and skips with a notice when the key is absent or not a `pp_sandbox_` key.
- **The exception listener is on by default** (`poli_page.exception_listener.enabled: true`). An uncaught `PoliPageException` answers its `toPayload()` body, `{ "code", "message", "status", "requestId" }`, as `application/json` with the payload's status (`503` for `network_error`, `504` for `timeout`, `502` for `invalid_response`, `500` when the SDK knows no status, as for `invalid_options` and `io_error`). The body's `status` is now `null` when the SDK knows none; it used to repeat the `500`. Set `exception_listener.enabled: false` to turn it off. The listener runs at priority `-10`, after FrameworkBundle logs the exception.
- Example app: `GET /errors/not-found` lets the bundle's exception listener answer (`404` with the `toPayload()` body) instead of catching the error itself.
- **Environment keys.** An API key is `pp_{environment}_{32 hex}` (`pp_sandbox_…`, `pp_live_…`, `pp_staging_…`). The `api_key` config node no longer checks the key's format, so keys for any environment boot. When the client is built, a key that does not match the SDK contract's full-key pattern logs one warning through `poli_page.logger` that names the expected format `pp_{environment}_{32 lowercase hex characters}` and shows no part of the key, not even its `pp_{environment}_` prefix; the API stays the only authority on keys. An empty key is still refused by the SDK.
- **Template versions are gone.** Renders use the project's copy published in the key's environment: `poli-page:render`, the example app, the README and the integration test build a `RenderInput` with no `version`.
- `PoliPageResponseFactory::preview()` takes a `DocumentPreviewResult` only (the stored HTML of a rendered document).
- The Flex recipe seeds `POLI_PAGE_API_KEY=pp_sandbox_replace_me`.
- The integration test runs only with a `pp_sandbox_…` key (renders in other environments count toward the monthly quota).
- Example app: `GET /errors/bad-version` is replaced by `GET /errors/not-found`, which renders `getting-started` / `does-not-exist` and answers `404` with code `TEMPLATE_NOT_FOUND`; the demo steps follow the SDK demo's numbering.
- `composer.local.json`, which pinned a local path to the SDK, is removed: the bundle requires `poli-page/sdk` from Packagist.
- `example-app/composer.json`: removed dead Symfony Flex `auto-scripts` hooks. Composer no longer warns on `composer install`.
- `example-app/.env`: removed the placeholder `POLI_PAGE_API_KEY` value. Value now comes from the repo-root `.env` via `example-app/bootstrap.php`. A comment in the file explains the override hierarchy.

### Removed
- `poli-page:render` options `--template-version`, `--preview` and `--html` (HTML preview and inline-HTML rendering are gone from the API).
- Example app: `GET /render/preview` and its dashboard button. `GET /documents/{id}/preview` stays.

### Fixed
- The exception listener decides per response whether output already started, instead of with the process-wide `headers_sent()`. In a long-running worker (RoadRunner, FrankenPHP worker mode), output sent earlier in the process made every later `PoliPageException` answer an empty `500`; it now answers its JSON payload. A streamed response whose callback throws, and (Symfony 7.1+) an error from a `kernel.terminate` listener, still get nothing appended.
- `PoliPageResponseFactory::stream()` no longer sends `Content-Length: -1` when the download has no known length; it sets the header only when the size is `>= 0`.
- An empty `base_url` (for example `POLI_PAGE_BASE_URL=`) now means the SDK's default API URL. It was passed to the SDK as `''`, so every request went to a relative URL and failed as `network_error`.
- A download that fails after the streamed PDF's headers and first bytes went out no longer gets the listener's JSON appended to the PDF body: the listener adds nothing, so the client sees a truncated download, and the exception is still logged.
- `PoliPageResponseFactory::stream()` reads the first chunk before it returns, so a download that fails on its first read (`DOWNLOAD_FAILED`, `network_error`) reaches the exception listener and answers its JSON payload, instead of a `200` with PDF headers and no body.
- Example app: the controllers carry `#[AsController]`, so the routes work on Symfony before 7.3 (they answered 500, "cannot be fetched from the container because it is private"). The example app reads `POLI_PAGE_BASE_URL` with `%env(default::POLI_PAGE_BASE_URL)%`, so it no longer fails with "Environment variable not found" when the variable is unset; unset or empty means the SDK's default URL.
- 8 PHPUnit "risky" warnings caused by Symfony's `FrameworkBundle::boot()` leaking a global error handler past test boundaries.
- A key ending in a newline now logs the malformed-key warning (the format check is anchored with `\z`, not `$`).
- `poli-page:render` no longer prints the configured API key. With older SDK releases, a key ending in a newline made the HTTP layer reject the `Authorization` header with the whole `Bearer <key>` value in the error message. The command now replaces the key with `[redacted API key]`, also with trailing spaces and tabs removed, the form Guzzle PSR-7 (a supported `request_factory`) puts in its message. `RenderCommand` takes the API key as a new constructor argument, which the bundle wires.
- `composer install` in `example-app/` no longer errors with "non-existent script @auto-scripts" on PHP 8.5+.
- `PoliPageResponseFactory::bytes()` / `stream()`: control characters (CR/LF, TAB, DEL, C1) are now stripped from the `Content-Disposition` filename instead of surviving as `?` in the fallback and `%0D%0A` in `filename*`. Filenames containing `/`, `\` or `%` no longer throw `InvalidArgumentException` from `HeaderUtils::makeDisposition()` (a 500): path separators become `_`, and `%` becomes `?` in the ASCII fallback only. The fallback now has one `?` per non-ASCII character (was one per UTF-8 byte), and a filename made only of control characters falls back to `document.pdf`.

[Unreleased]: https://github.com/poli-page/symfony/compare/v0.17.0...HEAD
[0.17.0]: https://github.com/poli-page/symfony/compare/v0.15.0...v0.17.0
[0.15.0]: https://github.com/poli-page/symfony/compare/v0.13.1...v0.15.0
[0.13.1]: https://github.com/poli-page/symfony/compare/v0.13.0...v0.13.1
[0.13.0]: https://github.com/poli-page/symfony/releases/tag/v0.13.0
