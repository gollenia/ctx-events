import { TextareaControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

type Props = {
	value: string;
	onChange: (value: string) => void;
	disabled: boolean;
};

const CancellationReasonControl = ({ value, onChange, disabled }: Props) => (
	<TextareaControl
		label={__('Cancellation reason', 'ctx-events')}
		help={__(
			'Optional. Available in email templates via {{booking.cancellation_reason}}.',
			'ctx-events',
		)}
		value={value}
		onChange={onChange}
		disabled={disabled}
	/>
);

export default CancellationReasonControl;
