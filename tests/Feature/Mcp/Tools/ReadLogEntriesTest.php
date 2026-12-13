<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Laravel\Boost\Mcp\Tools\ReadLogEntries;
use Laravel\Mcp\Request;
use Monolog\Handler\StreamHandler;

function createLogFile(string $path, string $content): void
{
    File::ensureDirectoryExists(dirname($path));
    File::put($path, $content);
}

beforeEach(function (): void {
    $logDir = storage_path('logs');
    File::ensureDirectoryExists($logDir);
    File::cleanDirectory($logDir);
});

it('returns log entries when a file exists with single driver', function (): void {
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');

    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $logFile,
    ]);

    createLogFile($logFile, <<<'LOG'
[2024-01-15 10:00:00] local.DEBUG: First log message
[2024-01-15 10:01:00] local.ERROR: Error occurred
[2024-01-15 10:02:00] local.WARNING: Warning message
LOG);

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 2]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('local.WARNING: Warning message', 'local.ERROR: Error occurred')
        ->toolTextDoesNotContain('local.DEBUG: First log message');
});

it('keeps timestamps inside log messages in the same entry', function (string $eol): void {
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');

    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $logFile,
    ]);

    $lastEntry = '[2024-01-15 10:01:00] local.ERROR: Import failed for record [2024-01-15 09:30:00]: invalid date'
        .$eol.'#0 /app/Import.php(42): importRecord()';

    createLogFile($logFile, '[2024-01-15 10:00:00] local.INFO: Import started'.$eol.$lastEntry);

    $response = (new ReadLogEntries)->handle(new Request(['entries' => 1]));

    expect($response)->toolHasNoError()
        ->and((string) $response->content())->toBe($lastEntry);
})->with(['LF' => ["\n"], 'CRLF' => ["\r\n"]]);

it('splits entries with custom timestamp formats', function (string $timestamp): void {
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');

    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $logFile,
    ]);

    createLogFile($logFile, "[{$timestamp}] local.INFO: Import started\n[{$timestamp}] local.ERROR: Import failed");

    $response = (new ReadLogEntries)->handle(new Request(['entries' => 1]));

    expect($response)->toolHasNoError()
        ->and((string) $response->content())->toBe("[{$timestamp}] local.ERROR: Import failed");
})->with([
    'microseconds' => ['2024-01-15 10:00:00.123456'],
    'ISO 8601' => ['2024-01-15T10:00:00.123456+00:00'],
    'UTC suffix' => ['2024-01-15T10:00:00Z'],
]);

it('detects a daily driver directly and reads a configured path', function (): void {
    $basePath = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel-'.date('Y-m-d').'.log');

    Config::set('logging.default', 'daily');
    Config::set('logging.channels.daily', [
        'driver' => 'daily',
        'path' => $basePath,
    ]);

    createLogFile($logFile, '[2024-01-15 10:00:00] local.DEBUG: Daily log message');

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 1]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('local.DEBUG: Daily log message');
});

it('detects a daily driver within stack channel', function (): void {
    $basePath = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel-'.date('Y-m-d').'.log');

    Config::set('logging.default', 'stack');
    Config::set('logging.channels.stack', [
        'driver' => 'stack',
        'channels' => ['daily'],
    ]);
    Config::set('logging.channels.daily', [
        'driver' => 'daily',
        'path' => $basePath,
    ]);

    createLogFile($logFile, '[2024-01-15 10:00:00] local.DEBUG: Stack with daily log message');

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 1]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('local.DEBUG: Stack with daily log message');
});

it('falls back to the most recent daily log when today has no logs', function (): void {
    $basePath = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');
    $logDir = storage_path('logs');

    Config::set('logging.default', 'daily');
    Config::set('logging.channels.daily', [
        'driver' => 'daily',
        'path' => $basePath,
    ]);

    $yesterdayLogFile = $logDir.'/laravel-'.date('Y-m-d', strtotime('-1 day')).'.log';
    createLogFile($yesterdayLogFile, "[2024-01-14 10:00:00] local.DEBUG: Yesterday's log message");

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 1]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains("local.DEBUG: Yesterday's log message");
});

it('uses single channel path from stack when no daily channel', function (): void {
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'app.log');

    Config::set('logging.default', 'stack');
    Config::set('logging.channels.stack', [
        'driver' => 'stack',
        'channels' => ['single'],
    ]);
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $logFile,
    ]);

    createLogFile($logFile, '[2024-01-15 10:00:00] local.DEBUG: Single in stack log message');

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 1]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('local.DEBUG: Single in stack log message');
});

