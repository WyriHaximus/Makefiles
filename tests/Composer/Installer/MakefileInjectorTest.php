<?php

declare(strict_types=1);

namespace WyriHaximus\Tests\Makefiles\Composer\Installer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use WyriHaximus\Makefiles\Composer\Installer\Base64FileInjector;
use WyriHaximus\Makefiles\Composer\Installer\DockerEnvironmentInjector;
use WyriHaximus\Makefiles\Composer\Installer\HelpInjector;
use WyriHaximus\Makefiles\Composer\Installer\LowestVersionInjector;
use WyriHaximus\Makefiles\Composer\Installer\RequirementConditionalInjector;
use WyriHaximus\Makefiles\Composer\Installer\Requirements;
use WyriHaximus\Makefiles\Composer\Installer\SupportedFeatureConditionalInjector;
use WyriHaximus\Makefiles\Composer\Installer\SupportedFeaturesInjector;
use WyriHaximus\Makefiles\Composer\Installer\SupportedFeaturesResolver;
use WyriHaximus\Makefiles\Composer\SupportedFeatures;
use WyriHaximus\Tests\Makefiles\Composer\Installer\TestUtilities\ProjectSandbox;
use WyriHaximus\Tests\Makefiles\TestCase;

use function array_merge;
use function base64_encode;
use function chmod;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function rmdir;
use function unlink;

final class MakefileInjectorTest extends TestCase
{
    private const string LOWEST_VERSION_TEMPLATE = 'PHP_VERSION=lowest_cleaned_version_in_tree_from_file("composer.json", "config.platform.php")';

    /** @return iterable<string, array{string, list<string>, string}> */
    public static function provideRequirementConditionalCases(): iterable
    {
        yield 'requirement present' => [
            'NEEDS_DOCKER_SOCKET=when_in_requirements(["testcontainers/testcontainers"], TRUE, FALSE)',
            ['testcontainers/testcontainers', 'php'],
            'NEEDS_DOCKER_SOCKET=TRUE',
        ];

        yield 'requirement absent' => [
            'NEEDS_DOCKER_SOCKET=when_in_requirements(["testcontainers/testcontainers"], TRUE, FALSE)',
            ['php'],
            'NEEDS_DOCKER_SOCKET=FALSE',
        ];

        yield 'conditional assignment operator' => [
            'OTEL_PHP_FIBERS_ENABLED?=when_in_requirements(["ext-parallel"], false, true)',
            ['php'],
            'OTEL_PHP_FIBERS_ENABLED?=true',
        ];

        yield 'invalid json list' => [
            'NEEDS_DOCKER_SOCKET=when_in_requirements([broken], TRUE, FALSE)',
            ['php'],
            'NEEDS_DOCKER_SOCKET=FALSE',
        ];

        yield 'integer keyed json list' => [
            'NEEDS_DOCKER_SOCKET=when_in_requirements([1,"testcontainers/testcontainers"], TRUE, FALSE)',
            ['testcontainers/testcontainers'],
            'NEEDS_DOCKER_SOCKET=TRUE',
        ];
    }

