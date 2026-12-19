<?php

declare(strict_types=1);

namespace WyriHaximus\Tests\Makefiles\Composer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WyriHaximus\Tests\Makefiles\TestCase;

use function dirname;
use function file_get_contents;

use const DIRECTORY_SEPARATOR;

final class SyntaxPhpTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function provideMakefiles(): iterable
    {
        $rootPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;

        yield 'includes/PHP.mk' => [$rootPath . 'includes' . DIRECTORY_SEPARATOR . 'PHP.mk'];
        yield 'generated Makefile' => [$rootPath . 'Makefile'];
    }

    #[Test]
    #[DataProvider('provideMakefiles')]
    public function syntaxPhpSkipsVendorDirectoriesAtAnyDepth(string $makefilePath): void
    {
        $makefile = file_get_contents($makefilePath);

        self::assertIsString($makefile);
        self::assertStringContainsString(
            'syntax-php: ## Lint PHP syntax ##*ILH*##' . "\n" .
            "\t\$(DOCKER_RUN) sh -c 'find . -type d -name vendor -prune -o -type f -name \"*.php\" -print | vendor/bin/parallel-lint --stdin'\n",
            $makefile,
        );
    }
}
