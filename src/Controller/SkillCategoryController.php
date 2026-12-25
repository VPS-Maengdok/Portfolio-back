<?php

namespace App\Controller;

use App\DTO\SkillCategoryDTO;
use App\Entity\SkillCategory;
use App\Repository\SkillCategoryRepository;
use App\Serializer\SkillCategorySerializer;
use App\Service\Shared\ApiResponseService;
use App\Service\Shared\LocaleRequestService;
use App\Service\SkillCategoryService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/skill-category', name: 'skill_category')]
class SkillCategoryController extends AbstractController
{
    public function __construct(
        private readonly ApiResponseService $apiResponse,
        private readonly SkillCategoryRepository $skillCategoryRepository,
        private readonly SkillCategorySerializer $skillCategorySerializer,
        private readonly SkillCategoryService $skillCategoryService,
        private readonly LocaleRequestService $localeRequestService
    ) {}

    #[Route('/', name: '_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $lang = $this->localeRequestService->getLocaleFromRequest($request);
        $data = $this->skillCategoryRepository->findAllWithLocale($lang->getId());

        return $this->apiResponse->getApiResponse(code: 200, data: $this->skillCategorySerializer->list($data, $lang->getId()));
    }

    #[Route('/{id}', name: '_details', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function details(Request $request, int $id): JsonResponse
    {
        $isFromForm = filter_var($request->query->get('fromForm'), FILTER_VALIDATE_BOOL);
        $lang = $this->localeRequestService->getLocaleFromRequest($request);
        $data = $isFromForm ?
            $this->skillCategoryRepository->findOneWithEveryLocale($id) :
            $this->skillCategoryRepository->findOneWithLocale($id, $lang->getId());

        if (!$data) {
            throw new NotFoundHttpException();
        }

        $serializer = $this->skillCategorySerializer->details($data, $isFromForm, $isFromForm ? null : $lang->getId());

        return $this->apiResponse->getApiResponse(code: 200, data: $serializer);
    }

    #[Route('/', name: '_create', methods: ['POST'])]
    public function create(
        #[MapRequestPayload(
            validationGroups: ['Default', 'create'],
            acceptFormat: 'json'
        )] SkillCategoryDTO $dto
    ): JsonResponse {
        $category = $this->skillCategoryService->create($dto);
        $serializer = $this->skillCategorySerializer->create($category);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.created'], $serializer);
    }

    #[Route('/{id}', name: '_update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function update(
        #[MapRequestPayload(
            validationGroups: ['Default', 'update'],
            acceptFormat: 'json'
        )] SkillCategoryDTO $dto,
        SkillCategory $skillCategory
    ): JsonResponse {
        $updated = $this->skillCategoryService->update($skillCategory, $dto);
        $serializer = $this->skillCategorySerializer->update($updated);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.updated'], $serializer);
    }

    #[Route('/{id}', name: '_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(SkillCategory $skillCategory): JsonResponse
    {
        $this->skillCategoryService->delete($skillCategory);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.deleted']);
    }
}
