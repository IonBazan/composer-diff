<?php

namespace IonBazan\ComposerDiff;

use Composer\DependencyResolver\Operation\InstallOperation;
use Composer\DependencyResolver\Operation\UninstallOperation;
use Composer\DependencyResolver\Operation\UpdateOperation;
use Composer\Package\AliasPackage;
use Composer\Package\CompletePackage;
use Composer\Package\Loader\ArrayLoader;
use Composer\Package\PackageInterface;
use Composer\Repository\ArrayRepository;
use Composer\Repository\PlatformRepository;
use Composer\Repository\RepositoryInterface;
use Composer\Semver\Constraint\MultiConstraint;
use Composer\Semver\Interval;
use Composer\Semver\Intervals;
use Composer\Semver\VersionParser;
use Composer\Util\ProcessExecutor;
use IonBazan\ComposerDiff\Diff\DiffEntries;
use IonBazan\ComposerDiff\Diff\DiffEntry;
use IonBazan\ComposerDiff\Diff\EffectivePlatformPackage;
use IonBazan\ComposerDiff\Diff\VersionComparator;
use IonBazan\ComposerDiff\Lock\PicoLockParser;
use IonBazan\ComposerDiff\Url\GeneratorContainer;
use IonBazan\ComposerDiff\Url\GitGenerator;
use IonBazan\ComposerDiff\Url\UrlGenerator;

class PackageDiff
{
    const COMPOSER = 'composer';
    const PICO = 'pico';
    const EXTENSION_LOCK = '.lock';
    const EXTENSION_JSON = '.json';
    const GIT_SEPARATOR = ':';
    const CURRENT_DIRECTORY = './';

    /** @var UrlGenerator */
    protected $urlGenerator;

    /** @var string[] */
    private $lockFiles = [self::COMPOSER.self::EXTENSION_LOCK, self::PICO.self::EXTENSION_LOCK];

    /** @var PicoLockParser */
    private $picoLockParser;

    /**
     * @param bool $preferPicoLock Whether to use pico.lock when both lock files exist, are out of sync and none was requested explicitly
     */
    public function __construct(bool $preferPicoLock = false)
    {
        $this->urlGenerator = new GeneratorContainer();
        $this->picoLockParser = new PicoLockParser();

        if ($preferPicoLock) {
            $this->lockFiles = array_reverse($this->lockFiles);
        }
    }

    public function setUrlGenerator(UrlGenerator $urlGenerator): void
    {
        $this->urlGenerator = $urlGenerator;
    }

    /**
     * @param string[] $directPackages
     */
    public function getDiff(RepositoryInterface $oldPackages, RepositoryInterface $targetPackages, array $directPackages = [], bool $onlyDirect = false, bool $withMetadata = false): DiffEntries
    {
        $entries = [];

        foreach ($this->getOperations($oldPackages, $targetPackages, $withMetadata) as $operation) {
            $package = $operation instanceof UpdateOperation ? $operation->getTargetPackage() : $operation->getPackage();
            $direct = !$package instanceof EffectivePlatformPackage && in_array($package->getName(), $directPackages, true);

            if ($onlyDirect && !$direct) {
                continue;
            }

            $entries[] = new DiffEntry($operation, $this->urlGenerator, $direct, $withMetadata, $this->getReferenceFields($package));
        }

        return new DiffEntries($entries);
    }

    /**
     * @param bool $withMetadata Whether to also report packages whose version is the same, but with a different type or reference
     *
     * @return array<InstallOperation|UpdateOperation|UninstallOperation>
     */
    public function getOperations(RepositoryInterface $oldPackages, RepositoryInterface $targetPackages, bool $withMetadata = false): array
    {
        $operations = [];

        foreach ($targetPackages->getPackages() as $newPackage) {
            $matchingPackages = $this->findMatchingPackages($oldPackages, $newPackage);

            if ($newPackage instanceof AliasPackage) {
                continue;
            }

            if (0 === count($matchingPackages)) {
                $operations[] = new InstallOperation($newPackage);

                continue;
            }

            foreach ($matchingPackages as $oldPackage) {
                if ($oldPackage instanceof AliasPackage) {
                    continue;
                }

                if (
                    $oldPackage->getFullPrettyVersion() !== $newPackage->getFullPrettyVersion()
                    || ($withMetadata && (
                        VersionComparator::hasTypeDifference($oldPackage, $newPackage)
                        || null !== VersionComparator::getReferenceDifference($oldPackage, $newPackage, $this->getReferenceFields($newPackage))
                    ))
                ) {
                    $operations[] = new UpdateOperation($oldPackage, $newPackage);
                }
            }
        }

        foreach ($oldPackages->getPackages() as $oldPackage) {
            if ($oldPackage instanceof AliasPackage) {
                continue;
            }

            if (!$this->findMatchingPackages($targetPackages, $oldPackage)) {
                $operations[] = new UninstallOperation($oldPackage);
            }
        }

        return $operations;
    }

