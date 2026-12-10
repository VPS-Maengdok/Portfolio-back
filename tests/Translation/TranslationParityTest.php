<?php

namespace App\Tests\Translation;

use App\Listener\ExceptionListener;
use App\Service\Shared\ImageUploadValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class TranslationParityTest extends TestCase
{
    private const LOCALES = ['fr', 'en', 'ko'];

    public static function domains(): iterable
    {
        yield 'messages' => ['messages'];
        yield 'validators' => ['validators'];
    }

    private function keys(string $domain, string $locale): array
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

    #[DataProvider('domains')]
    public function testAllLocalesDefineTheSameKeys(string $domain): void
    {
        $reference = array_keys($this->keys($domain, 'fr'));

        foreach (self::LOCALES as $locale) {
            self::assertSame($reference, array_keys($this->keys($domain, $locale)), "Keys differ for {$domain}.{$locale}");
        }
    }

    #[DataProvider('domains')]
    public function testNoTranslationIsEmpty(string $domain): void
    {
        foreach (self::LOCALES as $locale) {
            foreach ($this->keys($domain, $locale) as $key => $value) {
                self::assertNotSame('', trim($value), "{$domain}.{$locale}.{$key} is empty");
            }
        }
    }

    public function testEveryKeyUsedByTheCodeIsTranslated(): void
    {
        $used = [
            ExceptionListener::GENERIC_MESSAGE,
            ImageUploadValidator::ERROR_INVALID_UPLOAD,
            ImageUploadValidator::ERROR_INVALID_SIZE,
            ImageUploadValidator::ERROR_UNSUPPORTED_TYPE,
            ImageUploadValidator::ERROR_INVALID_IMAGE,
            ImageUploadValidator::ERROR_INVALID_DIMENSIONS,
            'picture.duplicate',
            'error.bad_request',
            'error.unauthorized',
            'error.forbidden',
            'error.not_found',
            'error.method_not_allowed',
            'error.conflict',
            'error.validation_failed',
            'error.too_many_requests',
            'auth.invalid_credentials',
            'auth.too_many_attempts',
            'auth.missing_token',
            'auth.invalid_token',
            'auth.unauthorized',
            'auth.disconnected',
            'success.created',
            'success.updated',
            'success.deleted',
        ];

        foreach (self::LOCALES as $locale) {
            $translated = $this->keys('messages', $locale);
            foreach ($used as $key) {
                self::assertArrayHasKey($key, $translated, "Missing {$key} in {$locale}");
            }
        }

        foreach (self::LOCALES as $locale) {
            self::assertArrayHasKey('picture.slug.invalid', $this->keys('validators', $locale));
        }
    }
}
