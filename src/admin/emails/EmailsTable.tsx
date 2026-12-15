import DataTable from '@events/datatable/DataTable';
import type {
	DataFieldConfig,
	DataTableAction,
	DataViewConfig,
} from '@events/datatable/types';
import apiFetch from '@wordpress/api-fetch';
import { Notice, Spinner, ToggleControl } from '@wordpress/components';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import StatusPill from '../../shared/status-pill';
import type { MailTemplate } from '../../types/types';
import EmailModal from './EmailModal';
import ConfirmTemplateReset from '@events/emails/ConfirmTemplateReset';
import { downloadTemplate, useTemplateTransfer } from '@events/emails/useTemplateTransfer';
import EmailTemplateIcon from './EmailTemplateIcon';

const targetLabels: Record<string, string> = {
	customer: __('Customer', 'ctx-events'),
	admin: __('Admin', 'ctx-events'),
	billing_contact: __('Billing contact', 'ctx-events'),
	event_contact: __('Event contact', 'ctx-events'),
};

const sourceLabels: Record<string, string> = {
	preset: __('Preset', 'ctx-events'),
	database: __('Customized', 'ctx-events'),
};

const updateTemplateEnabled = async (
	template: MailTemplate,
	enabled: boolean,
): Promise<MailTemplate> =>
	apiFetch<MailTemplate>({
		path: `/events/v3/emails/${template.key}/status`,
		method: 'POST',
		data: {
			enabled,
		},
	});

