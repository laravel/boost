@php
/** @var \Laravel\Boost\Install\GuidelineAssist $assist */
@endphp
@if (file_exists(app_path('Http/Kernel.php')))
- This project keeps the Laravel 10 structure; keep it unless asked to migrate. Middleware is registered in `{{ $assist->appPath('Http/Kernel.php') }}`, exception handling in `{{ $assist->appPath('Exceptions/Handler.php') }}`, and commands and schedules in `{{ $assist->appPath('Console/Kernel.php') }}`. There is no `bootstrap/app.php` configuration.
@endif

@scoped(['database/migrations/**'])
- A migration that modifies a column must repeat all of its existing attributes, or they are dropped.
@endscoped
