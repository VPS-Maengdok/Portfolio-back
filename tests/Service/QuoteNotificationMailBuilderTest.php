<?php

namespace App\Tests\Service;

use App\Tests\Support\QuoteMailFixtures;
use PHPUnit\Framework\TestCase;

final class QuoteNotificationMailBuilderTest extends TestCase
{
    use QuoteMailFixtures;

    public function testFrenchRequestIsAnsweredInFrench(): void
    {
        $quote = $this->quote();
        $email = $this->mailBuilder()->build($quote);

        self::assertSame('[FR] Nouvelle demande de devis ' . $quote->getReference(), $email->getSubject());
        self::assertStringStartsWith("Répondre en français.\n", $email->getTextBody());
    }

    public function testNonFrenchRequestsAreAnsweredInEnglish(): void
    {
        foreach (['en', 'ko'] as $locale) {
            $email = $this->mailBuilder()->build($this->quote(locale: $locale));

            self::assertStringStartsWith('[EN] ', $email->getSubject(), $locale);
            self::assertStringStartsWith("Répondre en anglais.\n", $email->getTextBody(), $locale);
        }
    }

    public function testKoreanRequestIsLabelledAsKorean(): void
    {
        self::assertStringContainsString('Langue de la demande : coréen', $this->mailBuilder()->build($this->quote(locale: 'ko'))->getTextBody());
    }

    public function testAddressesAndReplyTo(): void
    {
        $email = $this->mailBuilder()->build($this->quote());

        self::assertSame('sender@example.com', $email->getFrom()[0]->getAddress());
        self::assertSame('recipient@example.com', $email->getTo()[0]->getAddress());
        self::assertCount(1, $email->getReplyTo());
        self::assertSame('client@example.com', $email->getReplyTo()[0]->getAddress());
    }

    public function testQuestionBodyIsPlainTextWithTheRequestFields(): void
    {
        $quote = $this->quote();
        $email = $this->mailBuilder()->build($quote);
        $body = $email->getTextBody();

        self::assertNull($email->getHtmlBody());
        self::assertStringContainsString('Référence : ' . $quote->getReference(), $body);
        self::assertStringContainsString('Type : question', $body);
        self::assertStringContainsString('Nom : Example Name', $body);
        self::assertStringContainsString('E-mail : client@example.com', $body);
        self::assertStringContainsString("Message :\nExample message\nsecond line", $body);
        self::assertStringNotContainsString('Sélection', $body);
        self::assertStringNotContainsString('Estimation', $body);
    }

    public function testDetailedBodyListsTheSelectionAndTheEstimate(): void
    {
        $body = $this->mailBuilder()->build($this->detailedQuote())->getTextBody();

        self::assertStringContainsString('Type : devis détaillé', $body);
        self::assertStringContainsString('Sélection :', $body);
        self::assertStringContainsString('- Example type : 3 000 €', $body);
        self::assertStringContainsString('- example-feature : 600 €', $body);
        self::assertStringContainsString('- Example complexity : x1.35', $body);
        self::assertStringContainsString('Estimation : de 5 050 à 6 700 EUR, de 5 à 8 semaines', $body);
    }
}
