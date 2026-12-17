import { __ } from '@wordpress/i18n';
import { BookingResultCard } from '../components/BookingResultCard';
import type { ExistingBookingNotice } from '../types';

type Props = {
	notice: ExistingBookingNotice;
	onClose: () => void;
	onEdit: () => void;
};

export function ExistingBookingSection({ notice, onClose, onEdit }: Props) {
	const overlap = notice === 'overlap';
	return (
		<BookingResultCard
			icon={overlap ? 'info' : 'email'}
			title={
				overlap
					? __('Please check the participants', 'ctx-events')
					: __('Please check your inbox', 'ctx-events')
			}
			onEdit={overlap ? onEdit : undefined}
			onClose={onClose}
		>
			<p>
				{overlap
					? __(
							'Some participants may already be registered. No new places were reserved. Please register only the additional participants.',
							'ctx-events',
						)
					: __(
							'No new booking was made. Please check your email for your booking details. If you cannot find the email, please contact the organizer.',
							'ctx-events',
						)}
			</p>
		</BookingResultCard>
	);
}
