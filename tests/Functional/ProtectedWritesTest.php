<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[Group('database')]
final class ProtectedWritesTest extends DatabaseTestCase
{
    private function postJson(string $uri, array $headers = []): void
    {
        $this->client->request('POST', $uri . '?locale=en', server: array_merge(['CONTENT_TYPE' => 'application/json'], $headers), content: '{}');
    }

    public function testWriteWithoutTokenIsUnauthorized(): void
    {
        $this->postJson('/project/');

        self::assertResponseStatusCodeSame(401);
        self::assertSame('error.unauthorized', $this->json()['request']['key']);
    }

    public function testUnknownTokenIsRejectedByTheDatabaseLookup(): void
    {
        $this->postJson('/project/', ['HTTP_AUTHORIZATION' => 'Bearer ' . str_repeat('0', 64)]);

        self::assertResponseStatusCodeSame(401);
        self::assertSame('auth.invalid_token', $this->json()['request']['key']);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $token = $this->createToken(['ROLE_ADMIN'], '-1 hour');

        $this->postJson('/project/', ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        self::assertResponseStatusCodeSame(401);
        self::assertSame('auth.invalid_token', $this->json()['request']['key']);
    }

    public function testTokenWithoutAdminRoleIsForbidden(): void
    {
        $token = $this->createToken([]);

        $this->postJson('/project/', ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('error.forbidden', $this->json()['request']['key']);
    }

    public function testAdminUploadOfAnUnsupportedFileIsRefused(): void
    {
        $token = $this->createToken(['ROLE_ADMIN']);
        $path = tempnam(sys_get_temp_dir(), 'upload-');
        file_put_contents($path, 'this is not an image');

        try {
            $this->client->request(
                'POST',
                '/picture/?locale=en',
                ['slug' => 'example-picture', 'project' => '1'],
                ['file' => new UploadedFile($path, 'notes.txt', null, null, true)],
                ['HTTP_AUTHORIZATION' => 'Bearer ' . $token],
            );
        } finally {
            @unlink($path);
        }

        self::assertResponseStatusCodeSame(422);
        self::assertSame('upload.unsupported_type', $this->json()['request']['key']);
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM picture'));
    }
}
