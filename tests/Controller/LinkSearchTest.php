<?php

namespace App\Tests\Controller;

use App\Entity\Locale;
use App\Repository\LinkRepository;
use App\Repository\LocaleRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LinkSearchTest extends WebTestCase
{
    public static function languages(): iterable
    {
        yield 'french' => ['fr', 'Ressource introuvable.'];
        yield 'english' => ['en', 'Resource not found.'];
        yield 'korean' => ['ko', '리소스를 찾을 수 없습니다.'];
    }

    private function clientWithoutMatchingLink(): \Symfony\Bundle\FrameworkBundle\KernelBrowser
    {
        $client = static::createClient();
        $container = static::getContainer();

        $locales = $this->createStub(LocaleRepository::class);
        $locale = (new Locale())->setShortened('fr');
        (new \ReflectionProperty(Locale::class, 'id'))->setValue($locale, 1);
        $locales->method('__call')->willReturn($locale);
        $container->set(LocaleRepository::class, $locales);

        $links = $this->createMock(LinkRepository::class);
        $links->method('findOneByI18nLabel')->willReturn(null);
        $container->set(LinkRepository::class, $links);

        return $client;
    }

    #[DataProvider('languages')]
    public function testUnknownLabelReturnsTranslatedNotFoundEnvelope(string $locale, string $message): void
    {
        $client = $this->clientWithoutMatchingLink();
        $client->request('GET', '/link/search?label=github&locale=' . $locale);

        $body = json_decode($client->getResponse()->getContent(), true);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(404, $body['request']['code']);
        self::assertSame('error.not_found', $body['request']['key']);
        self::assertSame($message, $body['request']['msg']);
    }

    public function testMissingLabelReturnsBadRequestEnvelope(): void
    {
        $client = $this->clientWithoutMatchingLink();
        $client->request('GET', '/link/search?locale=en');

        $body = json_decode($client->getResponse()->getContent(), true);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('error.bad_request', $body['request']['key']);
    }
}
