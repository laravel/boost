<?php

use Laravel\Boost\Support\Config;

afterEach(function (): void {
    (new Config)->flush();
});

it('may store and retrieve guidelines status', function (): void {
    $config = new Config;

    expect($config->getGuidelines())->toBeFalse();

    $config->setGuidelines(true);

    expect($config->getGuidelines())->toBeTrue();

    $config->setGuidelines(false);

    expect($config->getGuidelines())->toBeFalse();
});

it('may store and retrieve agents', function (): void {
    $config = new Config;

    expect($config->getAgents())->toBeEmpty();

    $agents = [
        'agent_1',
        'agent_2',
    ];

    $config->setAgents($agents);

    expect($config->getAgents())->toEqual($agents);
});

it('may store and retrieve skills as an array', function (): void {
    $config = new Config;

    expect($config->getSkills())->toBeEmpty()
        ->and($config->hasSkills())->toBeFalse();

    $skills = [
        'skill-one',
        'skill-two',
    ];

    $config->setSkills($skills);

    expect($config->getSkills())->toEqual($skills)
        ->and($config->hasSkills())->toBeTrue();

    $config->setSkills([]);

    expect($config->getSkills())->toBeEmpty()
        ->and($config->hasSkills())->toBeFalse();
});

it('may store and retrieve mcp status', function (): void {
    $config = new Config;

    expect($config->getMcp())->toBeFalse();

    $config->setMcp(true);

    expect($config->getMcp())->toBeTrue();

    $config->setMcp(false);

    expect($config->getMcp())->toBeFalse();
});

it('may store and retrieve nightwatch status', function (): void {
    $config = new Config;

    expect($config->getNightwatch())->toBeTrue();

    $config->setNightwatch(false);

    expect($config->getNightwatch())->toBeFalse();
});

it('reads the legacy nightwatch_mcp key when the new nightwatch key is absent', function (): void {
    file_put_contents(base_path('boost.json'), json_encode(['nightwatch_mcp' => true]));

    expect((new Config)->getNightwatch())->toBeTrue();
});

it('defaults cloud to false', function (): void {
    $config = new Config;

    expect($config->getCloud())->toBeFalse();

    $config->setCloud(true);

    expect($config->getCloud())->toBeTrue();

    $config->setCloud(false);

    expect($config->getCloud())->toBeFalse();
});

it('may store and retrieve packages', function (): void {
    $config = new Config;

    expect($config->getPackages())->toBeEmpty();

    $packages = [
        'laravel/fortify',
        'laravel/prism',
    ];

    $config->setPackages($packages);

    expect($config->getPackages())->toEqual($packages);
});

it('decodes nested objects as arrays', function (): void {
    file_put_contents(base_path('boost.json'), '{"skills":{"a":"skill-one"}}');

    expect((new Config)->getSkills())->toEqual(['a' => 'skill-one']);
});

it('writes boost.json with LF line endings on every platform', function (): void {
    $config = new Config;

    $config->setGuidelines(true);
    $config->setAgents(['agent_1', 'agent_2']);

    $contents = file_get_contents(base_path('boost.json'));

    expect($contents)->not->toContain("\r\n")
        ->and($contents)->toEndWith("}\n")
        ->and(json_decode($contents, true))->toBe([
            'agents' => ['agent_1', 'agent_2'],
            'guidelines' => true,
        ]);
});
