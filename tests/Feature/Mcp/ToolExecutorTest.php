<?php

use Illuminate\Container\Container;
use JMac\Testing\Double;
use Laravel\Boost\Mcp\ToolExecutor;
use Laravel\Boost\Mcp\Tools\DatabaseConnections;
use Laravel\Mcp\Response;
use Laravel\Tinker\TinkerServiceProvider;

test('can execute tool in subprocess', function (): void {
    // Create a mock that overrides buildCommand to work with testbench
    $executor = Double::for(ToolExecutor::class)->passthru();
    $executor->expects('buildCommand')->resolves(buildSubprocessCommand(...));

    $response = $executor->execute(DatabaseConnections::class, []);

    expect($response)->toBeInstanceOf(Response::class);

    // If there's an error, show the error message
    if ($response->isError()) {
        $errorText = (string) $response->content();
        expect(false)->toBeTrue("Tool execution failed with error: {$errorText}");
    }

    expect($response->isError())->toBeFalse();

    $textContent = (string) $response->content();
    expect($textContent)->toContain('connections');
});

test('rejects unregistered tools', function (): void {
    $executor = app(ToolExecutor::class);
    $response = $executor->execute('NonExistentToolClass');

    expect($response)->toBeInstanceOf(Response::class)
        ->and($response->isError())->toBeTrue();
});

test('subprocess proves fresh process isolation', function (): void {
    $executor = Double::for(ToolExecutor::class)->passthru();
    $executor->allows('buildCommand')->resolves(fn (): array => [
        PHP_BINARY, '-r',
        'echo json_encode(["isError" => false, "content" => [["type" => "text", "text" => (string) getmypid()]]]);',
    ]);

    $response1 = $executor->execute(DatabaseConnections::class, []);
    $response2 = $executor->execute(DatabaseConnections::class, []);

    expect($response1->isError())->toBeFalse()
        ->and($response2->isError())->toBeFalse();

    $pid1 = (int) trim((string) $response1->content());
    $pid2 = (int) trim((string) $response2->content());

    expect($pid1)->toBeGreaterThan(0)->not->toBe(getmypid())
        ->and($pid2)->toBeGreaterThan(0)->not->toBe(getmypid())
        ->and($pid1)->not()->toBe($pid2);
});

test('subprocess sees modified autoloaded code changes', function (): void {
    $executor = Double::for(ToolExecutor::class)->passthru();
    $executor->allows('buildCommand')->resolves(buildSubprocessCommand(...));

    // Path to the DatabaseConnections tool that we'll temporarily modify
    // TODO: Improve for parallelisation
    $toolPath = dirname(__DIR__, 3).'/src/Mcp/Tools/DatabaseConnections.php';
    $originalContent = file_get_contents($toolPath);

    $cleanup = function () use ($toolPath, $originalContent): void {
        file_put_contents($toolPath, $originalContent);
    };

    try {
        $response1 = $executor->execute(DatabaseConnections::class, []);

        expect($response1->isError())->toBeFalse();
        $responseData1 = json_decode((string) $response1->content(), true);
        expect($responseData1)->toHaveKey('default_connection');

        // Modify DatabaseConnections.php to return a different hardcoded value
        $modifiedContent = str_replace(
            "'default_connection' => config('database.default'),",
            "'default_connection' => 'MODIFIED_BY_TEST',",
            $originalContent
        );
        file_put_contents($toolPath, $modifiedContent);

        $response2 = $executor->execute(DatabaseConnections::class, []);
        $responseData2 = json_decode((string) $response2->content(), true);

        expect($response2->isError())->toBeFalse()
            ->and($responseData2['default_connection'])->toBe('MODIFIED_BY_TEST');
    } finally {
        $cleanup();
    }
});

/**
 * Build a subprocess command that bootstraps testbench and executes an MCP tool via artisan.
 */
function buildSubprocessCommand(string $toolClass, array $arguments): array
{
    $argumentsEncoded = base64_encode(json_encode($arguments));
    $testScript = sprintf(
        'require_once "%s/vendor/autoload.php"; '.
        'use Orchestra\Testbench\Foundation\Application as Testbench; '.
        'use Orchestra\Testbench\Foundation\Config as TestbenchConfig; '.
        'use Illuminate\Support\Facades\Artisan; '.
        'use Symfony\Component\Console\Output\BufferedOutput; '.
        // Bootstrap testbench like all.php does
        '$app = Testbench::createFromConfig(new TestbenchConfig([]), options: ["enables_package_discoveries" => false]); '.
        (Container::class.'::setInstance($app); ').
        '$kernel = $app->make("Illuminate\Contracts\Console\Kernel"); '.
        '$kernel->bootstrap(); '.
        ('app()->register('.TinkerServiceProvider::class.'::class); ').
        '$kernel->registerCommand(new \Laravel\Boost\Console\ExecuteToolCommand()); '.
        '$output = new BufferedOutput(); '.
        '$result = Artisan::call("boost:execute-tool", ['.
        '  "tool" => "%s", '.
        '  "arguments" => "%s" '.
        '], $output); '.
        'echo $output->fetch();',
        dirname(__DIR__, 3), // Go up from tests/Feature/Mcp to project root
        addslashes($toolClass),
        $argumentsEncoded
    );

    return [PHP_BINARY, '-r', $testScript];
}

