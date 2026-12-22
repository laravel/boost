@php
/** @var \Laravel\Boost\Install\GuidelineAssist $assist */
@endphp
@scoped(['tests/**'])
- Create tests with `{{ $assist->artisanCommand('make:test --pest {name}') }}`. Run only the affected tests with `{{ $assist->artisanCommand('test --compact') }}` and a path or `--filter`.
- Do not delete tests without approval.
@endscoped
