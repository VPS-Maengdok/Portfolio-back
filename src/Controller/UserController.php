<?php

namespace App\Controller;

use App\Repository\AccessTokenRepository;
use App\Repository\UserRepository;
use App\Serializer\UserSerializer;
use App\Service\Shared\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/user', name: 'user')]
class UserController extends AbstractController
{
    public function __construct(
        private readonly ApiResponseService $apiResponse,
        private readonly UserSerializer $userSerializer,
        private readonly EntityManagerInterface $em,
        private readonly AccessTokenRepository $accessTokenRepository,
    ) {}

    #[Route('/', name: '_list', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function list(UserRepository $userRepository): JsonResponse
    {
        $data = $userRepository->findAll();
        $serializer = $this->userSerializer->list($data);

        return $this->apiResponse->getApiResponse(code: 200, data: $serializer);
    }

    #[Route('/me', name: 'me', methods: ['GET'])]
    public function getMyInfo(): JsonResponse
    {
        $user = $this->getUser();

        if (!$user) {
            throw new UnauthorizedHttpException('Bearer', 'auth.unauthorized');
        }

        $serializer = $this->userSerializer->details($user);

        return $this->apiResponse->getApiResponse(200, data: $serializer);
    }

    #[Route('/login', name: '_login', methods: ['POST'])]
    public function login(): never
    {
        throw new \LogicException('This method is handled by the security firewall (json_login).');
    }

    #[Route('/disconnect', name: '_disconnect', methods: ['POST'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function disconnect(Request $request): JsonResponse
    {
        $user = $this->getUser();

        $authHeader = $request->headers->get('Authorization');
        if (!$authHeader || !str_starts_with($authHeader, 'Bearer ')) {
            throw new UnauthorizedHttpException('Bearer', 'auth.missing_token');
        }

        $rawToken = trim(substr($authHeader, 7));

        $tokenEntity = $this->accessTokenRepository->findOneBy(['token' => $rawToken]);

        if (!$tokenEntity || $tokenEntity->getUser() !== $user) {
            throw new UnauthorizedHttpException('Bearer', 'auth.invalid_token');
        }

        $this->em->remove($tokenEntity);
        $this->em->flush();

        return $this->apiResponse->getApiResponse(200, ['result' => 'success', 'msg' => 'auth.disconnected']);
    }
}