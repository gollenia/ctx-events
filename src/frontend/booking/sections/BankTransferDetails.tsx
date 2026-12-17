import { formatPrice } from '@events/i18n';
import { __ } from '@wordpress/i18n';
import { usePaymentQr } from '../hooks/usePaymentQr';
import type { BankTransferPayment } from '../types';

type Props = { payment: BankTransferPayment; reference: string };

export function BankTransferDetails({ payment, reference }: Props) {
	const qr = usePaymentQr(reference, true);
	const { accountHolder, bankName, iban, bic } = payment.bankData;
	const details = [
		[__('Amount due', 'ctx-events'), formatPrice(payment.amount)],
		[__('Account Holder', 'ctx-events'), accountHolder],
		[__('Bank', 'ctx-events'), bankName],
		[
			__('IBAN', 'ctx-events'),
			iban
				.replace(/\s/g, '')
				.replace(/(.{4})/g, '$1 ')
				.trim(),
		],
		[__('BIC', 'ctx-events'), bic],
		[__('Payment reference', 'ctx-events'), reference],
	];

	return (
		<div className="booking-success__transfer">
			<dl className="booking-success__details">
				{details.map(
					([label, value]) =>
						value && (
							<div key={label}>
								<dt>{label}</dt>
								<dd>{value}</dd>
							</div>
						),
				)}
			</dl>
			<div className="booking-success__qr">
				{qr.status === 'loading' && (
					<p role="status">{__('Loading payment QR…', 'ctx-events')}</p>
				)}
				{qr.status === 'error' && <p role="alert">{qr.message}</p>}
				{qr.status === 'loaded' && (
					<>
						<img
							src={qr.qr.dataUri}
							alt={__('QR code for bank transfer payment', 'ctx-events')}
						/>
						<p>{__('Scan with your banking app', 'ctx-events')}</p>
					</>
				)}
			</div>
		</div>
	);
}