    /** @return iterable<string, array{string, array<string, bool>, string}> */
    public static function provideSupportedFeatureConditionalCases(): iterable
    {
        yield 'feature enabled omits otel silencing' => [
            'OPS when_supported_feature("opentelemetry-instrumentation", "", -e OTEL_PHP_DISABLED_INSTRUMENTATIONS="all")',
            array_merge(SupportedFeatures::DEFAULTS, [SupportedFeatures::FEATURE_OPENTELEMETRY_INSTRUMENTATION => true]),
            'OPS ',
        ];

        yield 'feature disabled keeps otel silencing' => [
            'OPS when_supported_feature("opentelemetry-instrumentation", "", -e OTEL_PHP_DISABLED_INSTRUMENTATIONS="all")',
            SupportedFeatures::DEFAULTS,
            'OPS -e OTEL_PHP_DISABLED_INSTRUMENTATIONS="all"',
        ];

        yield 'unknown feature uses whenFalse branch' => [
            'OPS when_supported_feature("unknown-feature", enabled, disabled)',
            SupportedFeatures::DEFAULTS,
            'OPS disabled',
        ];

        yield 'quoted whenFalse branch strips quotes' => [
            'OPS when_supported_feature("unknown-feature", "enabled", "disabled")',
            SupportedFeatures::DEFAULTS,
            'OPS disabled',
        ];

        yield 'quoted whenTrue branch strips quotes' => [
            'OPS when_supported_feature("opentelemetry-instrumentation", "enabled", "disabled")',
            array_merge(SupportedFeatures::DEFAULTS, [SupportedFeatures::FEATURE_OPENTELEMETRY_INSTRUMENTATION => true]),
            'OPS enabled',
        ];

        yield 'empty quoted whenTrue branch' => [
            'OPS when_supported_feature("opentelemetry-instrumentation", "", -e OTEL)',
            array_merge(SupportedFeatures::DEFAULTS, [SupportedFeatures::FEATURE_OPENTELEMETRY_INSTRUMENTATION => true]),
            'OPS ',
        ];

        yield 'trim and quoted whenTrue preserves inner spaces' => [
            'OPS when_supported_feature("opentelemetry-instrumentation", "  inner  ", disabled)',
            array_merge(SupportedFeatures::DEFAULTS, [SupportedFeatures::FEATURE_OPENTELEMETRY_INSTRUMENTATION => true]),
            'OPS   inner  ',
        ];

        yield 'whenFalse branch trims whitespace' => [
            'OPS when_supported_feature("unknown-feature", enabled,   disabled   )',
            SupportedFeatures::DEFAULTS,
            'OPS disabled',
        ];

        yield 'quoted empty whenFalse branch' => [
            'OPS when_supported_feature("unknown-feature", enabled, "")',
            SupportedFeatures::DEFAULTS,
            'OPS ',
        ];
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideDockerEnvironmentCases(): iterable
    {
        yield 'forwards marked environment variables to only the annotated target' => [
            <<<'MAKEFILE'
needs-token: ## Needs token ##*I*##%GITHUB_TOKEN%##
	$(DOCKER_RUN) command
unmarked: ## No token ##*I*##
	$(DOCKER_RUN) command
MAKEFILE,
            <<<'MAKEFILE'
needs-token: ## Needs token ##*I*##%GITHUB_TOKEN%##
	$(subst docker run,docker run -e GITHUB_TOKEN,$(DOCKER_RUN)) command
unmarked: ## No token ##*I*##
	$(DOCKER_RUN) command
MAKEFILE,
        ];

        yield 'forwards multiple marked environment variables' => [
            "needs-tokens: ## Needs tokens ##*I*##%GITHUB_TOKEN|RELEASE_TOKEN%##\n\t\$(DOCKER_RUN) command\n",
            "needs-tokens: ## Needs tokens ##*I*##%GITHUB_TOKEN|RELEASE_TOKEN%##\n"
            . "\t\$(subst docker run,docker run -e GITHUB_TOKEN -e RELEASE_TOKEN,\$(DOCKER_RUN)) command\n",
        ];

        yield 'preserves forwarding across comments and multiple recipes' => [
            "needs-token: ## Needs token ##*I*##%GITHUB_TOKEN%##\n# comment: keep forwarding\n\n"
            . "\t\$(DOCKER_RUN) first\n\t\$(DOCKER_RUN) second\n",
            "needs-token: ## Needs token ##*I*##%GITHUB_TOKEN%##\n# comment: keep forwarding\n\n"
            . "\t\$(subst docker run,docker run -e GITHUB_TOKEN,\$(DOCKER_RUN)) first\n"
            . "\t\$(subst docker run,docker run -e GITHUB_TOKEN,\$(DOCKER_RUN)) second\n",
        ];

        yield 'does not preserve forwarding for assignments containing conditional keywords' => [
            "needs-token: ## Needs token ##*I*##%GITHUB_TOKEN%##\nVALUE = ifdef feature\n\t\$(DOCKER_RUN) command\n",
            "needs-token: ## Needs token ##*I*##%GITHUB_TOKEN%##\nVALUE = ifdef feature\n\t\$(DOCKER_RUN) command\n",
        ];

        yield 'forwards environment variables for standalone targets' => [
            "info-host: ## Show host info ##%DISPLAY|EDITOR|HOSTTYPE|NAME|TERM%##\n\t\$(DOCKER_RUN) command\n",
            "info-host: ## Show host info ##%DISPLAY|EDITOR|HOSTTYPE|NAME|TERM%##\n"
            . "\t\$(subst docker run,docker run -e DISPLAY -e EDITOR -e HOSTTYPE -e NAME -e TERM,\$(DOCKER_RUN)) command\n",
        ];

        yield 'keeps supporting adjacent environment variable markers' => [
            "needs-tokens: ## Needs tokens ##*I*##%GITHUB_TOKEN%%RELEASE_TOKEN%##\n\t\$(DOCKER_RUN) command\n",
            "needs-tokens: ## Needs tokens ##*I*##%GITHUB_TOKEN%%RELEASE_TOKEN%##\n"
            . "\t\$(subst docker run,docker run -e GITHUB_TOKEN -e RELEASE_TOKEN,\$(DOCKER_RUN)) command\n",
        ];

        yield 'leaves unmarked targets unchanged' => [
            "unmarked: ## No token ##*I*##\n\t\$(DOCKER_RUN) command\n",
            "unmarked: ## No token ##*I*##\n\t\$(DOCKER_RUN) command\n",
        ];

        yield 'does not leak into non-target make content' => [
            "needs-token: ## Needs token ##*I*##%GITHUB_TOKEN%##\n\t\$(DOCKER_RUN) command\ndefine command\n\t\$(DOCKER_RUN) command\nendef\n",
            "needs-token: ## Needs token ##*I*##%GITHUB_TOKEN%##\n\t\$(subst docker run,docker run -e GITHUB_TOKEN,\$(DOCKER_RUN)) command\ndefine command\n\t\$(DOCKER_RUN) command\nendef\n",
        ];
    }

    /** @return iterable<string, array{bool, string, string}> */
    public static function provideLowestVersionCases(): iterable
    {
        yield 'major minor from json tree' => [true, '{"config":{"platform":{"php":"8.4.13"}}}', 'PHP_VERSION="8.4"'];
        yield 'four part version string' => [true, '{"config":{"platform":{"php":"1.2.3.4"}}}', 'PHP_VERSION="1.2"'];
        yield 'five part version string' => [true, '{"config":{"platform":{"php":"8.4.13.99"}}}', 'PHP_VERSION="8.4"'];
        yield 'missing file' => [false, '', 'PHP_VERSION="0.0"'];
        yield 'missing tree segment' => [true, '{"config":{}}', 'PHP_VERSION="0.0"'];
        yield 'numeric leaf value' => [true, '{"config":{"platform":{"php":80413}}}', 'PHP_VERSION="80413.0"'];
        yield 'non-scalar leaf' => [true, '{"config":{"platform":{"php":[]}}}', 'PHP_VERSION="0.0"'];
    }

    /** @return iterable<string, array{string, string, list<string>, list<string>}> */
    public static function provideHelpCases(): iterable
    {
        yield 'builds main migrations and contrib help lists' => [
            <<<'MAKEFILE'
help(main)
help(migrations)
help(contrib)
alpha: ## Alpha task ####
migrations-docs-fix: ## Migration task ####
beta: ## Beta contrib ##*E*##
hidden: ## Hidden ##U##
MAKEFILE,
            '.',
            [
                '@printf "\033[33mUsage:\033[0m\n"',
                '@printf "  make [target]\n"',
                '@printf "\n"',
                '@printf "\033[33mTargets:\033[0m\n"',
                '@printf "  \033[32m%-32s\033[0m %s\n" \'alpha\' \'Alpha task\'',
                '@printf "  \033[32m%-32s\033[0m %s\n" \'beta\' \'Beta contrib\'',
                '@printf "  \033[32m%-32s\033[0m %s\n" \'migrations-docs-fix\' \'Migration task\'',
                '@printf "%s\n" \' ._ _    o    _    ._    _.   _|_   o    _    ._     _\'',
                '@printf "%s\n" \'  _    _    ._    _|_   ._   o   |_\'',
            ],
            ["'hidden: ## Hidden", 'help(main)', '| awk', '@printf "\033[33mUsage:\033[0m\n  make [target]'],
        ];

        yield 'builds main help with package banner' => [
            "help(main)\nalpha: ## Alpha task ####\n",
            '{"name":"vendor/package"}',
            [
                '@printf "%s\n" \'       _    ._     _|    _    ._    /   ._     _.    _   |     _.    _     _\'',
                '@printf "\033[33mUsage:\033[0m\n"',
                '@printf "  \033[32m%-32s\033[0m %s\n" \'alpha\' \'Alpha task\'',
            ],
            ['help(main)'],
        ];

        yield 'builds migrations help with command banner' => [
            "help(migrations)\nmigrations-docs-fix: ## Migration task ####\n",
            '.',
            [
                '@printf "%s\n" \' ._ _    o    _    ._    _.   _|_   o    _    ._     _\'',
                '@printf "\033[33mUsage:\033[0m\n"',
                '@printf "  \033[32m%-32s\033[0m %s\n" \'migrations-docs-fix\' \'Migration task\'',
            ],
            ['help(migrations)'],
        ];

        yield 'skips malformed help lines' => [
            "broken-line-without-proper-format\nvalid: ## Valid ####\nhelp(main)\n",
            '.',
            ['@printf "  \033[32m%-32s\033[0m %s\n" \'valid\' \'Valid\'', '@printf "\033[33mUsage:\033[0m\n"'],
            ["'broken-line", 'help(main)', '| awk', "valid: ## Valid\\n"],
        ];
    }

    /** @return iterable<string, array{string, bool}> */
    public static function provideBase64Cases(): iterable
    {
        yield 'known placeholder' => ['before base64(LICENSE) after', true];
        yield 'unknown placeholder' => ['no placeholders here', false];
    }

    /** @return iterable<string, array{array<string, mixed>, Requirements, string, array<string, bool>}> */
    public static function provideSupportedFeaturesResolverCases(): iterable
    {
        yield 'defaults without overrides' => [[], new Requirements([], []), '.', SupportedFeatures::DEFAULTS];
        yield 'ext-parallel' => [
            [],
            new Requirements([], ['ext-parallel']),
            '.',
            array_merge(SupportedFeatures::DEFAULTS, [
                SupportedFeatures::FEATURE_MACOS => false,
                SupportedFeatures::FEATURE_WINDOWS => false,
                SupportedFeatures::FEATURE_ZTS => true,
            ]),
        ];

        yield 'ext-pcntl' => [
            [],
            new Requirements([], ['ext-pcntl']),
            '.',
            array_merge(SupportedFeatures::DEFAULTS, [
                SupportedFeatures::FEATURE_MACOS => false,
                SupportedFeatures::FEATURE_WINDOWS => false,
            ]),
        ];

        yield 'php requirement without ext-pcntl keeps defaults' => [
            [],
            new Requirements([], ['php']),
            '.',
            SupportedFeatures::DEFAULTS,
        ];

        yield 'ext-pcntl with other packages' => [
            [],
            new Requirements([], ['php', 'ext-pcntl']),
            '.',
            array_merge(SupportedFeatures::DEFAULTS, [
                SupportedFeatures::FEATURE_MACOS => false,
                SupportedFeatures::FEATURE_WINDOWS => false,
            ]),
        ];

        yield 'ext-parallel and ext-pcntl' => [
            [],
            new Requirements([], ['ext-parallel', 'ext-pcntl']),
            '.',
            array_merge(SupportedFeatures::DEFAULTS, [
                SupportedFeatures::FEATURE_MACOS => false,
                SupportedFeatures::FEATURE_WINDOWS => false,
                SupportedFeatures::FEATURE_ZTS => true,
            ]),
        ];

        yield 'macOS on request' => [
            [
                'extra' => [
                    'wyrihaximus' => [
                        'supported-features' => [SupportedFeatures::FEATURE_MACOS => true],
                    ],
                ],
            ],
            new Requirements([], []),
            '.',
            array_merge(SupportedFeatures::DEFAULTS, [SupportedFeatures::FEATURE_MACOS => true]),
        ];

        yield 'unknown feature before valid override' => [
            [
                'extra' => [
                    'wyrihaximus' => [
                        'supported-features' => [
                            'unknown-feature' => true,
                            SupportedFeatures::FEATURE_UNIT_TESTS => false,
                        ],
                    ],
                ],
            ],
            new Requirements([], []),
            '.',
            array_merge(SupportedFeatures::DEFAULTS, [SupportedFeatures::FEATURE_UNIT_TESTS => false]),
        ];

        yield 'non-bool before valid override' => [
            [
                'extra' => [
                    'wyrihaximus' => [
                        'supported-features' => [
                            SupportedFeatures::FEATURE_ZTS => 'not-a-bool',
                            SupportedFeatures::FEATURE_UNIT_TESTS => false,
                        ],
                    ],
                ],
            ],
            new Requirements([], []),
            '.',
            array_merge(SupportedFeatures::DEFAULTS, [SupportedFeatures::FEATURE_UNIT_TESTS => false]),
        ];

        yield 'extra overrides' => [
            [
                'extra' => [
                    'wyrihaximus' => [
                        'supported-features' => [
                            SupportedFeatures::FEATURE_UNIT_TESTS => false,
                            'unknown-feature' => true,
                            SupportedFeatures::FEATURE_ZTS => 'not-a-bool',
                        ],
                    ],
                ],
            ],
            new Requirements([], []),
            '.',
            array_merge(SupportedFeatures::DEFAULTS, [SupportedFeatures::FEATURE_UNIT_TESTS => false]),
        ];

        yield 'opentelemetry instrumentation package auto-detect' => [
            [
                'autoload' => [
                    'files' => ['src/_register.php'],
                ],
            ],
            new Requirements(['ext-opentelemetry'], ['ext-opentelemetry']),
            '.',
            array_merge(SupportedFeatures::DEFAULTS, [SupportedFeatures::FEATURE_OPENTELEMETRY_INSTRUMENTATION => true]),
        ];

        yield 'ext-opentelemetry without register file' => [
            [
                'autoload' => [
                    'files' => ['src/bootstrap.php'],
                ],
            ],
            new Requirements(['ext-opentelemetry'], ['ext-opentelemetry']),
            '.',
            SupportedFeatures::DEFAULTS,
        ];

        yield 'ext-opentelemetry without autoload' => [
            [],
            new Requirements(['ext-opentelemetry'], ['ext-opentelemetry']),
            '.',
            SupportedFeatures::DEFAULTS,
        ];

        yield 'ext-opentelemetry without autoload files' => [
            [
                'autoload' => [
                    'psr-4' => ['App\\' => 'src/'],
                ],
            ],
            new Requirements(['ext-opentelemetry'], ['ext-opentelemetry']),
            '.',
            SupportedFeatures::DEFAULTS,
        ];

        yield 'ext-opentelemetry with non-string autoload file' => [
            [
                'autoload' => [
                    'files' => [123],
                ],
            ],
            new Requirements(['ext-opentelemetry'], ['ext-opentelemetry']),
            '.',
            SupportedFeatures::DEFAULTS,
        ];

        yield 'ext-opentelemetry with non-string before register file' => [
            [
                'autoload' => [
                    'files' => [123, 'src/_register.php'],
                ],
            ],
            new Requirements(['ext-opentelemetry'], ['ext-opentelemetry']),
            '.',
            array_merge(SupportedFeatures::DEFAULTS, [SupportedFeatures::FEATURE_OPENTELEMETRY_INSTRUMENTATION => true]),
        ];

        yield 'register file with ext-opentelemetry only in dev' => [
            [
                'autoload' => [
                    'files' => ['src/_register.php'],
                ],
            ],
            new Requirements(['ext-opentelemetry'], []),
            '.',
            SupportedFeatures::DEFAULTS,
        ];

        yield 'opentelemetry instrumentation manual override off' => [
            [
                'autoload' => [
                    'files' => ['src/_register.php'],
                ],
                'extra' => [
                    'wyrihaximus' => [
                        'supported-features' => [SupportedFeatures::FEATURE_OPENTELEMETRY_INSTRUMENTATION => false],
                    ],
                ],
            ],
            new Requirements(['ext-opentelemetry'], ['ext-opentelemetry']),
            '.',
            SupportedFeatures::DEFAULTS,
        ];

        yield 'type project sets project feature' => [
            ['type' => 'project'],
            new Requirements([], []),
            '.',
            array_merge(SupportedFeatures::DEFAULTS, [
                SupportedFeatures::FEATURE_PROJECT => true,
                SupportedFeatures::FEATURE_PACKAGE => false,
            ]),
        ];

        yield 'type project overrides package default' => [
            ['type' => 'project', 'license' => 'MIT'],
            new Requirements([], []),
            '.',
            array_merge(SupportedFeatures::DEFAULTS, [
                SupportedFeatures::FEATURE_PROJECT => true,
                SupportedFeatures::FEATURE_PACKAGE => false,
            ]),
        ];

        yield 'manual override can enable package for project' => [
            [
                'type' => 'project',
                'extra' => [
                    'wyrihaximus' => [
                        'supported-features' => [SupportedFeatures::FEATURE_PACKAGE => true],
                    ],
                ],
            ],
            new Requirements([], []),
            '.',
            array_merge(SupportedFeatures::DEFAULTS, [
                SupportedFeatures::FEATURE_PROJECT => true,
                SupportedFeatures::FEATURE_PACKAGE => true,
            ]),
        ];
    }

    #[Test]
    public function supportedFeaturesResolveDetectsProjectByWorkflow(): void
    {
        $root = $this->getTmpDir() . 'workflow-project/';
        mkdir($root . '.github/workflows', 0755, true);
        file_put_contents($root . '.github/workflows/ci.yaml', 'uses: WyriHaximus/github-workflows/.github/workflows/project.yaml');

        $result = SupportedFeaturesResolver::resolve([], new Requirements([], []), $root);
        self::assertTrue($result[SupportedFeatures::FEATURE_PROJECT]);
        self::assertFalse($result[SupportedFeatures::FEATURE_PACKAGE]);
    }

    #[Test]
    public function supportedFeaturesResolveDetectsPackageByWorkflow(): void
    {
        $root = $this->getTmpDir() . 'workflow-package/';
        mkdir($root . '.github/workflows', 0755, true);
        file_put_contents($root . '.github/workflows/ci.yaml', 'uses: WyriHaximus/github-workflows/.github/workflows/package.yaml');

        $result = SupportedFeaturesResolver::resolve([], new Requirements([], []), $root);
        self::assertFalse($result[SupportedFeatures::FEATURE_PROJECT]);
        self::assertTrue($result[SupportedFeatures::FEATURE_PACKAGE]);
    }

    #[Test]
    public function supportedFeaturesResolveDetectsPackageByWorkflowWithLicense(): void
    {
        $root = $this->getTmpDir() . 'workflow-package-license/';
        mkdir($root . '.github/workflows', 0755, true);
        file_put_contents($root . '.github/workflows/ci.yaml', 'uses: WyriHaximus/github-workflows/.github/workflows/package.yaml');

        $result = SupportedFeaturesResolver::resolve(['license' => 'MIT'], new Requirements([], []), $root);
        self::assertFalse($result[SupportedFeatures::FEATURE_PROJECT]);
        self::assertTrue($result[SupportedFeatures::FEATURE_PACKAGE]);
    }

    #[Test]
    public function supportedFeaturesResolveProjectWorkflowOverridesLicense(): void
    {
        $root = $this->getTmpDir() . 'workflow-project-license/';
        mkdir($root . '.github/workflows', 0755, true);
        file_put_contents($root . '.github/workflows/ci.yaml', 'uses: WyriHaximus/github-workflows/.github/workflows/project.yaml');

        $result = SupportedFeaturesResolver::resolve(['license' => 'MIT'], new Requirements([], []), $root);
        self::assertTrue($result[SupportedFeatures::FEATURE_PROJECT]);
        self::assertFalse($result[SupportedFeatures::FEATURE_PACKAGE]);
    }

    #[Test]
    public function supportedFeaturesResolveWithNoWorkflowKeepsDefaults(): void
    {
        $root = $this->getTmpDir() . 'no-workflow/';
        mkdir($root);

        $result = SupportedFeaturesResolver::resolve([], new Requirements([], []), $root);
        self::assertFalse($result[SupportedFeatures::FEATURE_PROJECT]);
        self::assertTrue($result[SupportedFeatures::FEATURE_PACKAGE]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideSupportedFeatureNormalizeValueCases(): iterable
    {
        yield 'empty string' => ['', ''];
        yield 'lone double quote character' => ['"', '"'];
        yield 'empty quoted literal' => ['""', ''];
        yield 'single quoted character' => ['"x"', 'x'];
        yield 'quoted two character inner' => ['"ab"', 'ab'];
        yield 'unquoted passthrough' => ['plain', 'plain'];
        yield 'single character without quotes' => ['x', 'x'];
        yield 'trim surrounding whitespace' => ['  spaced  ', 'spaced'];
    }

    #[Test]
    #[DataProvider('provideSupportedFeatureNormalizeValueCases')]
    public function supportedFeatureConditionalNormalizeValue(string $input, string $expected): void
    {
        $method = new ReflectionMethod(SupportedFeatureConditionalInjector::class, 'normalizeValue');
        self::assertSame($expected, $method->invoke(null, $input));
    }

    #[Test]
    public function supportedFeatureValueTooShortForQuoteStrippingUsesStrictLessThanTwo(): void
    {
        $method = new ReflectionMethod(SupportedFeatureConditionalInjector::class, 'valueTooShortForQuoteStripping');
        self::assertTrue($method->invoke(null, 'x'));
        self::assertFalse($method->invoke(null, '""'));
    }

    /** @param list<string> $requirements */
    #[Test]
    #[DataProvider('provideRequirementConditionalCases')]
    public function requirementConditionalInject(string $template, array $requirements, string $expected): void
    {
        self::assertSame($expected, RequirementConditionalInjector::inject($template, $requirements));
    }

    /** @param array<string, bool> $supportedFeatures */
    #[Test]
    #[DataProvider('provideSupportedFeatureConditionalCases')]
    public function supportedFeatureConditionalInject(string $template, array $supportedFeatures, string $expected): void
    {
        self::assertSame($expected, SupportedFeatureConditionalInjector::inject($template, $supportedFeatures));
    }

    #[Test]
    #[DataProvider('provideDockerEnvironmentCases')]
    public function dockerEnvironmentInject(string $template, string $expected): void
    {
        self::assertSame($expected, DockerEnvironmentInjector::inject($template));
    }

    #[Test]
    public function getValueFromTreeReturnsZeroForNonScalarLeaf(): void
    {
        $method = new ReflectionMethod(LowestVersionInjector::class, 'getValueFromTree');
        self::assertSame(
            '0',
            $method->invoke(null, ['config' => ['platform' => ['php' => []]]], ['config', 'platform', 'php']),
        );
    }

    #[Test]
    public function cleanVersionToMajorMinorKeepsMajorAndMinorOnly(): void
    {
        self::assertSame(3, new ReflectionClass(LowestVersionInjector::class)->getConstant('VERSION_PARTS_LIMIT'));

        $method = new ReflectionMethod(LowestVersionInjector::class, 'cleanVersionToMajorMinor');
        self::assertSame('8.4', $method->invoke(null, '8.4.13'));
        self::assertSame('1.2', $method->invoke(null, '1.2.3.4.5'));
        self::assertSame('1.0', $method->invoke(null, '1'));
    }

    #[Test]
    #[DataProvider('provideLowestVersionCases')]
    public function lowestVersionInject(bool $writeComposerJson, string $composerJson, string $expected): void
    {
        $root = $this->getTmpDir() . 'project/';
        mkdir($root);

        if ($writeComposerJson) {
            file_put_contents($root . 'composer.json', $composerJson);
        }

        self::assertSame($expected, LowestVersionInjector::inject(self::LOWEST_VERSION_TEMPLATE, $root));
    }

    /**
     * @param list<string> $contains
     * @param list<string> $notContains
     */
    #[Test]
    #[DataProvider('provideHelpCases')]
    public function helpInject(string $input, string $composerJson, array $contains, array $notContains): void
    {
        $root = $this->getTmpDir() . 'help-project/';
        mkdir($root);

        if ($composerJson !== '') {
            file_put_contents($root . 'composer.json', $composerJson);
        }

        $result = HelpInjector::inject($input, $root, []);

        foreach ($contains as $needle) {
            self::assertStringContainsString($needle, $result);
        }

        foreach ($notContains as $needle) {
            self::assertStringNotContainsString($needle, $result);
        }
    }

    #[Test]
    #[DataProvider('provideBase64Cases')]
    public function base64Inject(string $input, bool $usesLicense): void
    {
        if ($usesLicense) {
            $license = file_get_contents(dirname(__DIR__, 3) . '/etc/base64/LICENSE');
            self::assertIsString($license);
            $expected = 'before ' . base64_encode($license) . ' after';
        } else {
            $expected = $input;
        }

        self::assertSame($expected, Base64FileInjector::inject($input));
    }

    #[Test]
    public function base64InjectReplacesMultiplePlaceholdersWithExactOutput(): void
    {
        $license = file_get_contents(dirname(__DIR__, 3) . '/etc/base64/LICENSE');
        $phpcs   = file_get_contents(dirname(__DIR__, 3) . '/etc/base64/phpcs.xml');
        self::assertIsString($license);
        self::assertIsString($phpcs);

        $input    = 'a base64(LICENSE) b base64(phpcs.xml) c';
        $expected = 'a ' . base64_encode($license) . ' b ' . base64_encode($phpcs) . ' c';

        self::assertSame($expected, Base64FileInjector::inject($input));
    }

    #[Test]
    public function base64InjectReplacesMultiplePlaceholdersInOrder(): void
    {
        $base64Dir = dirname(__DIR__, 3) . '/etc/base64/';
        $license   = file_get_contents($base64Dir . 'LICENSE');
        self::assertIsString($license);
        $input    = 'start base64(LICENSE) middle base64(AGENTS-md) end';
        $agentsMd = file_get_contents($base64Dir . 'AGENTS-md');
        self::assertIsString($agentsMd);
        $expected = 'start '
            . base64_encode($license)
            . ' middle '
            . base64_encode($agentsMd)
            . ' end';

        self::assertSame($expected, Base64FileInjector::inject($input));
    }

    #[Test]
    public function base64InjectSkipsNonFileEntries(): void
    {
        $base64Dir = dirname(__DIR__, 3) . '/etc/base64/';
        $entryPath = $base64Dir . '0-coverage-directory-entry';
        $filePath  = $base64Dir . 'z-coverage-encode-entry';
        mkdir($entryPath);
        file_put_contents($filePath, 'temporary');

        try {
            $input    = 'before base64(0-coverage-directory-entry) middle base64(z-coverage-encode-entry) after';
            $expected = 'before base64(0-coverage-directory-entry) middle ' . base64_encode('temporary') . ' after';
            self::assertSame($expected, Base64FileInjector::inject($input));
        } finally {
            rmdir($entryPath);
            unlink($filePath);
        }
    }

    #[Test]
    public function base64InjectSkipsUnreadableEntries(): void
    {
        if (! ProjectSandbox::canSimulateUnreadableFiles()) {
            self::markTestSkipped('File permission tests cannot run on Windows or as root.');
        }

        $base64Dir = dirname(__DIR__, 3) . '/etc/base64/';
        $entryPath = $base64Dir . 'coverage-unreadable-entry';
        file_put_contents($entryPath, 'temporary');
        chmod($entryPath, 0000);

        try {
            $license = file_get_contents($base64Dir . 'LICENSE');
            self::assertIsString($license);
            $input    = 'before base64(coverage-unreadable-entry) middle base64(LICENSE) after';
            $expected = 'before base64(coverage-unreadable-entry) middle ' . base64_encode($license) . ' after';
            self::assertSame($expected, Base64FileInjector::inject($input));
        } finally {
            chmod($entryPath, 0644);
            unlink($entryPath);
        }
    }

    #[Test]
    public function supportedFeaturesInjectExpandsPlaceholders(): void
    {
        $features = SupportedFeatures::DEFAULTS;

        self::assertSame(
            '@echo "[\"code-style\",\"composer-dependency-checkers\",\"linux\",\"package\",\"static-analysis\",\"unit-tests\",\"windows\"]" ## Count: 7' . "\n"
            . '["code-style","composer-dependency-checkers","linux","package","static-analysis","unit-tests","windows"]',
            SupportedFeaturesInjector::inject(
                "supported-features(list)\nsupported-features(raw)",
                $features,
            ),
        );
    }

    /**
     * @param array<string, mixed> $json
     * @param non-empty-string     $rootPackagePath
     * @param array<string, bool>  $expected
     */
    #[Test]
    #[DataProvider('provideSupportedFeaturesResolverCases')]
    public function supportedFeaturesResolve(array $json, Requirements $requirements, string $rootPackagePath, array $expected): void
    {
        self::assertSame($expected, SupportedFeaturesResolver::resolve($json, $requirements, $rootPackagePath));
    }
}
