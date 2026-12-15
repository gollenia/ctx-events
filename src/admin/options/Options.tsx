import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Flex,
	FlexItem,
	Notice,
	SelectControl,
	SnackbarList,
	Spinner,
	TabPanel,
	TextareaControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import CodeField, { type CodeEditorSettings, type CodeMode } from './CodeField';
import MediaField from './MediaField';

type OptionSelectValue = {
	label: string;
	value: string;
};

type OptionField = {
	key: string;
	type?: string;
	editor?: CodeMode;
	label: string;
	description?: string;
	placeholder?: string;
	value: unknown;
	options?: Array<string | OptionSelectValue>;
	domain?: string;
	order?: number;
	section?: string;
	section_label?: string;
};

type NoticeState = string | null;

const savedNoticeId = 'ctx-events-settings-saved';

const groupBy = <T,>(items: T[], keyFn: (item: T) => string) => {
	return items.reduce<Record<string, T[]>>((acc, item) => {
		const key = keyFn(item);
		if (!acc[key]) {
			acc[key] = [];
		}
		acc[key].push(item);
		return acc;
	}, {});
};

const domainLabel = (domain: string) => {
	switch (domain) {
		case 'events':
			return __('Events', 'ctx-events');
		case 'booking':
			return __('Bookings', 'ctx-events');
		case 'payment':
			return __('Payments', 'ctx-events');
		case 'emails':
			return __('E-Mails', 'ctx-events');
		case 'advanced':
			return __('Advanced', 'ctx-events');
		default:
			return domain || __('General', 'ctx-events');
	}
};

const renderFieldControl = (
	field: OptionField,
	onChange: (value: unknown) => void,
	codeEditors: CodeEditorSettings,
) => {
	const { type, label, description, value } = field;

	if (field.editor === 'html' || field.editor === 'css') {
		return (
			<CodeField
				id={field.key}
				label={label}
				description={description}
				value={value == null ? '' : String(value)}
				onChange={onChange}
				settings={codeEditors[field.editor]}
			/>
		);
	}

	switch (type) {
		case 'media':
			return (
				<MediaField
					label={label}
					description={description}
					value={Number(value) || 0}
					onChange={onChange}
				/>
			);
		case 'bool':
		case 'boolean':
			return (
				<ToggleControl
					label={label}
					help={description}
					checked={Boolean(value)}
					onChange={(checked) => onChange(checked)}
				/>
			);

		case 'int':
		case 'integer':
		case 'number':
			return (
				<TextControl
					type="number"
					label={label}
					help={description}
					value={value == null ? '' : String(value)}
					onChange={(nextValue) =>
						onChange(nextValue === '' ? null : Number(nextValue))
					}
				/>
			);

		case 'email':
			return (
				<TextControl
					type="email"
					label={label}
					help={description}
					placeholder={field.placeholder}
					value={value == null ? '' : String(value)}
					onChange={onChange}
				/>
			);

		case 'text':
			return (
				<TextareaControl
					label={label}
					help={description}
					value={value == null ? '' : String(value)}
					onChange={(nextValue) => onChange(nextValue)}
				/>
			);

		case 'select': {
			const options = field.options ?? [];
			return (
				<SelectControl
					label={label}
					help={description}
					value={value == null ? '' : String(value)}
					onChange={(nextValue) => onChange(nextValue)}
					options={options.map((option) =>
						typeof option === 'string'
							? { label: option, value: option }
							: { label: option.label, value: option.value },
					)}
				/>
			);
		}

		default:
			return (
				<TextControl
					label={label}
					help={description}
					value={value == null ? '' : String(value)}
					onChange={(nextValue) => onChange(nextValue)}
				/>
			);
	}
};

