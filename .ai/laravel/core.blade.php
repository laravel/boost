@php
/** @var \Laravel\Boost\Install\GuidelineAssist $assist */
@endphp
# Do Things the Laravel Way

- Use `{{ $assist->artisanCommand('make:') }}` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `{{ $assist->artisanCommand('list') }}` and check their parameters with `{{ $assist->artisanCommand('[command] --help') }}`.
- If you're creating a generic PHP class, use `{{ $assist->artisanCommand('make:class') }}`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

@if (is_dir(app_path('Models')))
@scoped(['app/Models/**'])
### Model Creation

@if ($assist->hasDirectory('database/factories'))
- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `{{ $assist->artisanCommand('make:model --help') }}` to check the available options.
@else
- When creating new models, ask the user if they need any other things, using `{{ $assist->artisanCommand('make:model --help') }}` to check the available options.
@endif
@endscoped
@endif

@if (is_dir(app_path('Http')))
@scoped(['app/Http/**', 'routes/**'])
## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.
@endscoped
@endif

@if (is_dir(app_path('Http')))
## URL Generation
- When generating links to other pages, prefer named routes and the `route()` function.
@endif

@scoped(['tests/**'])
## Testing

@if ($assist->hasDirectory('database/factories'))
- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
@endif
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
@if ($assist->hasDirectory('tests/Feature'))
- When creating tests, make use of `{{ $assist->artisanCommand('make:test [options] {name}') }}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.
@endif
@endscoped
