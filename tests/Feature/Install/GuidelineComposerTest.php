<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use JMac\Testing\Double;
use JMac\Testing\OverriddenDouble;
use Laravel\Boost\Install\GuidelineAssist;
use Laravel\Boost\Install\GuidelineComposer;
use Laravel\Boost\Install\GuidelineConfig;
use Laravel\Boost\Install\Herd;
use Laravel\Boost\Install\Sail;
use Laravel\Boost\Support\Composer;
use Laravel\Boost\Support\Npm;
use Laravel\Boost\Support\RenderFailures;
use Laravel\Roster\Enums\JsPackageManager;
use Laravel\Roster\Package;
use Laravel\Roster\PackageCollection;
use Laravel\Roster\ProjectManager;

use function Pest\testDirectory;

beforeEach(function (): void {
    $this->project = Double::for(ProjectManager::class, override: true)->instance();

    $this->herd = Double::for(Herd::class);
    $this->herd->allows('isInstalled')->returns(false);

    $this->app->instance(ProjectManager::class, $this->project);

    $this->composer = new GuidelineComposer($this->project, $this->herd);
});

afterEach(function (): void {
    clearStagedPackages();
});

test('includes starter kit guidelines when composer.json declares one', function (): void {
    (new OverriddenDouble($this->project))->allows('starterKit')->returns('laravel/agent-kit');

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '13.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->toContain('=== kits/agent-kit rules ===')
        ->toContain('Laravel Agent Kit');
});

test('excludes starter kit guidelines when composer.json declares none', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '13.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect($guidelines)->not->toContain('=== kits/agent-kit rules ===');
});

test('a user override in .ai/guidelines replaces the starter kit guideline', function (): void {
    (new OverriddenDouble($this->project))->allows('starterKit')->returns('laravel/agent-kit');

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '13.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    app()->setBasePath(testDirectory('Fixtures/kit-override'));

    $composer = new GuidelineComposer($this->project, $this->herd);

    expect($composer->compose())
        ->toContain('=== kits/agent-kit rules ===')
        ->toContain('User Override Agent Kit')
        ->not->toContain('slim starter kit for building AI agents');
});

test('ignores a declared starter kit that has no guidelines', function (): void {
    (new OverriddenDouble($this->project))->allows('starterKit')->returns('acme/unknown-kit');

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '13.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect($guidelines)->not->toContain('kits/acme-unknown-kit');
});

test('foundation package commands use the configured composer executable', function (bool $usesSail, ?string $composer, string $expectedComposer): void {
    config(['boost.executable_paths.composer' => $composer]);

    mockProjectPackages($this->project, new PackageCollection([
        rosterPackage('laravel/framework', '12.0.0'),
    ]));

    $guidelineConfig = new GuidelineConfig;
    $guidelineConfig->usesSail = $usesSail;

    $guidelines = $this->composer
        ->config($guidelineConfig)
        ->compose();

    expect($guidelines)
        ->toContain($expectedComposer.' show --direct')
        ->toContain($expectedComposer.' show <vendor/package>');
})->with([
    'default' => [false, null, 'composer'],
    'Sail' => [true, null, Sail::DEFAULT_BINARY_PATH.' composer'],
    'configured executable' => [true, '/usr/local/bin/composer', '/usr/local/bin/composer'],
]);

test('versionless packages do not emit a duplicate versioned guideline', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', ''),
    ]);

    mockProjectPackages($this->project, $packages);

    $keys = $this->composer->guidelines()->keys()->all();

    expect($keys)->toContain('laravel/core')
        ->not->toContain('laravel/v');
});

test('includes Inertia React conditional guidelines based on version', function (string $version): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('@inertiajs/react', $version),
        rosterPackage('inertiajs/inertia-laravel', $version),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    // Verify core guidelines reference the skill (detailed examples are in skills now)
    expect($guidelines)
        ->toContain('inertia-react-development');
})->with([
    'version 2.0.9' => ['2.0.9'],
    'version 2.1.0' => ['2.1.0'],
    'version 2.1.2' => ['2.1.2'],
    'version 2.2.0' => ['2.2.0'],
]);

test('includes package guidelines only for installed packages', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('pestphp/pest', '3.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->toContain('=== pest/core rules ===')
        ->not->toContain('=== inertia-react/core rules ===');
});

test('excludes scoped block content from the composed blob when scoped guidelines are enabled', function (): void {
    config(['boost.rules.scoped_guidelines' => true]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('pestphp/pest', '3.0.0'),
        rosterPackage('livewire/livewire', '3.0.0')->setDirect(true),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect(config('boost.rules.scoped_guidelines'))->toBeTrue()
        ->and($guidelines)
        ->not->toContain('=== pest/core rules ===')
        ->not->toContain('=== livewire/core rules ===')
        ->toContain('=== foundation rules ===');
});

test('inlines scoped block content by default since scoped guidelines are opt-in', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect(config('boost.rules.scoped_guidelines'))->toBeFalse()
        ->and($guidelines)
        ->toContain('=== laravel/core rules ===')
        ->toContain('URL Generation')
        ->toContain('Model Creation');
});

