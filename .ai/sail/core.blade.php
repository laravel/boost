@php
/** @var \Laravel\Boost\Install\GuidelineAssist $assist */
@endphp
- You MUST run every PHP, Artisan, Composer, and Node command through Sail, such as `{{ $assist->artisanCommand('migrate') }}` or `{{ $assist->nodePackageManagerCommand('run dev') }}`. Start services with `{{ $assist->sailBinaryPath() }} up -d`.
