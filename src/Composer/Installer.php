<?php

declare(strict_types=1);

namespace WyriHaximus\Makefiles\Composer;

use Composer\Composer;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\IO\IOInterface;
use Composer\Plugin\PluginInterface;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use WyriHaximus\Makefiles\Composer\Installer\MakefileGenerationContext;
use WyriHaximus\Makefiles\Composer\Installer\MakefileGenerator;
use WyriHaximus\Makefiles\Composer\Installer\Requirements;
use WyriHaximus\Makefiles\Composer\Installer\RequirementsCollector;
use WyriHaximus\Makefiles\Composer\Installer\SupportedFeaturesResolver;

use function array_key_exists;
use function dirname;
use function file_get_contents;
use function is_array;
use function is_file;
use function is_readable;
use function is_string;
use function json_decode;

use const DIRECTORY_SEPARATOR;
use const PHP_INT_MIN;

final class Installer implements PluginInterface, EventSubscriberInterface
{
    /** @return array<string, array{0: string, 1: int}> */
    public static function getSubscribedEvents(): array
    {
        return [ScriptEvents::PRE_AUTOLOAD_DUMP => ['findEventListeners', PHP_INT_MIN]];
    }

    public function activate(Composer $composer, IOInterface $io): void
    {
        // does nothing, see getSubscribedEvents() instead.
    }

    public function deactivate(Composer $composer, IOInterface $io): void
    {
        // does nothing, see getSubscribedEvents() instead.
    }

    public function uninstall(Composer $composer, IOInterface $io): void
    {
        // does nothing, see getSubscribedEvents() instead.
    }

    /**
     * @api public
     * Called before every dump autoload, generates a fresh PHP class.
     */
    public static function findEventListeners(Event $event): void
    {
        $composer         = $event->getComposer();
        $requirements     = RequirementsCollector::collect($composer);
        $vendorDir        = $composer->getConfig()->get('vendor-dir');
        $rootPackagePath  = self::rootPackagePathFromVendorDir($vendorDir);
        $composerJsonPath = self::composerJsonPathForRootPackage($rootPackagePath);
        if (! is_file($composerJsonPath) || ! is_readable($composerJsonPath)) {
            return;
        }

        self::generateMakefileFromComposerJson(
            $event,
            $rootPackagePath,
            $composerJsonPath,
            $requirements,
        );
    }

    /**
     * @param non-empty-string $rootPackagePath
     * @param non-empty-string $composerJsonPath
     */
    private static function generateMakefileFromComposerJson(
        Event $event,
        string $rootPackagePath,
        string $composerJsonPath,
        Requirements $requirements,
    ): void {
        $jsonRaw = file_get_contents($composerJsonPath);
        $jsonRaw = is_string($jsonRaw) ? $jsonRaw : '';

        $json = json_decode($jsonRaw, true);
        if (! is_array($json)) {
            return;
        }

        $supportedFeatures = SupportedFeaturesResolver::resolve($json, $requirements, $rootPackagePath);
        $selfRoot          = null;

        if (array_key_exists('name', $json) && $json['name'] === 'wyrihaximus/makefiles') {
            $selfRoot = true;
        } elseif (
            array_key_exists('require-dev', $json)
            && is_array($json['require-dev'])
            && array_key_exists('wyrihaximus/makefiles', $json['require-dev'])
        ) {
            $selfRoot = false;
        }

        if ($selfRoot === null) {
            return;
        }

        $referenceRoot = $rootPackagePath . ($selfRoot ? '' : 'vendor' . DIRECTORY_SEPARATOR . 'wyrihaximus' . DIRECTORY_SEPARATOR . 'makefiles' . DIRECTORY_SEPARATOR);

        MakefileGenerator::generate(new MakefileGenerationContext(
            $event->getIO(),
            $rootPackagePath,
            $referenceRoot,
            $requirements,
            $supportedFeatures,
        ));
    }

    /** @return non-empty-string */
    private static function rootPackagePathFromVendorDir(string $vendorDir): string
    {
        return dirname($vendorDir) . DIRECTORY_SEPARATOR;
    }

    private static function composerJsonPathForRootPackage(string $rootPackagePath): string
    {
        return $rootPackagePath . 'composer.json';
    }
}
