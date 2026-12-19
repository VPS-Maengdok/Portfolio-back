<?php

namespace App\Controller;

use App\DTO\ProjectDTO;
use App\Entity\Project;
use App\Repository\ProjectI18nRepository;
use App\Repository\ProjectRepository;
use App\Serializer\ProjectSerializer;
use App\Service\ProjectService;
use App\Service\Shared\ApiResponseService;
use App\Service\Shared\LocaleRequestService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[Route('/project', name: 'project')]
class ProjectController extends AbstractController
{
    public function __construct(
        private readonly ApiResponseService $apiResponse,
        private readonly ProjectSerializer $projectSerializer,
        private readonly ProjectService $projectService,
        private readonly ProjectRepository $projectRepository,
        private readonly ProjectI18nRepository $projectI18nRepository
    ) {}

    #[Route('/', name: '_list', methods: ['GET'])]
    public function list(Request $request, LocaleRequestService $localeRepository): JsonResponse
    {
        $lang = $localeRepository->getLocaleFromRequest($request);
        $data = $this->projectRepository->findAllWithLocale($lang->getId(), includeHidden: $this->isGranted('ROLE_ADMIN'));
        $serializer = $this->projectSerializer->list($data, 'list', $lang->getId());

        return $this->apiResponse->getApiResponse(code: 200, data: $serializer);
    }

    #[Route('/{id}', name: '_details', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function details(Request $request, Project $project, LocaleRequestService $localeRequestService): JsonResponse
    {
        $isFromForm = filter_var($request->query->get('fromForm'), FILTER_VALIDATE_BOOL);
        $lang = $localeRequestService->getLocaleFromRequest($request);

        return $this->detailsResponse($project->getId(), $lang->getId(), $isFromForm);
    }

    #[Route('/by-slug/{slug}', name: '_by_slug', methods: ['GET'], requirements: ['slug' => '[^/]+'])]
    public function detailsBySlug(string $slug, Request $request, LocaleRequestService $localeRequestService): JsonResponse
    {
        $lang = $localeRequestService->getLocaleFromRequest($request);
        $projectId = $this->projectI18nRepository->findProjectIdBySlug($slug, $lang->getId(), $this->isGranted('ROLE_ADMIN'));

        if ($projectId === null) {
            throw new NotFoundHttpException();
        }

        return $this->detailsResponse($projectId, $lang->getId(), false);
    }

    private function detailsResponse(int $projectId, int $localeId, bool $isFromForm): JsonResponse
    {
        $data = $isFromForm ?
            $this->projectRepository->findOneById($projectId) :
            $this->projectRepository->findOneWithLocale($projectId, $localeId, $this->isGranted('ROLE_ADMIN'));

        if (!$data) {
            throw new NotFoundHttpException();
        }

        $serializer = $this->projectSerializer->details(
            $data,
            $isFromForm,
            'details',
            $isFromForm ? null : $localeId,
            $isFromForm ? null : $this->projectI18nRepository->findAlternates($projectId),
        );

        return $this->apiResponse->getApiResponse(code: 200, data: $serializer);
    }

    #[Route('/', name: '_create', methods: ['POST'])]
    public function create(
        #[MapRequestPayload(
            validationGroups: ['Default', 'create'],
            acceptFormat: 'json'
        )] ProjectDTO $dto
    ): JsonResponse {
        $project = $this->projectService->create($dto);
        $serializer = $this->projectSerializer->create($project);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.created'], $serializer);
    }

    #[Route('/{id}', name: '_update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function update(
        #[MapRequestPayload(
            validationGroups: ['Default', 'update'],
            acceptFormat: 'json'
        )] ProjectDTO $dto,
        Project $project
    ): JsonResponse {
        $projectService = $this->projectService->update($project, $dto);
        $serializer = $this->projectSerializer->update($projectService);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.updated'], $serializer);
    }

    #[Route('/{id}', name: '_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(Project $project): JsonResponse
    {
        $this->projectService->delete($project);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.deleted']);
    }
}