test('strips only the scoped portion of a partially-scoped guideline, keeping the rest inline', function (): void {
    config(['boost.rules.scoped_guidelines' => true]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect(config('boost.rules.scoped_guidelines'))->toBeTrue()
        ->and($guidelines)
        ->toContain('=== laravel/core rules ===')
        ->toContain('URL Generation')
        ->not->toContain('APIs & Eloquent Resources')
        ->not->toContain('Model Creation')
        ->not->toContain('When creating new models, create useful factories');
});

test('excludes conditional guidelines when config is false', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $config = new GuidelineConfig;
    $config->laravelStyle = false;
    $config->hasAnApi = false;
    $config->caresAboutLocalization = false;
    $config->enforceTests = false;

    $guidelines = $this->composer
        ->config($config)
        ->compose();

    expect($guidelines)
        ->not->toContain('=== laravel/style rules ===')
        ->not->toContain('=== laravel/api rules ===')
        ->not->toContain('=== laravel/localization rules ===')
        ->not->toContain('=== tests rules ===');
});

test('includes Herd guidelines only when on .test domain and Herd is installed', function (string $appUrl, bool $herdInstalled, bool $shouldInclude): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);
    $this->herd->allows('isInstalled')->returns($herdInstalled);

    config(['app.url' => $appUrl]);

    $guidelines = $this->composer->compose();

    if ($shouldInclude) {
        expect($guidelines)->toContain('=== herd rules ===');
    } else {
        expect($guidelines)->not->toContain('=== herd rules ===');
    }
})->with([
    '.test domain with Herd' => ['http://myapp.test', true, true],
    '.test domain without Herd' => ['http://myapp.test', false, false],
    'production domain with Herd' => ['https://myapp.com', true, false],
    'localhost with Herd' => ['http://localhost:8000', true, false],
]);

test('excludes Herd guidelines when Sail is configured', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);
    $this->herd->allows('isInstalled')->returns(true);

    config(['app.url' => 'http://myapp.test']);

    $config = new GuidelineConfig;
    $config->usesSail = true;

    $guidelines = $this->composer
        ->config($config)
        ->compose();

    expect($guidelines)
        ->not->toContain('Laravel Herd')
        ->toContain('Laravel Sail');

});

test('mentions the deploying-to-cloud skill only when Cloud is enabled', function (bool $usesCloud): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $config = new GuidelineConfig;
    $config->usesCloud = $usesCloud;

    $guidelines = $this->composer
        ->config($config)
        ->compose();

    expect($guidelines)->toContain('=== deployments rules ===')
        ->and(str_contains($guidelines, 'deploying-to-cloud'))->toBe($usesCloud);
})->with([
    'cloud enabled' => true,
    'cloud disabled' => false,
]);

test('excludes Sail guidelines when Herd is configured', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);
    $this->herd->allows('isInstalled')->returns(true);

    config(['app.url' => 'http://myapp.test']);

    $config = new GuidelineConfig;
    $config->usesSail = false;

    $guidelines = $this->composer
        ->config($config)
        ->compose();

    expect($guidelines)
        ->toContain('Laravel Herd')
        ->not->toContain('Laravel Sail');
});

test('composes guidelines with proper formatting', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->toBeString()
        ->toContain('=== foundation rules ===')
        ->toContain('=== boost rules ===')
        ->toContain('=== php rules ===')
        ->toContain('=== laravel/core rules ===')
        ->toContain('=== deployments rules ===')
        ->toContain('=== laravel/v11 rules ===')
        ->toMatch('/=== \w+.*? rules ===/');
});

test('handles multiple package versions correctly', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('@inertiajs/react', '2.1.0'),
        rosterPackage('@inertiajs/vue3', '2.0.0'),
        rosterPackage('pestphp/pest', '3.1.0'),
    ]);

    mockProjectPackages($this->project, $packages);
    // Mock all Inertia package version checks for this test too

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->toContain('=== inertia-react/core rules ===')
        ->toContain('=== inertia-vue/core rules ===')
        ->toContain('=== pest/core rules ===');
});

test('filters out empty guidelines', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->not->toContain('===  rules ===')
        ->not->toMatch('/=== \w+.*? rules ===\s*===/');
});

test('includes the project rules pointer when rules are enabled and MCP is on', function (): void {
    config()->set('boost.rules.enabled', true);

    mockProjectPackages($this->project, new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]));

    $config = new GuidelineConfig;
    $config->hasMcp = true;

    $guidelines = $this->composer->config($config)->compose();

    expect($guidelines)
        ->toContain('## Project Rules')
        ->toContain('@.ai/rules/index.md')
        ->toContain('.ai/rules');
});

test('mentions .ai/rules/boost only when scoped guidelines are enabled', function (bool $scoped): void {
    config()->set('boost.rules.enabled', true);
    config()->set('boost.rules.scoped_guidelines', $scoped);

    mockProjectPackages($this->project, new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]));

    $config = new GuidelineConfig;
    $config->hasMcp = true;

    $guidelines = $this->composer->config($config)->compose();

    expect($guidelines)->toContain('@.ai/rules/index.md');

    if ($scoped) {
        expect($guidelines)->toContain('path-scoped framework guidelines under `.ai/rules/boost`');
    } else {
        expect($guidelines)->not->toContain('.ai/rules/boost');
    }
})->with([
    'scoped guidelines on' => [true],
    'scoped guidelines off' => [false],
]);

test('omits the project rules pointer when rules are disabled', function (): void {
    config()->set('boost.rules.enabled', false);

    mockProjectPackages($this->project, new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]));

    $config = new GuidelineConfig;
    $config->hasMcp = true;

    $guidelines = $this->composer->config($config)->compose();

    expect($guidelines)
        ->not->toContain('## Project Rules')
        ->not->toContain('@.ai/rules/index.md');
});

