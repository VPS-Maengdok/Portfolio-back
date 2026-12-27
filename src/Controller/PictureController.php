<?php

namespace App\Controller;

use App\DTO\PictureDTO;
use App\Entity\Picture;
use App\Repository\PictureRepository;
use App\Serializer\PictureSerializer;
use App\Service\PictureService;
use App\Service\Shared\ApiResponseService;
use App\Service\Shared\LocaleRequestService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/picture', name: 'picture')]
class PictureController extends AbstractController
{
    public function __construct(
        private readonly ApiResponseService $apiResponse,
        private readonly PictureRepository $pictureRepository,
        private readonly PictureService $pictureService,
        private readonly PictureSerializer $pictureSerializer
    ) {}

    #[Route('/', name: '_list', methods: ['GET'])]
    public function list(Request $request, LocaleRequestService $localeRequestService): JsonResponse
    {
        $lang = $localeRequestService->getLocaleFromRequest($request);
        $data = $this->pictureRepository->findAllVisible($this->isGranted('ROLE_ADMIN'));
        $serializer = $this->pictureSerializer->list($data, $lang->getId());

        return $this->apiResponse->getApiResponse(code: 200, data: $serializer);
    }

    #[Route('/{id}', name: '_details', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function details(Request $request, Picture $picture, LocaleRequestService $localeRequestService): JsonResponse
    {
        $lang = $localeRequestService->getLocaleFromRequest($request);
        $data = $this->pictureRepository->findOneVisible($picture->getId(), $this->isGranted('ROLE_ADMIN'));

        if (!$data) {
            throw new NotFoundHttpException();
        }

        $serializer = $this->pictureSerializer->details($data, false, $lang->getId());

        return $this->apiResponse->getApiResponse(code: 200, data: $serializer);
    }

    #[Route('/', name: '_create', methods: ['POST'])]
    public function create(
        #[MapRequestPayload(
            validationGroups: ['Default', 'create'], 
        )] PictureDTO $dto,
        #[MapUploadedFile] UploadedFile $file
    ): JsonResponse
    {
        $picture = $this->pictureService->create($dto, $file);
        $serializer = $this->pictureSerializer->create($picture);

        return $this->apiResponse->getApiResponse(201, ['result' => 'success', 'msg' => 'success.created'], $serializer);
    }

    #[Route('/{id}', name: '_update', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function update(
        #[MapRequestPayload(
            validationGroups: ['Default', 'update'], 
        )] PictureDTO $dto, 
        #[MapUploadedFile] ?UploadedFile $file,
        Picture $picture
    ): JsonResponse
    {
        $updatedPicture = $this->pictureService->update($picture, $dto, $file);
        $serializer = $this->pictureSerializer->update($updatedPicture);

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.updated'], $serializer);
    }

    #[Route('/{id}', name: '_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(Picture $picture): JsonResponse
    {
        $this->pictureService->delete($picture);
        
        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'success.deleted']);
    }
}