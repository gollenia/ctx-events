import type { MailTemplate } from '../../types/types';
import type { Schema } from '@tiptap/pm/model';

const FORMAT = 'ctx-events-email-template';
const VERSION = 1;

type TemplateFile = {
	format: typeof FORMAT;
	version: typeof VERSION;
	templateKey: string;
	subject: string | null;
	body: string | Record<string, unknown>;
};

const isRecord = (value: unknown): value is Record<string, unknown> =>
	typeof value === 'object' && value !== null && !Array.isArray(value);

export function exportTemplate(template: MailTemplate): string {
	let body: string | Record<string, unknown> = template.body;
	try {
		const parsed: unknown = JSON.parse(template.body);
		if (isRecord(parsed) && parsed['type'] === 'doc' && Array.isArray(parsed['content'])) {
			body = parsed;
		}
	} catch {
		// Older templates contain plain text rather than a TipTap document.
	}

	const file: TemplateFile = {
		format: FORMAT,
		version: VERSION,
		templateKey: template.key,
		subject: template.subject,
		body,
	};
	return JSON.stringify(file, null, 2);
}

export function importTemplate(data: string, template: MailTemplate): MailTemplate {
	let file: unknown;
	try {
		file = JSON.parse(data);
	} catch {
		throw new Error('invalid');
	}
	if (!isRecord(file) || file['format'] !== FORMAT || file['version'] !== VERSION ||
		typeof file['templateKey'] !== 'string' || (file['subject'] !== null && typeof file['subject'] !== 'string') ||
		!(typeof file['body'] === 'string' || (isRecord(file['body']) && file['body']['type'] === 'doc' && Array.isArray(file['body']['content'])))) {
		throw new Error('invalid');
	}
	if (file['templateKey'] !== template.key) {
		throw new Error('mismatch');
	}
	return {
		...template,
		subject: file['subject'],
		body: typeof file['body'] === 'string' ? file['body'] : JSON.stringify(file['body']),
	};
}

export function validateTemplateBody(body: string, schema: Schema): void {
	let document: unknown;
	try {
		document = JSON.parse(body);
	} catch {
		return;
	}
	if (isRecord(document) && document['type'] === 'doc') {
		const node = schema.nodeFromJSON(document);
		node.check();
	}
}
