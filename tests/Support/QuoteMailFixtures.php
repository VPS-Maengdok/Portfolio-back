<?php

namespace App\Tests\Support;

use App\Entity\Quote;
use App\Enum\QuoteType;
use App\Service\Quote\QuoteNotificationMailBuilder;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

trait QuoteMailFixtures
{
    private function mailBuilder(): QuoteNotificationMailBuilder
    {
        $translator = new Translator('fr');
        $translator->addLoader('yaml', new YamlFileLoader());

        foreach (['fr', 'en', 'ko'] as $locale) {
            $translator->addResource('yaml', dirname(__DIR__, 2) . "/translations/messages.{$locale}.yaml", $locale, 'messages');
        }

        return new QuoteNotificationMailBuilder($translator, 'sender@example.com', 'recipient@example.com');
    }

    private function quote(QuoteType $type = QuoteType::Question, string $locale = 'fr'): Quote
    {
        return new Quote($type, 'Example Name', 'client@example.com', "Example message\nsecond line", $locale, 'example-v1', new \DateTimeImmutable('2026-01-01 10:00:00 UTC'));
    }

    private function detailedQuote(string $locale = 'en'): Quote
    {
        return $this->quote(QuoteType::Detailed, $locale)->setSnapshot(
            ['lines' => [
                ['kind' => 'type', 'code' => 'example-type', 'label' => 'Example type', 'price' => 300000, 'multiplierHundredths' => null],
                ['kind' => 'feature', 'code' => 'example-feature', 'label' => null, 'price' => 60000, 'multiplierHundredths' => null],
                ['kind' => 'complexity', 'code' => 'example-complexity', 'label' => 'Example complexity', 'price' => null, 'multiplierHundredths' => 135],
            ]],
            ['currency' => 'EUR', 'low' => 505000, 'high' => 670000, 'weeksMin' => 5, 'weeksMax' => 8, 'catalogHash' => 'example-hash']
        );
    }
}
