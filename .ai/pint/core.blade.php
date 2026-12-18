@php
/** @var \Laravel\Boost\Install\GuidelineAssist $assist */
@endphp
- After modifying PHP files, run `{{ $assist->binCommand('pint') }} --dirty{{ $assist->supportsPintAgentFormatter() ? ' --format agent' : '' }}` to fix formatting.
