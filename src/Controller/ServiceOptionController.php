<?php

namespace App\Controller;

use App\DTO\ServiceOptionDTO;
use App\Entity\ServiceOption;
use App\Enum\ServiceOptionKind;
use App\Repository\ServiceOptionRepository;
use App\Serializer\ServiceOptionSerializer;
use App\Service\ServiceOptionService;
use App\Service\Shared\ApiResponseService;
use App\Service\Shared\LocaleRequestService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/service-option', name: 'service_option')]
class ServiceOptionController extends AbstractController
{
    public function __construct(
        private readonly ApiResponseService $apiResponse,
        private readonly ServiceOptionRepository $serviceOptionRepository,
        private readonly ServiceOptionSerializer $serviceOptionSerializer,
        private readonly ServiceOptionService $serviceOptionService,
        private readonly LocaleRequestService $localeRequestService
    ) {}

    #[Route('/', name: '_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $lang = $this->localeRequestService->getLocaleFromRequest($request);
        $kind = null;

        if ($request->query->has('kind')) {
            $kind = ServiceOptionKind::tryFrom((string) $request->query->get('kind'));

            if ($kind === null) {
                throw new BadRequestHttpException();
            }
        }

        $data = $this->serviceOptionRepository->findAllWithLocale($lang->getId(), $kind, $this->isGranted('ROLE_ADMIN'));
        $serializer = $this->serviceOptionSerializer->list($data, $lang->getId());

        return $this->apiResponse->getApiResponse(code: 200, data: $serializer);
    }

    #[Route('/{id}', name: '_details', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function details(Request $request, int $id): JsonResponse
    {
        $isFromForm = filter_var($request->query->get('fromForm'), FILTER_VALIDATE_BOOL);
        $lang = $this->localeRequestService->getLocaleFromRequest($request);
        $data = $isFromForm ?
            $this->serviceOptionRepository->findOneWithEveryLocale($id) :
            $this->serviceOptionRepository->findOneWithLocale($id, $lang->getId(), $this->isGranted('ROLE_ADMIN'));

        if (!$data) {
            throw new NotFoundHttpException();
        }

        $serializer = $this->serviceOptionSerializer->details($data, $isFromForm, $isFromForm ? null : $lang->getId());

        return $this->apiResponse->getApiResponse(code: 200, data: $serializer);
    }

    #[Route('/', name: '_create', methods: ['POST'])]
    public function create(
        #[MapRequestPayload(
            validationGroups: ['Default', 'create'],
            acceptFormat: 'json'
        )] ServiceOptionDTO $dto
    ): JsonResponse {
        $serviceOption = $this->serviceOptionService->create($dto);
        $serializer = $this->serviceOptionSerializer->create($serviceOption);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.created'], $serializer);
    }

    #[Route('/{id}', name: '_update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function update(
        #[MapRequestPayload(
            validationGroups: ['Default', 'update'],
            acceptFormat: 'json'
        )] ServiceOptionDTO $dto,
        ServiceOption $serviceOption
    ): JsonResponse {
        $updated = $this->serviceOptionService->update($serviceOption, $dto);
        $serializer = $this->serviceOptionSerializer->update($updated);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.updated'], $serializer);
    }

    #[Route('/{id}', name: '_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(ServiceOption $serviceOption): JsonResponse
    {
        $this->serviceOptionService->delete($serviceOption);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.deleted']);
    }
}
