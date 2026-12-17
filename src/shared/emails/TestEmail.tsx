import apiFetch from '@wordpress/api-fetch';
import { Button, Flex, FlexBlock, Snackbar, TextControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { MailTemplate } from '../../types/types';

type Props = { template: MailTemplate };

const TestEmail = ({ template }: Props) => {
	const [recipient, setRecipient] = useState('');
	const [sending, setSending] = useState(false);
	const [message, setMessage] = useState<{ text: string } | null>(null);

	useEffect(() => {
		if (!message) return;

		const timer = window.setTimeout(() => setMessage(null), 3000);
		return () => window.clearTimeout(timer);
	}, [message]);

	const send = async () => {
		setSending(true);
		setMessage(null);
		try {
			await apiFetch({
				path: `/events/v3/emails/${encodeURIComponent(template.key)}/test`,
				method: 'POST',
				data: { recipient, subject: template.subject ?? '', body: template.body },
			});
			setMessage({ text: __('Test email sent.', 'ctx-events') });
		} catch (error) {
			const details = error as { message?: string };
			setMessage({ text: details.message || __('Could not send test email.', 'ctx-events') });
		} finally {
			setSending(false);
		}
	};

	return (
		<div className="ctx-email-editor__test">
			<h3>{__('Send test email', 'ctx-events')}</h3>
			<p>{__('Uses the current editor contents and fictional booking and event data. No booking or payment is created.', 'ctx-events')}</p>
			<Flex align="flex-end" wrap>
				<FlexBlock style={{ flexBasis: '16rem', minWidth: 0 }}>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={__('Test recipient', 'ctx-events')}
						type="email"
						value={recipient}
						onChange={setRecipient}
					/>
				</FlexBlock>
				<Button
					__next40pxDefaultSize
					variant="secondary"
					onClick={send}
					disabled={sending || !recipient.trim()}
					isBusy={sending}
				>
					{__('Send test email', 'ctx-events')}
				</Button>
			</Flex>
			{message && (
				<Snackbar className="ctx-email-editor__snackbar" onRemove={() => setMessage(null)}>
					{message.text}
				</Snackbar>
			)}
		</div>
	);
};

export default TestEmail;
