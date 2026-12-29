<?php

namespace App\Command;

use App\Entity\Locale;
use App\Entity\Picture;
use App\Entity\PictureI18n;
use App\Entity\Project;
use App\Entity\ProjectI18n;
use App\Entity\Status;
use App\Entity\Tag;
use App\Entity\Technology;
use App\Service\Shared\ImageUploadValidator;
use App\Service\Shared\PictureFileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(name: 'app:seed:example-project')]
class SeedExampleProjectCommand extends Command
{
    private const ALLOWED_ENVIRONMENTS = ['dev', 'test'];
    private const IMAGE_WIDTH = 1600;
    private const IMAGE_HEIGHT = 1000;
    private const IMAGE_COUNT = 3;
    private const GALLERY_PICTURE_SLUG_PREFIX = 'example-project-capture-';
    private const SINGLE_IMAGE_PICTURE_SLUG_PREFIX = 'example-project-single-image-capture-';
    private const CREATION_DATE = '2025-01-15';
    private const DURATION_WEEKS = 6;

    private const GALLERY_PROJECT = [
        'fr' => [
            'label' => 'Projet exemple',
            'slug' => 'projet-exemple',
            'description' => 'Ceci est un projet exemple destiné à tester la fiche projet avec sa galerie de captures.',
            'shortDescription' => 'Projet exemple avec une galerie de trois captures.',
            'cvDescription' => 'Projet exemple fictif utilisé pour les tests locaux.',
            'problem' => 'Exemple : vérifier l’affichage d’une galerie d’images sur la fiche projet.',
            'solution' => 'Exemple : trois captures fictives générées automatiquement et servies par l’API.',
            'result' => 'Exemple : la section galerie s’affiche avec les trois captures.',
            'role' => 'Développeur exemple',
        ],
        'en' => [
            'label' => 'Example project',
            'slug' => 'example-project',
            'description' => 'This is an example project meant to test the project page with its screenshot gallery.',
            'shortDescription' => 'Example project with a gallery of three screenshots.',
            'cvDescription' => 'Fictional example project used for local testing.',
            'problem' => 'Example: check how an image gallery is displayed on the project page.',
            'solution' => 'Example: three fictional screenshots generated automatically and served by the API.',
            'result' => 'Example: the gallery section shows the three screenshots.',
            'role' => 'Example developer',
        ],
        'ko' => [
            'label' => '예시 프로젝트',
            'slug' => '예시-프로젝트',
            'description' => '프로젝트 상세 페이지와 스크린샷 갤러리를 테스트하기 위한 예시 프로젝트입니다.',
            'shortDescription' => '스크린샷 세 장이 포함된 예시 프로젝트입니다.',
            'cvDescription' => '로컬 테스트에 사용하는 가상의 예시 프로젝트입니다.',
            'problem' => '예시: 프로젝트 상세 페이지에서 이미지 갤러리가 표시되는지 확인합니다.',
            'solution' => '예시: 자동으로 생성된 가상의 스크린샷 세 장을 API가 제공합니다.',
            'result' => '예시: 갤러리 섹션에 스크린샷 세 장이 표시됩니다.',
            'role' => '예시 개발자',
        ],
    ];

    private const BARE_PROJECT = [
        'fr' => [
            'label' => 'Projet exemple sans galerie',
            'slug' => 'projet-exemple-sans-galerie',
            'description' => 'Ceci est un projet exemple sans image, pour vérifier que la section galerie disparaît.',
            'shortDescription' => 'Projet exemple sans galerie.',
            'cvDescription' => 'Projet exemple fictif sans image.',
            'problem' => 'Exemple : vérifier le comportement sans image.',
            'solution' => 'Exemple : aucune capture n’est rattachée au projet.',
            'result' => 'Exemple : la section galerie n’est pas affichée.',
            'role' => 'Développeur exemple',
        ],
        'en' => [
            'label' => 'Example project without gallery',
            'slug' => 'example-project-without-gallery',
            'description' => 'This is an example project without any image, to check that the gallery section disappears.',
            'shortDescription' => 'Example project without gallery.',
            'cvDescription' => 'Fictional example project without images.',
            'problem' => 'Example: check the behavior without any image.',
            'solution' => 'Example: no screenshot is attached to the project.',
            'result' => 'Example: the gallery section is not displayed.',
            'role' => 'Example developer',
        ],
        'ko' => [
            'label' => '갤러리 없는 예시 프로젝트',
            'slug' => '갤러리-없는-예시-프로젝트',
            'description' => '갤러리 섹션이 사라지는지 확인하기 위한 이미지 없는 예시 프로젝트입니다.',
            'shortDescription' => '갤러리가 없는 예시 프로젝트입니다.',
            'cvDescription' => '이미지가 없는 가상의 예시 프로젝트입니다.',
            'problem' => '예시: 이미지가 없을 때의 동작을 확인합니다.',
            'solution' => '예시: 프로젝트에 연결된 스크린샷이 없습니다.',
            'result' => '예시: 갤러리 섹션이 표시되지 않습니다.',
            'role' => '예시 개발자',
        ],
    ];

