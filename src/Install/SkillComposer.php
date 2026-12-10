<?php

declare(strict_types=1);

namespace Laravel\Boost\Install;

use Illuminate\Support\Collection;
use Laravel\Boost\Concerns\RendersBladeGuidelines;
use Laravel\Boost\Install\Concerns\DiscoverPackagePaths;
use Laravel\Boost\Support\SkillParseFailures;
use Laravel\Roster\Package;
use Laravel\Roster\ProjectManager;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

use function Orchestra\Sidekick\working_path;

class SkillComposer
{
    use DiscoverPackagePaths;
    use RendersBladeGuidelines;

    /** @var Collection<string, Skill>|null */
    protected ?Collection $skills = null;

    public function __construct(protected ProjectManager $project, protected GuidelineConfig $config = new GuidelineConfig)
    {
        //
    }

    protected function getProject(): ProjectManager
    {
        return $this->project;
    }

    public function config(GuidelineConfig $config): self
    {
        $this->config = $config;
        $this->skills = null;

        return $this;
    }

    /**
     * Get all discovered skills (Boost built-in, third-party, and user).
     *
     * @return Collection<string, Skill>
     */
    public function skills(): Collection
    {
        if ($this->skills instanceof Collection) {
            return $this->skills;
        }

        $excluded = config('boost.skills.exclude', []);

        return $this->skills = collect()
            ->merge($this->getCoreSkills())
            ->merge($this->getIntegrationSkills())
            ->merge($this->getBoostSkills())
            ->merge($this->getThirdPartySkills())
            ->reject(fn (Skill $skill, string $key): bool => in_array($key, $excluded, true))
            ->merge($this->getUserSkills());
    }

    /**
     * Skills Boost ships itself, discovered from `.ai/boost/skill`.
     *
     * @return Collection<string, Skill>
     */
    protected function getCoreSkills(): Collection
    {
        return $this->discoverSkillsFromDirectory(
            $this->getBoostAiPath().DIRECTORY_SEPARATOR.'boost'.DIRECTORY_SEPARATOR.'skill',
            'boost',
        );
    }

    /**
     * Skills for opted-in integrations.
     *
     * @return Collection<string, Skill>
     */
    protected function getIntegrationSkills(): Collection
    {
        return collect()
            ->merge($this->getCloudSkills())
            ->merge($this->getPlaywrightSkills());
    }

    /**
     * Skills for Laravel Cloud, discovered from `.ai/deployments/skill`.
     *
     * @return Collection<string, Skill>
     */
    protected function getCloudSkills(): Collection
    {
        if (! $this->config->usesCloud) {
            return collect();
        }

        return $this->discoverSkillsFromDirectory(
            $this->getBoostAiPath().DIRECTORY_SEPARATOR.'deployments'.DIRECTORY_SEPARATOR.'skill',
            'deployments',
        );
    }

    /**
     * Skills Playwright ships in `playwright-core/lib/tools/skills`.
     *
     * @return Collection<string, Skill>
     */
    protected function getPlaywrightSkills(): Collection
    {
        if (! $this->config->usesPlaywright) {
            return collect();
        }

        $playwright = new Playwright($this->project);
        $skillsPath = $playwright->skillsPath();

        if ($skillsPath === null || ! $playwright->isInstalled()) {
            return collect();
        }

        return $this->discoverSkillsFromDirectory($skillsPath, 'playwright')
            ->when(
                ! $playwright->usesComponentTesting(),
                fn (Collection $skills): Collection => $skills->forget(Playwright::COMPONENT_TESTING_SKILL),
            );
    }

    /**
     * @return Collection<string, Skill>
     */
    protected function getBoostSkills(): Collection
    {
        /** @var Collection<string, Skill> $skills */
        $skills = $this->packages()
            ->reject(fn (Package $package): bool => $this->shouldExcludePackage($package))
            ->collect()
            ->flatMap(function (Package $package): Collection {
                $name = $this->normalizePackageName($package->name());

                $vendorSkillPath = $this->resolveFirstPartyBoostPath($package, 'skills');

                $vendorSkills = $vendorSkillPath !== null
                    ? $this->discoverSkillsFromDirectory($vendorSkillPath, $name)
                    : collect();

                $aiPath = $this->getBoostAiPath().DIRECTORY_SEPARATOR.$name;
                $aiSkills = is_dir($aiPath)
                    ? $this->discoverSkillsFromPath($aiPath, $name, $package->major() === null ? null : (string) $package->major())
                    : collect();

                return $aiSkills->merge($vendorSkills);
            });

        return $skills;
    }

    /**
     * @return Collection<string, Skill>
     */
    protected function getThirdPartySkills(): Collection
    {
        $packages = collect(ThirdPartyPackage::skillDirectories($this->project));

        if (isset($this->config->aiGuidelines)) {
            $packages = $packages->filter(
                fn (string $path, string $package): bool => in_array($package, $this->config->aiGuidelines, true)
            );
        }

        return $packages->flatMap(
            fn (string $path, string $package): Collection => $this->discoverSkillsFromDirectory($path, $package)
        );
    }

