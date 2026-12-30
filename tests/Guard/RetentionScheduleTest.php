<?php

namespace App\Tests\Guard;

use PHPUnit\Framework\TestCase;

final class RetentionScheduleTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testTheCrontabRunsTheRetentionScriptDaily(): void
    {
        $lines = array_values(array_filter(array_map('trim', file(self::ROOT . '/deploy/crontab')), static fn (string $line): bool => preg_match('/^[0-9*]/', $line) === 1));

        self::assertCount(1, $lines);
        self::assertMatchesRegularExpression('#^\d{1,2} \d{1,2} \* \* \* root /opt/portfolio-back/deploy/retention\.sh$#', $lines[0]);
    }

    public function testTheScriptRunsEveryRetentionCommandAndKeepsTheirExitCodes(): void
    {
        $script = file_get_contents(self::ROOT . '/deploy/retention.sh');

        foreach (['app:quote:purge', 'app:access-token:purge', 'app:messenger:purge-failed'] as $command) {
            self::assertStringContainsString($command, $script);
            self::assertTrue(self::isRegistered($command), $command);
        }
        self::assertStringContainsString('exit=%s', $script);
        self::assertStringContainsString('exit "$status"', $script);
        self::assertStringNotContainsString('--dry-run', $script);
        self::assertTrue(is_executable(self::ROOT . '/deploy/retention.sh'));
    }

    public function testNoSchedulerServiceOrDependencyWasAdded(): void
    {
        self::assertStringNotContainsString('symfony/scheduler', file_get_contents(self::ROOT . '/composer.json'));
        self::assertStringNotContainsString('cron', strtolower(file_get_contents(self::ROOT . '/docker-compose.prod.yaml')));
    }

    private static function isRegistered(string $name): bool
    {
        foreach (glob(self::ROOT . '/src/Command/*.php') as $file) {
            if (str_contains(file_get_contents($file), "#[AsCommand(name: '" . $name . "')]")) {
                return true;
            }
        }

        return false;
    }
}
