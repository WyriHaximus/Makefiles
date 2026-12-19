<?php

declare(strict_types=1);

namespace WyriHaximus\Tests\Makefiles\Documentation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WyriHaximus\Tests\Makefiles\TestCase;

use function dirname;
use function file_get_contents;
use function file_put_contents;
use function is_dir;
use function mkdir;
use function preg_match;
use function proc_close;
use function proc_open;
use function readlink;
use function str_replace;
use function stream_get_contents;

use const DIRECTORY_SEPARATOR;
use const PHP_BINARY;
use const PHP_OS_FAMILY;

final class ValeVocabSymlinkMigrationTest extends TestCase
{
    private const string ACCEPT_TXT = 'etc/qa/vale/styles/config/vocabularies/WyriHaximus/accept.txt';
    private const string VALE_VOCAB = 'etc/qa/vale-vocab.txt';

    protected function setUp(): void
    {
        parent::setUp();

        if (PHP_OS_FAMILY !== 'Windows') {
            return;
        }

        self::markTestSkipped('Migrations run inside the Linux container.');
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function provideProjectFiles(): iterable
    {
        yield 'accept.txt missing' => [[self::VALE_VOCAB => "hydrators\n"]];
        yield 'accept.txt is a stale regular file' => [[self::VALE_VOCAB => "hydrators\n", self::ACCEPT_TXT => "stale\n"]];
        yield 'accept.txt is an empty regular file' => [[self::VALE_VOCAB => "hydrators\n", self::ACCEPT_TXT => '']];
    }

    /**
     * Vale reads the synced `etc/qa/vale-vocab.txt` through the `accept.txt` symlink, so the migration replaces a
     * regular file that older repositories left there.
     *
     * @param array<string, string> $projectFiles
     */
    #[Test]
    #[DataProvider('provideProjectFiles')]
    public function migrationPointsAcceptTxtAtTheSyncedValeVocab(array $projectFiles): void
    {
        $root = $this->getTmpDir();
        foreach ($projectFiles as $path => $contents) {
            if (! is_dir(dirname($root . $path))) {
                mkdir(dirname($root . $path), 0777, true);
            }

            file_put_contents($root . $path, $contents);
        }

        $docsMigrations = file_get_contents(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'Docs.Migrations.mk');
        self::assertIsString($docsMigrations);

        $recipe  = [];
        $matched = preg_match('/^migrations-docs-create-vale-vocab-symlink-if-not-exists:.*\n\t.* php -r \'(.+)\' \|\| true\)$/m', $docsMigrations, $recipe);
        self::assertSame(1, $matched);

        $process = proc_open([PHP_BINARY, '-r', str_replace('$$', '$', $recipe[1])], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process));

        self::assertSame('', $output);
        self::assertSame('../../../../../vale-vocab.txt', readlink($root . self::ACCEPT_TXT));
        self::assertSame("hydrators\n", file_get_contents($root . self::ACCEPT_TXT));
    }
}