test('returns list of used guidelines', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('pestphp/pest', '3.0.1', true),
    ]);

    mockProjectPackages($this->project, $packages);

    $config = new GuidelineConfig;
    $config->laravelStyle = true;
    $config->hasAnApi = true;

    $this->composer->config($config);

    $used = $this->composer->used();

    expect($used)
        ->toBeArray()
        ->toContain('foundation')
        ->toContain('boost')
        ->toContain('php')
        ->toContain('laravel/core')
        ->toContain('deployments')
        ->toContain('laravel/v11')
        ->toContain('pest/core');
});

test('includes user custom guidelines from .ai/guidelines directory', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    app()->setBasePath(testDirectory('Fixtures'));

    $composer = new GuidelineComposer($this->project, $this->herd);

    expect($composer->compose())
        ->toContain('=== .ai/custom-rule rules ===')
        ->toContain('=== .ai/project-specific rules ===')
        ->toContain('This is a custom project-specific guideline')
        ->toContain('Project-specific coding standards')
        ->toContain('Database tables must use `snake_case` naming')
        ->and($composer->used())
        ->toContain('.ai/custom-rule')
        ->toContain('.ai/project-specific');
});

test('nested user guidelines with the same filename do not overwrite each other', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    app()->setBasePath(testDirectory('Fixtures/nested-guidelines'));

    $composer = new GuidelineComposer($this->project, $this->herd);

    expect($composer->compose())
        ->toContain('=== .ai/frontend/api rules ===')
        ->toContain('=== .ai/backend/api rules ===')
        ->toContain('Frontend api guideline body')
        ->toContain('Backend api guideline body');
});

test('a user override still applies for a package whose bundled core.blade.php no longer exists', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('pestphp/pest', '3.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $root = testDirectory('Fixtures/pest-core-override');
    $customDir = $root.'/.ai/guidelines';
    @mkdir($customDir.'/pest', 0755, true);
    file_put_contents($customDir.'/pest/core.blade.php', "# Custom Pest Override\n\nAlways use this project's own Pest conventions.\n");

    try {
        app()->setBasePath($root);

        $composer = new GuidelineComposer($this->project, $this->herd);

        $guidelines = $composer->guidelines();

        expect($guidelines->get('pest/core')['content'] ?? null)
            ->toContain('Custom Pest Override');
    } finally {
        @unlink($customDir.'/pest/core.blade.php');
        @rmdir($customDir.'/pest');
        @rmdir($customDir);
        @rmdir($root.'/.ai');
        @rmdir($root);
    }
});

test('non-empty custom guidelines override Boost guidelines', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    app()->setBasePath(testDirectory('Fixtures'));

    $composer = new GuidelineComposer($this->project, $this->herd);

    $guidelines = $composer->compose();
    $overrideStringCount = substr_count((string) $guidelines, 'Thanks though, appreciate you');

    expect($overrideStringCount)->toBe(1)
        ->and($guidelines)
        ->toContain('Thanks though, appreciate you')
        ->not->toContain('## Laravel 11')
        ->toContain('=== laravel/v11 rules ===')
        ->not->toContain('=== .ai/core rules ===')
        ->and($composer->used())
        ->toContain('.ai/custom-rule')
        ->toContain('.ai/project-specific');
});

test('excludes PHPUnit guidelines when Pest is present due to package priority', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('pestphp/pest', '3.0.0'),
        rosterPackage('phpunit/phpunit', '10.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->toContain('=== pest/core rules ===')
        ->not->toContain('=== phpunit/core rules ===');
});

test('excludes laravel/mcp guidelines when indirectly required', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        (rosterPackage('laravel/mcp', '0.2.2'))->setDirect(false),
    ]);

    mockProjectPackages($this->project, $packages);

    expect($this->composer->compose())->not->toContain('Mcp::web');
});

test('excludes livewire guidelines when indirectly required', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        (rosterPackage('livewire/livewire', '3.0.0'))->setDirect(false),
    ]);

    mockProjectPackages($this->project, $packages);

    expect($this->composer->compose())->not->toContain('=== livewire/core rules ===');
});

test('includes livewire guidelines when directly required', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        (rosterPackage('livewire/livewire', '3.0.0'))->setDirect(true),
    ]);

    mockProjectPackages($this->project, $packages);

    expect($this->composer->compose())->toContain('=== livewire/core rules ===');
});

test('includes PHPUnit guidelines when Pest is not present', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('phpunit/phpunit', '10.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->toContain('=== phpunit/core rules ===')
        ->not->toContain('=== pest/core rules ===');
});

test('includes correct package manager commands in guidelines based on lockfile', function (JsPackageManager $packageManager, string $expectedCommand): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);
    mockProjectPackages($this->project, $packages, $packageManager);

    File::put(base_path('package.json'), '{}');

    try {
        $guidelines = $this->composer->compose();
    } finally {
        File::delete(base_path('package.json'));
    }

    expect($guidelines)
        ->toContain("{$expectedCommand} run build")
        ->toContain("{$expectedCommand} run dev");
})->with([
    'npm' => [JsPackageManager::Npm, 'npm'],
    'pnpm' => [JsPackageManager::Pnpm, 'pnpm'],
    'yarn' => [JsPackageManager::Yarn, 'yarn'],
    'bun' => [JsPackageManager::Bun, 'bun'],
]);