const EmailsTable = () => {
	const [emails, setEmails] = useState<MailTemplate[]>([]);
	const [loading, setLoading] = useState(true);
	const [error, setError] = useState<string | null>(null);
	const [activeKey, setActiveKey] = useState<string | null>(null);
	const [draft, setDraft] = useState<MailTemplate | null>(null);
	const [resetTemplate, setResetTemplate] = useState<MailTemplate | null>(null);
	const [resetting, setResetting] = useState(false);
	const [updating, setUpdating] = useState<string | null>(null);
	const transfer = useTemplateTransfer((template) => { setDraft(template); setActiveKey(template.key); });
	const [view, setView] = useState<DataViewConfig>({
		search: '',
		page: 1,
		perPage: 100,
		sort: { field: 'label', direction: 'asc' },
		filters: [],
		titleField: 'label',
		fields: ['templateIcon', 'label', 'target', 'description', 'source', 'enabled'],
	});

	useEffect(() => {
		apiFetch<MailTemplate[]>({ path: '/events/v3/emails' })
			.then((data: MailTemplate[]) => {
				setEmails(data);
				setLoading(false);
			})
			.catch((err: { message?: string }) => {
				setError(err?.message ?? __('Unknown error', 'ctx-events'));
				setLoading(false);
			});
	}, []);

	const filteredEmails = useMemo(() => {
		const search = (view.search ?? '').trim().toLowerCase();
		const targetFilter = String(
			view.filters.find((filter) => filter.field === 'target')?.value ?? '',
		);

		return emails.filter((item) => {
			if (targetFilter !== '' && item.target !== targetFilter) {
				return false;
			}

			if (search === '') {
				return true;
			}

			const haystack = [
				item.label,
				item.description,
				item.trigger,
				item.target,
				item.subject ?? '',
				item.body,
			]
				.join('\n')
				.toLowerCase();

			return haystack.includes(search);
		});
	}, [emails, view.filters, view.search]);

	const fields: Array<DataFieldConfig> = [
			{
				id: 'templateIcon',
				label: __('Type', 'ctx-events'),
				className: 'ctx-email-template-icon',
				enableHiding: false,
				render: (item: MailTemplate) => <EmailTemplateIcon trigger={item.trigger} />,
			},
			{
				id: 'label',
				label: __('Email', 'ctx-events'),
				enableSorting: true,
				className: 'column-title column-primary has-row-actions',
				render: (item: MailTemplate) => (
					<div className="ctx-email-cell">
						<strong>
							<a
								href="#"
								onClick={(event) => {
									event.preventDefault();
									setDraft(null);
									setActiveKey(item.key);
								}}
							>
								{item.label}
							</a>
						</strong>
					</div>
				),
			},
			{
				id: 'target',
				label: __('Recipient', 'ctx-events'),
				enableSorting: true,
				filterBy: {
					id: 'target',
					type: 'text',
					label: __('All recipients', 'ctx-events'),
					elements: [
						{ value: 'admin', label: __('Admin', 'ctx-events') },
						{ value: 'customer', label: __('Customer', 'ctx-events') },
					],
				},
				render: (item: MailTemplate) => (
					<span>{targetLabels[item.target] ?? item.target}</span>
				),
			},
			{
				id: 'description',
				label: __('Description', 'ctx-events'),
				enableSorting: false,
				render: (item: MailTemplate) => (
					<span className="ctx-email-description">{item.description}</span>
				),
			},
			{
				id: 'trigger',
				label: __('Trigger', 'ctx-events'),
				enableSorting: true,
			},
			{
				id: 'source',
				label: __('Source', 'ctx-events'),
				enableSorting: true,
				render: (item: MailTemplate) => (
					<StatusPill state={item.source === 'database' ? 'success' : 'info'}>
						{sourceLabels[item.source] ?? item.source}
					</StatusPill>
				),
			},
			{
				id: 'enabled',
				label: __('Enabled', 'ctx-events'),
				enableSorting: true,
				isPluginStatus: true,
				render: (item: MailTemplate) => (
					<ToggleControl label={<span className="screen-reader-text">{item.label}: {__('Enabled', 'ctx-events')}</span>} checked={item.enabled} disabled={updating === item.key} onChange={(enabled) => void toggleEnabled(item, enabled)} />
				),
			},
	];

	const toggleEnabled = async (template: MailTemplate, enabled: boolean) => {
		setUpdating(template.key);
		try {
			const updated = await updateTemplateEnabled(template, enabled);
			setEmails((current) => current.map((item) => item.key === updated.key ? updated : item));
			setError(null);
		} catch (err) {
			setError(err instanceof Error ? err.message : __('Unknown error', 'ctx-events'));
		} finally {
			setUpdating(null);
		}
	};

	const actions: Array<DataTableAction> = [
		{ id: 'import', label: __('Import email', 'ctx-events'), callback: (items) => transfer.chooseImport(items[0] as MailTemplate) },
		{ id: 'export', label: __('Export email', 'ctx-events'), callback: (items) => downloadTemplate(items[0] as MailTemplate) },
		{ id: 'reset', label: __('Reset template', 'ctx-events'), disabled: (item: MailTemplate) => item.source !== 'database', callback: (items) => setResetTemplate(items[0] as MailTemplate) },
	];

	const confirmReset = async () => {
		if (!resetTemplate) return;
		setResetting(true);
		try {
			const updated = await apiFetch<MailTemplate>({ path: `/events/v3/emails/${resetTemplate.key}`, method: 'DELETE' });
			setEmails((current) => current.map((item) => item.key === updated.key ? updated : item));
			setResetTemplate(null);
			setError(null);
		} catch (err) {
			setError(err instanceof Error ? err.message : __('Reset failed.', 'ctx-events'));
			setResetTemplate(null);
		} finally {
			setResetting(false);
		}
	};

	const activeTemplate =
		activeKey === null
			? null
			: (emails.find((item) => item.key === activeKey) ?? null);

	if (loading) {
		return (
			<div className="ctx-email-admin__loading">
				<Spinner />
			</div>
		);
	}

	if (error && emails.length === 0) {
		return <div>{error}</div>;
	}

	return (
		<>
			{error && <Notice status="error" onRemove={() => setError(null)}>{error}</Notice>}
			{transfer.error && <Notice status="error" onRemove={transfer.clearError}>{transfer.error}</Notice>}
			<input ref={transfer.inputRef} type="file" accept=".json,application/json" hidden onChange={(event) => void transfer.handleFile(event)} />
			<div className="ctx-email-list">
			<DataTable<MailTemplate>
				data={filteredEmails.map((template) => ({ ...template, id: template.key }))}
				title={__('Emails', 'ctx-events')}
				fields={fields}
				view={view}
				variant="plugins"
				availableStatusItems={[]}
				actions={actions}
				search={true}
				onChangeView={(updates) =>
					setView((prev) => ({
						...prev,
						page: updates.filters ? 1 : prev.page,
						...updates,
					}))
				}
				isLoading={loading}
				searchLabel={__('Search emails…', 'ctx-events')}
				empty={() => <div>{__('No email templates found.', 'ctx-events')}</div>}
			>
				<DataTable.Header />
				<DataTable.Filter />
				<DataTable.Table />
				<DataTable.Pagination />
			</DataTable>
			</div>

			{resetTemplate && <ConfirmTemplateReset busy={resetting} onClose={() => !resetting && setResetTemplate(null)} onConfirm={() => void confirmReset()} />}
			<EmailModal
				template={draft ?? activeTemplate}
				imported={draft !== null}
				onSaved={(template) => {
					setEmails((current) =>
						current.map((item) =>
							item.key === template.key ? template : item,
						),
					);
					setDraft(null);
					setActiveKey(null);
				}}
				onClose={() => { setDraft(null); setActiveKey(null); }}
			/>
		</>
	);
};

export default EmailsTable;