it('ignores non-daily log files when selecting most recent daily log', function (): void {
    $basePath = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');
    $logDir = storage_path('logs');

    Config::set('logging.default', 'daily');
    Config::set('logging.channels.daily', [
        'driver' => 'daily',
        'path' => $basePath,
    ]);

    File::put($logDir.'/laravel-2024-01-10.log', '[2024-01-10 10:00:00] local.DEBUG: Daily log from 2024-01-10');
    File::put($logDir.'/laravel-2024-01-15.log', '[2024-01-15 10:00:00] local.DEBUG: Daily log from 2024-01-15');
    File::put($logDir.'/laravel-backup.log', '[2024-01-20 10:00:00] local.DEBUG: Backup log');
    File::put($logDir.'/laravel-error.log', '[2024-01-20 10:00:00] local.DEBUG: Error log');
    File::put($logDir.'/laravel-zzz.log', '[2024-01-20 10:00:00] local.DEBUG: Zzz log');

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 1]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Daily log from 2024-01-15')
        ->toolTextDoesNotContain('Backup log')
        ->toolTextDoesNotContain('Error log')
        ->toolTextDoesNotContain('Zzz log');
});

it('prioritizes the first channel with a path when the stack has multiple channels', function (): void {
    $dailyLogFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel-'.date('Y-m-d').'.log');
    $singleLogFile = storage_path('logs'.DIRECTORY_SEPARATOR.'single.log');

    Config::set('logging.default', 'stack');
    Config::set('logging.channels.stack', [
        'driver' => 'stack',
        'channels' => ['daily', 'single'],
    ]);
    Config::set('logging.channels.daily', [
        'driver' => 'daily',
        'path' => storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log'),
    ]);
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $singleLogFile,
    ]);

    createLogFile($dailyLogFile, '[2024-01-15 10:00:00] local.DEBUG: Daily channel log');
    createLogFile($singleLogFile, '[2024-01-15 10:00:00] local.DEBUG: Single channel log');

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 1]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Daily channel log')
        ->toolTextDoesNotContain('Single channel log');
});

it('handles missing channel configuration gracefully', function (): void {
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'single.log');

    Config::set('logging.default', 'stack');
    Config::set('logging.channels.stack', [
        'driver' => 'stack',
        'channels' => ['nonexistent', 'single'],
    ]);
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $logFile,
    ]);

    createLogFile($logFile, '[2024-01-15 10:00:00] local.DEBUG: Fallback log');

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 1]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('local.DEBUG: Fallback log');
});

it('reads the requested log channel instead of the default one', function (): void {
    $defaultLogFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');
    $paymentsLogFile = storage_path('logs'.DIRECTORY_SEPARATOR.'payments.log');

    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $defaultLogFile,
    ]);
    Config::set('logging.channels.payments', [
        'driver' => 'single',
        'path' => $paymentsLogFile,
    ]);

    createLogFile($defaultLogFile, '[2024-01-15 10:00:00] local.INFO: Default channel log');
    createLogFile($paymentsLogFile, '[2024-01-15 10:01:00] local.ERROR: Payment declined');

    $response = (new ReadLogEntries)->handle(new Request(['entries' => 5, 'channel' => 'payments']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->and((string) $response->content())->toBe('[2024-01-15 10:01:00] local.ERROR: Payment declined');
});

it('reads the dated file of a requested daily channel', function (): void {
    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log'),
    ]);
    Config::set('logging.channels.deprecations', [
        'driver' => 'daily',
        'path' => storage_path('logs'.DIRECTORY_SEPARATOR.'deprecations.log'),
    ]);

    createLogFile(
        storage_path('logs'.DIRECTORY_SEPARATOR.'deprecations-'.date('Y-m-d').'.log'),
        '[2024-01-15 10:00:00] local.WARNING: Deprecated call',
    );

    $response = (new ReadLogEntries)->handle(new Request(['entries' => 1, 'channel' => 'deprecations']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('local.WARNING: Deprecated call');
});

it('reads the default channel when the channel argument is blank', function (): void {
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');

    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $logFile,
    ]);

    createLogFile($logFile, '[2024-01-15 10:00:00] local.INFO: Default channel log');

    $response = (new ReadLogEntries)->handle(new Request(['entries' => 1, 'channel' => ' ']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('local.INFO: Default channel log');
});

it('returns an error instead of the default log when the requested channel is not configured', function (): void {
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');

    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $logFile,
    ]);

    createLogFile($logFile, '[2024-01-15 10:00:00] local.INFO: Default channel log');

    $response = (new ReadLogEntries)->handle(new Request(['entries' => 1, 'channel' => 'payments']));

    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains('Log channel [payments] is not configured.')
        ->toolTextDoesNotContain('Default channel log');
});

it('returns an error instead of the default log when the requested channel does not write to a file', function (string $channel, array $channels): void {
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');

    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $logFile,
    ]);

    foreach ($channels as $name => $channelConfig) {
        Config::set("logging.channels.{$name}", $channelConfig);
    }

    createLogFile($logFile, '[2024-01-15 10:00:00] local.INFO: Default channel log');

    $response = (new ReadLogEntries)->handle(new Request(['entries' => 1, 'channel' => $channel]));

    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains("Log channel [{$channel}] has no log file path that Boost can read.")
        ->toolTextDoesNotContain('Default channel log');
})->with([
    'stream handler' => ['stderr', [
        'stderr' => ['driver' => 'monolog', 'handler' => StreamHandler::class, 'handler_with' => ['stream' => 'php://stderr']],
    ]],
    'stack without file channels' => ['stack', [
        'stack' => ['driver' => 'stack', 'channels' => ['syslog']],
        'syslog' => ['driver' => 'syslog'],
    ]],
]);

