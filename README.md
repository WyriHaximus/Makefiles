# Makefiles

Shared [Make](https://en.wikipedia.org/wiki/Make_(software)) targets and a [Composer](https://getcomposer.org/) plugin that generates a project `Makefile` for PHP libraries and applications maintained under [WyriHaximus](https://github.com/WyriHaximus).

[![Continuous Integration](https://github.com/WyriHaximus/Makefiles/actions/workflows/ci.yaml/badge.svg)](https://github.com/WyriHaximus/Makefiles/actions/workflows/ci.yaml)
[![Latest Stable Version](https://poser.pugx.org/wyrihaximus/makefiles/v/stable.png)](https://packagist.org/packages/wyrihaximus/makefiles)
[![Total Downloads](https://poser.pugx.org/wyrihaximus/makefiles/downloads.png)](https://packagist.org/packages/wyrihaximus/makefiles/stats)
[![License](https://poser.pugx.org/wyrihaximus/makefiles/license.png)](https://packagist.org/packages/wyrihaximus/makefiles)

## What it does

When you add this package as a **development** dependency, the Composer plugin runs on `composer install` and `composer update` (during autoload dump) and writes a root **`Makefile`** tailored to your project. The plugin generates that file from [`templates/Makefile.PHP`](templates/Makefile.PHP); edit your project's `etc/Makefile` for project-specific targets instead of hand-maintaining the root file.

The generated `Makefile` wires up:

- **Local or containerized PHP** using [ghcr.io/wyrihaximusnet/php](https://github.com/WyriHaximus/docker-php) images when [Docker](https://www.docker.com/) is available, or direct run when you are already inside those images or Docker is missing.
- **Workflow targets** such as `make` / `make all` (full QA) and `make contrib` (a smaller subset suited to day-to-day contributions).
- **Discoverable help** via `make help`, `make help-contrib`, and `make help-migrations`.
- **GitHub Actions job lists** as JSON from targets like `make task-list-ci-locked` for matrix CI pipelines.
- **Post-install maintenance** via `make on-install-or-update`, which runs migration targets and lifecycle callbacks used by [Renovate](https://docs.renovatebot.com/) in self-hosted setups.

Composer also registers `post-install-cmd` / `post-update-cmd` scripts that run `make on-install-or-update` when possible, so new checkouts stay aligned with expected config layout under `etc/qa/`, `etc/ci/`, and related paths.

## Installation

Require the package as a dev dependency. The plugin activates when `wyrihaximus/makefiles` appears in `require-dev`, or when working inside this repository itself:

```bash
composer require --dev wyrihaximus/makefiles
```

Allow the plugin in `composer.json`:

```json
"config": {
    "allow-plugins": {
        "wyrihaximus/makefiles": true
    }
}
```

Then run `composer update` (or `make install` once a `Makefile` exists) to generate the root `Makefile`.

## Everyday usage

| Command | Purpose |
| --- | --- |
| `make` / `make all` | Run the full QA pipeline for the project |
| `make contrib` | Run a contributor-focused subset (see `make help-contrib`) |
| `make help` | List available targets with short descriptions |
| `make install` / `make update` | Install or update Composer dependencies in the expected environment |
| `make run …` | Run an arbitrary command inside the PHP container (or locally when Docker is absent) |
| `make shell` | Interactive shell in the PHP environment |
| `make unit-testing-filter …` | Run PHPUnit with a class or method filter |
| `make mutation-testing-filter …` | Run Infection on the given source and/or test paths |

See [CONTRIBUTING.md](CONTRIBUTING.md) for the contribution workflow used across WyriHaximus PHP repositories.

## Contents

Makefile fragments live under [`includes/`](includes/). The generator merges them into your `Makefile` at install time.

### PHP quality assurance ([`includes/PHP.mk`](includes/PHP.mk))

Targets for tooling typically configured under `etc/qa/`, including:

- Syntax lint ([`parallel-lint`](https://github.com/php-parallel-lint/PHP-Parallel-Lint))
- Code style ([PHP_CodeSniffer](https://github.com/PHPCSStandards/PHP_CodeSniffer)) via `cs` / `cs-fix`
- Static analysis ([PHPStan](https://phpstan.org/)) via `stan`
- Architecture, method size, and complexity limits ([StructArmed](https://github.com/boundwize/structarmed)) via `structarmed`
- Unit tests and coverage enforcement ([PHPUnit](https://phpunit.de/), [coverage-guard](https://github.com/shipmonk-rnd/coverage-guard)) via `unit-testing`, `coverage-guard`
- Mutation testing ([Infection](https://infection.github.io/)) via `mutation-testing`
- Composer hygiene: `composer-validate`, `composer-normalize`, `composer-require-checker`, `composer-unused`, dependency helpers
- Refactoring upgrades ([Rector](https://getrector.com/)) via `rector-upgrade`
- Backward compatibility checks ([Roave](https://github.com/Roave/BackwardCompatibilityCheck)) where configured

The supported-features configuration (described under [Configuration](#configuration)) lets CI skip jobs a package does not support, such as unit tests or PHP_CodeSniffer when turned off.

### Documentation QA ([`includes/Documentation.QA.mk`](includes/Documentation.QA.mk))

`documentation-qa` runs markdown structure lint ([markdownlint-cli2](https://github.com/DavidAnson/markdownlint-cli2)), link checking ([lychee](https://github.com/lycheeverse/lychee)), spelling ([cspell](https://cspell.org/)), and prose lint ([Vale](https://vale.sh/)) against project docs.

Shared project terms live in `etc/wordlist.txt` and the `make documentation-wordlist-sync` target copies them into enforced templates via [`WordlistDocumentationConfigSync::sync()`](src/Documentation/WordlistDocumentationConfigSync.php)). On each Composer install or update, [`WordlistDocumentationConfigSync::enrichQaWordlistsWithPhpSymbols()`](src/Documentation/WordlistDocumentationConfigSync.php) (migration `migrations-docs-enrich-qa-wordlists-with-php-symbols`) merges loaded PHP symbol names and Composer vendor and package names from `composer.lock` and the root `composer.json` `name` into `etc/qa/cspell.json` and `etc/qa/vale-vocab.txt`. The documented API includes those helpers and [`addWordsToQaWordlists()`](src/Documentation/WordlistDocumentationConfigSync.php) for custom terms; the remaining methods are internal.

Packages and applications that ship their own product names, acronyms, or API tokens in documentation can register those spellings with an install migration in `etc/Makefile`. Pass extra strings as variadic arguments to [`WordlistDocumentationConfigSync::addWordsToQaWordlists()`](src/Documentation/WordlistDocumentationConfigSync.php). The helper merges into both QA wordlists, drops duplicates and blanks, and keeps entries sorted, so the migration stays idempotent:

```makefile
migrations-docs-add-my-package-wordlist: #### Register package-specific documentation spellings ##*I*##
    ($(DOCKER_RUN) php -r '$$autoload = getcwd() . "/vendor/autoload.php"; if (!is_file($$autoload)) {exit;} require $$autoload; \WyriHaximus\Makefiles\Documentation\WordlistDocumentationConfigSync::addWordsToQaWordlists(getcwd(), "AcmeWidget", "subprocess");' || true)
```

In your real `etc/Makefile`, indent the recipe with a tab; the spaces above preserve Markdown formatting. Tag the target with `##*I*##` so it runs with other install migrations, then run `make install` in the consuming repository to regenerate the root `Makefile`.

`documentation-vale` also lints `src/` and `tests/` files whose extension appears in `DOC_SRC_EXTS`. Vale checks the comments in code files but reads `*.yaml`, `*.yml`, and `*.json5` files as whole Markdown documents, so data fixtures trip prose rules. To keep such files out of the Vale run, set `DOC_SRC_EXCLUDE_PATTERNS` in `etc/Makefile` to space-separated [`filter-out`](https://www.gnu.org/software/make/manual/html_node/Text-Functions.html) patterns, and run `make install`. Each pattern must match the whole path as `find src tests` prints it, without a leading `./`; a single `%` matches any characters, including `/`:

```makefile
DOC_SRC_EXCLUDE_PATTERNS := src/DataSets/% %.json5
```

### Container access ([`includes/ContainerAccess.mk`](includes/ContainerAccess.mk))

`run` and `shell` targets run commands in the selected PHP image, with volume mounts for the workspace, Composer cache, optional Docker socket access for [Testcontainers](https://testcontainers.com/) when required, and sensible defaults for CI versus interactive TTY use.

### Aggregates and help

- [`includes/All.mk`](includes/All.mk) and [`includes/Contrib.mk`](includes/Contrib.mk) define `all` and `contrib` from annotated targets in other fragments.
- [`includes/Help.mk`](includes/Help.mk) and [`includes/TaskFinders.mk`](includes/TaskFinders.mk) power help output and CI task list generation (`task-list-ci-*`, `supported-features`).

### Migrations ([`includes/*Migrations*.mk`](includes/))

Idempotent `migrations-*` targets normalize repository layout and tool configs (PHPUnit, PHPStan, PHPCS, Infection, GitHub Actions, Renovate, documentation, AI agent files, and more). The `on-install-or-update` target groups them so existing repos can adopt new conventions without manual copy-paste. Use `make help-migrations` to see migration targets.

### Project-specific targets

The template includes `includes/EXTRA.mk`, which reads from your repository's **`etc/Makefile`**. Put custom targets, Docker Compose lifecycle targets (`extra-services-up/extra-services-down`), and lifecycle callbacks there; the generator embeds them when creating the root `Makefile`.

## Configuration

### Supported features matrix

Declare which capabilities apply to your package under `extra.wyrihaximus.supported-features` in `composer.json`. The plugin resolves defaults from your requirements (for example `ext-parallel` excludes Windows CI variants and enables ZTS) and prints the matrix during generation.

Available feature keys (see [`SupportedFeatures`](src/Composer/SupportedFeatures.php)):

| Feature | Default | Typical use |
| --- | --- | --- |
| `code-style` | enabled | PHPCS targets and related CI jobs |
| `static-analysis` | enabled | PHPStan and mutation testing CI jobs |
| `unit-tests` | enabled | PHPUnit and coverage jobs |
| `composer-dependency-checkers` | enabled | `composer-require-checker` / `composer-unused` |
| `composer-plugin` | off | Set `true` for Composer plugins that need plugin-specific CI |
| `package` / `project` | `project` with `"type": "project"` in `composer.json` or `project.yaml` in the CI workflow, otherwise `package` | Backward compatibility check for packages, and which entry point a new `etc/qa/structarmed.php` uses |
| `linux` / `windows` | enabled | OS dimensions in CI task lists |
| `macos` | off | Set `true` to run CI on macOS as well |
| `zts` | auto from `ext-parallel` | ZTS PHP Docker image selection |
| `opentelemetry-instrumentation` | auto from OTel setup | Docker OpenTelemetry env tuning |

Example:

```json
"extra": {
    "wyrihaximus": {
        "supported-features": {
            "composer-plugin": true
        }
    }
}
```

### Requirements-aware conditionals

The generator inspects `composer.json` requirements and adjusts the `Makefile` (PHP version platform, slim versus full Docker images, ZTS, Testcontainers socket access, and similar) so generated commands match what the project actually needs.

## CI integration

Fragment targets declare which aggregates they belong to with a help suffix such as `##*LCH*##`. During `composer install` / `composer update`, [`TaskListInjector`](src/Composer/Installer/TaskListInjector.php) reads those markers and expands placeholders like `make-list(all)` and `task-list(ci-locked)` in [`includes/All.mk`](includes/All.mk), [`includes/Contrib.mk`](includes/Contrib.mk), and [`includes/TaskFinders.mk`](includes/TaskFinders.mk).

GitHub Actions workflows in consuming repositories call `make task-list-ci-locked`, `make task-list-ci-low`, `make task-list-ci-high`, or related targets to build JSON job lists for matrix pipelines. Run `make supported-features` locally to inspect the feature flags CI uses to filter jobs.

### Marker letters

Place one or more marker letters between `##*` and `*##` on the same line as the target help text (after the `##` description). Letters combine: `##*LCH*##` enrolls the target in every group listed for `L`, `C`, and `H`.

Optional **feature gates** append `##^feature^##` or `##^one|other^##` (pipe-separated). The generator omits the target from generated lists when you turn off any listed [supported feature](#supported-features-matrix).

| Marker | Meaning | Aggregates |
| --- | --- | --- |
| `A` | Full local QA and every CI variation | `make all`, `task-list-ci-all` |
| `E` | Contributor workflow (also local full QA) | `make all`, `make contrib`, `make help-contrib` |
| `I` | Install / update maintenance ([`I` and hash count](#i-and-hash-count)) | `make on-install-or-update`, and sometimes `make all` |
| `K` | CI once on locked dependencies | `task-list-ci-locked` |
| `D` | CI jobs that run directly on the OS (not in the PHP container) | `task-list-ci-dos` |
| `L` | CI against lowest dependencies | `make all`, `task-list-ci-all`, `task-list-ci-low` |
| `C` | CI on locked deps plus the full matrix | `make all`, `task-list-ci-all`, `task-list-ci-locked` |
| `H` | CI against highest dependencies | `make all`, `task-list-ci-all`, `task-list-ci-high` |

### `I` and hash count

Migration targets use `####` in the help prefix (four `#` characters before the description); `on-install-or-update` invokes them. A target with `##` (two `#` characters) and `I` is also included in local `make all`, but not in `task-list-ci-all`.

Examples from this package:

- `stan` and `mutation-testing` typically use `##*LCH*##` so they run locally and across CI dependency/OS matrices.
- Individual documentation tools use `##*K*##` so CI runs them once on locked dependencies; see [`includes/Documentation.QA.mk`](includes/Documentation.QA.mk).
- `documentation-qa` uses `##*E*##`: local `make all` and `make contrib`, not `task-list-ci-all` (CI still runs the `K` subtargets via `task-list-ci-locked`).

Custom targets in `etc/Makefile` can use the same markers so `make install` regenerates grouped and CI task lists consistently.

## License

The MIT License (MIT)

Copyright © 2027 Cees-Jan Kiewiet

<!-- vale proselint.CurlyQuotes = NO -->
<!-- vale write-good = NO -->
Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

<!-- vale neighbor.AllCapsProse = NO -->
THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
<!-- vale neighbor.AllCapsProse = yes -->
<!-- vale write-good = yes -->
<!-- vale proselint.CurlyQuotes = yes -->
