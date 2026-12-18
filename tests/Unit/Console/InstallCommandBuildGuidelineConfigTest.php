<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use JMac\Testing\Double;
use Laravel\Boost\Console\InstallCommand;
use Laravel\Boost\Install\GuidelineConfig;
use Laravel\Boost\Support\Config;

beforeEach(function (): void {
    (new Config)->flush();
});

afterEach(function (): void {
    (new Config)->flush();
});

function buildGuidelineConfigWith(Collection $selectedBoostFeatures, Config $config, bool $explicitFlagMode = false): GuidelineConfig
{
    $command = Double::for(InstallCommand::class)->passthru();

    $command->allows('isExplicitFlagMode')->returns($explicitFlagMode);

    $reflect = new ReflectionClass(InstallCommand::class);

    $featuresProperty = $reflect->getProperty('selectedBoostFeatures');
    $featuresProperty->setValue($command, $selectedBoostFeatures);

    $packagesProperty = $reflect->getProperty('selectedThirdPartyPackages');
    $packagesProperty->setValue($command, collect());

    $configProperty = $reflect->getProperty('config');
    $configProperty->setValue($command, $config);

    return $reflect->getMethod('buildGuidelineConfig')->invoke($command);
}

test('hasMcp is true when mcp is in selected boost features', function (): void {
    $config = new Config;

    $guidelineConfig = buildGuidelineConfigWith(
        collect(['guidelines', 'mcp']),
        $config,
    );

    expect($guidelineConfig->hasMcp)->toBeTrue();
});

test('hasMcp is true when mcp is in stored config and running in explicit flag mode', function (): void {
    $config = new Config;
    $config->setMcp(true);

    $guidelineConfig = buildGuidelineConfigWith(
        collect(['guidelines']),
        $config,
        explicitFlagMode: true,
    );

    expect($guidelineConfig->hasMcp)->toBeTrue();
});

test('hasMcp is false when mcp is in stored config but running interactively without mcp selected', function (): void {
    $config = new Config;
    $config->setMcp(true);

    $guidelineConfig = buildGuidelineConfigWith(
        collect(['guidelines']),
        $config,
        explicitFlagMode: false,
    );

    expect($guidelineConfig->hasMcp)->toBeFalse();
});

test('hasMcp is false when mcp is neither in selected features nor stored config', function (): void {
    $config = new Config;

    $guidelineConfig = buildGuidelineConfigWith(
        collect(['guidelines']),
        $config,
    );

    expect($guidelineConfig->hasMcp)->toBeFalse();
});

test('hasSkills is true when skills are in stored config and running in explicit flag mode', function (): void {
    $config = new Config;
    $config->setSkills(['test-skill']);

    $guidelineConfig = buildGuidelineConfigWith(
        collect(['guidelines']),
        $config,
        explicitFlagMode: true,
    );

    expect($guidelineConfig->hasSkills)->toBeTrue();
});

test('hasSkills is false when skills are in stored config but running interactively without skills selected', function (): void {
    $config = new Config;
    $config->setSkills(['test-skill']);

    $guidelineConfig = buildGuidelineConfigWith(
        collect(['guidelines']),
        $config,
        explicitFlagMode: false,
    );

    expect($guidelineConfig->hasSkills)->toBeFalse();
});

test('usesCloud is true when cloud is in stored config and running in explicit flag mode', function (): void {
    $config = new Config;
    $config->setSkills(['deploying-to-cloud']);
    $config->setCloud(true);

    $guidelineConfig = buildGuidelineConfigWith(
        collect(['guidelines']),
        $config,
        explicitFlagMode: true,
    );

    expect($guidelineConfig->usesCloud)->toBeTrue();
});

test('usesCloud is false in explicit flag mode when no skills are stored', function (): void {
    $config = new Config;

    $guidelineConfig = buildGuidelineConfigWith(
        collect(['guidelines']),
        $config,
        explicitFlagMode: true,
    );

    expect($guidelineConfig->usesCloud)->toBeFalse();
});