it('advertises the optional channel argument to MCP clients', function (): void {
    $schema = (new ReadLogEntries)->toArray()['inputSchema'];

    expect($schema['properties']['channel']['type'])->toBe('string')
        ->and($schema['required'])->toBe(['entries']);
});

it('does not serve a truncated entry when the chunk boundary lands inside a stack trace', function (): void {
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');

    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $logFile,
    ]);

    $trace = implode("\n", array_map(
        fn (int $i): string => "#{$i} /app/vendor/framework/src/Handler.php(42): padding trace frame for the boundary",
        range(1, 900),
    ));

    createLogFile($logFile, implode("\n", [
        '[2024-01-15 09:00:00] local.ERROR: Big exception',
        $trace,
        '[2024-01-15 10:00:00] local.INFO: First small entry',
        '[2024-01-15 10:01:00] local.INFO: Second small entry',
        '[2024-01-15 10:02:00] local.INFO: Third small entry',
    ]));

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 4]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('local.ERROR: Big exception', 'Third small entry');
});

it('returns error when entries argument is invalid', function (): void {
    $tool = new ReadLogEntries;

    $response = $tool->handle(new Request(['entries' => 0]));
    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains('The "entries" argument must be greater than 0.');

    $response = $tool->handle(new Request(['entries' => -5]));
    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains('The "entries" argument must be greater than 0.');
});

it('returns error when log file does not exist', function (): void {
    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log'),
    ]);

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 10]));

    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains('Log file not found');
});

it('handles JSON-formatted log entries', function (): void {
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');

    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $logFile,
    ]);

    $logContent = implode("\n", [
        '{"message":"First message","context":{},"level":200,"level_name":"INFO","channel":"local","datetime":"2024-01-15T10:00:00+00:00"}',
        '{"message":"Second message","context":{},"level":400,"level_name":"ERROR","channel":"local","datetime":"2024-01-15T10:01:00+00:00"}',
        '{"message":"Third message","context":{},"level":200,"level_name":"INFO","channel":"local","datetime":"2024-01-15T10:02:00+00:00"}',
    ]);

    createLogFile($logFile, $logContent);

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 2]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Second message', 'Third message')
        ->toolTextDoesNotContain('First message');
});

it('handles Logstash-formatted log entries', function (): void {
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');

    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $logFile,
    ]);

    $logContent = implode("\n", [
        '{"@timestamp":"2024-01-15T10:00:00.000Z","@version":1,"host":"server","message":"Logstash info","type":"app","channel":"local","level":"INFO","monolog_level":200}',
        '{"@timestamp":"2024-01-15T10:01:00.000Z","@version":1,"host":"server","message":"Logstash error","type":"app","channel":"local","level":"ERROR","monolog_level":400}',
        '{"@timestamp":"2024-01-15T10:02:00.000Z","@version":1,"host":"server","message":"Logstash warning","type":"app","channel":"local","level":"WARNING","monolog_level":300}',
    ]);

    createLogFile($logFile, $logContent);

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 2]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Logstash error', 'Logstash warning')
        ->toolTextDoesNotContain('Logstash info');
});

it('handles Loggly-formatted log entries', function (): void {
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');

    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $logFile,
    ]);

    $logContent = implode("\n", [
        '{"message":"Loggly first","context":{},"level":200,"level_name":"INFO","channel":"local","timestamp":"2024-01-15T10:00:00.000000+00:00"}',
        '{"message":"Loggly second","context":{},"level":400,"level_name":"ERROR","channel":"local","timestamp":"2024-01-15T10:01:00.000000+00:00"}',
    ]);

    createLogFile($logFile, $logContent);

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 1]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Loggly second')
        ->toolTextDoesNotContain('Loggly first');
});

it('returns correct count of JSON log entries', function (): void {
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');

    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $logFile,
    ]);

    $entries = [];

    for ($i = 1; $i <= 10; $i++) {
        $entries[] = '{"message":"Log entry '.$i.'","context":{},"level":200,"level_name":"INFO","channel":"local","datetime":"2024-01-15T10:'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).':00+00:00"}';
    }

    createLogFile($logFile, implode("\n", $entries));

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 3]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Log entry 8', 'Log entry 9', 'Log entry 10')
        ->toolTextDoesNotContain('Log entry 7');
});

it('returns error when log file is empty', function (): void {
    $logFile = storage_path('logs'.DIRECTORY_SEPARATOR.'laravel.log');

    Config::set('logging.default', 'single');
    Config::set('logging.channels.single', [
        'driver' => 'single',
        'path' => $logFile,
    ]);

    createLogFile($logFile, '');

    $tool = new ReadLogEntries;
    $response = $tool->handle(new Request(['entries' => 5]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Unable to retrieve log entries, or no entries yet.');
});
