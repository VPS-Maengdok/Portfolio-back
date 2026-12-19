<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class HiddenProjectRelationsTest extends DatabaseTestCase
{
    private function ids(array $entries): array
    {
        return array_map(static fn (array $entry): int => $entry['id'], $entries);
    }

    public function testPublicLinkListExcludesTheLinksOfAHiddenProject(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $free = $this->createLinkFor(null, null, 'free-link');
        $ofVisible = $this->createLinkFor($visible, null, 'visible-link');
        $ofHidden = $this->createLinkFor($hidden, null, 'hidden-link');

        $this->client->request('GET', '/link/?locale=en');

        self::assertResponseStatusCodeSame(200);
        $ids = $this->ids($this->json()['data']);
        self::assertContains($free->getId(), $ids);
        self::assertContains($ofVisible->getId(), $ids);
        self::assertNotContains($ofHidden->getId(), $ids);
    }

    public function testAdministratorLinkListIncludesTheLinksOfAHiddenProject(): void
    {
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $ofHidden = $this->createLinkFor($hidden, null, 'hidden-link');

        $this->client->request('GET', '/link/?locale=en', server: $this->adminHeaders());

        self::assertResponseStatusCodeSame(200);
        self::assertContains($ofHidden->getId(), $this->ids($this->json()['data']));
    }

    public function testPublicLinkDetailsOfAHiddenProjectIsNotFound(): void
    {
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $ofHidden = $this->createLinkFor($hidden, null, 'hidden-link');

        $this->client->request('GET', '/link/' . $ofHidden->getId() . '?locale=en');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('error.not_found', $this->json()['request']['key']);
    }

    public function testPublicLinkDetailsOfAVisibleProjectAndOfNoProjectAreReturned(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $ofVisible = $this->createLinkFor($visible, null, 'visible-link');
        $free = $this->createLinkFor(null, null, 'free-link');

        foreach ([$ofVisible, $free] as $link) {
            $this->client->request('GET', '/link/' . $link->getId() . '?locale=en');

            self::assertResponseStatusCodeSame(200);
            self::assertSame($link->getId(), $this->json()['data']['id']);
        }
    }

    public function testAdministratorLinkDetailsOfAHiddenProjectIsReturned(): void
    {
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $ofHidden = $this->createLinkFor($hidden, null, 'hidden-link');

        $this->client->request('GET', '/link/' . $ofHidden->getId() . '?locale=en', server: $this->adminHeaders());

        self::assertResponseStatusCodeSame(200);
        self::assertSame($hidden->getId(), $this->json()['data']['project']);
    }

    public function testPublicPictureListExcludesThePicturesOfAHiddenProject(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $free = $this->createPictureFor(null, 'free');
        $ofVisible = $this->createPictureFor($visible, 'visible');
        $ofHidden = $this->createPictureFor($hidden, 'hidden');

        $this->client->request('GET', '/picture/');

        self::assertResponseStatusCodeSame(200);
        $ids = $this->ids($this->json()['data']);
        self::assertContains($free->getId(), $ids);
        self::assertContains($ofVisible->getId(), $ids);
        self::assertNotContains($ofHidden->getId(), $ids);
    }

    public function testAdministratorPictureListIncludesThePicturesOfAHiddenProject(): void
    {
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $ofHidden = $this->createPictureFor($hidden, 'hidden');

        $this->client->request('GET', '/picture/', server: $this->adminHeaders());

        self::assertResponseStatusCodeSame(200);
        self::assertContains($ofHidden->getId(), $this->ids($this->json()['data']));
    }

    public function testPublicPictureDetailsOfAHiddenProjectIsNotFound(): void
    {
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $ofHidden = $this->createPictureFor($hidden, 'hidden');

        $this->client->request('GET', '/picture/' . $ofHidden->getId());

        self::assertResponseStatusCodeSame(404);
        self::assertSame('error.not_found', $this->json()['request']['key']);
    }

    public function testPublicPictureDetailsOfAVisibleProjectAndOfNoProjectAreReturned(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $ofVisible = $this->createPictureFor($visible, 'visible');
        $free = $this->createPictureFor(null, 'free');

        foreach ([$ofVisible, $free] as $picture) {
            $this->client->request('GET', '/picture/' . $picture->getId());

            self::assertResponseStatusCodeSame(200);
            self::assertSame($picture->getId(), $this->json()['data']['id']);
        }
    }

    public function testAdministratorPictureDetailsOfAHiddenProjectIsReturned(): void
    {
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $ofHidden = $this->createPictureFor($hidden, 'hidden');

        $this->client->request('GET', '/picture/' . $ofHidden->getId(), server: $this->adminHeaders());

        self::assertResponseStatusCodeSame(200);
        self::assertSame($ofHidden->getId(), $this->json()['data']['id']);
    }

    public function testCurriculumLinkCollectionExcludesTheLinksOfAHiddenProjectForThePublic(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $curriculum = $this->createCurriculumWith($visible, $hidden);
        $free = $this->createLinkFor(null, $curriculum, 'free-link');
        $ofVisible = $this->createLinkFor($visible, $curriculum, 'visible-link');
        $ofHidden = $this->createLinkFor($hidden, $curriculum, 'hidden-link');

        $this->client->request('GET', '/curriculum/' . $curriculum->getId() . '?locale=en');

        self::assertResponseStatusCodeSame(200);
        $ids = $this->ids($this->json()['data']['link']);
        sort($ids);
        self::assertSame([$free->getId(), $ofVisible->getId()], $ids);
        self::assertNotContains($ofHidden->getId(), $ids);
    }

    public function testCurriculumLinkCollectionIncludesTheLinksOfAHiddenProjectForAnAdministrator(): void
    {
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $curriculum = $this->createCurriculumWith($hidden);
        $ofHidden = $this->createLinkFor($hidden, $curriculum, 'hidden-link');

        $this->client->request('GET', '/curriculum/' . $curriculum->getId() . '?locale=en', server: $this->adminHeaders());

        self::assertResponseStatusCodeSame(200);
        self::assertContains($ofHidden->getId(), $this->ids($this->json()['data']['link']));
    }

    public function testLinkSearchFindsAFreeLink(): void
    {
        $label = 'search-' . bin2hex(random_bytes(4));
        $free = $this->createLinkFor(null, null, $label);

        $this->client->request('GET', '/link/search?locale=en&label=' . $label);

        self::assertResponseStatusCodeSame(200);
        self::assertSame($free->getId(), $this->json()['data']['id']);
    }

    public function testLinkSearchIgnoresALinkAttachedToAProjectEvenWhenNotFlagged(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $label = 'search-' . bin2hex(random_bytes(4));
        $this->createLinkFor($visible, null, $label, false);

        $this->client->request('GET', '/link/search?locale=en&label=' . $label);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('error.not_found', $this->json()['request']['key']);
    }

    public function testLinkSearchIgnoresALinkOfAHiddenProject(): void
    {
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $label = 'search-' . bin2hex(random_bytes(4));
        $this->createLinkFor($hidden, null, $label, false);

        $this->client->request('GET', '/link/search?locale=en&label=' . $label);

        self::assertResponseStatusCodeSame(404);
    }
}
