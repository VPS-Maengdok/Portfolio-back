<?php

namespace App\Tests\Service;

use App\Service\Shared\ApiResponseService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\Translator;

final class ApiResponseServiceTest extends TestCase
{
    public function testSuccessKeepsEnvelopeAndStatus(): void
    {
        $response = (new ApiResponseService(new RequestStack(), new Translator('fr'), 'prod'))
            ->getApiResponse(200, ['result' => 'success', 'msg' => 'success.created'], ['id' => 1]);
        $body = json_decode($response->getContent(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['result' => 'success', 'code' => 200, 'msg' => 'success.created', 'key' => 'success.created'], $body['request']);
        self::assertSame(['id' => 1], $body['data']);
    }

    public function testDefaultStatusHasNoKey(): void
    {
        $response = (new ApiResponseService(new RequestStack(), new Translator('fr'), 'prod'))->getApiResponse(200);
        $body = json_decode($response->getContent(), true);

        self::assertSame(['result' => 'success', 'code' => 200, 'msg' => ''], $body['request']);
    }

    public function testErrorStatusIsUsedAsHttpStatus(): void
    {
        $response = (new ApiResponseService(new RequestStack(), new Translator('fr'), 'prod'))
            ->getApiResponse(404, ['result' => 'Not Found', 'msg' => 'error.not_found']);

        self::assertSame(404, $response->getStatusCode());
    }

    public static function notKeys(): iterable
    {
        yield 'debug word' => ['boom'];
        yield 'lowercase sentence word' => ['forbidden'];
        yield 'sentence' => ['Something went wrong.'];
        yield 'empty' => [''];
        yield 'uppercase segment' => ['Error.Internal'];
        yield 'trailing dot' => ['error.'];
    }

    #[DataProvider('notKeys')]
    public function testPlainMessagesAreNotTakenForKeys(string $message): void
    {
        self::assertFalse(ApiResponseService::isKey($message));

        $response = (new ApiResponseService(new RequestStack(), new Translator('fr'), 'prod'))
            ->getApiResponse(500, ['result' => 'Internal Server Error', 'msg' => $message]);
        $body = json_decode($response->getContent(), true);

        self::assertArrayNotHasKey('key', $body['request']);
        self::assertSame($message, $body['request']['msg']);
    }

    public static function keys(): iterable
    {
        yield 'namespaced' => ['error.not_found'];
        yield 'deep' => ['picture.slug.invalid'];
        yield 'internal' => ['error.internal'];
    }

    #[DataProvider('keys')]
    public function testKnownKeyShapesAreKeys(string $key): void
    {
        self::assertTrue(ApiResponseService::isKey($key));
    }
}
