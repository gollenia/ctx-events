import apiFetch from '@wordpress/api-fetch';
import { Button } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

type MediaItem = { id: number; url: string };
type MediaFrame = {
	on: (event: string, callback: () => void) => void;
	open: () => void;
	state: () => { get: (name: string) => { first: () => { toJSON: () => MediaItem } } };
};

export default function MediaField({ label, description, value, onChange }: {
	label: string;
	description?: string;
	value: number;
	onChange: (value: number) => void;
}) {
	const [preview, setPreview] = useState('');

	useEffect(() => {
		let active = true;
		setPreview('');
		if (value > 0) {
			apiFetch<{ source_url: string }>({ path: `/wp/v2/media/${value}` })
				.then((media) => { if (active) setPreview(media.source_url); })
				.catch(() => { if (active) setPreview(''); });
		}
		return () => { active = false; };
	}, [value]);

	const select = () => {
		const media = (window as unknown as { wp: { media: (options: object) => MediaFrame } }).wp.media;
		const frame = media({
			title: __('Select email logo', 'ctx-events'),
			button: { text: __('Use this image', 'ctx-events') },
			library: { type: ['image/png', 'image/jpeg'] },
			multiple: false,
		});
		frame.on('select', () => {
			const selected = frame.state().get('selection').first().toJSON();
			onChange(selected.id);
		});
		frame.open();
	};

	return (
		<div>
			<strong>{label}</strong>
			{description && <p>{description}</p>}
			{preview && <img src={preview} alt="" style={{ display: 'block', maxWidth: '120px', maxHeight: '120px', marginBottom: '12px' }} />}
			<Button variant="secondary" onClick={select}>{value ? __('Change image', 'ctx-events') : __('Select image', 'ctx-events')}</Button>
			{value > 0 && <Button variant="tertiary" isDestructive onClick={() => onChange(0)}>{__('Remove image', 'ctx-events')}</Button>}
		</div>
	);
}
