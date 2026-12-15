import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, TextControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { MailTemplate } from '../../types/types';

type Props = { template: MailTemplate };

const TestEmail = ({ template }: Props) => {
	const [recipient, setRecipient] = useState('');
	const [sending, setSending] = useState(false);
	const [message, setMessage] = useState<{ success: boolean; text: string } | null>(null);

	const send = async () => {
		setSending(true);
		setMessage(null);
		try {
			await apiFetch({
				path: `/events/v3/emails/${encodeURIComponent(template.key)}/test`,
				method: 'POST',
				data: { recipient, subject: template.subject ?? '', body: template.body },
			});
			setMessage({ success: true, text: __('Test email sent.', 'ctx-events') });
		} catch (error) {
			const details = error as { message?: string };
			setMessage({ success: false, text: details.message ?? __('Could not send test email.', 'ctx-events') });
		} finally {
			setSending(false);
		}
	};

	return (
		<div className="ctx-email-editor__test">
			<h3>{__('Send test email', 'ctx-events')}</h3>
			<p>{__('Uses the current editor contents and fictional booking and event data. No booking or payment is created.', 'ctx-events')}</p>
			<TextControl label={__('Test recipient', 'ctx-events')} type="email" value={recipient} onChange={setRecipient} />
			<Button variant="secondary" onClick={send} disabled={sending || !recipient.trim()} isBusy={sending}>
				{__('Send test email', 'ctx-events')}
			</Button>
			{message && <Notice status={message.success ? 'success' : 'error'} isDismissible={false}>{message.text}</Notice>}
		</div>
	);
};

export default TestEmail;
