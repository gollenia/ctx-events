import { Icon } from '@wordpress/components';
import { error, notAllowed, payment, published, time } from '@wordpress/icons';
import type { EmailTrigger } from '../../types/types';

const icons = {
	booking_pending_manual: time,
	booking_created_online: time,
	responsible_booking_created: time,
	ticket_added: time,
	booking_payment_link: payment,
	booking_offline_expiring: payment,
	booking_offline_expired: payment,
	booking_payment_failed: error,
	booking_denied: notAllowed,
	booking_cancelled: notAllowed,
	ticket_cancelled: notAllowed,
	booking_confirmed_manual: published,
	booking_confirmed_online: published,
} satisfies Record<EmailTrigger, typeof time>;

const EmailTemplateIcon = ({ trigger }: { trigger: string }) => {
	if (!Object.hasOwn(icons, trigger)) return null;

	return <Icon icon={icons[trigger as EmailTrigger]} size={20} aria-hidden="true" />;
};

export default EmailTemplateIcon;
