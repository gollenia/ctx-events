import { Button } from '@contexis/wp-ui';
import { formatPrice } from '@events/i18n';
import { __ } from '@wordpress/i18n';
import { BookingResultCard } from '../components/BookingResultCard';
import type { BookingPayment, PaymentReturnStatus } from '../types';
import { BankTransferDetails } from './BankTransferDetails';
import { getReturnCopy } from './getReturnCopy';

type Props = {
	reference: string;
	eventName: string;
	payment: BookingPayment | null;
	customerEmailStatus: 'sent' | 'failed' | 'skipped' | 'unknown';
	paymentStatus: PaymentReturnStatus | null;
	retrySignature: string | null;
	onClose: () => void;
};

function buildPaymentLink(reference: string, signature: string | null): string {
	const url = new URL(window.location.href);
	url.searchParams.delete('ctx_events_booking_reference');
	url.searchParams.delete('ctx_events_payment_status');
	url.searchParams.set('ctx_events_booking_payment', reference);
	if (signature !== null) {
		url.searchParams.set('ctx_events_payment_signature', signature);
	}

	return url.toString();
}

export function SuccessSection({
	reference,
	eventName,
	payment,
	customerEmailStatus,
	paymentStatus,
	retrySignature,
	onClose,
}: Props) {
	const customerEmailFailed =
		customerEmailStatus === 'failed' || customerEmailStatus === 'skipped';
	const bank = payment && 'bankData' in payment ? payment : null;
	const copy = getReturnCopy(paymentStatus);
	const paymentUrl =
		payment && 'checkoutUrl' in payment ? payment.checkoutUrl : null;

	return (
		<div
			className="booking-section booking-section--success"
			data-testid="booking-section-success"
		>
			<BookingResultCard
				title={payment ? __('Payment pending', 'ctx-events') : copy.title}
				icon={payment ? 'pending' : copy.icon}
				eventName={eventName}
				reference={bank ? undefined : reference}
				wide={Boolean(bank)}
				onClose={onClose}
			>
				{bank && <BankTransferDetails payment={bank} reference={reference} />}
				{payment && paymentUrl && (
					<div className="booking-success__amount">
						{__('Amount due', 'ctx-events')}
						<strong>{formatPrice(payment.amount)}</strong>
					</div>
				)}
				{payment?.instructions && (
					<p className="booking-success__instructions">
						{payment.instructions}
					</p>
				)}
				{!payment && (!customerEmailFailed || paymentStatus) && (
					<p>{copy.message}</p>
				)}
				{customerEmailFailed && (
					<p role="alert">
						{__(
							'There was a problem sending your confirmation email. Please keep your booking reference and contact us if needed.',
							'ctx-events',
						)}
					</p>
				)}
				{paymentUrl && (
					<Button
						variant="primary"
						fullWidth
						onClick={() => window.location.assign(paymentUrl)}
					>
						{__('Continue to payment', 'ctx-events')}
					</Button>
				)}
				{!payment && copy.showRetry && (
					<Button
						variant="primary"
						fullWidth
						onClick={() =>
							window.location.assign(
								buildPaymentLink(reference, retrySignature),
							)
						}
					>
						{__('Retry payment', 'ctx-events')}
					</Button>
				)}
			</BookingResultCard>
		</div>
	);
}
