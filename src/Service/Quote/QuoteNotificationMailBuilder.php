<?php

namespace App\Service\Quote;

use App\Entity\Quote;
use App\Enum\QuoteType;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;

final class QuoteNotificationMailBuilder
{
    private const MAIL_LOCALE = 'fr';
    private const CENTS_PER_EURO = 100;

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly string $sender,
        private readonly string $recipient
    ) {}

    public function build(Quote $quote): Email
    {
        $replyInEnglish = $quote->getLocale() !== 'fr';

        return (new Email())
            ->from(new Address($this->sender))
            ->to(new Address($this->recipient))
            ->replyTo(new Address($quote->getEmail()))
            ->subject($this->trans('mail.quote.subject', [
                '%language%' => $replyInEnglish ? '[EN]' : '[FR]',
                '%reference%' => $quote->getReference(),
            ]))
            ->text($this->body($quote, $replyInEnglish));
    }

    private function body(Quote $quote, bool $replyInEnglish): string
    {
        $lines = [
            $replyInEnglish ? $this->trans('mail.quote.reply_in.en') : $this->trans('mail.quote.reply_in.fr'),
            '',
            $this->trans('mail.quote.reference', ['%value%' => $quote->getReference()]),
            $this->trans('mail.quote.type', ['%value%' => $this->typeLabel($quote->getType())]),
            $this->trans('mail.quote.name', ['%value%' => $quote->getName()]),
            $this->trans('mail.quote.email', ['%value%' => $quote->getEmail()]),
            $this->trans('mail.quote.locale', ['%value%' => $this->localeLabel($quote->getLocale())]),
            '',
            $this->trans('mail.quote.message'),
            $quote->getMessage(),
        ];

        if ($quote->getType() === QuoteType::Detailed) {
            $lines = array_merge($lines, $this->detailLines($quote));
        }

        return implode("\n", $lines) . "\n";
    }

    private function detailLines(Quote $quote): array
    {
        $lines = ['', $this->trans('mail.quote.selection')];

        foreach (($quote->getSelection()['lines'] ?? []) as $line) {
            $lines[] = $this->selectionLine($line);
        }

        $estimate = $quote->getEstimate();

        if ($estimate !== null) {
            $lines[] = '';
            $lines[] = $this->trans('mail.quote.estimate', [
                '%low%' => $this->euros($estimate['low'] ?? 0),
                '%high%' => $this->euros($estimate['high'] ?? 0),
                '%currency%' => (string) ($estimate['currency'] ?? QuoteEstimate::CURRENCY),
                '%weeksMin%' => (string) ($estimate['weeksMin'] ?? 0),
                '%weeksMax%' => (string) ($estimate['weeksMax'] ?? 0),
            ]);
        }

        return $lines;
    }

    private function selectionLine(array $line): string
    {
        $name = (string) ($line['label'] ?? $line['code'] ?? '');

        if (isset($line['price'])) {
            return $this->trans('mail.quote.line.priced', ['%label%' => $name, '%price%' => $this->euros($line['price'])]);
        }

        $multiplier = number_format(((int) ($line['multiplierHundredths'] ?? 100)) / 100, 2, '.', '');

        return $this->trans('mail.quote.line.multiplied', ['%label%' => $name, '%multiplier%' => $multiplier]);
    }

    private function typeLabel(QuoteType $type): string
    {
        return match ($type) {
            QuoteType::Detailed => $this->trans('mail.quote.type_value.detailed'),
            QuoteType::Question => $this->trans('mail.quote.type_value.question'),
        };
    }

    private function localeLabel(string $locale): string
    {
        return match ($locale) {
            'fr' => $this->trans('mail.quote.locale_value.fr'),
            'ko' => $this->trans('mail.quote.locale_value.ko'),
            default => $this->trans('mail.quote.locale_value.en'),
        };
    }

    private function euros(int|float|string $cents): string
    {
        return number_format(intdiv((int) $cents, self::CENTS_PER_EURO), 0, ',', ' ');
    }

    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'messages', self::MAIL_LOCALE);
    }
}
