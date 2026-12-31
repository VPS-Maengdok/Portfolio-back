<?php

namespace App\Tests\Guard;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

final class RetentionScheduleTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = self::ROOT . '/var/retention-' . bin2hex(random_bytes(6));
        mkdir($this->directory . '/bin', 0755, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    private function fakeDocker(): void
    {
        $finder = new ExecutableFinder();
        foreach (['sh', 'flock'] as $tool) {
            if ($finder->find($tool) === null) {
                self::markTestSkipped(sprintf('The %s executable is not available', $tool));
            }
        }

        file_put_contents($this->directory . '/bin/docker', <<<'SH'
#!/bin/sh
printf '%s\n' "$*" >> "$FAKE_DOCKER_CALLS"
case "$*" in
    *app:quote:purge*) printf ' [OK] Quote requests deleted: 2 in 1 batch(es).\n'; exit 0 ;;
    *app:access-token:purge*) printf 'Exception: person@example.com Stack trace #0\n'; exit 1 ;;
    *app:messenger:purge-failed*) printf ' [OK] Failed messages deleted: 3 (older than 30 days).\n'; exit 0 ;;
esac
SH);
        chmod($this->directory . '/bin/docker', 0755);
    }

    private function execute(array $arguments = []): Process
    {
        $process = new Process(['sh', self::ROOT . '/deploy/retention.sh', ...$arguments], null, [
            'PATH' => $this->directory . '/bin:/usr/local/bin:/usr/bin:/bin',
            'HOME' => $this->directory,
            'FAKE_DOCKER_CALLS' => $this->directory . '/calls',
            'PORTFOLIO_CONTAINER' => 'example_container',
        ]);
        $process->run();

        return $process;
    }

    public function testTheCrontabIsAUserCrontabWithoutUserFieldNorMailto(): void
    {
        $content = file_get_contents(self::ROOT . '/deploy/crontab');
        $lines = array_values(array_filter(array_map('trim', explode("\n", $content)), static fn (string $line): bool => preg_match('/^[0-9*]/', $line) === 1));

        self::assertCount(1, $lines);
        self::assertSame('17 3 * * * /home/maengdok/portfolio/back/deploy/retention.sh', $lines[0]);
        self::assertStringNotContainsString('MAILTO', $content);
        self::assertStringNotContainsString('root', $content);
    }

    public function testTheScriptUsesNoHardCodedRootNorSystemLogAndTargetsTheNamedContainer(): void
    {
        $script = file_get_contents(self::ROOT . '/deploy/retention.sh');

        self::assertStringContainsString('maengdok_portfolio_back', $script);
        self::assertStringContainsString('docker exec', $script);
        self::assertStringNotContainsString('docker compose', $script);
        self::assertStringNotContainsString('/var/log', $script);
        self::assertStringNotContainsString('/opt/', $script);
        self::assertStringNotContainsString('/home/', $script);
        self::assertStringContainsString('flock -n', $script);
        self::assertTrue(is_executable(self::ROOT . '/deploy/retention.sh'));
    }

    public function testEveryRetentionCommandIsRegistered(): void
    {
        $registered = '';
        foreach (glob(self::ROOT . '/src/Command/*.php') as $file) {
            $registered .= file_get_contents($file);
        }

        foreach (['app:quote:purge', 'app:access-token:purge', 'app:messenger:purge-failed'] as $command) {
            self::assertStringContainsString("#[AsCommand(name: '" . $command . "')]", $registered);
            self::assertStringContainsString($command, file_get_contents(self::ROOT . '/deploy/retention.sh'));
        }
    }

    public function testTheLogHoldsOnlyDatesCommandsExitCodesAndNumbers(): void
    {
        $this->fakeDocker();

        $process = $this->execute();

        self::assertSame(1, $process->getExitCode());
        self::assertSame("retention: app:access-token:purge failed, exit=1\n", $process->getErrorOutput());
        $log = file_get_contents($this->directory . '/logs/portfolio-back/retention.log');
        $lines = explode("\n", trim($log));
        self::assertCount(3, $lines);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z app:quote:purge exit=0 counts=2 1$/', $lines[0]);
        self::assertMatchesRegularExpression('/^\S+ app:access-token:purge exit=1 counts=$/', $lines[1]);
        self::assertMatchesRegularExpression('/^\S+ app:messenger:purge-failed exit=0 counts=3 30$/', $lines[2]);
        self::assertStringNotContainsString('person@example.com', $log);
        self::assertStringNotContainsString('Stack trace', $log);
        self::assertStringContainsString('exec example_container php bin/console app:quote:purge', file_get_contents($this->directory . '/calls'));
    }

    public function testDryRunSkipsTheCommandWithoutDryRunAndPassesTheOptionToTheOthers(): void
    {
        $this->fakeDocker();

        $process = $this->execute(['--dry-run']);

        self::assertSame(0, $process->getExitCode());
        $calls = file_get_contents($this->directory . '/calls');
        self::assertStringNotContainsString('app:access-token:purge', $calls);
        self::assertSame(2, substr_count($calls, '--dry-run'));
    }

    public function testTheLogIsRotatedToABoundedNumberOfLines(): void
    {
        $this->fakeDocker();
        mkdir($this->directory . '/logs/portfolio-back', 0700, true);
        file_put_contents($this->directory . '/logs/portfolio-back/retention.log', str_repeat("old line\n", 5000));

        $this->execute();

        self::assertLessThanOrEqual(2000, count(file($this->directory . '/logs/portfolio-back/retention.log')));
    }

    public function testASecondRunWhileOneIsInProgressExitsWithADistinctCode(): void
    {
        $this->fakeDocker();
        $logDirectory = $this->directory . '/logs/portfolio-back';
        mkdir($logDirectory, 0700, true);
        $witness = $this->directory . '/lock-held';
        $input = new InputStream();
        $holder = new Process(['flock', $logDirectory . '/retention.lock', 'sh', '-c', 'touch "$1"; read release', 'sh', $witness]);
        $holder->setInput($input);
        $holder->start();

        try {
            $deadline = microtime(true) + 5;
            while (!file_exists($witness) && microtime(true) < $deadline) {
                usleep(20000);
            }
            self::assertFileExists($witness, 'The background process never reported that it holds the lock');

            $process = $this->execute();
        } finally {
            $input->close();
            $holder->stop(2);
        }

        self::assertSame(75, $process->getExitCode());
        self::assertStringContainsString('exit=75', $process->getErrorOutput());
        self::assertStringContainsString('locked exit=75', file_get_contents($logDirectory . '/retention.log'));
        self::assertFileDoesNotExist($this->directory . '/calls');
    }
}
