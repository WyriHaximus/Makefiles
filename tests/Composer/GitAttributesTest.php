<?php

declare(strict_types=1);

namespace WyriHaximus\Tests\Makefiles\Composer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WyriHaximus\Tests\Makefiles\TestCase;

use function copy;
use function dirname;
use function file_put_contents;
use function proc_close;
use function proc_open;
use function stream_get_contents;

use const DIRECTORY_SEPARATOR;

final class GitAttributesTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> */
    public static function provideFiles(): iterable
    {
        yield 'text with Windows line endings' => ['file.txt', "one\r\ntwo\r\n", "one\ntwo\n"];
        yield 'text with Unix line endings' => ['file.txt', "one\ntwo\n", "one\ntwo\n"];
        yield 'text without an extension' => ['LICENSE', "one\r\ntwo\r\n", "one\ntwo\n"];
        yield 'empty file' => ['.gitkeep', '', ''];

        foreach (['png', 'blp', 'db2', 'adt', 'tex', 'never-heard-of-it'] as $extension) {
            yield 'binary ' . $extension => ['file.' . $extension, "\x00\x01\r\n\x02\r\n\xFF", "\x00\x01\r\n\x02\r\n\xFF"];
        }
    }

    #[Test]
    #[DataProvider('provideFiles')]
    public function gitOnlyChangesLineEndingsInText(string $fileName, string $contents, string $expectedContents): void
    {
        $root = $this->getTmpDir();
        copy(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'etc' . DIRECTORY_SEPARATOR . 'base64' . DIRECTORY_SEPARATOR . 'DOTgitattributes', $root . '.gitattributes');
        file_put_contents($root . $fileName, $contents);

        self::git($root, ['init', '--quiet']);
        self::git($root, ['add', $fileName]);

        self::assertSame($expectedContents, self::git($root, ['cat-file', 'blob', ':' . $fileName]));
    }

    /** @param list<string> $arguments */
    private static function git(string $root, array $arguments): string
    {
        $process = proc_open(['git', ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process), (string) $errors);

        return (string) $output;
    }
}
