# AGENTS.md

Laravel Boost installs AI guidelines, skills, and an MCP server into Laravel applications. What ships from `.ai/` and `src/Mcp/` becomes prompt text and tools inside other people's coding agents, so review prompt text as carefully as code.

## Commands

- `composer test` runs Pest. Run one file with `vendor/bin/pest tests/Feature/Mcp/Tools/DatabaseQueryTest.php` and one test with `--filter="name"`.
- `composer lint` fixes files with Pint and Rector and runs PHPStan. `composer test:lint` and `composer test:types` check without fixing.
- `composer check` runs lint, then the tests. Run it before every commit.
- CI runs the suite on Ubuntu and Windows, on PHP 8.2 to 8.5, with Laravel 12 and 13. Code must run on PHP 8.2 and must not assume `/` paths or LF line endings.

## Where things live

- `.ai/<package>/core.blade.php` is the guideline for every version of a package. `.ai/<package>/<major>/core.blade.php` applies to one major version.
- `.ai/<package>/skill/<name>/SKILL.md` or `SKILL.blade.php` is a skill. Its frontmatter needs `name` and `description`.
- `src/Install/Agents/` has one class per coding agent, registered in `BoostManager::$agents`.
- `src/Mcp/Tools/` has the MCP tools, listed in `Mcp\Boost::discoverTools()`. Prompts live in `src/Mcp/Prompts/<Name>/` beside their Blade view.
- `src/Install/` composes guidelines, skills, and MCP config and writes them into the application.
- Tests mirror `src/` under `tests/Unit` and `tests/Feature`. Fixtures live in `tests/Fixtures`.

## Rules

- Before adding a class, tool, agent, guideline, or test, open the nearest sibling and match its structure, naming, and docblocks.
- `tests/ArchTest.php` enforces strict types, no debug calls, and no `env()` in `src/` outside `BoostServiceProvider`. Read settings with `config('boost.*')`.
- A guideline loads into every agent turn of every application that installs it. Add a line only when agents get the behavior wrong without it, and cut what a model already does.
- In Blade guidelines, write commands with `$assist->artisanCommand()`, `composerCommand()`, `nodePackageManagerCommand()`, and `binCommand()`, because applications run Sail, custom executable paths, and other package managers. Gate package-specific text with `$assist->hasPackage('vendor/package')`.
- Wrap guidance for one part of an application in `@scoped(['tests/**']) … @endscoped`, and code samples in `@boostsnippet('Title', 'lang') … @endboostsnippet`.
- MCP tools run inside the developer's application with its database and code. Mark a read-only tool `#[IsReadOnly]` and enforce that in the tool. A tool that executes code stays behind a config flag that defaults to off, like `Tinker`.
- Return tool failures with `Response::error()`. Assert tools with the expectations in `tests/Pest.php`: `isToolResult()`, `toolHasNoError()`, `toolTextContains()`.
- An agent class implements only the `Supports*` contracts that agent has, and reads every path through `config('boost.agents.<key>.<name>_path', '<default>')`.
- Every test must fail when the behavior it covers is reverted. Do not assert what the fixture already states.
- A change to a config key, a path Boost writes into applications, `boost.json`, or the `$assist` API that third-party guidelines call needs an `UPGRADE.md` entry in the existing format.
- Do not edit `CHANGELOG.md`; the release workflow writes it. Do not edit `.ai/deployments/skill/deploying-to-cloud`; a nightly workflow copies it from `laravel/cloud-cli`.
