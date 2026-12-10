import { NodeViewWrapper, type NodeViewProps } from '@tiptap/react';
import { __ } from '@wordpress/i18n';
import { EMAIL_TEMPLATE_TOKENS } from './tiptap';

const EVENT_LOCATION_TOKEN = '{{event.location}}';

export const MailTokenView = ({
	node,
	updateAttributes,
	editor,
}: NodeViewProps) => {
	const { token, label, includeAddress } = node.attrs;
	const translatedLabel = EMAIL_TEMPLATE_TOKENS.find(
		(item) => item.token === token,
	)?.label;

	return (
		<NodeViewWrapper
			as="span"
			className="ctx-email-token"
			contentEditable={false}
		>
			{translatedLabel || label || token}
			{token === EVENT_LOCATION_TOKEN && (
				<select
					className="ctx-email-token__display"
					aria-label={__('Event location display', 'ctx-events')}
					disabled={!editor.isEditable}
					value={includeAddress === true ? 'address' : 'name'}
					onChange={(event) =>
						updateAttributes({
							includeAddress: event.currentTarget.value === 'address',
						})
					}
				>
					<option value="name">{__('Name only', 'ctx-events')}</option>
					<option value="address">{__('Name and full address', 'ctx-events')}</option>
				</select>
			)}
		</NodeViewWrapper>
	);
};