test('mentions composer run dev only when composer.json defines a dev script', function (?array $scripts, bool $expected): void {
    mockProjectPackages($this->project, new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]));

    if ($scripts !== null) {
        File::put(base_path('composer.json'), json_encode(['scripts' => $scripts]));
    }

    File::put(base_path('package.json'), '{}');

    try {
        $guidelines = $this->composer->compose();
    } finally {
        File::delete([base_path('composer.json'), base_path('package.json')]);
    }

    expect($guidelines)->toContain('npm run dev')
        ->and(str_contains($guidelines, 'composer run dev'))->toBe($expected);
})->with([
    'dev script' => [['dev' => 'php artisan serve', 'test' => 'pest'], true],
    'other scripts only' => [['test' => 'pest'], false],
    'no composer.json' => [null, false],
]);

test('omits frontend guidance when the project has no package.json', function (): void {
    mockProjectPackages($this->project, new PackageCollection([
        rosterPackage('laravel/framework', '13.0.0'),
    ]));

    File::put(base_path('composer.json'), json_encode(['scripts' => ['dev' => 'php artisan dev']]));

    try {
        $guidelines = $this->composer->compose();
    } finally {
        File::delete(base_path('composer.json'));
    }

    expect($guidelines)
        ->not->toContain('## Frontend Bundling')
        ->not->toContain('Vite manifest')
        ->not->toContain('check `package.json`');
});

test('renderContent handles blade and markdown files correctly', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('livewire/volt', '1.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);
    app()->setBasePath(testDirectory('Fixtures'));

    $composer = new GuidelineComposer($this->project, $this->herd);

    $guidelines = $composer->compose();

    expect($guidelines)
        // Preserves backticks in blade templates
        ->toContain('=== .ai/test-blade-with-backticks rules ===')
        ->not->toContain('=== .ai/test-blade-with-backticks.md rules ===')
        ->toContain('`artisan make:model`')
        ->toContain('`php artisan migrate`')
        ->toContain('`Model::query()`')
        ->toContain("`route('home')`")
        ->toContain("`config('app.name')`")
        // Preserves PHP tags in blade templates
        ->toContain('=== .ai/test-blade-with-php-tags rules ===')
        ->not->toContain('=== .ai/test-blade-with-backticks.blade.php rules ===')
        ->toContain('<?php')
        ->toContain('namespace App\Models;')
        ->toContain('class User extends Model')
        // Does not process markdown files with blade
        ->toContain('=== .ai/test-markdown rules ===')
        ->toContain('# Markdown File Test')
        ->toContain('This is a plain markdown file')
        ->toContain('Use `code` in backticks')
        ->toContain('echo "Hello World";')
        // Processes blade variables correctly
        ->toContain('=== .ai/test-blade-with-assist rules ===')
        ->toContain('Run `npm install` to install dependencies')
        ->toContain('Package manager: npm install')
        // Volt guidelines should be included but not skill content
        ->toContain('Livewire Volt')
        ->toContain('volt-development')
        // Skill content should NOT be in guidelines (it's in the skill file)
        ->not->toContain('`@volt`') // This is in the skill, not the guideline
        ->not->toContain('@endvolt')
        ->not->toContain('volt-anonymous-fragment')
        ->not->toContain('@livewire');
});

test('includes wayfinder guidelines with inertia integration when both packages are present', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('laravel/wayfinder', '1.0.0'),
        rosterPackage('@inertiajs/react', '2.1.2'),
        rosterPackage('inertiajs/inertia-laravel', '2.1.2'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->toContain('=== wayfinder/core rules ===')
        ->toContain('# Laravel Wayfinder')
        ->toContain('Use Wayfinder to generate TypeScript functions for Laravel routes');
});

test('includes wayfinder guidelines with inertia vue integration', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('laravel/wayfinder', '1.0.0'),
        rosterPackage('@inertiajs/vue3', '2.1.2'),
        rosterPackage('inertiajs/inertia-laravel', '2.1.2'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->toContain('=== wayfinder/core rules ===')
        ->toContain('# Laravel Wayfinder')
        ->toContain('Use Wayfinder to generate TypeScript functions for Laravel routes');
});

test('includes wayfinder guidelines with inertia svelte integration', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('laravel/wayfinder', '1.0.0'),
        rosterPackage('@inertiajs/svelte', '2.1.2'),
        rosterPackage('inertiajs/inertia-laravel', '2.1.2'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->toContain('=== wayfinder/core rules ===')
        ->toContain('# Laravel Wayfinder')
        ->toContain('Use Wayfinder to generate TypeScript functions for Laravel routes');
});

test('includes wayfinder guidelines without inertia integration when inertia is not present', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('laravel/wayfinder', '1.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->toContain('=== wayfinder/core rules ===')
        ->toContain('# Laravel Wayfinder')
        ->toContain('Use Wayfinder to generate TypeScript functions for Laravel routes');
});

test('the guidelines are in correct order', function (): void {
    config(['boost.rules.enabled' => false]);

    app()->setBasePath(testDirectory('Fixtures'));

    $composer = new GuidelineComposer($this->project, $this->herd);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('pestphp/pest', '3.0.0'),
    ]);
    mockProjectPackages($this->project, $packages);

    $config = new GuidelineConfig;
    $config->enforceTests = true;
    $this->herd->allows('isInstalled')->returns(false);
    $composer->config($config);

    $guidelines = $composer->guidelines();
    $keys = $guidelines->keys()->toArray();

    $firstUserGuidelinePos = collect($keys)->search(fn ($key): bool => str_starts_with((string) $key, '.ai/'));
    $foundationPos = array_search('foundation', $keys, true);
    $testsPos = array_search('tests', $keys, true);
    $pestPos = collect($keys)->search(fn ($key): bool => str_starts_with((string) $key, 'pest/'));

    expect($firstUserGuidelinePos)->not->toBeFalse()
        ->and($foundationPos)->not->toBeFalse()
        ->and($testsPos)->not->toBeFalse()
        ->and($pestPos)->not->toBeFalse()
        ->and($firstUserGuidelinePos)->toBeLessThan($foundationPos)
        ->and($foundationPos)->toBeLessThan($testsPos)
        ->and($testsPos)->toBeLessThan($pestPos);
});

