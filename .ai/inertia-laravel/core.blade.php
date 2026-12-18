@scoped(['app/Http/**', 'routes/**', 'resources/js/**'])
- Pages live in `{{ $assist->inertia()->pagesDirectory() }}` unless `vite.config.js` says otherwise. Return them with `Inertia::render()` instead of Blade views.
@if($assist->inertia()->gte('2.0.0'))
- Give deferred props a pulsing skeleton empty state.
@else
- Inertia v1 lacks deferred props, infinite scrolling, polling, and prefetching. Do not use them.
@endif
@endscoped