    private const SINGLE_IMAGE_PROJECT = [
        'fr' => [
            'label' => 'Projet exemple image unique',
            'slug' => 'projet-exemple-image-unique',
            'description' => 'Ceci est un projet exemple avec une seule capture, pour voir le rendu d’une galerie d’une image.',
            'shortDescription' => 'Projet exemple avec une seule capture.',
            'cvDescription' => 'Projet exemple fictif avec une image unique.',
            'problem' => 'Exemple : vérifier le rendu d’une galerie ne contenant qu’une image.',
            'solution' => 'Exemple : une seule capture fictive générée automatiquement est rattachée au projet.',
            'result' => 'Exemple : la section galerie s’affiche avec une seule capture.',
            'role' => 'Développeur exemple',
        ],
        'en' => [
            'label' => 'Example project single image',
            'slug' => 'example-project-single-image',
            'description' => 'This is an example project with a single screenshot, to see how a one-image gallery is rendered.',
            'shortDescription' => 'Example project with a single screenshot.',
            'cvDescription' => 'Fictional example project with a single image.',
            'problem' => 'Example: check how a gallery containing only one image is rendered.',
            'solution' => 'Example: a single fictional screenshot generated automatically is attached to the project.',
            'result' => 'Example: the gallery section shows a single screenshot.',
            'role' => 'Example developer',
        ],
        'ko' => [
            'label' => '이미지 하나인 예시 프로젝트',
            'slug' => '이미지-하나인-예시-프로젝트',
            'description' => '이미지가 한 장뿐인 갤러리가 어떻게 표시되는지 확인하기 위한 예시 프로젝트입니다.',
            'shortDescription' => '스크린샷이 한 장뿐인 예시 프로젝트입니다.',
            'cvDescription' => '이미지가 한 장뿐인 가상의 예시 프로젝트입니다.',
            'problem' => '예시: 이미지가 한 장뿐인 갤러리의 표시를 확인합니다.',
            'solution' => '예시: 자동으로 생성된 가상의 스크린샷 한 장을 프로젝트에 연결합니다.',
            'result' => '예시: 갤러리 섹션에 스크린샷 한 장이 표시됩니다.',
            'role' => '예시 개발자',
        ],
    ];

    private const ALTS = [
        'fr' => 'Capture d’écran exemple %d',
        'en' => 'Example screenshot %d',
        'ko' => '예시 스크린샷 %d',
    ];