test('composeGuidelines filters out empty guidelines', function (): void {
    $guidelines = collect([
        'test/empty' => [
            'content' => '   ',
            'name' => 'empty',
            'path' => '/path/to/empty.md',
            'custom' => false,
        ],
        'test/valid' => [
            'content' => 'Valid content',
            'name' => 'valid',
            'path' => '/path/to/valid.md',
            'custom' => false,
        ],
    ]);

    $composed = GuidelineComposer::composeGuidelines($guidelines);

    expect($composed)
        ->toContain('=== test/valid rules ===')
        ->toContain('Valid content')
        ->not->toContain('=== test/empty rules ===');
});

test('correctly converts package names to hyphens in guideline paths', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('@inertiajs/react', '2.1.0'),
    ]);

    mockProjectPackages($this->project, $packages);
    $guidelines = $this->composer->guidelines();
    $keys = $guidelines->keys()->toArray();

    $hasHyphenated = collect($keys)->contains(fn ($key): bool => str_starts_with((string) $key, 'inertia-react/'));
    $hasUnderscored = collect($keys)->contains(fn ($key): bool => str_starts_with((string) $key, 'inertia_react/'));

    expect($hasHyphenated)->toBeTrue()
        ->and($hasUnderscored)->toBeFalse();
});

test('includes enabled conditional guidelines and orders them before packages', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('pestphp/pest', '3.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);
    $this->herd->allows('isInstalled')->returns(true);
    config(['app.url' => 'http://myapp.test']);

    $config = new GuidelineConfig;
    $config->enforceTests = true;

    $guidelines = $this->composer->config($config)->guidelines();
    $keys = $guidelines->keys()->toArray();

    expect($keys)
        ->toContain('herd')
        ->toContain('tests');

    $foundationPos = array_search('foundation', $keys, true);
    $testsPos = array_search('tests', $keys, true);
    $pestPos = collect($keys)->search(fn ($key): bool => str_starts_with((string) $key, 'pest/'));

    expect($foundationPos)->not->toBeFalse()
        ->and($testsPos)->not->toBeFalse()
        ->and($pestPos)->not->toBeFalse()
        ->and($testsPos)->toBeGreaterThan($foundationPos)
        ->and($testsPos)->toBeLessThan($pestPos);
});

test('user guidelines are sorted by filename for predictable ordering', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    app()->setBasePath(testDirectory('Fixtures/sorted-guidelines'));

    $composer = new GuidelineComposer($this->project, $this->herd);

    $guidelines = $composer->guidelines();
    $keys = $guidelines->keys()->toArray();

    // Get the positions of our test guidelines
    $userGuidelineKeys = collect($keys)->filter(fn ($key): bool => str_starts_with((string) $key, '.ai/'))->values()->toArray();

    // Files should be sorted alphabetically by filename:
    // 00-first.md, 10-middle.md, 20-second.md
    expect($userGuidelineKeys)->toBe(['.ai/00-first', '.ai/10-middle', '.ai/20-second']);
});

test('excludes boost package from Roster discovery to prevent duplicate core guidelines', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('laravel/boost', '2.1.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->guidelines();
    $keys = $guidelines->keys();

    expect($keys->contains('boost'))->toBeTrue()
        ->and($keys->contains('boost/core'))->toBeFalse();
});

test('excludes Skills Activation section when skills are disabled', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $config = new GuidelineConfig;
    $config->hasSkills = false;

    $guidelines = $this->composer
        ->config($config)
        ->compose();

    expect($guidelines)
        ->not->toContain('## Skills Activation')
        ->not->toContain('This project has domain-specific skills available');
});

test('includes Skills Activation section when skills are enabled', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $config = new GuidelineConfig;
    $config->hasSkills = true;

    $guidelines = $this->composer
        ->config($config)
        ->compose();

    expect($guidelines)
        ->toContain('## Skills Activation')
        ->toContain('This project has domain-specific skills available');
});

test('excludes guidelines listed in config exclude list', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);
    $this->herd->allows('isInstalled')->returns(true);

    config(['app.url' => 'http://myapp.test']);
    config(['boost.guidelines.exclude' => ['herd', 'tests']]);

    $config = new GuidelineConfig;
    $config->enforceTests = true;

    $guidelines = $this->composer
        ->config($config)
        ->compose();

    expect($guidelines)
        ->not->toContain('=== herd rules ===')
        ->not->toContain('=== tests rules ===')
        ->toContain('=== foundation rules ===');
});

test('excludes core guidelines when listed in exclude config', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    config(['boost.guidelines.exclude' => ['php']]);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->not->toContain('=== php rules ===')
        ->toContain('=== foundation rules ===')
        ->toContain('=== boost rules ===');
});

test('excludes package guidelines when listed in exclude config', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('pestphp/pest', '3.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    config(['boost.guidelines.exclude' => ['pest/core']]);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->not->toContain('=== pest/core rules ===')
        ->toContain('=== foundation rules ===');
});

test('excludes deployment guidelines when listed in exclude config', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    config(['boost.guidelines.exclude' => ['deployments']]);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->not->toContain('=== deployments rules ===')
        ->toContain('=== laravel/core rules ===')
        ->toContain('=== foundation rules ===');
});

