<?php

namespace App\Controller;

use App\DTO\QuoteStatusDTO;
use App\Entity\Quote;
use App\Enum\QuoteStatus;
use App\Enum\QuoteType;
use App\Repository\QuoteRepository;
use App\Serializer\QuoteSerializer;
use App\Service\Quote\QuoteAdministrationService;
use App\Service\Quote\QuotePayloadGuard;
use App\Service\Shared\ApiResponseService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/quotes', name: 'quote_admin')]
class QuoteAdminController extends AbstractController
{
    public const DEFAULT_LIMIT = 20;
    public const MAX_LIMIT = 100;
    public const MAX_PAGE = 10000;

    public function __construct(
        private readonly ApiResponseService $apiResponse,
        private readonly QuoteRepository $quoteRepository,
        private readonly QuoteSerializer $quoteSerializer,
        private readonly QuoteAdministrationService $quoteAdministrationService,
        private readonly QuotePayloadGuard $quotePayloadGuard
    ) {}

    #[Route('', name: '_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $query = $request->query;
        $page = $this->positiveInt($query->get('page'), 1, self::MAX_PAGE) ?? throw new BadRequestHttpException('quote.query.invalid_page');
        $limit = $this->positiveInt($query->get('limit'), self::DEFAULT_LIMIT, self::MAX_LIMIT) ?? throw new BadRequestHttpException('quote.query.invalid_limit');
        $type = $query->has('type') ? (QuoteType::tryFrom((string) $query->get('type')) ?? throw new BadRequestHttpException('quote.query.invalid_type')) : null;
        $status = $query->has('status') ? (QuoteStatus::tryFrom((string) $query->get('status')) ?? throw new BadRequestHttpException('quote.query.invalid_status')) : null;
        $sort = $query->get('sort', 'createdAt');
        $order = strtolower((string) $query->get('order', 'desc'));

        if (!is_string($sort) || !array_key_exists($sort, QuoteRepository::SORT_FIELDS)) {
            throw new BadRequestHttpException('quote.query.invalid_sort');
        }

        if (!in_array($order, ['asc', 'desc'], true)) {
            throw new BadRequestHttpException('quote.query.invalid_order');
        }

        $result = $this->quoteRepository->findPage($page, $limit, $type, $status, $sort, $order === 'desc');

        return $this->apiResponse->getApiResponse(code: 200, data: $this->quoteSerializer->list($result['items'], $page, $limit, $result['total']));
    }

    #[Route('/{reference}', name: '_details', methods: ['GET'], requirements: ['reference' => '[0-9a-f]{32}'])]
    public function details(string $reference): JsonResponse
    {
        return $this->apiResponse->getApiResponse(code: 200, data: $this->quoteSerializer->details($this->find($reference)));
    }

    #[Route('/{reference}/status', name: '_status', methods: ['PUT'], requirements: ['reference' => '[0-9a-f]{32}'])]
    public function changeStatus(
        Request $request,
        string $reference,
        #[MapRequestPayload(acceptFormat: 'json')] QuoteStatusDTO $dto
    ): JsonResponse {
        $this->quotePayloadGuard->assertKnownFields($request->toArray(), QuoteStatusDTO::FIELDS, $dto);
        $quote = $this->quoteAdministrationService->changeStatus($this->find($reference), QuoteStatus::from($dto->status));

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.updated'], $this->quoteSerializer->details($quote));
    }

    private function find(string $reference): Quote
    {
        return $this->quoteRepository->findOneByReference($reference) ?? throw new NotFoundHttpException('quote.not_found');
    }

    private function positiveInt(mixed $value, int $default, ?int $max): ?int
    {
        if ($value === null) {
            return $default;
        }

        if (!is_string($value) || preg_match('/^[1-9][0-9]{0,8}$/', $value) !== 1 || ($max !== null && (int) $value > $max)) {
            return null;
        }

        return (int) $value;
    }
}