    private const SERIES_MAX = 50;
    private const SERIES_LONG_TITLE_INDEX = 4;
    private const SERIES_NO_KOREAN_INDEX = 6;
    private const SERIES_IMAGE_EVERY = 5;
    private const SERIES_SLUGS = [
        'fr' => 'projet-exemple-liste-%s',
        'en' => 'example-list-%s',
        'ko' => '예시-목록-%s',
    ];
    private const SERIES_LABELS = [
        'fr' => 'Projet exemple liste %s',
        'en' => 'Example list project %s',
        'ko' => '예시 목록 프로젝트 %s',
    ];
    private const SERIES_LONG_LABELS = [
        'fr' => 'Projet exemple liste %s avec un titre exemple volontairement très long afin de tester le retour à la ligne et la troncature dans la grille',
        'en' => 'Example list project %s with a deliberately very long example title to test line wrapping and truncation in the grid',
        'ko' => '예시 목록 프로젝트 %s: 그리드에서 줄바꿈과 말줄임 처리가 올바르게 동작하는지 확인하기 위해 일부러 매우 길게 만든 예시 프로젝트 제목입니다',
    ];
    private const SERIES_TEXTS = [
        'fr' => [
            'description' => 'Projet exemple %s destiné à remplir la liste des projets.',
            'shortDescription' => 'Projet exemple de liste %s.',
            'cvDescription' => 'Projet exemple fictif %s pour les tests de liste.',
            'problem' => 'Exemple : tester l’affichage d’une longue liste de projets.',
            'solution' => 'Exemple : générer des projets fictifs variés.',
            'result' => 'Exemple : la liste et la grille se remplissent.',
            'role' => 'Développeur exemple',
        ],
        'en' => [
            'description' => 'Example project %s meant to fill the project list.',
            'shortDescription' => 'Example list project %s.',
            'cvDescription' => 'Fictional example project %s for list testing.',
            'problem' => 'Example: test how a long list of projects is displayed.',
            'solution' => 'Example: generate varied fictional projects.',
            'result' => 'Example: the list and the grid get filled.',
            'role' => 'Example developer',
        ],
        'ko' => [
            'description' => '프로젝트 목록을 채우기 위한 예시 프로젝트 %s입니다.',
            'shortDescription' => '목록용 예시 프로젝트 %s입니다.',
            'cvDescription' => '목록 테스트를 위한 가상의 예시 프로젝트 %s입니다.',
            'problem' => '예시: 긴 프로젝트 목록의 표시를 테스트합니다.',
            'solution' => '예시: 다양한 가상의 프로젝트를 생성합니다.',
            'result' => '예시: 목록과 그리드가 채워집니다.',
            'role' => '예시 개발자',
        ],
    ];

    private const PALETTE = [[200, 60, 60], [60, 160, 90], [60, 90, 200]];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PictureFileStorage $storage,
        private readonly ImageUploadValidator $imageValidator,
        private readonly Filesystem $filesystem,
        private readonly TranslatorInterface $translator,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        #[Autowire('%app.upload_dir%')]
        private readonly string $uploadDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription($this->translator->trans('command.seed_example_project.description'))
            ->addOption('reset', null, InputOption::VALUE_NONE, $this->translator->trans('command.seed_example_project.option_reset'))
            ->addOption('without-gallery', null, InputOption::VALUE_NONE, $this->translator->trans('command.seed_example_project.option_without_gallery'))
            ->addOption('single-image', null, InputOption::VALUE_NONE, $this->translator->trans('command.seed_example_project.option_single_image'))
            ->addOption('repair', null, InputOption::VALUE_NONE, $this->translator->trans('command.seed_example_project.option_repair'))
            ->addOption('count', null, InputOption::VALUE_REQUIRED, $this->translator->trans('command.seed_example_project.option_count'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!in_array($this->environment, self::ALLOWED_ENVIRONMENTS, true)) {
            $io->error($this->translator->trans('command.seed_example_project.forbidden', ['%env%' => $this->environment]));

            return Command::FAILURE;
        }

        $locales = $this->locales();
        $status = $this->em->getRepository(Status::class)->findOneBy([], ['id' => 'ASC']);

        if ($locales === null || $status === null) {
            $io->error($this->translator->trans('command.seed_example_project.missing_reference_data'));

            return Command::FAILURE;
        }

        $count = 0;
        if ($input->getOption('count') !== null) {
            $count = filter_var($input->getOption('count'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::SERIES_MAX]]);
            if ($count === false) {
                $io->error($this->translator->trans('command.seed_example_project.invalid_count', ['%max%' => self::SERIES_MAX]));

                return Command::FAILURE;
            }
        }

