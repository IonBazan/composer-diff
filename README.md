# Composer Diff Plugin

[![PHP 7.2+ | 8.x](https://img.shields.io/badge/PHP-^7.2_|_^8-blue.svg)](https://packagist.org/packages/ion-bazan/composer-diff)
[![Composer v2](https://img.shields.io/badge/Composer-^2-success.svg)](https://packagist.org/packages/ion-bazan/composer-diff)
[![Dependencies: 0](https://img.shields.io/badge/dependencies-0-success.svg)](https://packagist.org/packages/ion-bazan/composer-diff)
[![Latest version](https://img.shields.io/packagist/v/ion-bazan/composer-diff.svg)](https://packagist.org/packages/ion-bazan/composer-diff)
[![GitHub Workflow Status](https://img.shields.io/github/actions/workflow/status/IonBazan/composer-diff/test.yml)](https://github.com/IonBazan/composer-diff/actions)
[![Codecov](https://img.shields.io/codecov/c/gh/IonBazan/composer-diff)](https://codecov.io/gh/IonBazan/composer-diff)
[![Mutation testing badge](https://img.shields.io/endpoint?style=flat&url=https%3A%2F%2Fbadge-api.stryker-mutator.io%2Fgithub.com%2FIonBazan%2Fcomposer-diff%2Fmaster)](https://dashboard.stryker-mutator.io/reports/github.com/IonBazan/composer-diff/master)
[![Downloads](https://img.shields.io/packagist/dt/ion-bazan/composer-diff.svg)](https://packagist.org/packages/ion-bazan/composer-diff)
[![License](https://img.shields.io/packagist/l/ion-bazan/composer-diff.svg)](https://packagist.org/packages/ion-bazan/composer-diff)

Generates packages changes report in Markdown format by comparing `composer.lock` files. Supports [Pico](#pico) and its `pico.lock` too. Compares with last-committed changes by default.

**Now available as [GitHub Action](https://github.com/marketplace/actions/composer-diff)!**

**Web version available at https://lyrixx.github.io/composer-diff**

![preview](preview.png)

# Installation

```shell script
composer global require ion-bazan/composer-diff
```

If you are using Composer v1 (deprecated) or PHP version older than 7.2, 
please refer to [version 1.x](https://github.com/IonBazan/composer-diff/tree/1.x) of this package which offers compatibility with PHP 5.3+.

# Usage

```shell script
composer diff # Displays packages changed in current git tree compared with HEAD
composer diff --help # Display detailed usage instructions
```

## Example output

| Prod Packages                      | Operation | Base       | Target       |
|------------------------------------|-----------|------------|--------------|
| psr/event-dispatcher               | New       | -          | 1.0.0        |
| symfony/deprecation-contracts      | New       | -          | v2.1.2       |
| symfony/event-dispatcher           | Upgraded  | v2.8.52    | v5.1.2       |
| symfony/event-dispatcher-contracts | New       | -          | v2.1.2       |
| symfony/polyfill-php80             | New       | -          | v1.17.1      |
| php                                | New       | -          | >=5.3        |
| php (effective)                    | Changed   | >=7.2 <8.0 | >=7.2.5 <8.0 |

| Dev Packages                       | Operation  | Base       | Target       |
|------------------------------------|------------|------------|--------------|
| phpunit/php-code-coverage          | Downgraded | 8.0.2      | 7.0.10       |
| phpunit/php-file-iterator          | Downgraded | 3.0.2      | 2.0.2        |
| phpunit/php-text-template          | Downgraded | 2.0.1      | 1.2.1        |
| phpunit/php-timer                  | Downgraded | 5.0.0      | 2.1.2        |
| phpunit/php-token-stream           | Downgraded | 4.0.2      | 3.1.1        |
| phpunit/phpunit                    | Downgraded | 9.2.5      | 8.5.8        |
| sebastian/code-unit-reverse-lookup | Downgraded | 2.0.1      | 1.0.1        |
| sebastian/comparator               | Downgraded | 4.0.2      | 3.0.2        |
| sebastian/diff                     | Downgraded | 4.0.1      | 3.0.2        |
| sebastian/environment              | Downgraded | 5.1.1      | 4.2.3        |
| sebastian/exporter                 | Downgraded | 4.0.1      | 3.1.2        |
| sebastian/global-state             | Downgraded | 4.0.0      | 3.0.0        |
| sebastian/object-enumerator        | Downgraded | 4.0.1      | 3.0.3        |
| sebastian/object-reflector         | Downgraded | 2.0.1      | 1.1.1        |
| sebastian/recursion-context        | Downgraded | 4.0.1      | 3.0.0        |
| sebastian/resource-operations      | Downgraded | 3.0.1      | 2.0.1        |
| sebastian/type                     | Downgraded | 2.1.0      | 1.1.3        |
| sebastian/version                  | Downgraded | 3.0.0      | 2.0.1        |
| php (effective)                    | Changed    | >=7.3 <8.0 | >=7.2.5 <8.0 |
| phpunit/php-invoker                | Removed    | 3.0.1      | -            |
| sebastian/code-unit                | Removed    | 1.0.3      | -            |

## Options

 - `--base` (`-b`) - path, URL or git ref to original `composer.lock` or `pico.lock` file - default: `HEAD`
 - `--target` (`-t`) - path, URL or git ref to modified `composer.lock` or `pico.lock` file - default: lock file in current directory
 - `--no-dev` - ignore dev dependencies (`require-dev`)
 - `--no-prod` - ignore prod dependencies (`require`)
 - `--direct` (`-D`) - only show direct dependencies
 - `--with-platform` (`-p`) - include platform dependencies (PHP, extensions, etc.), see [Platform requirements](#platform-requirements)
 - `--with-links` (`-l`) - include compare/release URLs
 - `--with-licenses` (`-c`) - include license information
 - `--with-metadata` - also report changes to a package's type or references when its version is the same, such as a moved tag; see [Metadata changes](#metadata-changes)
 - `--format` (`-f`) - output format (mdtable, mdlist, json, csv, github, pr or one added by an [extension](docs/extensions.md)) - default: `mdtable`
 - `--gitlab-domains` - custom gitlab domains for compare/release URLs - default: use composer config
 - `--filter` - limit output to packages matching the given glob pattern (e.g. `symfony/*`); can be specified multiple times
 - `--sort` - sort packages alphabetically by name; use `--sort=operation` to group by operation type (installs, upgrades, downgrades, removals)
 - `--allow-missing` - treat missing lock files as empty (all target packages reported as new installs)
 
## Advanced usage

```shell script
composer diff master # Compare current composer.lock with the one on master branch
composer diff master:composer.lock develop:composer.lock -p # Compare master and develop branches, including platform dependencies
composer diff --no-dev # ignore dev dependencies
composer diff -p # include platform dependencies
composer diff -f json # Output as JSON instead of table
composer diff -f csv > changes.csv # Save as CSV for spreadsheets
composer diff -f pr # Collapsible <details> blocks for GitHub PR descriptions
composer diff --filter="symfony/*" # Show only symfony packages
composer diff --filter="symfony/*" --filter="doctrine/*" # Show symfony and doctrine packages
composer diff --sort # Sort packages alphabetically by name
composer diff --sort=operation # Group packages by operation type (installs, upgrades, downgrades, removals)
composer diff HEAD:new-dir/composer.lock composer.lock --allow-missing # Compare against a lockfile that doesn't exist on the base ref
```

You can find more documentation in the [docs](docs) directory.

### Platform requirements

With `--with-platform` (`-p`), the report includes two kinds of platform rows:

- Rows like `php` show your project's own requirements from `composer.json`, exactly as written.
- Rows like `php (effective)` show the version range required by your project and all locked packages together, for example `>=7.2.5 <8.0`.
  They are listed for every platform package that at least one locked package requires, and reveal changes that come from dependencies, such as a package raising its minimum PHP version.

| Prod Packages   | Operation | Base       | Target       |
|-----------------|-----------|------------|--------------|
| php             | Changed   | >=7.4      | >=8.0        |
| php (effective) | Changed   | >=8.0 <9.0 | >=8.1 <9.0   |

A few details:

- The dev effective range covers both prod and dev packages, as both are installed in development. When both tables are shown, a dev row is hidden if the prod table already lists the same change.
- Requirements satisfied by a locked package through `provide` or `replace` (for example `symfony/polyfill-mbstring` providing `ext-mbstring`) are not listed as effective rows. The provided version is not checked against the requirement.
- Requirements on Composer itself (`composer-plugin-api`, `composer-runtime-api`, and `composer` when running Composer 2.2 or newer), usually coming from Composer plugins, are listed like any other platform package.
- If the requirements have no common version range, which can happen in lock files created with `--ignore-platform-reqs`, the row shows `conflicting (N constraints)`.
- Effective rows are never marked as direct dependencies, so `--direct` hides them.
- Effective rows are always shown as `Changed`, never as upgrades or downgrades. With `--strict`, a change in a dependency's platform requirements sets the change flags (`2` or `4`) even when your own requirements did not change.
- In JSON and CSV output, effective rows keep the plain platform name (for example `php`) and are marked with `"effective": true` (the last `effective` column in CSV). Formatters show them as `php (effective)`, and JSON uses that label as the row key.

### Strict mode

To help you control your dependencies, you may pass `--strict` option when running in CI. If there are any changes detected, a non-zero exit code will be returned.

Exit code of the command is built using following bit flags:

*  `0` - OK.
*  `1` - General error.
*  `2` - There were changes in prod packages.
*  `4` - There were changes is dev packages.
*  `8` - There were downgrades in prod packages.
* `16` - There were downgrades in dev packages.

You may check for individual flags or simply check if the status is greater or equal 8 if you don't want to downgrade any package.

With `--with-platform`, changes in the [effective platform requirements](#platform-requirements) of your dependencies also count as changes.

### Metadata changes

By default, only packages whose version changed are reported. With `--with-metadata`, a package whose version is the same is also reported as `Changed` if its type, source reference or dist reference differs (and for Drupal packages, its dist checksum). The differing value is shown next to the version, for example `1.0.0 (ref: abc1234)` or `1.0.0 [type: metapackage]`. The JSON and CSV formats show them in [separate fields](docs/formatters.md#json-json) instead, so the versions stay plain. Without this option, none of these are shown, even next to packages with a different version.

These changes count as changes with `--strict` too (flags `2` or `4`), but only when `--with-metadata` is used, so existing `--strict` runs are not affected.

### Pico

This plugin also works with [Pico](https://picophp.dev). Install it with `pico require --dev` or `pico global require` and use it the same way:

```shell script
pico diff # Compare current lock file with the last commit
composer diff HEAD:./pico.lock pico.lock # Compare specific files, works with both tools
```

Unless you pass a path to a specific file, the lock file is chosen separately for base and target, so you can also compare changes made while migrating between the tools:

- `composer diff` uses `composer.lock`, or `pico.lock` if it does not exist.
- `pico diff` uses `composer.lock` if it is in sync with `pico.lock` or if there is no `pico.lock`, and `pico.lock` otherwise.

`pico.lock` holds less information than `composer.lock`. When it is used:

- `--with-licenses` does not show any licenses. Set `composer-lock: true` in `pico.config.yaml` to make Pico write `composer.lock` too.
- `--with-metadata` does not report package type changes.
- `--with-platform` and `--direct` read your project's own requirements from the `composer.json` next to it.

## Extensions

Other packages can add output formats and URL generators, and a `post-composer-diff` event lets you filter results or
fail the command with your own rules. See [Extensions](docs/extensions.md).

# Contributing

Composer Diff is an open source project that welcomes pull requests and issues from anyone. 
Before opening pull requests, please consider reading our short [Contribution Guidelines](docs/CONTRIBUTING.md).

# Similar packages

While there are several existing packages offering similar functionality:

 - [jbzoo/composer-diff](https://packagist.org/packages/jbzoo/composer-diff) - requires PHP 7.2+, no composer plugin support
 - [josefglatz/composer-diff-plugin](https://packagist.org/packages/josefglatz/composer-diff-plugin) - works only right after install/update
 - [davidrjonas/composer-lock-diff](https://packagist.org/packages/davidrjonas/composer-lock-diff) - does not work as composer plugin

This package offers:

 - Support for wide range of PHP versions, starting from 7.2 up to 8.5 and newer (v1.x supports PHP 5.3.2+).
 - No dependencies if you run it as composer plugin.
 - Both standalone executable and composer plugin interface - you choose how you want to use it.
 - Allows generating reports in several formats.
 - Extra Gitlab domains support.
 - Custom formatters, URL generators and a post-diff event through [extensions](docs/extensions.md).
 - [GitHub Action](https://github.com/marketplace/actions/composer-diff) with example workflow
 - 100% test coverage.
 - MIT license.
