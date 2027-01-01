<?php

namespace App\Tests\Translation;

use App\Listener\ExceptionListener;
use App\Service\Shared\ApiResponseService;
use App\Service\Shared\ImageUploadValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

final class TranslatedMessagesTest extends TestCase
{
    private function translator(): Translator
    {
        $translator = new Translator('fr');
        $translator->addLoader('yaml', new YamlFileLoader());

        foreach (['fr', 'en', 'ko'] as $locale) {
            foreach (['messages', 'validators'] as $domain) {
                $translator->addResource('yaml', dirname(__DIR__, 2) . "/translations/{$domain}.{$locale}.yaml", $locale, $domain);
            }
        }

        return $translator;
    }

    public static function expectedTexts(): iterable
    {
        yield 'error family' => ['error.not_found', 'messages', [
            'fr' => 'Ressource introuvable.',
            'en' => 'Resource not found.',
            'ko' => '리소스를 찾을 수 없습니다.',
        ]];
        yield 'internal error' => ['error.internal', 'messages', [
            'fr' => 'Une erreur interne est survenue.',
            'en' => 'An internal error occurred.',
            'ko' => '내부 오류가 발생했습니다.',
        ]];
        yield 'upload size' => ['upload.invalid_size', 'messages', [
            'fr' => 'Le fichier est vide ou dépasse la taille maximale autorisée.',
            'en' => 'The file is empty or exceeds the maximum allowed size.',
            'ko' => '파일이 비어 있거나 허용된 최대 크기를 초과했습니다.',
        ]];
        yield 'upload type' => ['upload.unsupported_type', 'messages', [
            'fr' => 'Type de fichier non pris en charge. Formats acceptés : png, jpeg, webp.',
            'en' => 'Unsupported file type. Accepted formats: png, jpeg, webp.',
            'ko' => '지원하지 않는 파일 형식입니다. 허용 형식: png, jpeg, webp.',
        ]];
        yield 'upload dimensions' => ['upload.invalid_dimensions', 'messages', [
            'fr' => "Les dimensions de l'image dépassent la limite autorisée.",
            'en' => 'The image dimensions exceed the allowed limit.',
            'ko' => '이미지 크기가 허용 한도를 초과했습니다.',
        ]];
        yield 'picture duplicate' => ['picture.duplicate', 'messages', [
            'fr' => 'Cette image existe déjà.',
            'en' => 'This picture already exists.',
            'ko' => '이미 존재하는 이미지입니다.',
        ]];
        yield 'picture conversion failed' => ['picture.conversion_failed', 'messages', [
            'fr' => "L'image n'a pas pu être convertie en WebP.",
            'en' => 'The image could not be converted to WebP.',
            'ko' => '이미지를 WebP로 변환할 수 없습니다.',
        ]];
        yield 'visa required' => ['visa_type.required', 'messages', ['fr' => 'Visa requis', 'en' => 'Visa required', 'ko' => '비자 필요']];
        yield 'visa working holiday' => ['visa_type.working_holiday', 'messages', ['fr' => 'PVT', 'en' => 'Working Holiday', 'ko' => '워킹홀리데이']];
        yield 'visa student' => ['visa_type.student', 'messages', ['fr' => 'Visa étudiant', 'en' => 'Student visa', 'ko' => '학생 비자']];
        yield 'visa work' => ['visa_type.work', 'messages', ['fr' => 'Visa de travail', 'en' => 'Work visa', 'ko' => '취업 비자']];
        yield 'visa digital nomad' => ['visa_type.digital_nomad', 'messages', ['fr' => 'Visa digital nomad', 'en' => 'Digital nomad visa', 'ko' => '디지털 노마드 비자']];
        yield 'visa other' => ['visa_type.other', 'messages', ['fr' => 'Autre visa', 'en' => 'Other visa', 'ko' => '기타 비자']];
        yield 'auth family' => ['auth.invalid_token', 'messages', [
            'fr' => "Jeton d'authentification invalide.",
            'en' => 'Invalid authentication token.',
            'ko' => '인증 토큰이 올바르지 않습니다.',
        ]];
        yield 'auth disconnected' => ['auth.disconnected', 'messages', [
            'fr' => 'Déconnexion réussie.',
            'en' => 'Successfully disconnected.',
            'ko' => '로그아웃되었습니다.',
        ]];
        yield 'success family' => ['success.created', 'messages', [
            'fr' => 'Ressource créée avec succès.',
            'en' => 'Resource successfully created.',
            'ko' => '리소스가 생성되었습니다.',
        ]];
        yield 'slug validator' => ['picture.slug.invalid', 'validators', [
            'fr' => 'Le slug ne peut contenir que des lettres minuscules, des chiffres et des tirets simples.',
            'en' => 'The slug may only contain lowercase letters, digits and single hyphens.',
            'ko' => '슬러그에는 소문자, 숫자, 단일 하이픈만 사용할 수 있습니다.',
        ]];
    }

    #[DataProvider('expectedTexts')]
    public function testRealFilesProduceTheExpectedTextInEveryLocale(string $key, string $domain, array $expected): void
    {
        $translator = $this->translator();

        foreach ($expected as $locale => $text) {
            self::assertSame($text, $translator->trans($key, [], $domain, $locale), "{$key} in {$locale}");
        }
    }

    public static function exceptions(): iterable
    {
        yield 'upload' => [new UnprocessableEntityHttpException(ImageUploadValidator::ERROR_INVALID_SIZE), 422, 'upload.invalid_size', 'The file is empty or exceeds the maximum allowed size.', '파일이 비어 있거나 허용된 최대 크기를 초과했습니다.'];
        yield 'duplicate' => [new ConflictHttpException('picture.duplicate'), 409, 'picture.duplicate', 'This picture already exists.', '이미 존재하는 이미지입니다.'];
        yield 'auth' => [new UnauthorizedHttpException('Bearer', 'auth.missing_token'), 401, 'auth.missing_token', 'Missing or malformed authentication token.', '인증 토큰이 없거나 형식이 올바르지 않습니다.'];
        yield 'error' => [new NotFoundHttpException('Project not found.'), 404, 'error.not_found', 'Resource not found.', '리소스를 찾을 수 없습니다.'];
        yield 'internal' => [new \RuntimeException('secret'), 500, 'error.internal', 'An internal error occurred.', '내부 오류가 발생했습니다.'];
    }

    #[DataProvider('exceptions')]
    public function testEnvelopeCarriesStableKeyAndTranslatedMessage(\Throwable $exception, int $status, string $key, string $english, string $korean): void
    {
        foreach (['en' => $english, 'ko' => $korean] as $locale => $text) {
            $body = $this->envelope($exception, $locale);

            self::assertSame($status, $body['request']['code']);
            self::assertSame($key, $body['request']['key']);
            self::assertSame($text, $body['request']['msg']);
        }
    }

    private function envelope(\Throwable $exception, string $locale): array
    {
        $stack = new RequestStack();
        $request = Request::create('/x');
        $request->setLocale($locale);
        $stack->push($request);

        $listener = new ExceptionListener(new ApiResponseService($stack, $this->translator(), 'prod'), new NullLogger(), false);
        $event = new ExceptionEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $exception);
        $listener($event);

        return json_decode($event->getResponse()->getContent(), true);
    }
}
