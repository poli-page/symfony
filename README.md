# Poli Page for Symfony

[![Packagist](https://img.shields.io/packagist/v/poli-page/symfony?style=flat&logo=php&logoColor=ffffff&label=Packagist)](https://packagist.org/packages/poli-page/symfony)
[![Downloads](https://img.shields.io/packagist/dt/poli-page/symfony?style=flat&logo=php&logoColor=ffffff&label=Downloads)](https://packagist.org/packages/poli-page/symfony)
[![Ci](https://img.shields.io/github/actions/workflow/status/poli-page/symfony/ci.yml?branch=main&style=flat&logo=githubactions&logoColor=ffffff&label=Ci)](https://github.com/poli-page/symfony/actions/workflows/ci.yml)
[![Codeql](https://img.shields.io/github/actions/workflow/status/poli-page/symfony/codeql.yml?branch=main&style=flat&logo=github&logoColor=ffffff&label=Codeql)](https://github.com/poli-page/symfony/actions/workflows/codeql.yml)
[![Coverage](https://img.shields.io/codecov/c/github/poli-page/symfony?style=flat&logo=codecov&logoColor=ffffff&label=Coverage)](https://codecov.io/gh/poli-page/symfony)
[![Php](https://img.shields.io/packagist/php-v/poli-page/symfony?style=flat&logo=php&logoColor=ffffff&label=Php)](https://packagist.org/packages/poli-page/symfony)
[![Symfony](https://img.shields.io/badge/Symfony-6.4%20%7C%207%20%7C%208-blue?style=flat&logo=symfony&logoColor=ffffff)](https://symfony.com/)
[![Phpstan](https://img.shields.io/badge/Phpstan-8-blue?style=flat&logo=php&logoColor=ffffff)](phpstan.neon)
[![Deps](https://img.shields.io/badge/Deps-up%20to%20date-brightgreen?style=flat&logo=php&logoColor=ffffff)](https://github.com/poli-page/symfony/network/dependencies)
[![Docs](https://img.shields.io/badge/Docs-online-brightgreen?style=flat&logo=readthedocs&logoColor=ffffff)](https://poli-page.github.io/symfony/)
[![License](https://img.shields.io/badge/License-MIT-blue?style=flat&logo=gnu&logoColor=ffffff)](LICENSE)

> Render Poli Page documents as Symfony controller responses.

→ **Documentation**: https://poli-page.github.io/symfony/

## About

This bundle wires the Poli Page PHP SDK into Symfony's container, EventDispatcher, and logger. You autowire `PoliPage` into any service or controller, return PDFs through `PoliPageResponseFactory`, configure everything in `config/packages/poli_page.yaml`, and dispatch the SDK's retry/error hooks as Symfony events you subscribe to with `#[AsEventListener]`.

**When to use this:**

- You want an autowireable `PoliPage` client that follows your service graph.
- You want the SDK's `onRetry` / `onError` hooks delivered through the EventDispatcher.
- You want a console command to verify your API key and connectivity from CI.

**When not to:**

- You don't use Symfony — install [`poli-page/sdk`](https://packagist.org/packages/poli-page/sdk) directly.
- You need to reimplement transport, retry, or error mapping — that belongs in the SDK, not in a bundle on top of it.

## Requirements

- PHP 8.3+
- Symfony 6.4 LTS, 7.x or 8.x (8.x needs PHP 8.4+)
- [`poli-page/sdk`](https://packagist.org/packages/poli-page/sdk) `main` of sdk-php at the commit named in `sdk.pin` (`dev-main#<commit> as 0.32.0` from sdk-php's repository, API contract v0.32.0-dev.11); the released bundle 0.17.x requires 0.17.x and installs normally. Composer honours `repositories`, `dev-main`, the `#<commit>` reference and the `as` alias only in the root package, so a project that installs the bundle from `main` must itself add the `vcs` repository `https://github.com/poli-page/sdk-php` and require `poli-page/sdk:dev-main#<commit of sdk.pin> as 0.32.0` (or set `minimum-stability` to `dev`)
- A Poli Page API key from [app.poli.page](https://app.poli.page)

## Install

```bash
composer require poli-page/symfony
```

Register the bundle: add `PoliPage\Symfony\PoliPageBundle::class => ['all' => true],` to the array of `config/bundles.php`, as the example app's [`config/bundles.php`](example-app/config/bundles.php) does.

Create `config/packages/poli_page.yaml` (every option is listed under [Configuration](#configuration)):

```yaml
poli_page:
    api_key: '%env(POLI_PAGE_API_KEY)%'
```

and add `POLI_PAGE_API_KEY=` to `.env`. Once the bundle's Flex recipe is accepted in [symfony/recipes-contrib](https://github.com/symfony/recipes-contrib), `composer require` will do these three steps for you.

Set your key in `.env.local`. Each key belongs to one environment of your organization, named in the key:

| Environment                           | Key            | Watermark | Counted |
| ------------------------------------- | -------------- | --------- | ------- |
| `sandbox` (every org)                 | `pp_sandbox_…` | yes       | no      |
| `live` (every org, deletable on Pro+) | `pp_live_…`    | no        | yes     |
| created on Pro+ (e.g. `staging`)      | `pp_staging_…` | no        | yes     |

"Counted" means the render counts toward the organization's monthly PDF quota. A render uses the project's copy published in the key's environment; there is no template version to pick.

```
POLI_PAGE_API_KEY=pp_sandbox_your_key_here
```

Verify everything is wired end-to-end:

```bash
bin/console poli-page:render \
    --project=getting-started \
    --template=welcome \
    --data='{"name":"World"}' \
    -o welcome.pdf
```

## Quick start

Type-hint `PoliPage\PoliPage` and `PoliPage\Symfony\Http\PoliPageResponseFactory` in a controller's constructor, render with `$poliPage->render->pdf(new PoliPage\RenderInput(...))` and return `$factory->bytes($pdf, $filename)`. The example app's [`RenderController`](example-app/src/Controller/RenderController.php) does this for `GET /render/pdf`, and the [quick start page](https://poli-page.github.io/symfony/getting-started/quick-start/) walks through it.

## Configuration

| Option | Default | Description |
|---|---|---|
| `api_key` | _required_ | API key, `pp_{environment}_…` (see the key table above). Any non-empty value is accepted and the API decides; a value that does not look like `pp_{environment}_{32 hex}` logs one warning when the client is built. The warning names the expected format and shows no part of the key. |
| `base_url` | SDK default | Override the API origin (must be http/https). |
| `timeout` | SDK default | Timeout in seconds of each API call and of the PDF download (for `pdfStream()`, the longest wait for the next chunk); 0 < t ≤ 600. |
| `retries.max_retries` | SDK default | Retries after the first attempt (0–10), so a call makes at most `max_retries + 1` attempts. `retries.max_attempts` is the deprecated former name, same meaning. |
| `retries.delay_seconds` | SDK default | Base delay before the first retry (0–30s). |
| `http_client` | `symfony/http-client` | PSR-18 service id. |
| `request_factory` | `nyholm/psr7` | PSR-17 request-factory service id. |
| `stream_factory` | `nyholm/psr7` | PSR-17 stream-factory service id. |
| `logger` | `logger` | PSR-3 service id. |
| `on_retry` | none | Service implementing `__invoke(RetryEvent)`. |
| `on_error` | none | Service implementing `__invoke(PoliPageException)`. |
| `exception_listener.enabled` | `true` | Answers an uncaught `PoliPageException` with its `toPayload()` JSON body and status (see [Errors](#errors)). Set to `false` to handle it yourself. |

```yaml
# config/packages/poli_page.yaml
poli_page:
    api_key: '%env(POLI_PAGE_API_KEY)%'
    timeout: 30
    retries:
        max_retries: 3
```

You inspect the resolved config with `bin/console debug:config poli_page`.

## API at a glance

| Symbol | Purpose |
|---|---|
| `PoliPage\PoliPage` | Autowired SDK client (`->render`, `->documents`, `->auth`). Their methods are in the [PHP SDK documentation](https://poli-page.github.io/sdk-php/). |
| `PoliPage\Symfony\Http\PoliPageResponseFactory` | Builds `bytes` / `stream` / `preview` (a stored document's HTML, `DocumentPreviewResult`) / `documentRedirect` responses with the right headers. |
| `PoliPage\Symfony\Event\PoliPageRetryEvent` | Dispatched when the SDK retries a request. |
| `PoliPage\Symfony\Event\PoliPageErrorEvent` | Dispatched when the SDK raises a `PoliPageException`. |
| `PoliPage\Symfony\PoliPageBundle` | The bundle class registered in `config/bundles.php`. |
| `poli-page:render` | Console command that renders a template end-to-end. |

Full reference: [docs.poli.page](https://docs.poli.page).

## Errors

### Exception listener

The bundle registers a `kernel.exception` listener, on by default. A `PoliPage\PoliPageException` that your controller does not catch becomes a JSON answer built from the SDK's `toPayload()`:

```json
{ "code": "TEMPLATE_NOT_FOUND", "message": "Template 'does-not-exist' not found in project 'getting-started'.", "status": 404, "requestId": "req_…" }
```

- The HTTP status is the payload's `status`: the API's status (404, 429, 500, …), `503` for a `network_error`, `504` for a `timeout` and `502` for an `invalid_response` (a 2xx whose body is not JSON, usually from a proxy between your app and the API). An SDK error with no status (for example `invalid_options`, or `io_error` from `renderToFile()`) answers `500`, with `"status": null` in the body.
- `requestId` is the API's `x-request-id`, or `null` when there is none.
- The `Content-Type` is `application/json`, with `Cache-Control: no-store, private`. The listener runs at priority `-10`, so Symfony still logs the exception first, and a listener of yours with a higher priority can answer instead.
- If the request's response already started, the listener writes nothing more: the client sees a truncated download rather than JSON appended to the PDF. That is the case when a `StreamedResponse` callback throws (a streamed PDF whose download fails midway) and, on Symfony 7.1+, when a `kernel.terminate` listener throws. The check is made per response, not with `headers_sent()`, so in a long-running worker (RoadRunner, FrankenPHP worker mode) output sent earlier in the process does not change how a later request's error is answered.
- For a streamed PDF, call `render->pdfStream()` in the controller and pass its stream to `PoliPageResponseFactory::stream()`, which reads the first chunk before it returns. A render or download error then reaches the listener before any PDF header is sent. Calling the SDK inside your own `StreamedResponse` callback would commit a `200 application/pdf` first.

To handle SDK errors yourself, turn it off:

```yaml
# config/packages/poli_page.yaml
poli_page:
    exception_listener:
        enabled: false
```

### Exception types

The SDK throws `PoliPage\PoliPageException` (or a subclass). Catch them in your controller where you want a different answer than the listener's. The categories you typically discriminate on:

- **Auth** — `PoliPage\Exception\AuthenticationException`. Invalid or missing API key.
- **Rate limit** — `PoliPage\Exception\RateLimitException`. You hit the rate limit; retry per `Retry-After`.
- **Request rejected** — `PoliPage\Exception\BadRequestException`. Template or data rejected by the API.
- **Network / transport** — `PoliPage\Exception\ConnectionException` (includes `TimeoutException`). Connection failure, DNS, TLS, or timeout.
- **Invalid response** — `PoliPage\Exception\InvalidResponseException`. A 2xx whose body is not JSON, usually from a proxy or captive portal; never retried.

The listener does not cover console commands. The example app's [`RenderToFileCommand`](example-app/src/Command/RenderToFileCommand.php) shows the `try`/`catch`.

## Example app

A runnable Symfony 7 or 8 app exercising every public method of the SDK lives in [`example-app/`](example-app/). It exposes an interactive dashboard at `http://127.0.0.1:8000/` with one button per SDK feature, plus the underlying JSON / PDF routes for scripted use:

| Method | Route | SDK call |
| --- | --- | --- |
| `GET` | `/render/pdf` | `render->pdf()` |
| `GET` | `/render/stream` | `render->pdfStream()` |
| `POST` | `/render/file` | `renderToFile()` |
| `GET` | `/render/preview` | `render->preview()` |
| `POST` | `/documents` | `render->document()` |
| `GET` | `/documents/{id}` | `documents->get()` |
| `GET` | `/documents/{id}/thumbnails` | `documents->thumbnails()` |
| `GET` | `/documents/{id}/preview` | `documents->preview()` |
| `GET` | `/documents/{id}/proof` | `documents->proof()` |
| `GET` | `/documents/{id}/verify` | `documents->verify()` |
| `DELETE` | `/documents/{id}` | `documents->delete()` |
| `GET` | `/me` | `auth->whoami()` |
| `GET` | `/errors/not-found` | `render->pdf()` of a template that does not exist |

```bash
cd example-app
composer install
composer serve   # → http://127.0.0.1:8000
```

## Compatibility

| Bundle | `poli-page/sdk` | Symfony | PHP |
|---|---|---|---|
| 0.17.x | 0.17.x | 6.4 LTS / 7.x / 8.x | 8.3 – 8.4 |
| 0.13.x | 0.13.x | 6.4 LTS / 7.x / 8.x | 8.3 – 8.4 |

The bundle shares its major.minor with the Poli Page API and requires the SDK of the same minor (see [RELEASING.md](RELEASING.md#versions)). Supported Symfony lines follow the upstream LTS schedule.

## Contributing

```bash
composer install
composer ci            # php-cs-fixer, PHPStan and the unit tests
```

### Contract tests

`tests/Contract/ImplContractTest.php` runs the integration cases of the Poli Page API contract (`impl.*` in [poli-page/api-contract](https://github.com/poli-page/api-contract)) against the example app, with its SDK pointed at a local mock API. CI runs them against the contract version pinned in `api-contract.pin`. Locally:

```bash
POLI_CONTRACT=/path/to/contract.json vendor/bin/phpunit --testsuite=contract
```

Every `impl.*` case must pass, and there is no skip list. Without `POLI_CONTRACT`, `ImplContractTest` fails, so a plain `vendor/bin/phpunit` needs it too (`composer test` runs the unit tests only).

The demo manifest and docs checks also need `python3` and network access: they run `check-consumer.py`, downloaded at the commit in `api-contract.pin`, even when `POLI_CONTRACT` points at another version. The docs check requires the README and the docs site to name every demo route, and a CHANGELOG "Unreleased" entry once the pin has moved since the last release (a version section not tagged yet counts, so a release PR passes). It reads the release tags, so in a shallow clone the test first fetches the full history.

## License

Released under the [MIT License](LICENSE).
