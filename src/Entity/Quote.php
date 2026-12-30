<?php

namespace App\Entity;

use App\Enum\QuoteStatus;
use App\Enum\QuoteType;
use App\Repository\QuoteRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: QuoteRepository::class)]
#[ORM\Table(name: 'quote')]
#[ORM\UniqueConstraint(name: 'uniq_quote_reference', columns: ['reference'])]
#[ORM\Index(name: 'idx_quote_purge_after', columns: ['purge_after'])]
class Quote
{
    public const PURGE_INTERVAL = 'P24M';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 32)]
    private string $reference;

    #[ORM\Column(length: 16, enumType: QuoteType::class)]
    private QuoteType $type;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column(type: Types::TEXT)]
    private string $message;

    #[ORM\Column(length: 2)]
    private string $locale;

    #[ORM\Column(name: 'consent_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $consentAt;

    #[ORM\Column(name: 'consent_version', length: 32)]
    private string $consentVersion;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $selection = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $estimate = null;

    #[ORM\Column(length: 16, enumType: QuoteStatus::class)]
    private QuoteStatus $status = QuoteStatus::New;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'last_exchange_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $lastExchangeAt;

    #[ORM\Column(name: 'purge_after', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $purgeAfter;

    public function __construct(
        QuoteType $type,
        string $name,
        string $email,
        string $message,
        string $locale,
        string $consentVersion,
        \DateTimeImmutable $now
    ) {
        $this->reference = self::newReference();
        $this->type = $type;
        $this->name = $name;
        $this->email = $email;
        $this->message = $message;
        $this->locale = $locale;
        $this->consentVersion = $consentVersion;
        $this->consentAt = $now;
        $this->createdAt = $now;
        $this->recordExchange($now);
    }

    public function recordExchange(\DateTimeImmutable $at): static
    {
        $this->lastExchangeAt = $at;
        $this->purgeAfter = $at->add(new \DateInterval(self::PURGE_INTERVAL));

        return $this;
    }

    public static function newReference(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getType(): QuoteType
    {
        return $this->type;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getConsentAt(): \DateTimeImmutable
    {
        return $this->consentAt;
    }

    public function getConsentVersion(): string
    {
        return $this->consentVersion;
    }

    public function getSelection(): ?array
    {
        return $this->selection;
    }

    public function getEstimate(): ?array
    {
        return $this->estimate;
    }

    public function setSnapshot(?array $selection, ?array $estimate): static
    {
        $this->selection = $selection;
        $this->estimate = $estimate;

        return $this;
    }

    public function getStatus(): QuoteStatus
    {
        return $this->status;
    }

    public function setStatus(QuoteStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastExchangeAt(): \DateTimeImmutable
    {
        return $this->lastExchangeAt;
    }

    public function getPurgeAfter(): \DateTimeImmutable
    {
        return $this->purgeAfter;
    }
}