const Options = ({ codeEditors }: { codeEditors: CodeEditorSettings }) => {
	const [fields, setFields] = useState<OptionField[]>([]);
	const [loading, setLoading] = useState(true);
	const [saving, setSaving] = useState(false);
	const [error, setError] = useState<NoticeState>(null);
	const { createSuccessNotice, removeNotice } = useDispatch(noticesStore);
	const notices = useSelect(
		(select) =>
			select(noticesStore)
				.getNotices()
				.filter((notice) => notice.id === savedNoticeId),
		[],
	);

	useEffect(() => {
		setLoading(true);
		setError(null);

		apiFetch({ path: '/events/v3/options' })
			.then((response) => {
				setFields((response as OptionField[]) || []);
			})
			.catch(() => {
				setError(__('Fehler beim Laden der Einstellungen.', 'ctx-events'));
			})
			.finally(() => setLoading(false));
	}, []);

	const domains = useMemo(() => {
		const names = new Set(fields.map((field) => field.domain || 'general'));
		return Array.from(names);
	}, [fields]);

	const tabs = domains.map((domain) => ({
		name: domain,
		title: domainLabel(domain),
		className: `ctx-events-settings-tab-${domain}`,
	}));

	const handleFieldChange = (key: string, newValue: unknown) => {
		setFields((previous) =>
			previous.map((field) =>
				field.key === key ? { ...field, value: newValue } : field,
			),
		);
	};

	const handleSave = () => {
		setSaving(true);
		removeNotice(savedNoticeId);
		setError(null);

		const values = fields.reduce<Record<string, unknown>>((acc, field) => {
			acc[field.key] = field.value;
			return acc;
		}, {});

		apiFetch({
			path: '/events/v3/options',
			method: 'POST',
			data: { values },
		})
			.then(() => {
				createSuccessNotice(
					__('Einstellungen wurden gespeichert.', 'ctx-events'),
					{
						id: savedNoticeId,
						type: 'snackbar',
					},
				);
			})
			.catch((error: { message?: string }) => {
				setError(
					error?.message ||
						__('Fehler beim Speichern der Einstellungen.', 'ctx-events'),
				);
			})
			.finally(() => setSaving(false));
	};

	if (loading) {
		return (
			<div className="ctx-events-settings-loading">
				<Spinner />
			</div>
		);
	}

	return (
		<div className="ctx-events-settings">
			<h1>{__('Events Einstellungen', 'ctx-events')}</h1>

			{error ? (
				<Notice status="error" isDismissible onRemove={() => setError(null)}>
					{error}
				</Notice>
			) : null}

			<SnackbarList
				className="ctx-events-settings-snackbars"
				notices={notices}
				onRemove={removeNotice}
			/>

			<TabPanel className="ctx-events-settings-tabs" tabs={tabs}>
				{(tab) => {
					const domain = tab.name || 'general';
					const domainFields = fields
						.filter((field) => (field.domain || 'general') === domain)
						.sort((left, right) => (left.order ?? 0) - (right.order ?? 0));
					const sections = groupBy(
						domainFields,
						(field) => field.section || 'general',
					);

					return (
						<Flex direction="column" gap={4}>
							{Object.entries(sections).map(([sectionId, sectionFields]) => {
								const sectionLabel = sectionFields[0]?.section_label || null;

								return (
									<FlexItem
										key={sectionId}
										className="ctx-events-settings-section"
									>
										{sectionLabel ? <h2>{sectionLabel}</h2> : null}
										<Flex direction="column" gap={4}>
											{sectionFields.map((field) => (
												<div
													key={field.key}
													className="ctx-events-settings-field"
												>
													{renderFieldControl(
														field,
														(newValue) =>
															handleFieldChange(field.key, newValue),
														codeEditors,
													)}
												</div>
											))}
										</Flex>
									</FlexItem>
								);
							})}
						</Flex>
					);
				}}
			</TabPanel>

			<div className="ctx-events-settings-actions">
				<Button
					isBusy={saving}
					onClick={handleSave}
					style={{ marginTop: '20px' }}
					variant="primary"
				>
					{__('Änderungen speichern', 'ctx-events')}
				</Button>
			</div>
		</div>
	);
};

export default Options;