        $definitions = [[self::GALLERY_PROJECT, self::IMAGE_COUNT, self::GALLERY_PICTURE_SLUG_PREFIX, []]];
        if ($input->getOption('without-gallery')) {
            $definitions[] = [self::BARE_PROJECT, 0, self::GALLERY_PICTURE_SLUG_PREFIX, []];
        }
        if ($input->getOption('single-image')) {
            $definitions[] = [self::SINGLE_IMAGE_PROJECT, 1, self::SINGLE_IMAGE_PICTURE_SLUG_PREFIX, []];
        }
        if ($count > 0) {
            $statuses = $this->em->getRepository(Status::class)->findBy([], ['id' => 'ASC']);
            $tags = $this->em->getRepository(Tag::class)->findBy([], ['id' => 'ASC'], 20);
            $technologies = $this->em->getRepository(Technology::class)->findBy([], ['id' => 'ASC'], 20);

            for ($number = 1; $number <= $count; ++$number) {
                $definitions[] = $this->seriesDefinition($number, $statuses, $tags, $technologies);
            }
        }

        $current = null;
        $incomplete = false;

        try {
            if ($input->getOption('reset')) {
                foreach ([self::GALLERY_PROJECT, self::BARE_PROJECT, self::SINGLE_IMAGE_PROJECT] as $translations) {
                    $current = $translations['en']['slug'];
                    $existing = $this->findProject($translations);
                    if ($existing !== null) {
                        $id = $existing->getId();
                        $this->purge($existing);
                        $io->writeln($this->translator->trans('command.seed_example_project.deleted', ['%id%' => $id]));
                    }
                }

                foreach ($this->seriesProjects() as $seriesProject) {
                    $id = $seriesProject->getId();
                    $this->purge($seriesProject);
                    $io->writeln($this->translator->trans('command.seed_example_project.deleted', ['%id%' => $id]));
                }
            }

            foreach ($definitions as [$translations, $imageCount, $slugPrefix, $extra]) {
                $current = $translations['en']['slug'];
                $existing = $this->findProject($translations);
                if ($existing !== null) {
                    $missing = $this->missing($existing, $imageCount, array_keys($translations));

                    if ($missing === []) {
                        $io->warning($this->translator->trans('command.seed_example_project.exists', [
                            '%slug%' => $current,
                            '%id%' => $existing->getId(),
                        ]));

                        continue;
                    }

                    if (!$input->getOption('repair')) {
                        $io->warning($this->translator->trans('command.seed_example_project.incomplete', [
                            '%slug%' => $current,
                            '%id%' => $existing->getId(),
                            '%details%' => implode('; ', $missing),
                        ]));
                        $incomplete = true;

                        continue;
                    }

                    $id = $existing->getId();
                    $this->purge($existing);
                    $io->writeln($this->translator->trans('command.seed_example_project.deleted', ['%id%' => $id]));
                }

                $project = $this->createProject($translations, $locales, $extra['status'] ?? $status, $imageCount, $slugPrefix, $extra);
                $io->success($this->translator->trans('command.seed_example_project.created', [
                    '%slug%' => $current,
                    '%id%' => $project->getId(),
                    '%count%' => $project->getPicture()->count(),
                ]));
            }
        } catch (\Throwable $exception) {
            $io->error($this->translator->trans('command.seed_example_project.failed', [
                '%slug%' => (string) $current,
                '%message%' => $exception->getMessage(),
            ]));

            return Command::FAILURE;
        }

