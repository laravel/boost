@php
/** @var \Laravel\Boost\Install\GuidelineAssist $assist */
@endphp
- Create files with `{{ $assist->artisanCommand('make:') }}` commands.

@if (is_dir(app_path('Models')))
@scoped(['app/Models/**'])
@php($modelCompanions = collect(['factories', 'seeders'])->filter(fn (string $directory): bool => $assist->hasDirectory("database/{$directory}"))->join(' and '))
- When creating models, {{ $modelCompanions ? "create {$modelCompanions} for them too and ask" : 'ask' }} the user what else they need.
@endscoped
@endif

@if (is_dir(app_path('Http')))
@scoped(['app/Http/**', 'routes/**'])
- For APIs, use Eloquent API Resources and versioning unless existing routes don't.
@endscoped
@endif
