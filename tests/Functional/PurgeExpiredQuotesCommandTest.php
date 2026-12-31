<?php

namespace App\Tests\Functional;

use App\Entity\Quote;
use App\Enum\QuoteStatus;
use App\Enum\QuoteType;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('database')]
final class PurgeExpiredQuotesCommandTest extends DatabaseTestCase
{
    private function quote(string $name, string $lastExchange, QuoteStatus $status = QuoteStatus::New, string $email = 'example@example.com'): Quote
    {
        $quote = new Quote(QuoteType::Question, $name, $email, 'Example message', 'en', 'example-v1', new \DateTimeImmutable($lastExchange));
        $quote->setStatus($status);
        $this->em->persist($quote);
        $this->em->flush();

        return $quote;
    }

    private function purge(array $input = []): CommandTester
    {
        $this->em->clear();
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:quote:purge'));
        $tester->execute($input);

        return $tester;
    }

    private function quoteCount(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM quote');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->em->getConnection()->executeStatement('DELETE FROM quote');
    }

    public function testExpiredQuotesAreDeletedWhateverTheirStatusAndValidOnesAreKept(): void
    {
        $old = (new \DateTimeImmutable('-25 months'))->format('c');
        foreach (QuoteStatus::cases() as $status) {
            $this->quote('Expired ' . $status->value, $old, $status);
        }
        $this->quote('Kept recent', (new \DateTimeImmutable('-1 month'))->format('c'));
        $this->quote('Kept almost expired', (new \DateTimeImmutable('-23 months'))->format('c'), QuoteStatus::Accepted);

        $tester = $this->purge();

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame(2, $this->quoteCount());
        self::assertSame(['Kept almost expired', 'Kept recent'], $this->em->getConnection()->fetchFirstColumn('SELECT name FROM quote ORDER BY name'));
    }

    public function testAnAcceptedQuoteIsPurgedLikeTheOthers(): void
    {
        $this->quote('Accepted old', (new \DateTimeImmutable('-30 months'))->format('c'), QuoteStatus::Accepted);

        $this->purge();

        self::assertSame(0, $this->quoteCount());
    }

    public function testDryRunWritesNothing(): void
    {
        $this->quote('Expired', (new \DateTimeImmutable('-30 months'))->format('c'));
        $this->quote('Kept', (new \DateTimeImmutable('-1 month'))->format('c'));

        $tester = $this->purge(['--dry-run' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame(2, $this->quoteCount());
        self::assertStringContainsString('1', $tester->getDisplay());
    }

    public function testBatchesAreBoundedAndEveryExpiredQuoteIsDeleted(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->quote('Expired ' . $i, (new \DateTimeImmutable('-30 months'))->format('c'));
        }
        $this->quote('Kept', (new \DateTimeImmutable('-1 month'))->format('c'));

        $tester = $this->purge(['--batch-size' => '2']);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame(1, $this->quoteCount());
        self::assertStringContainsString('5', $tester->getDisplay());
        self::assertStringContainsString('3', $tester->getDisplay());
    }

    public function testInvalidBatchSizeIsRefusedWithoutDeleting(): void
    {
        $this->quote('Expired', (new \DateTimeImmutable('-30 months'))->format('c'));

        foreach (['0', '-1', 'abc', '1001', '1.5'] as $value) {
            $tester = $this->purge(['--batch-size' => $value]);
            self::assertSame(2, $tester->getStatusCode(), $value);
        }
        self::assertSame(1, $this->quoteCount());
    }

    public function testAFailingBatchIsRolledBackWithoutPartialDeletionAndTheCommandFails(): void
    {
        $this->quote('Older one', (new \DateTimeImmutable('-40 months'))->format('c'));
        $this->quote('Older two', (new \DateTimeImmutable('-39 months'))->format('c'));
        $this->quote('Poison', (new \DateTimeImmutable('-30 months'))->format('c'), QuoteStatus::New, 'poison.person@example.test');
        $this->quote('Younger', (new \DateTimeImmutable('-29 months'))->format('c'));
        $connection = $this->em->getConnection();
        $connection->executeStatement("CREATE FUNCTION example_block_delete() RETURNS trigger AS \$\$ BEGIN IF OLD.name = 'Poison' THEN RAISE EXCEPTION 'blocked poison.person@example.test'; END IF; RETURN OLD; END \$\$ LANGUAGE plpgsql");
        $connection->executeStatement('CREATE TRIGGER example_block BEFORE DELETE ON quote FOR EACH ROW EXECUTE FUNCTION example_block_delete()');

        $tester = $this->purge(['--batch-size' => '2']);

        self::assertSame(1, $tester->getStatusCode());
        self::assertSame(['Younger', 'Poison'], $connection->fetchFirstColumn('SELECT name FROM quote ORDER BY name DESC'));
        $display = $tester->getDisplay();
        self::assertStringNotContainsString('Poison', $display);
        self::assertStringNotContainsString('poison.person', $display);
        self::assertStringNotContainsString('blocked', $display);
        self::assertStringNotContainsString('Stack trace', $display);
        self::assertStringContainsString('2', $display);
    }

    public function testNothingToPurgeIsASuccess(): void
    {
        $tester = $this->purge();

        self::assertSame(0, $tester->getStatusCode());
    }

    public function testOutputNeverContainsPersonalData(): void
    {
        $this->quote('Personal Name', (new \DateTimeImmutable('-30 months'))->format('c'), QuoteStatus::New, 'personal.person@example.test');

        foreach ([['--dry-run' => true], []] as $input) {
            $display = $this->purge($input)->getDisplay();

            self::assertStringNotContainsString('Personal', $display);
            self::assertStringNotContainsString('personal.person', $display);
            self::assertStringNotContainsString('example.test', $display);
        }
    }
}
