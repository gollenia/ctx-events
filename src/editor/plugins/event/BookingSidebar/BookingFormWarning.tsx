import { Notice } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { type BookingMeta, isBookingEnabled } from './types';

export default function BookingFormWarning({ meta }: { meta: BookingMeta }) {
	const formId = Number(meta._booking_form) || 0;
	const missingForm = useSelect((select) => {
		if (!formId) return true;

		const core = select(coreStore);
		const args = ['postType', 'ctx-booking-form', formId] as const;
		const form = core.getEntityRecord(...args);
		return core.hasFinishedResolution('getEntityRecord', [...args]) && !form;
	}, [formId]);

	if (!isBookingEnabled(meta) || !missingForm) return null;

	return (
		<Notice status="warning" isDismissible={false}>
			{__('Bookings are unavailable. Select an existing registration form under Booking Forms.', 'ctx-events')}
		</Notice>
	);
}
