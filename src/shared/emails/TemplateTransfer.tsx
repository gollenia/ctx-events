import type { Editor } from '@tiptap/core';
import { Button, Notice } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { MailTemplate } from '../../types/types';
import { exportTemplate, importTemplate, validateTemplateBody } from './templateTransfer';

const MAX_FILE_SIZE = 1024 * 1024;

export default function TemplateTransfer({ template, editor, onChange }: {
	template: MailTemplate;
	editor: Editor | null;
	onChange: (template: MailTemplate) => void;
}) {
	const input = useRef<HTMLInputElement | null>(null);
	const [error, setError] = useState('');
	const [success, setSuccess] = useState(false);

	const download = () => {
		const file = new Blob([exportTemplate(template)], { type: 'application/json' });
		const url = URL.createObjectURL(file);
		const link = document.createElement('a');
		link.href = url;
		link.download = `ctx-events-email-${template.key.replace(/[^a-z0-9_-]/gi, '-')}.json`;
		link.click();
		setTimeout(() => URL.revokeObjectURL(url), 1000);
	};

	const upload = async (file: File | undefined) => {
		setError('');
		setSuccess(false);
		if (!file || !editor) return;
		if (file.size > MAX_FILE_SIZE) {
			setError(__('The file is too large. The maximum size is 1 MB.', 'ctx-events'));
			return;
		}
		try {
			const imported = importTemplate(await file.text(), template);
			validateTemplateBody(imported.body, editor.schema);
			onChange(imported);
			setSuccess(true);
		} catch (reason) {
			setError(reason instanceof Error && reason.message === 'mismatch'
				? __('This file belongs to a different email type. Open the matching email template to import it.', 'ctx-events')
				: __('The file is invalid or contains unsupported email content.', 'ctx-events'));
		}
	};

	return (
		<div className="ctx-email-editor__field">
			<Button variant="secondary" onClick={() => input.current?.click()} disabled={!editor}>{__('Import email', 'ctx-events')}</Button>{' '}
			<Button variant="secondary" onClick={download}>{__('Export email', 'ctx-events')}</Button>
			<input ref={input} type="file" accept=".json,application/json" hidden onChange={(event) => {
				const file = event.currentTarget.files?.[0];
				event.currentTarget.value = '';
				void upload(file);
			}} />
			<p className="ctx-email-editor__hint">{__('Imports replace the subject and body in the editor. Save your changes to apply them.', 'ctx-events')}</p>
			{error && <Notice status="error" isDismissible={false}>{error}</Notice>}
			{success && <Notice status="success" isDismissible={false}>{__('Email imported. Review it and save your changes.', 'ctx-events')}</Notice>}
		</div>
	);
}