test('excludes versioned package guidelines when listed in exclude config', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '12.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    config(['boost.guidelines.exclude' => ['laravel/v12']]);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->not->toContain('=== laravel/v12 rules ===')
        ->toContain('=== laravel/core rules ===')
        ->toContain('=== foundation rules ===');
});

test('does not exclude user guidelines via config', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    app()->setBasePath(testDirectory('Fixtures'));

    $composer = new GuidelineComposer($this->project, $this->herd);

    config(['boost.guidelines.exclude' => ['.ai/custom-rule']]);

    expect($composer->compose())
        ->toContain('=== .ai/custom-rule rules ===');
});

test('ignores non-existent keys in guidelines exclude list', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    config(['boost.guidelines.exclude' => ['nonexistent']]);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->toContain('=== foundation rules ===')
        ->toContain('=== boost rules ===')
        ->toContain('=== php rules ===');
});

test('excludes guidelines from used() list', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('pestphp/pest', '3.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    config(['boost.guidelines.exclude' => ['pest/core']]);

    $used = $this->composer->used();

    expect($used)
        ->not->toContain('pest/core')
        ->toContain('foundation');
});

test('excludes MCP Tools and Searching Documentation sections when hasMcp is false', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $config = new GuidelineConfig;
    $config->hasMcp = false;

    $guidelines = $this->composer
        ->config($config)
        ->compose();

    expect($guidelines)
        ->not->toContain('## Tools')
        ->not->toContain('database-query')
        ->not->toContain('database-schema')
        ->not->toContain('search-docs')
        ->not->toContain('## Searching Documentation');
});

test('includes MCP Tools and Searching Documentation sections when hasMcp is true', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $config = new GuidelineConfig;
    $config->hasMcp = true;

    $guidelines = $this->composer
        ->config($config)
        ->compose();

    expect($guidelines)
        ->toContain('## Tools')
        ->toContain('database-query')
        ->toContain('database-schema')
        ->toContain('search-docs')
        ->toContain('## Searching Documentation')
        ->toContain('before changes that depend on Laravel ecosystem APIs')
        ->toContain('Skip it for copy-only edits')
        ->toContain('Reuse sufficient results already in context');
});

test('loads vendor core guideline when available', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('pestphp/pest', '3.0.0', path: fixture('vendor-packages/core-only')),
    ]);

    mockProjectPackages($this->project, $packages);

    $composer = new GuidelineComposer($this->project, $this->herd);

    $guidelines = $composer->compose();

    expect($guidelines)
        ->toContain('Vendor Core Guideline')
        ->toContain('loaded from the vendor directory');
});

test('falls back to .ai/ when vendor guideline path does not exist', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('pestphp/pest', '3.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $composer = new GuidelineComposer($this->project, $this->herd);

    $guidelines = $composer->compose();

    expect($guidelines)->toContain('=== laravel/core rules ===');
});

test('guideline key is unchanged regardless of vendor or .ai/ source', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('pestphp/pest', '3.0.0', path: fixture('vendor-packages/core-only')),
    ]);

    mockProjectPackages($this->project, $packages);

    $composer = new GuidelineComposer($this->project, $this->herd);

    $keys = $composer->used();

    expect($keys)->toContain('pest/core');
});

test('user override works with vendor-sourced guideline', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0', path: fixture('vendor-packages/core-only')),
    ]);

    mockProjectPackages($this->project, $packages);

    app()->setBasePath(testDirectory('Fixtures'));

    $composer = new GuidelineComposer($this->project, $this->herd);

    $guidelines = $composer->guidelines();
    $laravelCore = $guidelines->get('laravel/core');

    expect($laravelCore)->not->toBeNull()
        ->and($laravelCore['content'])->toContain('User Override Laravel Core')
        ->and($laravelCore['content'])->not->toContain('Vendor Core Guideline');
});

test('isFirstPartyPackage identifies known packages', function (): void {
    expect(Composer::isFirstPartyPackage('laravel/framework'))->toBeTrue()
        ->and(Composer::isFirstPartyPackage('livewire/livewire'))->toBeTrue()
        ->and(Composer::isFirstPartyPackage('pestphp/pest'))->toBeTrue()
        ->and(Composer::isFirstPartyPackage('some/third-party'))->toBeFalse();
});

test('isFirstPartyPackage identifies scoped npm packages', function (): void {
    expect(Npm::isFirstPartyPackage('@inertiajs/react'))->toBeTrue()
        ->and(Npm::isFirstPartyPackage('@inertiajs/vue3'))->toBeTrue()
        ->and(Npm::isFirstPartyPackage('@laravel/vite-plugin-wayfinder'))->toBeTrue()
        ->and(Npm::isFirstPartyPackage('some-npm-package'))->toBeFalse()
        ->and(Npm::isFirstPartyPackage('@other/package'))->toBeFalse();
});

test('loads node_modules core guideline for npm first-party packages', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('@inertiajs/react', '2.1.0', path: fixture('vendor-packages/core-only')),
    ]);

    mockProjectPackages($this->project, $packages);

    $composer = new GuidelineComposer($this->project, $this->herd);

    $guidelines = $composer->compose();

    expect($guidelines)
        ->toContain('Vendor Core Guideline')
        ->toContain('loaded from the vendor directory');
});

test('falls back to .ai/ when node_modules guideline path does not exist for npm package', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('@inertiajs/react', '2.1.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $composer = new GuidelineComposer($this->project, $this->herd);

    $guidelines = $composer->compose();

    expect($guidelines)->toContain('=== laravel/core rules ===');
});

