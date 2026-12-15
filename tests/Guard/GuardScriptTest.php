<?php

namespace App\Tests\Guard;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class GuardScriptTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/portfolio-guard-' . bin2hex(random_bytes(6));
        (new Filesystem())->mkdir($this->directory . '/src/DTO');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    private function guard(string $guard, array $files, array $extra = []): array
    {
        foreach ($files as $path => $content) {
            (new Filesystem())->mkdir(dirname($this->directory . '/' . $path));
            file_put_contents($this->directory . '/' . $path, $content);
        }

        $command = array_merge(
            [PHP_BINARY, dirname(__DIR__, 2) . '/.github/guards/guard.php', $guard, '--root=' . $this->directory],
            $extra,
            array_keys($files),
        );
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);

        return [proc_close($process), $output];
    }

    public static function forbiddenComments(): iterable
    {
        yield 'php line comment' => ['src/A.php', "<?php\n// note\n"];
        yield 'php hash comment' => ['src/A.php', "<?php\n# note\n"];
        yield 'php block comment' => ['src/A.php', "<?php\n/* note */\n"];
        yield 'php docblock outside dto' => ['src/A.php', "<?php\n/** @var int[] */\n\$a = [];\n"];
        yield 'php docblock with prose in dto' => ['src/DTO/A.php', "<?php\n/** Explains things. */\n"];
        yield 'free comment containing a phpstan directive' => ['src/A.php', "<?php\n\$a = 1; // because of this, @phpstan-ignore-line\n"];
        yield 'phpstan directive followed by prose' => ['src/A.php', "<?php\n// @phpstan-ignore-next-line the legacy API returns a string\n"];
        yield 'psalm directive inside a sentence' => ['src/A.php', "<?php\n/* ok @psalm-suppress InvalidArgument here */\n"];
        yield 'yaml full line' => ['config/a.yaml', "key: value\n# note\n"];
        yield 'yaml inline' => ['config/a.yaml', "key: value # note\n"];
        yield 'shell comment' => ['bin/a.sh', "#!/bin/sh\n# note\necho ok\n"];
        yield 'twig comment' => ['templates/a.html.twig', "{# note #}\n"];
        yield 'dockerfile comment' => ['docker/Dockerfile', "FROM scratch\n# note\n"];
        yield 'env comment' => ['.env.sample', "A=1\n# note\n"];
        yield 'xml comment' => ['phpunit.dist.xml', "<a><!-- note --></a>\n"];
    }

    #[DataProvider('forbiddenComments')]
    public function testCommentsAreRejected(string $path, string $content): void
    {
        [$status, $output] = $this->guard('comments', [$path => $content]);

        self::assertSame(1, $status, $output);
        self::assertStringContainsString($path, $output);
    }

    public static function allowedComments(): iterable
    {
        yield 'dto var docblock' => ['src/DTO/A.php', "<?php\n/** @var int[] */\npublic array \$ids;\n"];
        yield 'dto multi-line var docblock' => ['src/DTO/A.php', "<?php\n/**\n * @var int[]\n */\npublic array \$ids;\n"];
        yield 'phpstan directive' => ['src/A.php', "<?php\n\$a = 1; // @phpstan-ignore-line\n"];
        yield 'phpstan directive with identifier' => ['src/A.php', "<?php\n\$a = 1; // @phpstan-ignore argument.type, return.type\n"];
        yield 'psalm directive' => ['src/A.php', "<?php\n/** @psalm-suppress InvalidArgument */\n\$a = 1;\n"];
        yield 'php attribute' => ['src/A.php', "<?php\n#[Attr]\nclass A {}\n"];
        yield 'php string with hash' => ['src/A.php', "<?php\n\$a = '# not a comment // either';\n"];
        yield 'shebang' => ['bin/a.sh', "#!/usr/bin/env bash\necho ok\n"];
        yield 'flex markers' => ['.gitignore', "###> symfony/flex ###\n/a\n###< symfony/flex ###\n"];
        yield 'pinned sha version' => ['.github/workflows/a.yml', "steps:\n  - uses: a/b@3d3c42e5aac5ba805825da76410c181273ba90b1 # v7.0.1\n"];
        yield 'shellcheck directive' => ['bin/a.sh', "# shellcheck disable=SC2016\necho 'x'\n"];
        yield 'hash inside quotes' => ['config/a.yaml', "key: 'a # b'\nother: \"c # d\"\n"];
        yield 'shell length expansion' => ['bin/a.sh', "echo \"\${#array[@]}\"\n"];
        yield 'twig hash in string' => ['templates/a.html.twig', "{{ url|split('#')[0] }}\n"];
    }

    #[DataProvider('allowedComments')]
    public function testAllowedCommentsPass(string $path, string $content): void
    {
        [$status, $output] = $this->guard('comments', [$path => $content]);

        self::assertSame(0, $status, $output);
    }

    public function testEmDashIsRejected(): void
    {
        [$status, $output] = $this->guard('dashes', ['translations/a.yaml' => "key: \"a \u{2014} b\"\n"]);

        self::assertSame(1, $status, $output);
        self::assertStringContainsString('translations/a.yaml:1', $output);
    }

    public function testEnDashAndHyphenAreAccepted(): void
    {
        [$status, $output] = $this->guard('dashes', ['translations/a.yaml' => "key: \"a \u{2013} b - c\"\n"]);

        self::assertSame(0, $status, $output);
    }

    public static function hardCodedMessages(): iterable
    {
        yield 'constraint message' => ["<?php\n#[Assert\\NotBlank(message: 'Must not be blank.')]\nclass A {}\n"];
        yield 'http exception' => ["<?php\nthrow new NotFoundHttpException('Not here.');\n"];
        yield 'plain exception' => ["<?php\nthrow new \\Exception('Thing not found.');\n"];
        yield 'authentication exception' => ["<?php\nthrow new AuthenticationException('Invalid token');\n"];
        yield 'concatenated message' => ["<?php\nthrow new NotFoundHttpException(ucfirst(\$k) . ' not found.');\n"];
        yield 'interpolated message' => ["<?php\nthrow new NotFoundHttpException(\"Unknown key: \$k\");\n"];
        yield 'double-quoted msg key' => ["<?php\n\$s = [\"msg\" => 'Done.'];\n"];
        yield 'double-quoted msg value' => ["<?php\n\$s = ['msg' => \"Done.\"];\n"];
        yield 'createNotFoundException literal' => ["<?php\nthrow \$this->createNotFoundException('Not here.');\n"];
        yield 'createAccessDeniedException literal' => ["<?php\nthrow \$this->createAccessDeniedException('Forbidden thing.');\n"];
        yield 'msg literal' => ["<?php\n\$s = ['msg' => 'Done.'];\n"];
    }

    #[DataProvider('hardCodedMessages')]
    public function testHardCodedMessagesAreRejected(string $content): void
    {
        [$status, $output] = $this->guard('messages', ['src/A.php' => $content], ['--baseline=/dev/null']);

        self::assertSame(1, $status, $output);
    }

    public static function acceptedMessages(): iterable
    {
        yield 'translation key in constraint' => ["<?php\n#[Assert\\NotBlank(message: 'company.url.invalid')]\nclass A {}\n"];
        yield 'translation key in exception' => ["<?php\nthrow new NotFoundHttpException('error.not_found');\n"];
        yield 'challenge scheme argument' => ["<?php\nthrow new UnauthorizedHttpException('Bearer', 'auth.invalid_token');\n"];
        yield 'internal exception' => ["<?php\nthrow new \\LogicException('Developer facing message.');\n"];
        yield 'createNotFoundException key' => ["<?php\nthrow \$this->createNotFoundException('error.not_found');\n"];
        yield 'createNotFoundException without message' => ["<?php\nthrow \$this->createNotFoundException();\n"];
        yield 'empty msg' => ["<?php\n\$s = ['msg' => ''];\n"];
        yield 'constant reference' => ["<?php\nthrow new ConflictHttpException(self::ERROR_DUPLICATE);\n"];
    }

    #[DataProvider('acceptedMessages')]
    public function testTranslationKeysAndInternalExceptionsPass(string $content): void
    {
        [$status, $output] = $this->guard('messages', ['src/A.php' => $content], ['--baseline=/dev/null']);

        self::assertSame(0, $status, $output);
    }

    public static function hardCodedTemplates(): iterable
    {
        yield 'text node' => ["<p>Hello</p>\n"];
        yield 'alt attribute' => ["<img src=\"a.png\" alt=\"Portrait of me\">\n"];
        yield 'title attribute' => ["<a href=\"#\" title='Open it'>{{ label }}</a>\n"];
        yield 'aria-label attribute' => ["<button aria-label=\"Close\"></button>\n"];
        yield 'placeholder attribute' => ["<input placeholder=\"Your name\">\n"];
        yield 'string literal output' => ["<p>{{ 'Present' }}</p>\n"];
        yield 'default filter literal' => ["<p>{{ value|default('N/A') }}</p>\n"];
        yield 'ternary literal' => ["<p>{{ done ? 'Yes' : 'No' }}</p>\n"];
        yield 'set literal' => ["{% set title = 'Welcome' %}\n"];
        yield 'literal next to a translation' => ["<p>{{ 'resume.role'|trans({}, null, lang) ~ 'Extra' }}</p>\n"];
    }

    #[DataProvider('hardCodedTemplates')]
    public function testHardCodedTemplateTextIsRejected(string $template): void
    {
        [$status, $output] = $this->guard('messages', ['templates/a.html.twig' => $template], ['--baseline=/dev/null']);

        self::assertSame(1, $status, $output);
        self::assertStringContainsString('templates/a.html.twig|', $output);
    }

    public static function acceptedTemplates(): iterable
    {
        yield 'entities only' => ["<p>&nbsp;&amp;&#169;&#xA9;</p>\n"];
        yield 'translated attributes' => ["<img alt=\"{{ 'resume.role'|trans({}, null, lang) }}\" title=\"{{ label }}\">\n"];
        yield 'technical arguments' => ["{% set d = date|date('Y-m') %}{% set p = u|split('/')[0] %}<p>{{ items|join(', ') }}</p>\n"];
        yield 'replace map' => ["{% set t = url|replace({'https://': '', 'http://': ''}) %}\n"];
        yield 'comparison and macro call' => ["<p>{{ lang == 'ko' ? a : b }}{{ _self.field(x, 'description', true) }}</p>\n"];
        yield 'translation with parameters' => ["<p>{{ 'resume.mobility'|trans({'%countries%': list|join(', ')}, null, lang) }}</p>\n"];
        yield 'style block' => ["<style>a { font-family: 'DejaVu Sans'; }</style>\n"];
        yield 'symbols only' => ["<p>@ | - /</p>{{ '/' ~ x }}{{ '' }}\n"];
    }

    #[DataProvider('acceptedTemplates')]
    public function testTranslatedTemplatesPass(string $template): void
    {
        [$status, $output] = $this->guard('messages', ['templates/a.html.twig' => $template], ['--baseline=/dev/null']);

        self::assertSame(0, $status, $output);
    }

    public function testBaselineAllowsKnownLiteralsAndFailsWhenStale(): void
    {
        $baseline = $this->directory . '/baseline.txt';
        file_put_contents($baseline, "src/A.php|Not here.\n");

        [$status] = $this->guard('messages', ['src/A.php' => "<?php\nthrow new NotFoundHttpException('Not here.');\n"], ['--baseline=' . $baseline]);
        self::assertSame(0, $status);

        [$status, $output] = $this->guard('messages', ['src/A.php' => "<?php\nthrow new NotFoundHttpException('error.not_found');\n"], ['--baseline=' . $baseline]);
        self::assertSame(1, $status);
        self::assertStringContainsString('stale baseline entry', $output);
    }

    public function testBaselineCountsEachOccurrenceOfARepeatedLiteral(): void
    {
        $baseline = $this->directory . '/baseline.txt';
        file_put_contents($baseline, "src/A.php|Not here.\n");
        $source = "<?php\nthrow new NotFoundHttpException('Not here.');\nthrow new NotFoundHttpException('Not here.');\n";

        [$status, $output] = $this->guard('messages', ['src/A.php' => $source], ['--baseline=' . $baseline]);
        self::assertSame(1, $status, $output);
        self::assertStringContainsString('not in the baseline', $output);

        file_put_contents($baseline, "src/A.php|Not here.\nsrc/A.php|Not here.\n");
        [$status, $output] = $this->guard('messages', ['src/A.php' => $source], ['--baseline=' . $baseline]);
        self::assertSame(0, $status, $output);
    }

    public function testWrittenBaselineKeepsOneLinePerOccurrence(): void
    {
        $baseline = $this->directory . '/baseline.txt';
        $source = "<?php\nthrow new NotFoundHttpException('Not here.');\nthrow new NotFoundHttpException('Not here.');\n";

        $this->guard('messages', ['src/A.php' => $source], ['--baseline=' . $baseline, '--write-baseline']);

        self::assertSame("src/A.php|Not here.\nsrc/A.php|Not here.\n", file_get_contents($baseline));
    }

    public static function baselineSizes(): iterable
    {
        yield 'grows' => ["a\nb\nc\n", "a\nb\n", 1];
        yield 'same size' => ["a\nb\n", "a\nb\n", 0];
        yield 'shrinks' => ["a\n", "a\nb\n", 0];
        yield 'empties' => ['', "a\nb\n", 0];
        yield 'duplicate line counts' => ["a\na\n", "a\n", 1];
        yield 'replaced entry keeps the size' => ["a\nz\n", "a\nb\n", 0];
    }

    #[DataProvider('baselineSizes')]
    public function testBaselineMayShrinkButNeverGrow(string $branch, string $base, int $expectedStatus): void
    {
        file_put_contents($this->directory . '/branch.txt', $branch);
        file_put_contents($this->directory . '/base.txt', $base);

        [$status, $output] = $this->guard('baseline-growth', [], ['--baseline=' . $this->directory . '/branch.txt', '--base-file=' . $this->directory . '/base.txt']);

        self::assertSame($expectedStatus, $status, $output);
    }
}