    /**
     * @return array<string, string>
     */
    private function getReferenceFields(PackageInterface $package): array
    {
        $generator = $this->urlGenerator instanceof GeneratorContainer ? $this->urlGenerator->get($package) : $this->urlGenerator;

        return $generator instanceof GitGenerator ? $generator::REFERENCE_FIELDS : VersionComparator::REFERENCE_FIELDS;
    }

    /**
     * @return PackageInterface[]
     */
    private function findMatchingPackages(RepositoryInterface $repository, PackageInterface $package): array
    {
        return array_filter($repository->findPackages($package->getName()), function (PackageInterface $candidate) use ($package): bool {
            return $candidate instanceof EffectivePlatformPackage === $package instanceof EffectivePlatformPackage;
        });
    }

    public function getPackageDiff(string $from, string $to, bool $dev, bool $withPlatform, bool $onlyDirect = false, bool $allowMissingFiles = false, bool $withMetadata = false): DiffEntries
    {
        return $this->getDiff(
            $this->loadPackages($from, $dev, $withPlatform, $allowMissingFiles),
            $this->loadPackages($to, $dev, $withPlatform, $allowMissingFiles),
            array_merge($this->getDirectPackages($from), $this->getDirectPackages($to)),
            $onlyDirect,
            $withMetadata
        );
    }

    /**
     * @param mixed[] $composerLock
     */
    public function loadPackagesFromArray(array $composerLock, bool $dev, bool $withPlatform): ArrayRepository
    {
        $loader = new ArrayLoader();
        $packages = [];
        $packagesKey = 'packages'.($dev ? '-dev' : '');

        if (isset($composerLock[$packagesKey])) {
            foreach ($composerLock[$packagesKey] as $packageInfo) {
                $packages[] = $loader->load($packageInfo);
            }
        }

        if ($withPlatform) {
            foreach ($composerLock['platform'.($dev ? '-dev' : '')] ?? [] as $name => $version) {
                $packages[] = new CompletePackage($name, $version, $version);
            }

            foreach ($this->getEffectiveRequirements($composerLock, $dev) as $name => $version) {
                $packages[] = new EffectivePlatformPackage($name, $version, $version);
            }
        }

        return new ArrayRepository($packages);
    }

    /**
     * @param mixed[] $composerLock
     *
     * @return array<string, string>
     */
    private function getEffectiveRequirements(array $composerLock, bool $dev): array
    {
        if (!$dev) {
            return $this->getEffectiveRanges($composerLock, ['platform'], ['packages']);
        }

        return $this->getEffectiveRanges($composerLock, ['platform', 'platform-dev'], ['packages', 'packages-dev']);
    }

    /**
     * @param mixed[]  $composerLock
     * @param string[] $rootKeys
     * @param string[] $packageKeys
     *
     * @return array<string, string>
     */
    private function getEffectiveRanges(array $composerLock, array $rootKeys, array $packageKeys): array
    {
        $requirements = [];
        $provided = [];

        foreach ($packageKeys as $packageKey) {
            foreach ($composerLock[$packageKey] ?? [] as $packageInfo) {
                foreach (array_merge($packageInfo['provide'] ?? [], $packageInfo['replace'] ?? []) as $name => $constraint) {
                    $provided[strtolower($name)] = $constraint;
                }

                foreach ($packageInfo['require'] ?? [] as $name => $constraint) {
                    if (PlatformRepository::isPlatformPackage($name)) {
                        $requirements[strtolower($name)][] = $constraint;
                    }
                }
            }
        }

        $requirements = array_diff_key($requirements, $provided);

        foreach ($rootKeys as $rootKey) {
            foreach ($composerLock[$rootKey] ?? [] as $name => $constraint) {
                if (isset($requirements[strtolower($name)])) {
                    $requirements[strtolower($name)][] = $constraint;
                }
            }
        }

        return array_map([$this, 'getEffectiveConstraint'], $requirements);
    }

    /**
     * @param string[] $constraints
     */
    private function getEffectiveConstraint(array $constraints): string
    {
        $parser = new VersionParser();
        $intervals = Intervals::get(MultiConstraint::create(array_map([$parser, 'parseConstraints'], $constraints)));
        $ranges = [];

        foreach ($intervals['numeric'] as $interval) {
            $range = [];

            if ($interval->getStart()->getVersion() !== Interval::fromZero()->getVersion()) {
                $range[] = $interval->getStart()->getOperator().$this->getPrettyVersion($interval->getStart()->getVersion());
            }

            if ($interval->getEnd()->getVersion() !== Interval::untilPositiveInfinity()->getVersion()) {
                $range[] = $interval->getEnd()->getOperator().$this->getPrettyVersion($interval->getEnd()->getVersion());
            }

            $ranges[] = $range ? implode(' ', $range) : '*';
        }

        if (!$ranges) {
            $ranges = $intervals['branches']['names'];
        }

        return $ranges ? implode(' || ', $ranges) : sprintf('conflicting (%d constraints)', count(array_unique($constraints)));
    }

    private function getPrettyVersion(string $version): string
    {
        $parts = explode('-', $version, 2);
        $numbers = explode('.', $parts[0]);

        while (count($numbers) > 2 && '0' === end($numbers)) {
            array_pop($numbers);
        }

        return implode('.', $numbers).(isset($parts[1]) && 'dev' !== $parts[1] ? '-'.$parts[1] : '');
    }

