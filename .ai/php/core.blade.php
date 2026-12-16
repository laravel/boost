@php
/** @var \Laravel\Boost\Install\GuidelineAssist $assist */
@endphp
@if(empty($assist->enums()) || !preg_match('/^\s*case\s+[A-Z][A-Z0-9_]{2,}/m', $assist->enumContents()))
- Use TitleCase for Enum keys: `FavoritePerson`.
@else
- Follow existing application Enum naming conventions.
@endif
- Prefer PHPDoc blocks with array shapes over inline comments.
