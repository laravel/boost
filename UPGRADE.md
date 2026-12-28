# Upgrade Guide

## Upgrading To 2.12 From 2.11

### PHP Binary For MCP Tool Calls

PR Link: https://github.com/laravel/boost/pull/1135

Likelihood Of Impact: Low

When the MCP server runs on the CLI, as it does with `boost:mcp`, tool calls now use the PHP binary that is running the server instead of `executable_paths.php`. If that option points to a different binary, or includes flags such as `php -d memory_limit=-1`, they no longer apply to tool calls. To use another binary, start the MCP server with it. Set options such as `memory_limit` in that binary's `php.ini`.

Under other SAPIs, such as PHP-FPM, tool calls still use `executable_paths.php`.

### Separate PHP Path For The MCP Start Command

PR Link: https://github.com/laravel/boost/pull/1136

Likelihood Of Impact: Low

The new optional `executable_paths.mcp_php` option, or `BOOST_MCP_PHP_EXECUTABLE_PATH`, sets the PHP command that `boost:install` writes into the MCP configuration of your agents. Use it when starting the MCP server needs a different command than the Artisan commands in the generated guidelines and skills, such as a wrapper script around a container:

```php
'executable_paths' => [
    'php' => 'docker compose exec -T app php',
    'mcp_php' => './mcp-wrapper.sh docker compose exec -T app php',
],
```

When it is not set, the MCP configuration still uses `executable_paths.php`. If you published `config/boost.php` with its own `executable_paths` array, add the `mcp_php` key before using the environment variable.

## Upgrading To 2.5 From 2.4

### Guideline And Skill Authoring API

PR Link: https://github.com/laravel/boost/pull/891

Likelihood Of Impact: Low

`boost:install` renders every Blade guideline and skill, whether you wrote it in your application's `.ai` directory or a package ships it in `resources/boost`. So you can hit this even if you never wrote one. Use the table below for files you maintain, and update any package that has not migrated yet.

Boost now runs on Laravel Roster 1.x, which removed the `Laravel\Roster\Enums\Packages` enum. Package names are now string constants on `Laravel\Boost\Support\PackageRegistry`, and `$assist->roster` has become `$assist->project`, a `Laravel\Roster\ProjectManager` that splits packages into `php()` and `js()`:

| Before                                                    | After                                                       |
|-----------------------------------------------------------|-------------------------------------------------------------|
| `\Laravel\Roster\Enums\Packages::INERTIA_REACT`           | `\Laravel\Boost\Support\PackageRegistry::INERTIA_REACT`     |
| `$assist->roster`                                         | `$assist->project`                                          |
| `$assist->roster->uses(Packages::X)`                      | `$assist->project->php()->uses(PackageRegistry::X)`         |
| `$assist->roster->usesVersion(Packages::X, '1.0.0', '>=')` | `$assist->project->php()->uses(PackageRegistry::X, '>=1.0.0')` |
| `$assist->roster->nodePackageManager()`                   | `$assist->project->js()->packageManager()`                  |
| `NodePackageManager::NPM`                                 | `JsPackageManager::Npm`                                     |

Before:

```blade
@if($assist->hasPackage(\Laravel\Roster\Enums\Packages::INERTIA_REACT))
@if($assist->roster->uses(\Laravel\Roster\Enums\Packages::INERTIA_LARAVEL))
```

After:

```blade
@if($assist->hasPackage(\Laravel\Boost\Support\PackageRegistry::INERTIA_REACT))
@if($assist->project->php()->uses(\Laravel\Boost\Support\PackageRegistry::INERTIA_LARAVEL))
```

`hasPackage()` still checks both PHP and JS packages, so reach for it when you do not care which side a package came from. `js()->uses()` also accepts an array to test several packages at once.

Guidelines and skills that still use the old API will fail to render. Boost skips those files, falls back to its own bundled copy of the guideline when it has one, and lists the packages to update once `boost:install` finishes, so a stale package no longer aborts the install. If your package needs to support both, constrain it in your `composer.json`:

