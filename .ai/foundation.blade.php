@php
/** @var \Laravel\Boost\Install\GuidelineAssist $assist */
@endphp
- This is a Laravel application on PHP {{ PHP_MAJOR_VERSION }}.{{ PHP_MINOR_VERSION }}. Use the APIs of each package's installed major version.
@if (! empty(config('boost.purpose')))
- Application purpose: {!! config('boost.purpose') !!}
@endif
- Do not add base folders, change dependencies, or create documentation files without approval.
