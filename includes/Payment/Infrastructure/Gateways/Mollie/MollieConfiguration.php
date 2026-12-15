<?php

declare(strict_types=1);

namespace Contexis\Events\Payment\Infrastructure\Gateways\Mollie;

use Contexis\Events\Payment\Infrastructure\Contracts\GatewayConfiguration;

final class MollieConfiguration implements GatewayConfiguration
{

	const OPTION_KEY = 'ctx_events_gateway_mollie';
  
	public private(set) bool $isEnabled;
	public private(set) string $title;
	public private(set) ?string $description;
	public private(set) string $mode;
	public private(set) string $apiKeyLive;
	public private(set) string $apiKeyTest;
	public private(set) string $webhookSigningSecret;
	public private(set) string $instructions;
    public private(set) int $reservationMinutes;

    /** @param array<string, mixed>|null $data */
    public function __construct(?array $data = null) {
        $data ??= get_option(self::OPTION_KEY, []);
        $this->mapDataToProperties($data);
    }

	public function getId(): string
	{
		return 'mollie';
	}

	public function getApiKey(): string 
	{
		return $this->mode === 'live' ? $this->apiKeyLive : $this->apiKeyTest;
	}

    public function isTestMode(): bool
    {
        return $this->mode === 'test';
    }

    /** @param array<string, mixed> $data */
	public function updateFromArray(array $data): void	
    {
		$cleanData = [
            'reservation_minutes' => $data['reservationMinutes'] ?? $this->reservationMinutes,
            'enabled' => isset($data['enabled']) ? (bool) $data['enabled'] : false,
            'title' => sanitize_text_field($data['title'] ?? 'Mollie'),
            'mode' => sanitize_key($data['mode'] ?? 'test'),
			'api_key_live' => sanitize_text_field(
				$data['apiKeyLive'] ?? $data['api_key_live'] ?? ''
			),
			'api_key_test' => sanitize_text_field(
				$data['apiKeyTest'] ?? $data['api_key_test'] ?? ''
			),
            'webhook_signing_secret' => sanitize_text_field($data['webhookSigningSecret'] ?? $data['webhook_signing_secret'] ?? ''),
            'instructions' => wp_kses_post($data['instructions'] ?? ''),
            'description' => sanitize_text_field($data['description'] ?? ''),
        ];
		$this->mapDataToProperties($cleanData);
    }

    /** @param array<string, mixed> $data */
	private function mapDataToProperties(array $data): void
    {
        $this->reservationMinutes = max(1, min(1440, (int) ($data['reservation_minutes'] ?? 30)));
        $this->isEnabled = (bool) ($data['enabled'] ?? false);
        $this->title = (string) ($data['title'] ?? 'Mollie');
        $this->mode = (string) ($data['mode'] ?? 'test');
        $this->apiKeyLive = (string) ($data['api_key_live'] ?? '');
        $this->apiKeyTest = (string) ($data['api_key_test'] ?? '');
        $this->webhookSigningSecret = (string) ($data['webhook_signing_secret'] ?? '');
		$this->description = (string) ($data['description'] ?? '');
        $this->instructions = (string) ($data['instructions'] ?? '');
    }

	public function save(): void
    {
        update_option(self::OPTION_KEY, [
            'enabled' => $this->isEnabled,
            'reservation_minutes' => $this->reservationMinutes,
            'mode' => $this->mode,
            'api_key_live' => $this->apiKeyLive,
            'api_key_test' => $this->apiKeyTest,
            'webhook_signing_secret' => $this->webhookSigningSecret,
			'instructions' => $this->instructions,
			'description' => $this->description,
			'title' => $this->title,
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function getFormSchema(): array
    {
        return [
            [
                'name' => 'reservationMinutes',
                'type' => 'number',
                'label' => __('Online payment reservation (minutes)', 'ctx-events'),
                'value' => $this->reservationMinutes,
            ],
            [
                'name' => 'apiKeyLive',
                'type' => 'password',
                'label' => __('Live API Key', 'ctx-events'),
                'description' => __('API key for the live environment.', 'ctx-events'),
				'value' => $this->apiKeyLive,
            ],

            [
                'name' => 'apiKeyTest',
                'type' => 'password',
                'label' => __('Test API Key', 'ctx-events'),
                'description' => __('API key for the test environment.', 'ctx-events'),
				'value' => $this->apiKeyTest,
            ],
            [
                'name' => 'mode',
                'type' => 'select',
                'label' => __('Work Mode', 'ctx-events'),
                'options' => ['test' => __('Test', 'ctx-events'), 'live' => __('Live', 'ctx-events')],
                'description' => __('Select whether to use the test or live environment for payments.', 'ctx-events'),
				'value' => $this->mode,
            ],
            [
                'type' => 'html',
                'label' => __('Mollie webhook URL', 'ctx-events'),
                'help' => __('Copy this URL to your Next-gen webhook configuration in Mollie. It is also sent automatically as the Classic payment webhook URL.', 'ctx-events'),
                'value' => $this->getWebhookUrl(),
            ],
            [
                'name' => 'webhookSigningSecret',
                'type' => 'password',
                'label' => __('Webhook signing secret', 'ctx-events'),
                'description' => __('Required to verify signed Mollie Next-gen webhooks.', 'ctx-events'),
                'value' => $this->webhookSigningSecret,
            ],
			[
				'type' => 'textarea',
				'name' => 'description',
				'label' => __('Description', 'ctx-events'),
				'help' => __('A brief description shown when the user selects the gateway', 'ctx-events'),
				'value' => $this->description,
			],
			[
				'type' => 'textarea',
				'name' => 'instructions',
				'label' => __("Instructions", "ctx-events"),
				'description' => __("Write a text that the user sees when the bank transfer information is shown", "ctx-events"),
				'value' => $this->instructions,
			],
			[
				'name' => 'title',
				'type' => 'text',
				'label' => __('Title', 'ctx-events'),
				'description' => __('Custom title for the payment gateway.', 'ctx-events'),
				'value' => $this->title,
			]
        ];
    }

    public function isEnabled(): bool
    {
        return $this->isEnabled;
    }

    public function setEnabled(bool $active): void
	{
		if ($active) {
            $this->validateSettings(); 
        }
		
		$this->isEnabled = $active;
	}

    public function getWebhookUrl(): string
    {
        return (string) rest_url('events/v3/payments/webhooks/mollie');
    }

	private function validateSettings(): void
	{
		if (!in_array($this->mode, ['test', 'live'], true)) {
			throw new \DomainException(__("Payment mode is invalid", 'ctx-events'), 400);
		}

        if ($this->getApiKey() === '') {
            $message = $this->mode === 'live'
                ? __("Live API key is missing", 'ctx-events')
                : __("Test API key is missing", 'ctx-events');

			throw new \DomainException($message, 400);
		}

        if ($this->webhookSigningSecret === '') {
            throw new \DomainException(__("Webhook signing secret is missing", 'ctx-events'), 400);
        }
	}

	public function isValid(): bool
	{
		try {
			$this->validateSettings();
			return true;
		} catch (\DomainException $e) {
			return false;
		}
	}
}