```json
"conflict": {
    "laravel/boost": "<2.5.0"
}
```

## Upgrading To 2.x From 1.x

> Note: If you are not using custom agents or overriding Boost in any way, you should experience minimal issues while upgrading. Simply run `php artisan boost:install` after upgrading to Boost 2.x and the migration will be handled automatically.

> Note: If you are using external packages that add custom agents, ensure you update to versions that have support for Boost 2.x.

### Minimum PHP Version

PHP 8.2 is now the minimum required version.

### Minimum Laravel Version

Laravel 11.x is now the minimum required version.

### Custom Agent Changes

PR Link: https://github.com/laravel/boost/pull/439

Likelihood Of Impact: Low

If you have added your own custom agents, you will need to make the following changes:

#### Terminology and Namespace Changes

`CodeEnvironment` has been replaced with `Agent` throughout:

| Before                                                    | After                                           |
|-----------------------------------------------------------|-------------------------------------------------|
| `CodeEnvironment`                                         | `Agent`                                         |
| `CodeEnvironmentsDetector`                                | `AgentsDetector`                                |
| `src/Install/CodeEnvironment/`                            | `src/Install/Agents/`                           |
| `Laravel\Boost\Install\CodeEnvironment`                   | `Laravel\Boost\Install\Agents`                  |
| `registerCodeEnvironment(string $key, string $className)` | `registerAgent(string $key, string $className)` |
| `getCodeEnvironments()`                                   | `getAgents()`                                   |

#### Contract Renames

Several contracts have been renamed for clarity:

| Before                                  | After                                        |
|-----------------------------------------|----------------------------------------------|
| `Laravel\Boost\Contracts\Agent`         | `Laravel\Boost\Contracts\SupportsGuidelines` |
| `Laravel\Boost\Contracts\McpClient`     | `Laravel\Boost\Contracts\SupportsMcp`        |
| `Laravel\Boost\Contracts\SupportSkills` | `Laravel\Boost\Contracts\SupportsSkills`     |

#### Custom Agent Migration

If you have registered custom agents, update them to use the new namespace and contracts:

Before:

```php
<?php

namespace App\Boost;

use Laravel\Boost\Contracts\Agent;
use Laravel\Boost\Install\CodeEnvironment\CodeEnvironment;

class MyCustomAgent extends CodeEnvironment implements Agent
{
    // ...
}
```

After:

```php
<?php

namespace App\Boost;

use Laravel\Boost\Contracts\SupportsGuidelines;
use Laravel\Boost\Install\Agents\Agent;

class MyCustomAgent extends Agent implements SupportsGuidelines
{
    // ...
}
```

If your agent also supports MCP or skills, add the additional contracts:

```php
use Laravel\Boost\Contracts\SupportsMcp;
use Laravel\Boost\Contracts\SupportsSkills;

class MyCustomAgent extends Agent implements SupportsGuidelines, SupportsMcp, SupportsSkills
{
    // ...
}
```

### Configuration File Changes

PR Link: https://github.com/laravel/boost/pull/439

Likelihood Of Impact: Low (Only applies if you have overridden configuration options in `config/boost.php`)

Published configuration paths have been updated from `code_environment` to `agents` in `config/boost.php`:

```diff
- config('boost.code_environment.junie.guidelines_path')
+ config('boost.agents.junie.guidelines_path')
```

This was previously undocumented, so the impact is very low unless you've explicitly overridden these configuration values.

### Installation Command Signature

PR Link: https://github.com/laravel/boost/pull/439

Likelihood Of Impact: Low

The `boost:install` command flags have changed from negative opt-out to positive opt-in for clearer intent:

```diff
- php artisan boost:install {--ignore-guidelines} {--ignore-mcp}
+ php artisan boost:install {--guidelines} {--skills} {--mcp}
```