    /**
     * @return Collection<string, Skill>
     */
    protected function getUserSkills(): Collection
    {
        return $this->discoverPackageSpecificUserSkills()
            ->merge($this->discoverExplicitUserSkills());
    }

    /**
     * @return Collection<string, Skill>
     */
    protected function discoverExplicitUserSkills(): Collection
    {
        $path = working_path('.ai/skills');

        if (! is_dir($path)) {
            return collect();
        }

        return collect(glob($path.DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR))
            ->map(fn (string $skillPath): ?Skill => $this->parseSkill($skillPath, 'user', custom: true))
            ->filter()
            ->keyBy(fn (Skill $skill): string => $skill->name);
    }

    /**
     * @return Collection<string, Skill>
     */
    protected function discoverPackageSpecificUserSkills(): Collection
    {
        $userAiPath = working_path('.ai');

        if (! is_dir($userAiPath)) {
            return collect();
        }

        return $this->discoverPackagePaths($userAiPath)
            ->flatMap(fn (array $package): Collection => $this->discoverSkillsFromPath(
                $package['path'],
                $package['name'],
                $package['version']
            )->map(fn (Skill $skill): Skill => $skill->withCustom(true)));
    }

    /**
     * @return Collection<string, Skill>
     */
    protected function discoverSkillsFromPath(string $packagePath, string $packageName, ?string $version): Collection
    {
        $rootSkills = $this->discoverSkillsFromDirectory($packagePath.DIRECTORY_SEPARATOR.'skill', $packageName);

        if ($version === null) {
            return $rootSkills;
        }

        $versionSkills = $this->discoverSkillsFromDirectory($packagePath.DIRECTORY_SEPARATOR.$version.DIRECTORY_SEPARATOR.'skill', $packageName);

        return $rootSkills->merge($versionSkills);
    }

    /**
     * @return Collection<string, Skill>
     */
    protected function discoverSkillsFromDirectory(string $skillPath, string $packageName): Collection
    {
        if (! is_dir($skillPath)) {
            return collect();
        }

        return collect(glob($skillPath.DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR))
            ->map(fn (string $skillDir): ?Skill => $this->parseSkill($skillDir, $packageName))
            ->filter()
            ->keyBy(fn (Skill $skill): string => $skill->name);
    }

    protected function parseSkill(string $skillPath, string $package = '', bool $custom = false): ?Skill
    {
        $skillFile = $this->findSkillFile($skillPath);

        if ($skillFile === null) {
            return null;
        }

        $content = str_ends_with($skillFile, '.blade.php')
            ? $this->renderBladeFile($skillFile)
            : file_get_contents($skillFile);

        if ($content === false) {
            return null;
        }

        try {
            $frontmatter = $this->parseSkillFrontmatter($content);
        } catch (ParseException $parseException) {
            app(SkillParseFailures::class)->record($skillFile, $parseException->getMessage());

            return null;
        }

        if (empty($frontmatter['name']) || empty($frontmatter['description'])) {
            if ($frontmatter !== [] || $custom) {
                app(SkillParseFailures::class)->record($skillFile, 'The frontmatter must define both [name] and [description].');
            }

            return null;
        }

        return new Skill(
            name: $frontmatter['name'],
            package: $package ?: $this->determinePackageFromPath($skillPath),
            path: $skillPath,
            description: $frontmatter['description'],
            custom: $custom,
        );
    }

    protected function findSkillFile(string $skillPath): ?string
    {
        foreach (['SKILL.blade.php', 'SKILL.md'] as $filename) {
            $path = $skillPath.DIRECTORY_SEPARATOR.$filename;

            if (file_exists($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ParseException
     */
    protected function parseSkillFrontmatter(string $content): array
    {
        $content = preg_replace('/^(\s*<!--.*?-->\s*)+/s', '', $content);

        if (preg_match('/^\s*---[^\S\r\n]*\R(.*?)\R---[^\S\r\n]*(?:\R|$)/s', (string) $content, $matches)) {
            $frontmatter = Yaml::parse($matches[1]);

            if ($frontmatter === null) {
                return [];
            }

            if (! is_array($frontmatter)) {
                throw new ParseException('Skill frontmatter must be a YAML mapping.');
            }

            return $frontmatter;
        }

        if (preg_match('/^\s*---[^\S\r\n]*(?:\R|$)/', (string) $content)) {
            throw new ParseException('The SKILL.md frontmatter has no closing delimiter.');
        }

        return [];
    }

    protected function determinePackageFromPath(string $skillPath): string
    {
        $parentDir = basename(dirname($skillPath));

        return preg_match('/^\d+(\.\d+)?$/', $parentDir) === 1
            ? basename(dirname($skillPath, 2))
            : $parentDir;
    }

    protected function getGuidelineAssist(): GuidelineAssist
    {
        return new GuidelineAssist($this->project, $this->config);
    }
}
