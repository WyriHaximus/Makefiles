<?php

declare(strict_types=1);

namespace WyriHaximus\Tests\Makefiles\Documentation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WyriHaximus\Tests\Makefiles\TestCase;

use function dirname;
use function explode;
use function file_put_contents;
use function is_dir;
use function mkdir;
use function preg_match;
use function proc_close;
use function proc_open;
use function sort;
use function stream_get_contents;

use const PHP_OS_FAMILY;

final class ValeSourceExcludePatternsTest extends TestCase
{
    private const array PROJECT_FILES = [
        'src/Client.php',
        'src/DataSets/Basic.yaml',
        'src/DataSets/Nested/WebHooks.yml',
        'tests/ClientTest.php',
        'tests/Fixtures/spec.json5',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (PHP_OS_FAMILY !== 'Windows') {
            return;
        }

        self::markTestSkipped('GNU make runs inside the Linux container.');
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function provideExcludePatterns(): iterable
    {
        yield 'nothing excluded' => ['', self::PROJECT_FILES];
        yield 'data set directory' => ['src/DataSets/%', ['src/Client.php', 'tests/ClientTest.php', 'tests/Fixtures/spec.json5']];
        yield 'several patterns' => ['src/DataSets/% %.json5', ['src/Client.php', 'tests/ClientTest.php']];
        yield 'extension only' => ['%.yaml', ['src/Client.php', 'src/DataSets/Nested/WebHooks.yml', 'tests/ClientTest.php', 'tests/Fixtures/spec.json5']];
        yield 'pattern matching nothing' => ['examples/%', self::PROJECT_FILES];
    }

    /**
     * Vale reads whole YAML and JSON5 files as Markdown, so data fixtures such as OpenAPI specs trip prose rules. A
     * repository's `etc/Makefile`, inlined before `includes/Documentation.QA.mk`, sets `DOC_SRC_EXCLUDE_PATTERNS`
     * to keep them out of `documentation-vale`.
     *
     * @param list<string> $expectedFiles
     */
    #[Test]
    #[DataProvider('provideExcludePatterns')]
    public function valeSkipsSourceFilesMatchingTheExcludePatterns(string $excludePatterns, array $expectedFiles): void
    {
        $root = $this->getTmpDir();
        foreach (self::PROJECT_FILES as $path) {
            if (! is_dir(dirname($root . $path))) {
                mkdir(dirname($root . $path), 0777, true);
            }

            file_put_contents($root . $path, '');
        }

        $process = proc_open([
            'make',
            '--no-print-directory',
            '--dry-run',
            '--eval',
            'DOC_SRC_EXCLUDE_PATTERNS := ' . $excludePatterns,
            '--file',
            dirname(__DIR__, 2) . '/includes/Documentation.QA.mk',
            'documentation-vale',
        ], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process), $errors);

        $files = [];
        self::assertSame(1, preg_match('/vale --config etc\/qa\/vale\.ini --no-global +(.+?) 2>&1/', $output, $files), $output);
        $files = explode(' ', $files[1]);
        sort($files);

        self::assertSame($expectedFiles, $files);
    }
}
