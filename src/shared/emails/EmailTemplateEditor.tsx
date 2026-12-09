import { EditorContent } from '@tiptap/react';
import { Button, Flex, Notice, SelectControl, TextControl, ToggleControl } from '@wordpress/components';
import { useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import type { EmailTemplateEditorProps } from './editorTypes';
import BodyBubbleMenu from './BodyBubbleMenu';
import SubjectField from './SubjectField';
import { getThemeTextColors } from './themeColors';
import useBodyEditor from './useBodyEditor';
import useSubjectMentions from './useSubjectMentions';
import TemplateTransfer from './TemplateTransfer';

const EmailTemplateEditor = ({
	template,
	onChange,
	onSave,
	onReset,
	onClose,
	saving = false,
	error = null,
	resetLabel = __('Reset to preset', 'ctx-events'),
	saveLabel = __('Save changes', 'ctx-events'),
	closeLabel = __('Close', 'ctx-events'),
	showEnabledToggle = true,
	icalDefaultLabel = __('Use booking settings default', 'ctx-events'),
}: EmailTemplateEditorProps) => {
	const subjectInputRef = useRef<HTMLInputElement | null>(null);
	const bodyEditor = useBodyEditor({ template, onChange });
	const subjectMentions = useSubjectMentions({
		template,
		onChange,
		inputRef: subjectInputRef,
	});
	const themeTextColors = getThemeTextColors();

	return (
		<div className="ctx-email-editor">
			<p className="ctx-email-editor__description">{template.description}</p>
			<TemplateTransfer template={template} editor={bodyEditor.editor} onChange={onChange} />
			{error ? (
				<Notice status="error" isDismissible={false}>
					{error}
				</Notice>
			) : null}

			{showEnabledToggle ? (
				<ToggleControl
					label={__('Enabled', 'ctx-events')}
					checked={template.enabled}
					onChange={(enabled) => onChange({ ...template, enabled })}
				/>
			) : null}

			<TextControl
				label={__('Reply-To', 'ctx-events')}
				value={template.replyTo ?? ''}
				onChange={(replyTo) => onChange({ ...template, replyTo: replyTo || null })}
			/>

			<SelectControl
				label={__('Attach event as iCal', 'ctx-events')}
				help={__('Include the event as an .ics calendar attachment with this email.', 'ctx-events')}
				value={template.attachIcal === null ? 'inherit' : template.attachIcal ? 'yes' : 'no'}
				options={[
					{ label: icalDefaultLabel, value: 'inherit' },
					{ label: __('Yes', 'ctx-events'), value: 'yes' },
					{ label: __('No', 'ctx-events'), value: 'no' },
				]}
				onChange={(value) => onChange({ ...template, attachIcal: value === 'inherit' ? null : value === 'yes' })}
			/>

			<SubjectField
				value={template.subject ?? ''}
				inputRef={subjectInputRef}
				commandOpen={
					Boolean(subjectMentions.commandState) && subjectMentions.items.length > 0
				}
				items={subjectMentions.items}
				selectedIndex={subjectMentions.selectedIndex}
				onChange={subjectMentions.handleChange}
				onCursorChange={subjectMentions.updateCommandState}
				onKeyDown={subjectMentions.handleKeyDown}
				onSelectItem={subjectMentions.insertMention}
			/>

			<div className="ctx-email-editor__field">
				<label className="ctx-email-editor__label">{__('Body', 'ctx-events')}</label>
				<p className="ctx-email-editor__hint">
					{__('Type @ for tokens and / for block inserts in the body.', 'ctx-events')}
				</p>
				<div className="ctx-email-editor__surface">
					<EditorContent editor={bodyEditor.editor} />
					<BodyBubbleMenu
						editor={bodyEditor.editor}
						colors={themeTextColors}
						element={bodyEditor.bubbleMenuElement}
					/>
				</div>
			</div>

			<div className="ctx-email-editor__actions">
				<Flex justify="space-between">
					<div>
						{onReset ? (
							<Button variant="tertiary" onClick={onReset} disabled={saving}>
								{resetLabel}
							</Button>
						) : null}
					</div>
					<Flex gap={2}>
						{onClose ? (
							<Button variant="secondary" onClick={onClose} disabled={saving}>
								{closeLabel}
							</Button>
						) : null}
						<Button variant="primary" onClick={onSave} isBusy={saving} disabled={saving}>
							{saveLabel}
						</Button>
					</Flex>
				</Flex>
			</div>
		</div>
	);
};

export default EmailTemplateEditor;
