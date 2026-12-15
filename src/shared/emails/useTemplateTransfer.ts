import { useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ChangeEvent } from 'react';
import type { MailTemplate } from '../../types/types';
import { exportTemplate, importTemplate, validateTemplateBody } from './templateTransfer';

const MAX_FILE_SIZE = 1024 * 1024;

export function useTemplateTransfer(onImported: (template: MailTemplate) => void) {
	const inputRef = useRef<HTMLInputElement | null>(null);
	const selected = useRef<MailTemplate | null>(null);
	const [error, setError] = useState<string | null>(null);

	const chooseImport = (template: MailTemplate) => {
		selected.current = template;
		setError(null);
		inputRef.current?.click();
	};

	const handleFile = async (event: ChangeEvent<HTMLInputElement>) => {
		const file = event.currentTarget.files?.[0];
		event.currentTarget.value = '';
		const template = selected.current;
		selected.current = null;
		if (!file || !template) return;
		if (file.size > MAX_FILE_SIZE) {
			setError(__('The file is too large. The maximum size is 1 MB.', 'ctx-events'));
			return;
		}
		try {
			const imported = importTemplate(await file.text(), template);
			const { getEmailSchema } = await import('./emailSchema');
			validateTemplateBody(imported.body, getEmailSchema());
			onImported(imported);
		} catch (reason) {
			setError(reason instanceof Error && reason.message === 'mismatch'
				? __('This file belongs to a different email type. Open the matching email template to import it.', 'ctx-events')
				: __('The file is invalid or contains unsupported email content.', 'ctx-events'));
		}
	};

	return { inputRef, chooseImport, handleFile, error, clearError: () => setError(null) };
}

export function downloadTemplate(template: MailTemplate) {
	const file = new Blob([exportTemplate(template)], { type: 'application/json' });
	const url = URL.createObjectURL(file);
	const link = document.createElement('a');
	link.href = url;
	link.download = `ctx-events-email-${template.key.replace(/[^a-z0-9_-]/gi, '-')}.json`;
	link.click();
	setTimeout(() => URL.revokeObjectURL(url), 1000);
}
