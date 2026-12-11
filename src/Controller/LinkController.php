<?php

namespace App\Controller;

use App\DTO\LinkDTO;
use App\Entity\Link;
use App\Repository\LinkRepository;
use App\Serializer\LinkSerializer;
use App\Service\LinkService;
use App\Service\Shared\ApiResponseService;
use App\Service\Shared\LocaleRequestService;
use Exception;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/link', name: 'link')]
class LinkController extends AbstractController
{
    public function __construct(
        private readonly ApiResponseService $apiResponse,
        private readonly LinkRepository $linkRepository,
        private readonly LinkService $linkService,
        private readonly LinkSerializer $linkSerializer
    ) {}

    #[Route('/', name: '_list', methods: ['GET'])]
    public function list(Request $request, LocaleRequestService $localeRepository): JsonResponse
    {
        $lang = $localeRepository->getLocaleFromRequest($request);
        $data = $this->linkRepository->findAllWithLocale($lang->getId());
        $serializer = $this->linkSerializer->list($data);

        return $this->apiResponse->getApiResponse(code: 200, data: $serializer);
    }

    #[Route('/{id}', name: '_details', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function details(Request $request, Link $link, LocaleRequestService $localeRequestService): JsonResponse
    {
        if (!$link) {
            throw new Exception('Link not found.');
        }

        $isFromForm = filter_var($request->query->get('fromForm'), FILTER_VALIDATE_BOOL);
        $lang = $localeRequestService->getLocaleFromRequest($request);
        $data = $isFromForm ?
            $this->linkRepository->findOneById($link->getId()) :
            $this->linkRepository->findOneWithLocale($link->getId(), $lang->getId());

        if (!$data) {
            throw new NotFoundHttpException();
        }

        $serializer = $this->linkSerializer->details($data, $isFromForm, $isFromForm ? null : $lang->getId());

        return $this->apiResponse->getApiResponse(code: 200, data: $serializer);
    }

    #[Route('/', name: '_create', methods: ['POST'])]
    public function create(
        #[MapRequestPayload(
            validationGroups: ['Default', 'create'],
            acceptFormat: 'json'
        )] LinkDTO $dto
    ): JsonResponse {
        $link = $this->linkService->create($dto);
        $serializer = $this->linkSerializer->create($link);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.created'], $serializer);
    }

    #[Route('/{id}', name: '_update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function update(
        #[MapRequestPayload(
            validationGroups: ['Default', 'update'],
            acceptFormat: 'json'
        )] LinkDTO $dto,
        Link $link
    ): JsonResponse {
        if (!$link) {
            throw new Exception('Link not found.');
        }

        $linkService = $this->linkService->update($link, $dto);
        $serializer = $this->linkSerializer->update($linkService);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.updated'], $serializer);
    }

    #[Route('/{id}', name: '_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(Link $link): JsonResponse
    {
        if (!$link) {
            throw new Exception('Link not found.');
        }

        $this->linkService->delete($link);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.deleted']);
    }

    #[Route('/search', name: '_search', methods: ['GET'])]
    public function linkByLabel(Request $request, LocaleRequestService $localeRepository): JsonResponse
    {
        $lang = $localeRepository->getLocaleFromRequest($request);
        $query = $request->query->get('label');

        if (!is_string($query) || $query === '') {
            throw new BadRequestHttpException();
        }

        $data = $this->linkRepository->findOneByI18nLabel($query, $lang->getId());

        if (!$data) {
            throw new NotFoundHttpException();
        }

        $serializer = $this->linkSerializer->details($data);

        return $this->apiResponse->getApiResponse(200, data: $serializer);
    }
}
