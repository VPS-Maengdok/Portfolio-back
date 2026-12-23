<?php

namespace App\Controller;

use App\DTO\QuoteEstimateDTO;
use App\DTO\QuoteRequestDTO;
use App\Service\Quote\FormTokenService;
use App\Service\Quote\QuoteEstimateService;
use App\Service\Quote\QuotePayloadGuard;
use App\Service\Quote\QuoteRequestService;
use App\Service\Shared\ApiResponseService;
use App\Service\Shared\LocaleRequestService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/quotes', name: 'quote')]
class QuoteController extends AbstractController
{
    public function __construct(
        private readonly ApiResponseService $apiResponse,
        private readonly QuoteEstimateService $quoteEstimateService,
        private readonly QuotePayloadGuard $quotePayloadGuard,
        private readonly FormTokenService $formTokenService,
        private readonly QuoteRequestService $quoteRequestService,
        private readonly LocaleRequestService $localeRequestService
    ) {}

    #[Route('/estimate', name: '_estimate', methods: ['POST'])]
    public function estimate(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json')] QuoteEstimateDTO $dto
    ): JsonResponse {
        $this->quotePayloadGuard->assertKnownFields($request->toArray(), QuoteEstimateDTO::FIELDS, $dto);
        $lang = $this->localeRequestService->getLocaleFromRequest($request);
        $estimate = $this->quoteEstimateService->estimate($dto->type, $dto->complexity, $dto->delay, $dto->features, $lang->getId());

        return $this->apiResponse->getApiResponse(code: 200, data: $estimate->toArray());
    }

    #[Route('/token', name: '_token', methods: ['POST'])]
    public function token(): JsonResponse
    {
        return $this->apiResponse->getApiResponse(code: 200, data: $this->formTokenService->issue());
    }

    #[Route('', name: '_create', methods: ['POST'])]
    public function create(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json')] QuoteRequestDTO $dto
    ): JsonResponse {
        $payload = $request->toArray();
        $this->quotePayloadGuard->assertKnownFields($payload, QuoteRequestDTO::FIELDS, $dto);

        if (is_array($payload['selection'] ?? null)) {
            $this->quotePayloadGuard->assertKnownFields($payload['selection'], QuoteEstimateDTO::FIELDS, $dto, 'selection.');
        }

        $submission = $this->quoteRequestService->submit($dto);

        if ($submission->isPriceChanged()) {
            return $this->apiResponse->getApiResponse(409, ['result' => 'Conflict', 'msg' => 'quote.price_changed'], $submission->currentEstimate->toArray());
        }

        return $this->apiResponse->getApiResponse(201, ['result' => 'success', 'msg' => ''], [
            'reference' => $submission->reference,
            'createdAt' => $submission->createdAt->format(\DateTimeInterface::ATOM),
        ]);
    }
}
