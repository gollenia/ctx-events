import { Button, Flex, Modal } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

type Props = { eventSpecific?: boolean; busy?: boolean; onClose: () => void; onConfirm: () => void };

export default function ConfirmTemplateReset({ eventSpecific = false, busy = false, onClose, onConfirm }: Props) {
	return (
		<Modal title={eventSpecific ? __('Use global template', 'ctx-events') : __('Reset email template', 'ctx-events')} onRequestClose={onClose} shouldCloseOnClickOutside={!busy}>
			<p>{eventSpecific
				? __('Remove this event’s changes and use the global template? Update the event to apply this change.', 'ctx-events')
				: __('Reset this email template to its preset? Your changes to this template will be lost.', 'ctx-events')}</p>
			<Flex justify="flex-end" gap={2}>
				<Button variant="secondary" onClick={onClose} disabled={busy}>{__('Cancel', 'ctx-events')}</Button>
				<Button variant="primary" isDestructive onClick={onConfirm} disabled={busy} isBusy={busy}>
					{eventSpecific ? __('Use global template', 'ctx-events') : __('Reset template', 'ctx-events')}
				</Button>
			</Flex>
		</Modal>
	);
}
