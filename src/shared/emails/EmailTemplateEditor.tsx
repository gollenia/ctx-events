import { EditorContent } from '@tiptap/react';
import { Button, Flex, Notice, ToggleControl } from '@wordpress/components';
import { useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import type { EmailTemplateEditorProps } from './editorTypes';
import BodyBubbleMenu from './BodyBubbleMenu';
import SubjectField from './SubjectField';
import { getThemeTextColors } from './themeColors';
import useBodyEditor from './useBodyEditor';
import useSubjectMentions from './useSubjectMentions';
import TestEmail from './TestEmail';

const EmailTemplateEditor = ({
	template,
	onChange,
	onSave,
	onClose,
	saving = false,
	error = null,
	saveLabel = __('Save changes', 'ctx-events'),
	closeLabel = __('Cancel', 'ctx-events'),
	showEnabledToggle = true,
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

			<TestEmail key={template.key} template={template} />

			<div className="ctx-email-editor__actions">
				<Flex justify="flex-end">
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