test('user override resolves .md files for vendor-sourced guidelines', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('pestphp/pest', '3.0.0', path: fixture('vendor-packages/core-only')),
    ]);

    mockProjectPackages($this->project, $packages);

    $root = testDirectory('Fixtures/md-override');
    $mdOverrideDir = $root.'/.ai/guidelines';
    @mkdir($mdOverrideDir.'/pest', 0755, true);
    file_put_contents($mdOverrideDir.'/pest/core.md', '# Pest Markdown Override');

    app()->setBasePath($root);

    $composer = new GuidelineComposer($this->project, $this->herd);

    $guidelines = $composer->guidelines();
    $pestCore = $guidelines->get('pest/core');

    expect($pestCore)->not->toBeNull()
        ->and($pestCore['content'])->toContain('Pest Markdown Override')
        ->and($pestCore['content'])->not->toContain('Vendor Core Guideline');

    @unlink($mdOverrideDir.'/pest/core.md');
    @rmdir($mdOverrideDir.'/pest');
    @rmdir($mdOverrideDir);
    @rmdir($root.'/.ai');
    @rmdir($root);
});

test('symlinked custom guidelines directory does not produce duplicates', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $realGuidelinesDir = realpath(testDirectory('Fixtures/.ai/guidelines'));
    $root = testDirectory('Fixtures/symlinked-guidelines');
    $symlinkDir = $root.'/.ai/guidelines';

    @unlink($symlinkDir);
    @mkdir($root.'/.ai', 0755, true);
    symlink($realGuidelinesDir, $symlinkDir);

    try {
        app()->setBasePath($root);

        $composer = new GuidelineComposer($this->project, $this->herd);

        $composed = $composer->compose();
        $overrideCount = substr_count((string) $composed, 'User Override Laravel Core');

        expect($overrideCount)->toBe(1);
    } finally {
        @unlink($symlinkDir);
        @rmdir($root.'/.ai');
        @rmdir($root);
    }
});

test('symlinked custom guideline file does not produce duplicates', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $root = testDirectory('Fixtures/symlinked-file-guidelines');
    $customDir = $root.'/.ai/guidelines';
    $externalFile = realpath(testDirectory('Fixtures/.ai/guidelines/laravel/core.blade.php'));

    @rmdir($customDir.'/laravel');
    @rmdir($customDir);
    mkdir($customDir.'/laravel', 0755, true);
    symlink($externalFile, $customDir.'/laravel/core.blade.php');

    try {
        app()->setBasePath($root);

        $composer = new GuidelineComposer($this->project, $this->herd);

        $composed = $composer->compose();
        $overrideCount = substr_count((string) $composed, 'User Override Laravel Core');

        expect($overrideCount)->toBe(1);
    } finally {
        @unlink($customDir.'/laravel/core.blade.php');
        @rmdir($customDir.'/laravel');
        @rmdir($customDir);
        @rmdir($root.'/.ai');
        @rmdir($root);
    }
});

test('symlinked nested user guidelines with the same filename keep distinct keys', function (): void {
    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $root = testDirectory('Fixtures/symlinked-nested-guidelines');
    $customDir = $root.'/.ai/guidelines';
    $cleanup = function () use ($root, $customDir): void {
        foreach (['frontend', 'backend'] as $group) {
            @unlink($customDir.'/'.$group.'/api.blade.php');
            @rmdir($customDir.'/'.$group);
        }

        @rmdir($customDir);
        @rmdir($root.'/.ai');
        @rmdir($root);
    };

    $cleanup();

    foreach (['frontend', 'backend'] as $group) {
        mkdir($customDir.'/'.$group, 0755, true);
        symlink(
            realpath(testDirectory('Fixtures/nested-guidelines/.ai/guidelines/'.$group.'/api.blade.php')),
            $customDir.'/'.$group.'/api.blade.php'
        );
    }

    try {
        app()->setBasePath($root);

        $composer = new GuidelineComposer($this->project, $this->herd);

        expect($composer->used())
            ->toContain('.ai/frontend/api')
            ->toContain('.ai/backend/api');
    } finally {
        $cleanup();
    }
});

test('php core guideline adapts enum naming guidance to the application enums', function (array $enums, ?string $fixtureName, string $expected, string $notExpected): void {
    $assist = Double::for(GuidelineAssist::class);
    $assist->allows('enums')->returns($enums);
    $assist->allows('enumContents')->returns($fixtureName === null ? '' : fixtureContent($fixtureName));

    $rendered = Blade::render(file_get_contents(testDirectory('../.ai/php/core.blade.php')), ['assist' => $assist]);

    expect($rendered)
        ->toContain($expected)
        ->not->toContain($notExpected);
})->with([
    'no enums' => [[], null, 'Use TitleCase for Enum keys', 'Follow existing application Enum naming conventions'],
    'TitleCase keys' => [['App\Enums\FlashKey' => 'FlashKey.php'], 'Enums/FlashKey.php', 'Use TitleCase for Enum keys', 'Follow existing application Enum naming conventions'],
    'TitleCase keys with uppercase values' => [['App\Enums\Currency' => 'Currency.php'], 'Enums/Currency.php', 'Use TitleCase for Enum keys', 'Follow existing application Enum naming conventions'],
    'uppercase keys' => [['App\Enums\CountryCode' => 'CountryCode.php'], 'Enums/CountryCode.php', 'Follow existing application Enum naming conventions', 'Use TitleCase for Enum keys'],
]);

