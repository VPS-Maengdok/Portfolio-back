<?php

namespace App\Tests\Translation;

use App\Service\Shared\ApiResponseService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class TranslationParityTest extends TestCase
{
    private const LOCALES = ['fr', 'en', 'ko'];

    private const USAGE_PATTERNS = [
        'messages' => [
            "/'msg'\s*=>\s*'([^']+)'/",
            "/->trans\(\s*'([^']+)'/",
            "/Exception\(\s*(?:'[A-Za-z]+',\s*)?'([^']+)'/",
            "/const\s+(?:ERROR_[A-Z_]+|GENERIC_MESSAGE)\s*=\s*'([^']+)'/",
            "/Response::HTTP_[A-Z_]+\s*=>\s*'([^']+)'/",
        ],
        'validators' => [
            "/(?:message|maxMessage|notInRangeMessage):\s*'([^']+)'/",
            "/buildViolation\(\s*'([^']+)'/",
        ],
    ];

    public static function domains(): iterable
    {
        yield 'messages' => ['messages'];
        yield 'validators' => ['validators'];
    }

    private function translations(string $domain, string $locale): array
    {
        $file = dirname(__DIR__, 2) . "/translations/{$domain}.{$locale}.yaml";
        self::assertFileExists($file);

        $flat = [];
        $walk = function (array $node, string $prefix) use (&$walk, &$flat): void {
            foreach ($node as $name => $value) {
                $path = $prefix === '' ? (string) $name : $prefix . '.' . $name;
                if (is_array($value)) {
                    $walk($value, $path);
                } else {
                    $flat[$path] = (string) $value;
                }
            }
        };
        $walk(Yaml::parseFile($file), '');
        ksort($flat);

        return $flat;
    }

    private function usedKeys(string $domain): array
    {
        $keys = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src', \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $source = file_get_contents($file->getPathname());
            foreach (self::USAGE_PATTERNS[$domain] as $pattern) {
                preg_match_all($pattern, $source, $matches);
                foreach ($matches[1] as $candidate) {
                    if (ApiResponseService::isKey($candidate)) {
                        $keys[$candidate] = $file->getPathname();
                    }
                }
            }
        }

        ksort($keys);

        return $keys;
    }

    public function testEveryTranslationFileBelongsToACoveredDomainAndLocale(): void
    {
        $files = array_map('basename', glob(dirname(__DIR__, 2) . '/translations/*') ?: []);
        $expected = [];

        foreach (array_keys(self::USAGE_PATTERNS) as $domain) {
            foreach (self::LOCALES as $locale) {
                $expected[] = "{$domain}.{$locale}.yaml";
            }
        }

        sort($files);
        sort($expected);

        self::assertSame($expected, $files, 'Every translation file must be a covered domain defined in fr, en and ko');
    }

    #[DataProvider('domains')]
    public function testAllLocalesDefineTheSameKeys(string $domain): void
    {
        $reference = array_keys($this->translations($domain, 'fr'));

        foreach (self::LOCALES as $locale) {
            self::assertSame($reference, array_keys($this->translations($domain, $locale)), "Keys differ for {$domain}.{$locale}");
        }
    }

    #[DataProvider('domains')]
    public function testNoTranslationIsEmpty(string $domain): void
    {
        foreach (self::LOCALES as $locale) {
            foreach ($this->translations($domain, $locale) as $key => $value) {
                self::assertNotSame('', trim($value), "{$domain}.{$locale}.{$key} is empty");
            }
        }
    }

    #[DataProvider('domains')]
    public function testEveryKeyUsedInSourceIsTranslatedInAllLocales(string $domain): void
    {
        $used = $this->usedKeys($domain);

        self::assertNotEmpty($used, "No key extracted for {$domain}: the extraction patterns are broken");

        foreach (self::LOCALES as $locale) {
            $translated = $this->translations($domain, $locale);
            foreach ($used as $key => $file) {
                self::assertArrayHasKey($key, $translated, "Key {$key} used in {$file} is missing from {$domain}.{$locale}");
            }
        }
    }

    public function testExtractionFindsTheKnownKeyFamilies(): void
    {
        $messages = array_keys($this->usedKeys('messages'));

        foreach (['error.internal', 'error.not_found', 'upload.invalid_size', 'picture.duplicate', 'auth.invalid_token', 'success.created'] as $expected) {
            self::assertContains($expected, $messages);
        }

        self::assertContains('picture.slug.invalid', array_keys($this->usedKeys('validators')));
    }

    #[DataProvider('domains')]
    public function testNoUnusedTranslationKeysRemain(string $domain): void
    {
        $used = array_keys($this->usedKeys($domain));
        $defined = array_keys($this->translations($domain, 'fr'));

        self::assertSame([], array_values(array_diff($defined, $used)), "Unused keys in {$domain}");
    }
}
