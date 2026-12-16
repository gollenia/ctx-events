<?php

declare(strict_types=1);

namespace Contexis\Events\Payment\Infrastructure\Gateways\Mollie;

use Contexis\Events\Booking\Domain\Booking;
use Contexis\Events\Booking\Presentation\BookingReturnLink;
use Contexis\Events\Payment\Domain\PaymentGateway;
use Contexis\Events\Payment\Domain\ReservesBookingCapacity;
use Contexis\Events\Payment\Domain\Transaction;
use Contexis\Events\Payment\Domain\Enums\GatewayStatus;
use Contexis\Events\Shared\Domain\ValueObjects\Price;

use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Payment as MolliePayment;
use Uri\Rfc3986\Uri;

final class MollieGateway implements PaymentGateway, ReservesBookingCapacity
{
    private ?MollieApiClient $client = null;
	private MollieConfiguration $config;

	public function __construct(?MollieConfiguration $config = null) {
		$this->config = $config ?? new MollieConfiguration();
	}
    public function getId(): string
    {
        return 'mollie';
    }

	public function getAdminName(): string {
		return __('Mollie', 'ctx-events');
	}

	public function getTitle(): string {
		return $this->config->title;
	}

	public function getDescription(): ?string {
		return $this->config->description;
	}

    /** @var array{0: string, 1: string, 2: string} */
    public array $transaction_detail = [
        'Mollie Dashboard',
        'https://www.mollie.com/dashboard/payments/%s',
        'https://www.mollie.com/dashboard/payments/%s'
    ];

    public function verifyPayment(Transaction $transaction): Transaction
	{
        $externalId = (string) $transaction->externalId;
        if ($externalId === '') {
            throw new \DomainException('Cannot verify Mollie payment without external ID.');
        }

        $payment = $this->getClient()->payments->get($externalId);

        return $this->mapMolliePaymentToTransaction($transaction, $payment)
            ->withExpiresAt($this->resolveExpiresAt($payment));
	}

    private function getClient(): MollieApiClient
    {
        if ($this->client !== null) {
            return $this->client;
        }

        $instance = new \Mollie\Api\MollieApiClient();
        $instance->setApiKey($this->config->getApiKey());
        $this->client = $instance;
        return $instance;
    }

    public function reservationMinutes(): int
    {
        return $this->config->reservationMinutes;
    }

    public function initiateReservedPayment(Booking $booking, Price $amount, int $attempt): Transaction
    {
        $key = hash('sha256', site_url('/') . ':' . $booking->id?->toInt() . ':' . $booking->reference->toString() . ':' . $attempt);
        return $this->createPayment($booking, $amount, $key);
    }

    public function initiatePayment(Booking $booking, ?Price $amount = null): Transaction
    {
        return $this->createPayment($booking, $amount ?? $booking->priceSummary->finalPrice);
    }

    private function createPayment(Booking $booking, Price $amount, ?string $idempotencyKey = null): Transaction
    {
        if ($amount->isFree()) {
            throw new \InvalidArgumentException('Cannot initiate payment for free booking.');
        }

        $mollieInstance = $this->getClient();
        $reference = $booking->reference->toString();
        if ($idempotencyKey !== null) {
            $mollieInstance->setIdempotencyKey($idempotencyKey);
        }
        try {
            $molliePayment = $mollieInstance->payments->create([
                'amount' => [
                    'currency' => $amount->currency->toString(),
                    // Mollie expects a fixed two-decimal string. Passing a float can
                    // lose trailing zeroes (or, worse, expose floating point artefacts).
                    'value' => number_format($amount->toFloat(), 2, '.', ''),
                ],
                'description' => MolliePaymentDescription::forBooking($booking),
                'redirectUrl' => BookingReturnLink::forReference($reference),
                // Keep the classic payment webhook active as a reliable fallback
                // alongside the configured, signed Next-gen webhook subscription.
                'webhookUrl' => $this->config->getWebhookUrl(),
                'locale' => get_locale(),
                'metadata' => [
                    'booking_uuid' => $reference,
                    'customer_name' => $booking->name->toString(),
                    'customer_email' => $booking->email->toString(),
                ],
                'sequenceType' => 'oneoff',
            ]);
        } finally {
            $mollieInstance->resetIdempotencyKey();
        }

        $checkoutUrl = $molliePayment->getCheckoutUrl();
        $transaction = new Transaction(
            id: null,
            bookingId: $booking->id ?? throw new \LogicException('Cannot charge an unsaved booking.'),
            amount: $amount,
            gateway: 'mollie',
            status: \Contexis\Events\Payment\Domain\Enums\TransactionStatus::PENDING,
            createdAt: new \DateTimeImmutable(),
            externalId: $molliePayment->id,
            checkoutUrl: $checkoutUrl === null ? null : Uri::parse($checkoutUrl),
            gatewayUrl: Uri::parse('https://www.mollie.com/dashboard/payments/' . $molliePayment->id),
            expiresAt: $this->resolveExpiresAt($molliePayment),
        );

        return $this->mapMolliePaymentToTransaction($transaction, $molliePayment);
    }

    public function cancelPayment(Transaction $transaction): Transaction
    {
        $externalId = (string) $transaction->externalId;
        if ($externalId === '') {
            throw new \DomainException('Cannot cancel Mollie payment without external ID.');
        }

        $payment = $this->getClient()->payments->cancel($externalId);

        return $this->mapMolliePaymentToTransaction($transaction, $payment)
            ->withExpiresAt($this->resolveExpiresAt($payment));
    }

    private function resolveExpiresAt(object $molliePayment): ?\DateTimeImmutable
    {
        $value = null;

        if (method_exists($molliePayment, 'getExpiresAt')) {
            $value = $molliePayment->getExpiresAt();
        } elseif (isset($molliePayment->expiresAt)) {
            $value = $molliePayment->expiresAt;
        }

        if ($value instanceof \DateTimeImmutable) {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value);
        }

        if (is_string($value) && $value !== '') {
            return new \DateTimeImmutable($value);
        }

        return null;
    }

    private function mapMolliePaymentToTransaction(Transaction $transaction, MolliePayment $payment): Transaction
    {
        if ($payment->hasChargebacks() || $payment->hasRefunds()) {
            return $transaction->refund();
        }

        if ($payment->isPaid()) {
            return $transaction->complete();
        }

        if ($payment->isExpired()) {
            return $transaction->expire();
        }

        if ($payment->isCanceled()) {
            return $transaction->cancel();
        }

        if ($payment->isFailed()) {
            return $transaction->fail();
        }

        return $transaction->pend();
    }

	/** @param array<string, mixed> $settings */
	public function updateSettings(array $settings): void {
		$this->config->updateFromArray($settings);
	}

	public function save(): void {
		$this->config->save();
	}

	/** @return list<array<string, mixed>> */
	public function getSettingsSchema(): array {
		return $this->config->getFormSchema();
	}

	public function isEnabled(): bool {
		return $this->config->isEnabled;
	}

	public function setEnabled(bool $active): void {
		$this->config->setEnabled($active);
	}


    public function getStatus(): GatewayStatus
    {
        if (!$this->config->isValid()) {
            return GatewayStatus::MissingConfiguration;
        }

        if ($this->config->isTestMode()) {
            return GatewayStatus::TestMode;
        }

        return $this->config->isEnabled
            ? GatewayStatus::Active
            : GatewayStatus::Inactive;
    }

    public function supportsCheckoutLink(): bool
    {
        return true;
    }
}
