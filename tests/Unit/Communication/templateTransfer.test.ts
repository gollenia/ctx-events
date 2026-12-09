import assert from 'node:assert/strict';
import { test } from 'node:test';
import { getSchema } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { exportTemplate, importTemplate, validateTemplateBody } from '../../../src/shared/emails/templateTransfer.ts';
import type { MailTemplate } from '../../../src/types/types.ts';

const template: MailTemplate = {
	key: 'booking_confirmed', label: 'Confirmation', description: '', trigger: 'confirmed',
	target: 'customer', source: 'preset', isCustomized: false, enabled: true,
	subject: 'Hello {{event.name}}', replyTo: 'private@example.test', recipientConfig: null, attachIcal: null,
	body: JSON.stringify({ type: 'doc', content: [
		{ type: 'paragraph', content: [{ type: 'mailToken', attrs: { token: '{{event.name}}', label: 'Event' } }] },
		{ type: 'attendeeTable' },
	] }),
};

test('exports and imports TipTap content without private settings', () => {
	const json = exportTemplate(template);
	assert.ok(!json.includes('private@example.test'));
	const target = { ...template, subject: 'Old', body: 'Old', enabled: false, replyTo: null };
	const imported = importTemplate(json, target);
	assert.equal(imported.subject, template.subject);
	assert.deepEqual(JSON.parse(imported.body), JSON.parse(template.body));
	assert.equal(imported.enabled, false);
	assert.equal(imported.replyTo, null);
});

test('round-trips legacy plain-text bodies', () => {
	const legacy = { ...template, body: 'Hello\nworld' };
	assert.equal(importTemplate(exportTemplate(legacy), template).body, legacy.body);
});

test('rejects invalid files, future versions and mismatched mail types', () => {
	for (const value of ['not json', '{}', JSON.stringify({ format: 'ctx-events-email-template', version: 2 })]) {
		assert.throws(() => importTemplate(value, template), /invalid/);
	}
	const other = { ...template, key: 'booking_cancelled' };
	assert.throws(() => importTemplate(exportTemplate(other), template), /mismatch/);
});

test('rejects unsupported TipTap content before importing it', () => {
	const schema = getSchema([StarterKit]);
	assert.doesNotThrow(() => validateTemplateBody('Plain text', schema));
	assert.doesNotThrow(() => validateTemplateBody(JSON.stringify({ type: 'doc', content: [{ type: 'paragraph' }] }), schema));
	assert.throws(() => validateTemplateBody(JSON.stringify({ type: 'doc', content: [{ type: 'unsupportedNode' }] }), schema));
});
