<?php

declare(strict_types=1);

namespace WyriHaximus\Tests\Makefiles\Composer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WyriHaximus\Makefiles\Composer\Installer\Base64FileInjector;
use WyriHaximus\Tests\Makefiles\TestCase;

use function dirname;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function preg_match;
use function proc_close;
use function proc_open;
use function str_replace;
use function stream_get_contents;

use const DIRECTORY_SEPARATOR;
use const PHP_BINARY;
use const PHP_OS_FAMILY;

final class StructArmedTest extends TestCase
{
    private const string CONFIG    = 'etc/qa/structarmed.php';
    private const string NO_CONFIG = 'no config';

    /** @return iterable<string, array{string}> */
    public static function provideMakefiles(): iterable
    {
        $rootPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;

        yield 'includes/PHP.mk' => [$rootPath . 'includes' . DIRECTORY_SEPARATOR . 'PHP.mk'];
        yield 'generated Makefile' => [$rootPath . 'Makefile'];
    }

    #[Test]
    #[DataProvider('provideMakefiles')]
    public function structArmedRunsWithTheProjectConfig(string $makefilePath): void
    {
        $makefile = file_get_contents($makefilePath);

        self::assertIsString($makefile);
        self::assertStringContainsString(
            'structarmed: ## Check the architecture (StructArmed) ##*ELCH*##^static-analysis^##' . "\n" .
            "\t\$(DOCKER_SHELL) vendor/bin/structarmed analyse --config=./etc/qa/structarmed.php --no-progress --no-cache\n",
            $makefile,
        );
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function provideProjects(): iterable
    {
        yield 'package without a config' => [self::NO_CONFIG, '["package","static-analysis"]', self::configFor('package')];
        yield 'project without a config' => [self::NO_CONFIG, '["project","static-analysis"]', self::configFor('project')];
        yield 'neither package nor project' => [self::NO_CONFIG, '["static-analysis"]', self::configFor('package')];
        yield 'package with a config' => ['custom', '["package","static-analysis"]', 'custom'];
        yield 'project with a config' => ['custom', '["project","static-analysis"]', 'custom'];
        yield 'package without static analysis' => [self::NO_CONFIG, '["package"]', self::NO_CONFIG];
        yield 'project without static analysis' => [self::NO_CONFIG, '["project"]', self::NO_CONFIG];
    }

    #[Test]
    #[DataProvider('provideProjects')]
    public function migrationCreatesTheConfigForThePackageOrProjectOnlyWhenNeeded(string $existingConfig, string $supportedFeatures, string $expectedConfig): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('Migrations run inside the Linux container.');
        }

        $root = $this->getTmpDir();
        mkdir($root . dirname(self::CONFIG), 0777, true);
        if ($existingConfig !== self::NO_CONFIG) {
            file_put_contents($root . self::CONFIG, $existingConfig);
        }

        $migrations = file_get_contents(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'PHP.Migrations.mk');
        self::assertIsString($migrations);

        $recipe = [];
        self::assertSame(1, preg_match('/^migrations-php-set-structarmed-create-config-if-not-exists:.*\n\t.* php -r \'(.+)\' \|\| true\)$/m', $migrations, $recipe));

        $code    = str_replace(['$$', 'supported-features(raw)'], ['$', $supportedFeatures], Base64FileInjector::inject($recipe[1]));
        $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process));

        self::assertSame('', $output);
        self::assertSame($expectedConfig, file_exists($root . self::CONFIG) ? file_get_contents($root . self::CONFIG) : self::NO_CONFIG);
    }

    private static function configFor(string $entryPoint): string
    {
        return <<<PHP
            <?php

            declare(strict_types=1);

            use WyriHaximus\StructArmed\StructArmedConfig;

            return StructArmedConfig::{$entryPoint}();

            PHP;
    }
}