test('respects custom timeout parameter', function (): void {
    $executor = Double::for(ToolExecutor::class)->passthru();

    $executor->allows('buildCommand')->resolves(buildSubprocessCommand(...));

    // Test with custom timeout - should succeed with a fast tool
    $response = $executor->execute(DatabaseConnections::class, [
        'timeout' => 30,
    ]);

    expect($response->isError())->toBeFalse();
});

test('resolves timeout from argument, then config, then default', function (): void {
    config(['boost.mcp.tool_timeout' => 300]);

    $executor = new ToolExecutor;

    $method = (new ReflectionClass($executor))->getMethod('getTimeout');

    expect($method->invoke($executor, ['timeout' => 60]))->toBe(60)
        ->and($method->invoke($executor, []))->toBe(300);

    config(['boost.mcp.tool_timeout' => null]);

    expect($method->invoke($executor, []))->toBe(180);
});

test('output buffering discards stray stdout during tool execution', function (): void {
    $executor = Double::for(ToolExecutor::class)->passthru();
    $executor->allows('buildCommand')->resolves(buildSubprocessCommand(...));

    $toolPath = dirname(__DIR__, 3).'/src/Mcp/Tools/DatabaseConnections.php';
    $originalContent = file_get_contents($toolPath);

    try {
        $modifiedContent = str_replace(
            'public function handle(Request $request): Response',
            "public function handle(Request \$request): Response\n    {\n        echo \"Deprecated: Implicitly marking parameter as nullable\\n\";\n        return \$this->handleOriginal(\$request);\n    }\n\n    public function handleOriginal(Request \$request): Response",
            $originalContent
        );
        file_put_contents($toolPath, $modifiedContent);

        $response = $executor->execute(DatabaseConnections::class, []);

        expect($response->isError())->toBeFalse();
    } finally {
        file_put_contents($toolPath, $originalContent);
    }
});

test('buildCommand preserves absolute paths with spaces', function (): void {
    $executor = Double::for(ToolExecutor::class)->passthru();
    $executor->expects('phpBinary')->returns('/Applications/Some App/bin/php');

    $reflection = new ReflectionClass(ToolExecutor::class);
    $method = $reflection->getMethod('buildCommand');

    $command = $method->invoke($executor, 'SomeTool', []);

    expect($command[0])->toBe('/Applications/Some App/bin/php');
});

test('buildCommand falls back to PHP_BINARY when the configured path is blank', function (mixed $blank): void {
    config(['boost.executable_paths.php' => $blank]);

    $executor = new ToolExecutor;

    $reflection = new ReflectionClass($executor);
    $method = $reflection->getMethod('buildCommand');

    $command = $method->invoke($executor, 'SomeTool', []);

    expect($command[0])->toBe(PHP_BINARY);
})->with([
    'empty string' => '',
    'false' => false,
]);

test('buildCommand splits multi-token wrapper commands', function (): void {
    $executor = Double::for(ToolExecutor::class)->passthru();
    $executor->expects('phpBinary')->returns('herd php');

    $reflection = new ReflectionClass(ToolExecutor::class);
    $method = $reflection->getMethod('buildCommand');

    $command = $method->invoke($executor, 'SomeTool', []);

    expect($command[0])->toBe('herd')
        ->and($command[1])->toBe('php');
});

test('buildCommand uses PHP_BINARY when no config is set', function (): void {
    config(['boost.executable_paths.php' => null]);

    $executor = new ToolExecutor;

    $reflection = new ReflectionClass($executor);
    $method = $reflection->getMethod('buildCommand');

    $command = $method->invoke($executor, 'SomeTool', []);

    expect($command[0])->toBe(PHP_BINARY);
});

test('buildCommand uses the running PHP binary on the CLI when a host command is configured', function (): void {
    config(['boost.executable_paths.php' => 'docker compose exec -T app php']);

    $executor = new ToolExecutor;

    $reflection = new ReflectionClass($executor);
    $method = $reflection->getMethod('buildCommand');

    $command = $method->invoke($executor, 'SomeTool', []);

    expect($command[0])->toBe(PHP_BINARY)
        ->and($command)->not->toContain('docker');
});

test('phpBinary uses the configured path when the running binary cannot execute Artisan', function (string $sapi, string $currentBinary): void {
    config(['boost.executable_paths.php' => '/usr/local/bin/php8.3']);

    $executor = new ToolExecutor;

    $reflection = new ReflectionClass($executor);
    $method = $reflection->getMethod('phpBinary');

    expect($method->invoke($executor, $sapi, $currentBinary))->toBe('/usr/local/bin/php8.3');
})->with([
    'PHP-FPM' => ['fpm-fcgi', '/usr/local/sbin/php-fpm'],
    'CLI without a known binary' => ['cli', ''],
]);

test('clamps timeout values correctly', function (): void {
    $executor = new ToolExecutor;

    // Test timeout clamping using reflection to access protected method
    $reflection = new ReflectionClass($executor);
    $method = $reflection->getMethod('getTimeout');

    // Test default
    expect($method->invoke($executor, []))->toBe(180);

    // Test custom value
    expect($method->invoke($executor, ['timeout' => 60]))->toBe(60);

    // Test minimum clamp
    expect($method->invoke($executor, ['timeout' => 0]))->toBe(1);
    expect($method->invoke($executor, ['timeout' => -5]))->toBe(1);

    // High values are not capped so long-running tools can opt into longer timeouts
    expect($method->invoke($executor, ['timeout' => 1000]))->toBe(1000);
});
