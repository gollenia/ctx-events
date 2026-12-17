import { __ } from '@wordpress/i18n';
import type { PaymentReturnStatus } from '../types';

export function getReturnCopy(paymentStatus: PaymentReturnStatus | null) {
	switch (paymentStatus) {
		case 'paid':
			return {
				icon: 'confirmed' as const,
				title: __('Your payment was successful', 'ctx-events'),
				message: __(
					'We have received your payment and your booking is confirmed.',
					'ctx-events',
				),
				showRetry: false,
			};
		case 'pending':
			return {
				icon: 'pending' as const,
				title: __('Your payment is still pending', 'ctx-events'),
				message: __(
					'You can continue the payment process using the link below.',
					'ctx-events',
				),
				showRetry: true,
			};
		case 'failed':
			return {
				icon: 'failed' as const,
				title: __('Your payment could not be completed', 'ctx-events'),
				message: __(
					'You can try again using the payment link below.',
					'ctx-events',
				),
				showRetry: true,
			};
		case 'expired':
			return {
				icon: 'info' as const,
				title: __('Your payment link has expired', 'ctx-events'),
				message: __(
					'You can generate a fresh payment and continue using the link below.',
					'ctx-events',
				),
				showRetry: true,
			};
		case 'canceled':
			return {
				icon: 'info' as const,
				title: __('Your payment was canceled', 'ctx-events'),
				message: __(
					'You can start the payment again using the link below.',
					'ctx-events',
				),
				showRetry: true,
			};
		case 'refunded':
			return {
				icon: 'info' as const,
				title: __('Your payment was refunded', 'ctx-events'),
				message: __(
					'If you still want to attend, please contact us before starting a new payment.',
					'ctx-events',
				),
				showRetry: false,
			};
		case null:
			return {
				icon: 'confirmed' as const,
				title: __('Booking confirmed!', 'ctx-events'),
				message: __(
					'You will receive a confirmation email shortly.',
					'ctx-events',
				),
				showRetry: false,
			};
		default:
			return {
				icon: 'info' as const,
				title: __('Payment status unknown', 'ctx-events'),
				message: __(
					'Please contact the organizer before making another payment.',
					'ctx-events',
				),
				showRetry: false,
			};
	}
}
