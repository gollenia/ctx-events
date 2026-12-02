import {
	CheckboxControl,
	ComboboxControl,
	Flex,
	Icon,
	SelectControl,
	TextControl,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { store as coreStore, useEntityProp } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { formatPersonName, type PersonNameMeta } from '@events/utilities';

import icons from './icons';
import './speaker.scss';
import type { ComboboxControlOption } from '@wordpress/components/build-types/combobox-control/types';
import type { EditorSelection, EventMeta, MediaOption } from './types';

type PersonRecord = {
	id: number;
	title?: {
		raw?: string;
	};
	meta?: {
		thumbnail?: string;
		_person_email?: string;
	} & PersonNameMeta;
	_embedded?: {
		'wp:featuredmedia'?: Array<{
			media_details?: {
				sizes?: {
					thumbnail?: {
						source_url?: string;
					};
				};
			};
		}>;
	};
};

const PeopleSelector = () => {
	const postType = useSelect((select) => {
		const editor = select('core/editor') as EditorSelection;
		return editor.getCurrentPostType() ?? '';
	}, []);

	const [rawMeta, setMeta] = useEntityProp('postType', postType, 'meta');
	const meta = (rawMeta ?? {}) as EventMeta;
	const personId = Number(meta._person_id) || 0;
	const { person, personLoaded } = useSelect((select) => {
		if (!personId) return { person: null, personLoaded: true };
		const store = select(coreStore);
		return {
			person: store.getEntityRecord('postType', 'ctx-event-person', personId) as PersonRecord | null,
			personLoaded: store.hasFinishedResolution('getEntityRecord', ['postType', 'ctx-event-person', personId]),
		};
	}, [personId]);
	const mailMode = meta._mail_only_responsible
		? 'only'
		: meta._mail_to_responsible ? 'also' : 'standard';

	const personList = useSelect((select) => {
		const { getEntityRecords } = select(coreStore);
		const list = (getEntityRecords('postType', 'ctx-event-person', {
			per_page: -1,
			_embed: true,
		}) ?? []) as PersonRecord[];

		return list.map(
			(person): ComboboxControlOption => ({
				key: person.id,
				value: String(person.id),
				label: formatPersonName(person.meta ?? {}),
				media:
					person._embedded?.['wp:featuredmedia']?.[0]?.media_details?.sizes
						?.thumbnail?.source_url,
			}),
		) as ComboboxControlOption[];
	}, []);

	if (!['ctx-event', 'ctx-event-recurring'].includes(postType)) {
		return null;
	}

	return (
		<PluginDocumentSettingPanel
			name="events-people-settings"
			title={
				<Flex align="center" gap="0.5rem" justify="flex-start">
					<Icon
						icon={icons.person}
						width={20}
						height={20}
						color="rgb(117, 117, 117)"
					/>
					{__('People', 'ctx-events')}
				</Flex>
			}
			className="events-people-settings"
		>
			<Flex direction="column" gap={4}>
				<ComboboxControl
					label={__('Select a responsible person', 'ctx-events')}
					value={String(meta._person_id ?? '')}
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					onChange={(value) => {
						setMeta({ _person_id: Number(value || 0) });
					}}
					options={personList}
					__experimentalRenderItem={({ item }: { item: MediaOption }) => {
						if (item.value === 0) {
							return null;
						}

						return (
							<div className="events-speaker-item">
								{item.media ? (
									<img
										className="icon-round"
										width="24"
										height="24"
										src={item.media}
										alt=""
									/>
								) : (
									<Icon
										className="icon-round"
										icon={icons.person}
										height={16}
										width={16}
									/>
								)}
								{item.label}
							</div>
						);
					}}
				/>

				{postType === 'ctx-event' && <>
				<SelectControl
					label={__('Send admin emails to', 'ctx-events')}
					help={__('Standard recipients are configured in each email template.', 'ctx-events')}
					value={mailMode}
					options={[
						{ value: 'standard', label: __('Standard recipients', 'ctx-events') },
						{ value: 'also', label: __('Standard recipients and responsible person', 'ctx-events') },
						{ value: 'only', label: __('Only responsible person', 'ctx-events') },
					]}
					onChange={(value) => setMeta({
						_mail_to_responsible: value === 'also',
						_mail_only_responsible: value === 'only',
					})}
					__nextHasNoMarginBottom
				/>
				{mailMode === 'only' && personLoaded && !person?.meta?._person_email?.trim() && (
					<p role="alert">{__('Select a responsible person with an email address to receive admin emails.', 'ctx-events')}</p>
				)}
				<CheckboxControl
					label={__('Use responsible person as Reply-To', 'ctx-events')}
					checked={Boolean(meta._responsible_as_reply)}
					onChange={(value) => {
						setMeta({ _responsible_as_reply: value });
					}}
					__nextHasNoMarginBottom
				/>
				</>}

				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={__('Audience', 'ctx-events')}
					value={meta._event_audience ?? ''}
					onChange={(value) => {
						setMeta({ _event_audience: value });
					}}
				/>

				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={__('Minimum age', 'ctx-events')}
					help={__('Leave empty when there is no minimum age.', 'ctx-events')}
					type="number"
					min={0}
					value={meta._minimum_age ?? ''}
					onChange={(value) =>
						setMeta({ _minimum_age: value === '' ? 0 : Number(value) })
					}
				/>

				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={__('Maximum age', 'ctx-events')}
					help={__('Leave empty when there is no maximum age.', 'ctx-events')}
					type="number"
					min={0}
					value={meta._maximum_age ?? ''}
					onChange={(value) =>
						setMeta({ _maximum_age: value === '' ? 0 : Number(value) })
					}
				/>
			</Flex>
		</PluginDocumentSettingPanel>
	);
};

export default PeopleSelector;
