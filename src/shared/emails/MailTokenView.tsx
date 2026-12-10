import { NodeViewWrapper, type NodeViewProps } from '@tiptap/react';
import { DropdownMenu } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { chevronDownSmall } from '@wordpress/icons';
import { EMAIL_TEMPLATE_TOKENS } from './tiptap';

const EVENT_LOCATION_TOKEN = '{{event.location}}';

export const MailTokenView = ({
	node,
	updateAttributes,
	editor,
}: NodeViewProps) => {
	const { token, label, includeAddress } = node.attrs;
	const isLocation = token === EVENT_LOCATION_TOKEN;
	const showsAddress = includeAddress === true;
	const locationLabel = __('Event location', 'ctx-events');
	const addressLabel = __('Event address', 'ctx-events');
	const translatedLabel = EMAIL_TEMPLATE_TOKENS.find(
		(item) => item.token === token,
	)?.label;

	return (
		<NodeViewWrapper
			as="span"
			className="ctx-email-token"
			contentEditable={false}
		>
			{isLocation && showsAddress ? addressLabel : translatedLabel || label || token}
			{isLocation && editor.isEditable && (
				<DropdownMenu
					className="ctx-email-token__display"
					icon={chevronDownSmall}
					label={__('Event location display', 'ctx-events')}
					popoverProps={{ placement: 'bottom-start' }}
					toggleProps={{ showTooltip: false, size: 'small' }}
					controls={[
						{
							title: locationLabel,
							role: 'menuitemradio',
							isActive: !showsAddress,
							onClick: () => updateAttributes({ includeAddress: false }),
						},
						{
							title: addressLabel,
							role: 'menuitemradio',
							isActive: showsAddress,
							onClick: () => updateAttributes({ includeAddress: true }),
						},
					]}
				/>
			)}
		</NodeViewWrapper>
	);
};
