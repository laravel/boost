@if($assist->hasMcpEnabled())
- Use `search-docs` before changes that depend on Laravel ecosystem APIs (not copy-only edits), and reuse results already in context. Use several broad topic queries without package names.
@endif
@if(config('boost.rules.enabled', true))
- If `.ai/rules` exists, you MUST read @.ai/rules/index.md, every rule file matching the paths in scope, and `grep -rin` hits in `.ai/rules` before planning or editing.
@endif
- Run Artisan commands as `{{ $assist->artisanCommand('<command> --no-interaction') }}`.
@if($assist->hasMcpEnabled() && config('boost.tinker_tool_enabled', false))
- Use the `tinker` MCP tool instead of the CLI to run PHP in the application context.
@endif
- Do not create records with tinker without approval.
