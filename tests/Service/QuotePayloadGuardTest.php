<?php

namespace App\Tests\Service;

use App\Service\Quote\QuotePayloadGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

final class QuotePayloadGuardTest extends TestCase
{
    private function guard(): QuotePayloadGuard
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(fn (string $key, array $parameters = []) => $key . ':' . implode(',', $parameters));

        return new QuotePayloadGuard($translator);
    }

    public function testKnownFieldsPass(): void
    {
        $this->guard()->assertKnownFields(['type' => 'a', 'delay' => 'b'], ['type', 'delay', 'complexity'], new \stdClass());

        $this->expectNotToPerformAssertions();
    }

    public function testEmptyPayloadPasses(): void
    {
        $this->guard()->assertKnownFields([], ['type'], new \stdClass());

        $this->expectNotToPerformAssertions();
    }

    public function testUnknownFieldsAreReportedOneByOne(): void
    {
        try {
            $this->guard()->assertKnownFields(['type' => 'a', 'price' => 1, 'extra' => 2], ['type'], new \stdClass());
            self::fail('Expected an exception');
        } catch (UnprocessableEntityHttpException $exception) {
            self::assertSame('error.validation_failed', $exception->getMessage());
            self::assertInstanceOf(ValidationFailedException::class, $exception->getPrevious());

            $violations = $exception->getPrevious()->getViolations();
            self::assertCount(2, $violations);
            self::assertSame('price', $violations[0]->getPropertyPath());
            self::assertSame('quote.fields.unknown', $violations[0]->getMessageTemplate());
            self::assertSame('extra', $violations[1]->getPropertyPath());
        }
    }
}