    private function loadPackages(string $path, bool $dev, bool $withPlatform, bool $allowMissingFiles): ArrayRepository
    {
        return $this->loadPackagesFromArray($this->loadLock($path, $allowMissingFiles), $dev, $withPlatform);
    }

    /**
     * @return mixed[]
     */
    private function loadLock(string $path, bool $allowMissingFiles): array
    {
        $contents = $this->getFileContents($path, $this->lockFiles[0], true)
            ?? $this->getFileContents($path, $this->lockFiles[1], true)
            ?? $this->getFileContents($path, $this->lockFiles[0], $allowMissingFiles)
            ?? '{}';

        if (!$this->picoLockParser->supports($contents)) {
            return $this->decode($contents, $path ?: self::COMPOSER.self::EXTENSION_LOCK);
        }

        $composerLock = $this->getFileContents($path, self::COMPOSER.self::EXTENSION_LOCK, true);

        // Both files describe the same packages, but composer.lock has more details, e.g. licenses
        if (null !== $composerLock && $this->picoLockParser->isInSync($contents, $composerLock)) {
            return $this->decode($composerLock, $path);
        }

        try {
            $lock = $this->picoLockParser->parse($contents);
        } catch (\RuntimeException $e) {
            throw new \RuntimeException(sprintf('Could not parse %s as pico.lock: %s', $path ?: self::PICO.self::EXTENSION_LOCK, $e->getMessage()));
        }

        return $lock + $this->getPlatformRequirements($path);
    }

    /**
     * Unlike composer.lock, pico.lock does not contain platform requirements of the root package.
     *
     * @return array<string, array<string, string>>
     */
    private function getPlatformRequirements(string $path): array
    {
        $manifest = $this->loadManifest($path);
        $requirements = [];

        foreach (['platform' => 'require', 'platform-dev' => 'require-dev'] as $lockKey => $key) {
            $requirements[$lockKey] = array_filter($manifest[$key] ?? [], [PlatformRepository::class, 'isPlatformPackage'], ARRAY_FILTER_USE_KEY);
        }

        return $requirements;
    }

    /**
     * @return mixed[]
     */
    private function loadManifest(string $path): array
    {
        $file = self::COMPOSER.self::EXTENSION_JSON;

        return $this->decode($this->getFileContents($path, $file, true) ?? '{}', $path ?: $file);
    }

    /**
     * @return string[]
     */
    private function getDirectPackages(string $path): array
    {
        $data = $this->loadManifest($path);

        $packages = [];

        foreach (['require', 'require-dev'] as $key) {
            foreach (array_keys($data[$key] ?? []) as $name) {
                /* @infection-ignore-all Equivalent mutant: the cast is only there for PHPStan, as strtolower() casts numeric keys anyway */
                $packages[] = strtolower((string) $name);
            }
        }

        return $packages;
    }

    /**
     * @return mixed[]
     */
    private function decode(string $contents, string $path): array
    {
        $data = \json_decode($contents, true);

        if (!is_array($data)) {
            throw new \RuntimeException(sprintf('Could not parse %s as JSON: %s', $path, json_last_error_msg()));
        }

        return $data;
    }

    private function getFileContents(string $path, string $file, bool $allowMissingFiles): ?string
    {
        $isManifest = self::COMPOSER.self::EXTENSION_JSON === $file;
        $path = $path ?: $file;
        $originalPath = $localPath = $path;

        if ($isManifest) {
            $localPath = $this->getJsonPath($localPath);
        }

        if (filter_var($localPath, FILTER_VALIDATE_URL, FILTER_FLAG_PATH_REQUIRED) || file_exists($localPath)) {
            $contents = @file_get_contents($localPath);

            if (false === $contents) {
                throw new \RuntimeException(sprintf('Could not read %s', $localPath));
            }

            return $contents;
        }

        if (false === strpos($originalPath, self::GIT_SEPARATOR)) {
            $path .= self::GIT_SEPARATOR.self::CURRENT_DIRECTORY.$file;
        }

        if ($isManifest) {
            $path = $this->getJsonPath($path);
        }

        $process = new ProcessExecutor();
        $output = '';

        if (0 !== $process->execute(sprintf('git show %s', ProcessExecutor::escape($path)), $output)) {
            if (!$allowMissingFiles) {
                throw new \RuntimeException(sprintf('Could not open file %s or find it in git as %s: %s', $originalPath, $path, trim($process->getErrorOutput())));
            }

            return null;
        }

        return $output;
    }

    private function getJsonPath(string $path): string
    {
        /* @infection-ignore-all Equivalent mutant: the cast is only there for PHPStan */
        $path = (string) preg_replace('{(^|[/\\\\:])pico\.lock$}', '$1composer.lock', $path);

        if (self::EXTENSION_LOCK === substr($path, -strlen(self::EXTENSION_LOCK))) {
            return substr($path, 0, -strlen(self::EXTENSION_LOCK)).self::EXTENSION_JSON;
        }

        return $path;
    }
}
