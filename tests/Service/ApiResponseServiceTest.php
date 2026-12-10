<?php

namespace App\Tests\Service;

use App\Service\Shared\ApiResponseService;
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
}
