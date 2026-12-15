import { getSchema } from '@tiptap/core';
import { Table } from '@tiptap/extension-table';
import TableCell from '@tiptap/extension-table-cell';
import TableHeader from '@tiptap/extension-table-header';
import TableRow from '@tiptap/extension-table-row';
import StarterKit from '@tiptap/starter-kit';
import { AttendeeTableNode, ColorBoxNode, MailTokenNode, PaymentInformationNode, PaymentRetryNode, RegistrationDataNode, TextColorMark, UnderlineMark } from './extensions';

export const emailContentExtensions = [
	StarterKit.configure({ blockquote: false, codeBlock: false, hardBreak: {}, horizontalRule: false, strike: false }),
	UnderlineMark, TextColorMark, MailTokenNode, RegistrationDataNode, AttendeeTableNode,
	PaymentInformationNode, PaymentRetryNode, ColorBoxNode, Table.configure({ resizable: true }), TableRow, TableHeader, TableCell,
];

export const getEmailSchema = () => getSchema(emailContentExtensions);