test('does not fail when a vendor guideline targets an API that no longer exists', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('pestphp/pest', '3.0.0', path: fixture('vendor-packages/incompatible')),
    ]);

    mockProjectPackages($this->project, $packages);

    $vendorFixture = realpath(fixture('vendor-packages/incompatible/resources/boost/guidelines'));

    $composer = new GuidelineComposer($this->project, $this->herd);

    $guidelines = $composer->compose();

    expect($guidelines)
        ->toContain('=== pest/core rules ===')
        ->not->toContain('Vendor Core Guideline');

    expect(app(RenderFailures::class)->paths())->toBe([$vendorFixture.DIRECTORY_SEPARATOR.'core.blade.php']);
});

test('inertia core guideline matches the installed major version', function (string $version, string $expected, string $notExpected): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        rosterPackage('inertiajs/inertia-laravel', $version),
    ]);

    mockProjectPackages($this->project, $packages);

    $guidelines = $this->composer->compose();

    expect($guidelines)
        ->toContain($expected)
        ->not->toContain($notExpected);
})->with([
    'v1' => ['1.3.0', '# Inertia v1', '# Inertia v2'],
    'v2' => ['2.1.0', '# Inertia v2', '# Inertia v3'],
    'v3' => ['3.1.1', '# Inertia v3', '# Inertia v2'],
]);

test('inertia guideline scopes search-docs to changes that depend on Inertia', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '12.0.0'),
        rosterPackage('inertiajs/inertia-laravel', '3.1.1'),
    ]);

    mockProjectPackages($this->project, $packages);

    $config = new GuidelineConfig;
    $config->hasMcp = true;

    expect($this->composer->config($config)->compose())
        ->toContain('before changes that depend on Inertia APIs or behavior')
        ->not->toContain('ALWAYS use `search-docs`')
        ->not->toContain('Check the documentation before making changes');
});

test('volt guideline scopes search-docs to changes that depend on Volt', function (): void {
    config(['boost.rules.enabled' => false]);

    $packages = new PackageCollection([
        rosterPackage('laravel/framework', '12.0.0'),
        rosterPackage('livewire/volt', '1.0.0'),
    ]);

    mockProjectPackages($this->project, $packages);

    $config = new GuidelineConfig;
    $config->hasMcp = true;

    expect($this->composer->config($config)->compose())
        ->toContain('before changes that depend on Volt APIs or behavior')
        ->not->toContain('Always use `search-docs`');
});

test('discovers third-party npm package guidelines', function (): void {
    config(['boost.rules.enabled' => false]);

    $package = stagedPackage('@some-scope/third-party', 'guidelines');
    File::put($package->path().'/resources/boost/guidelines/core.md', '# Third-Party NPM Guidelines');

    mockProjectPackages($this->project, new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        $package,
    ]));

    $guidelines = $this->composer->guidelines();

    expect($guidelines->has('@some-scope/third-party/core'))->toBeTrue()
        ->and($guidelines->get('@some-scope/third-party/core')['content'])->toContain('Third-Party NPM Guidelines')
        ->and($guidelines->get('@some-scope/third-party/core')['third_party'])->toBeTrue();
});

test('excludes first-party npm packages from third-party guideline discovery', function (): void {
    config(['boost.rules.enabled' => false]);

    $package = stagedPackage('@laravel/some-package', 'guidelines');
    File::put($package->path().'/resources/boost/guidelines/core.md', '# First-Party NPM Guidelines');

    mockProjectPackages($this->project, new PackageCollection([
        rosterPackage('laravel/framework', '11.0.0'),
        $package,
    ]));

    expect($this->composer->guidelines()->has('@laravel/some-package/core'))->toBeFalse();
});

test('includes full application testing guidance when the project has its directories', function (): void {
    mockProjectPackages($this->project, new PackageCollection([
        rosterPackage('laravel/framework', '13.0.0'),
    ]));

    $guidelines = withBasePath(
        ['app/Http', 'app/Models', 'database/factories', 'database/seeders', 'tests/Feature'],
        fn (): string => $this->composer->compose(),
    );

    expect($guidelines)
        ->toContain('prefer named routes and the `route()` function')
        ->toContain('When creating new models, create useful factories and seeders for them too. Ask the user')
        ->toContain('prefer tests with factories instead')
        ->toContain('use the factories for the models')
        ->toContain('Most tests should be feature tests.');
});

test('omits full application testing guidance from a slim project', function (): void {
    mockProjectPackages($this->project, new PackageCollection([
        rosterPackage('laravel/framework', '13.0.0'),
    ]));

    $guidelines = withBasePath(['app/Models', 'tests/Unit'], fn (): string => $this->composer->compose());

    expect($guidelines)
        ->toContain('=== laravel/core rules ===')
        ->toContain('Faker: Use methods such as')
        ->toContain('When creating new models, ask the user')
        ->toContain('prefer tests instead')
        ->not->toContain('URL Generation')
        ->not->toContain('use the factories for the models')
        ->not->toContain('make:test [options] {name}')
        ->not->toContain('Most tests should be feature tests.');
});

test('keeps seeder guidance in a project without factories', function (): void {
    mockProjectPackages($this->project, new PackageCollection([
        rosterPackage('laravel/framework', '13.0.0'),
    ]));

    $guidelines = withBasePath(['app/Models', 'database/seeders'], fn (): string => $this->composer->compose());

    expect($guidelines)->toContain('When creating new models, create useful seeders for them too. Ask the user');
});
