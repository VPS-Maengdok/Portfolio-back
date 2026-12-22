<?php

namespace App\Controller;

use App\DTO\ServiceOfferDTO;
use App\Entity\ServiceOffer;
use App\Repository\ServiceOfferRepository;
use App\Serializer\ServiceOfferSerializer;
use App\Service\ServiceOfferService;
use App\Service\Shared\ApiResponseService;
use App\Service\Shared\LocaleRequestService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/service-offer', name: 'service_offer')]
class ServiceOfferController extends AbstractController
{
    public function __construct(
        private readonly ApiResponseService $apiResponse,
        private readonly ServiceOfferRepository $serviceOfferRepository,
        private readonly ServiceOfferSerializer $serviceOfferSerializer,
        private readonly ServiceOfferService $serviceOfferService,
        private readonly LocaleRequestService $localeRequestService
    ) {}

    #[Route('/', name: '_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $lang = $this->localeRequestService->getLocaleFromRequest($request);
        $data = $this->serviceOfferRepository->findAllWithLocale($lang->getId(), includeInactive: $this->isGranted('ROLE_ADMIN'));
        $serializer = $this->serviceOfferSerializer->list($data, $lang->getId());

        return $this->apiResponse->getApiResponse(code: 200, data: $serializer);
    }

    #[Route('/{id}', name: '_details', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function details(Request $request, int $id): JsonResponse
    {
        $isFromForm = filter_var($request->query->get('fromForm'), FILTER_VALIDATE_BOOL);
        $lang = $this->localeRequestService->getLocaleFromRequest($request);
        $data = $isFromForm ?
            $this->serviceOfferRepository->findOneWithEveryLocale($id) :
            $this->serviceOfferRepository->findOneWithLocale($id, $lang->getId(), $this->isGranted('ROLE_ADMIN'));

        if (!$data) {
            throw new NotFoundHttpException();
        }

        $serializer = $this->serviceOfferSerializer->details($data, $isFromForm, $isFromForm ? null : $lang->getId());

        return $this->apiResponse->getApiResponse(code: 200, data: $serializer);
    }

    #[Route('/', name: '_create', methods: ['POST'])]
    public function create(
        #[MapRequestPayload(
            validationGroups: ['Default', 'create'],
            acceptFormat: 'json'
        )] ServiceOfferDTO $dto
    ): JsonResponse {
        $serviceOffer = $this->serviceOfferService->create($dto);
        $serializer = $this->serviceOfferSerializer->create($serviceOffer);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.created'], $serializer);
    }

    #[Route('/{id}', name: '_update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function update(
        #[MapRequestPayload(
            validationGroups: ['Default', 'update'],
            acceptFormat: 'json'
        )] ServiceOfferDTO $dto,
        ServiceOffer $serviceOffer
    ): JsonResponse {
        $updated = $this->serviceOfferService->update($serviceOffer, $dto);
        $serializer = $this->serviceOfferSerializer->update($updated);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.updated'], $serializer);
    }

    #[Route('/{id}', name: '_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(ServiceOffer $serviceOffer): JsonResponse
    {
        $this->serviceOfferService->delete($serviceOffer);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.deleted']);
    }
}