        return $incomplete ? Command::FAILURE : Command::SUCCESS;
    }

    private function missing(Project $project, int $expectedImages, array $projectCodes): array
    {
        $problems = [];
        $codes = array_keys(self::ALTS);

        $present = array_map(static fn (ProjectI18n $i18n): ?string => $i18n->getLocale()?->getShortened(), $project->getI18n()->toArray());
        $absent = array_diff($projectCodes, $present);
        if ($absent !== []) {
            $problems[] = $this->translator->trans('command.seed_example_project.missing_i18n', ['%locales%' => implode(', ', $absent)]);
        }

        $pictures = $project->getPicture()->toArray();
        if (count($pictures) !== $expectedImages) {
            $problems[] = $this->translator->trans('command.seed_example_project.missing_pictures', [
                '%expected%' => $expectedImages,
                '%actual%' => count($pictures),
            ]);
        }

        foreach ($pictures as $picture) {
            $alts = array_map(static fn (PictureI18n $i18n): ?string => $i18n->getLocale()?->getShortened(), $picture->getI18n()->toArray());
            $absent = array_diff($codes, $alts);
            if ($absent !== []) {
                $problems[] = $this->translator->trans('command.seed_example_project.missing_alt', [
                    '%picture%' => $picture->getSlug(),
                    '%locales%' => implode(', ', $absent),
                ]);
            }

            if (!is_file($this->uploadDir . '/' . $picture->getPath())) {
                $problems[] = $this->translator->trans('command.seed_example_project.missing_file', ['%path%' => $picture->getPath()]);
            }
        }

        return $problems;
    }

    private function locales(): ?array
    {
        $locales = [];
        foreach (array_keys(self::ALTS) as $code) {
            $locale = $this->em->getRepository(Locale::class)->findOneBy(['shortened' => $code]);
            if ($locale === null) {
                return null;
            }

            $locales[$code] = $locale;
        }

        return $locales;
    }

    private function seriesDefinition(int $number, array $statuses, array $tags, array $technologies): array
    {
        $suffix = sprintf('%02d', $number);
        $withCaseStudy = $number % 2 === 0;
        $withoutShort = $number % 3 === 0;
        $translations = [];

        foreach (self::SERIES_SLUGS as $code => $slug) {
            if ($number === self::SERIES_NO_KOREAN_INDEX && $code === 'ko') {
                continue;
            }

            $texts = self::SERIES_TEXTS[$code];
            $labels = $number === self::SERIES_LONG_TITLE_INDEX ? self::SERIES_LONG_LABELS : self::SERIES_LABELS;
            $values = [
                'label' => sprintf($labels[$code], $suffix),
                'slug' => sprintf($slug, $suffix),
                'description' => sprintf($texts['description'], $suffix),
                'cvDescription' => sprintf($texts['cvDescription'], $suffix),
            ];

            if (!$withoutShort) {
                $values['shortDescription'] = sprintf($texts['shortDescription'], $suffix);
            }

            if ($withCaseStudy) {
                $values += array_intersect_key($texts, array_flip(['problem', 'solution', 'result', 'role']));
            }

            $translations[$code] = $values;
        }

        $extra = [
            'date' => (new \DateTimeImmutable(self::CREATION_DATE))->modify(sprintf('-%d days', $number * 17)),
            'weeks' => $withCaseStudy ? 2 + $number % 10 : null,
            'tags' => $this->rotate($tags, $number),
            'technologies' => $this->rotate($technologies, $number),
        ];

        if ($statuses !== []) {
            $extra['status'] = $statuses[($number - 1) % count($statuses)];
        }

        $imageCount = $number % self::SERIES_IMAGE_EVERY === 0 ? 1 : 0;

        return [$translations, $imageCount, 'example-list-' . $suffix . '-capture-', $extra];
    }

    private function rotate(array $items, int $number): array
    {
        if ($items === []) {
            return [];
        }

        $selected = [];
        $size = min(count($items), 1 + $number % 3);
        for ($offset = 0; $offset < $size; ++$offset) {
            $selected[] = $items[($number + $offset) % count($items)];
        }

        return $selected;
    }

    private function seriesProjects(): array
    {
        $slugs = [];
        for ($number = 1; $number <= self::SERIES_MAX; ++$number) {
            foreach (self::SERIES_SLUGS as $slug) {
                $slugs[] = sprintf($slug, sprintf('%02d', $number));
            }
        }

        return $this->em->createQueryBuilder()
            ->select('DISTINCT p')
            ->from(Project::class, 'p')
            ->innerJoin('p.i18n', 'i')
            ->where('p.isExample = true')
            ->andWhere('i.slug IN (:slugs)')
            ->setParameter('slugs', $slugs)
            ->getQuery()
            ->getResult();
    }

    private function findProject(array $translations): ?Project
    {
        foreach ($translations as $values) {
            $i18n = $this->em->getRepository(ProjectI18n::class)->findOneBy(['slug' => $values['slug']]);
            if ($i18n?->getProject()?->isExample()) {
                return $i18n->getProject();
            }
        }

        return null;
    }

    private function createProject(array $translations, array $locales, Status $status, int $imageCount, string $slugPrefix, array $extra = []): Project
    {
        $project = (new Project())
            ->setIsHidden(false)
            ->setIsExample(true)
            ->setStatus($status)
            ->setCreationDate($extra['date'] ?? new \DateTimeImmutable(self::CREATION_DATE))
            ->setDurationWeeks(array_key_exists('weeks', $extra) ? $extra['weeks'] : self::DURATION_WEEKS);

        foreach ($extra['tags'] ?? [] as $tag) {
            $project->addTag($tag);
        }

        foreach ($extra['technologies'] ?? [] as $technology) {
            $project->addTechnology($technology);
        }

        foreach ($translations as $code => $values) {
            $project->addI18n(
                (new ProjectI18n())
                    ->setLabel($values['label'])
                    ->setSlug($values['slug'])
                    ->setDescription($values['description'])
                    ->setShortDescription($values['shortDescription'] ?? null)
                    ->setCvDescription($values['cvDescription'])
                    ->setProblem($values['problem'] ?? null)
                    ->setSolution($values['solution'] ?? null)
                    ->setResult($values['result'] ?? null)
                    ->setRole($values['role'] ?? null)
                    ->setLocale($locales[$code])
            );
        }

        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            $this->em->persist($project);
            $this->em->flush();

            for ($index = 1; $index <= $imageCount; ++$index) {
                $this->createPicture($project, $locales, $index, $slugPrefix, $translations['en']['slug']);
            }

            $connection->commit();
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            if ($project->getId() !== null) {
                $this->filesystem->remove($this->uploadDir . '/projects/' . $project->getId());
            }

            throw $exception;
        }

        return $project;
    }

    private function createPicture(Project $project, array $locales, int $index, string $slugPrefix, string $projectSlug): void
    {
        $file = $this->generateImage($index, $projectSlug);
        $image = $this->imageValidator->validate($file);
        $sha256 = hash_file('sha256', $file->getPathname());
        $path = $this->storage->store($file, (int) $project->getId(), $image['extension']);

        $picture = (new Picture())
            ->setSlug($slugPrefix . $index)
            ->setLabel(basename($path))
            ->setPath($path)
            ->setBytesSize($image['size'])
            ->setMimeType($image['mime'])
            ->setWidth($image['width'])
            ->setHeight($image['height'])
            ->setSha256($sha256);

        foreach (self::ALTS as $code => $alt) {
            $picture->addI18n(
                (new PictureI18n())
                    ->setAlt(sprintf($alt, $index))
                    ->setLocale($locales[$code])
            );
        }

        $project->addPicture($picture);

        try {
            $this->em->persist($picture);
            $this->em->flush();
        } catch (\Throwable $exception) {
            $this->storage->delete($path);

            throw $exception;
        }
    }

    private function generateImage(int $index, string $projectSlug): UploadedFile
    {
        $image = imagecreatetruecolor(self::IMAGE_WIDTH, self::IMAGE_HEIGHT);
        [$red, $green, $blue] = self::PALETTE[($index - 1) % count(self::PALETTE)];

        for ($y = 0; $y < self::IMAGE_HEIGHT; ++$y) {
            $shade = (int) (60 * $y / self::IMAGE_HEIGHT);
            imageline($image, 0, $y, self::IMAGE_WIDTH - 1, $y, imagecolorallocate($image, min(255, $red + $shade), min(255, $green + $shade), min(255, $blue + $shade)));
        }

        imagestring($image, 5, 40, 40, sprintf('example capture %d (%s)', $index, $projectSlug), imagecolorallocate($image, 255, 255, 255));

        $path = tempnam(sys_get_temp_dir(), 'example-capture-');
        imagepng($image, $path);

        return new UploadedFile($path, sprintf('example-capture-%d.png', $index), 'image/png', null, true);
    }

    private function purge(Project $project): void
    {
        $id = (int) $project->getId();
        $paths = [];

        foreach ($project->getPicture()->toArray() as $picture) {
            $paths[] = $picture->getPath();
            $this->em->remove($picture);
        }

        $this->em->remove($project);
        $this->em->flush();

        foreach ($paths as $path) {
            $this->storage->delete($path);
        }

        $this->filesystem->remove($this->uploadDir . '/projects/' . $id);
    }
}
