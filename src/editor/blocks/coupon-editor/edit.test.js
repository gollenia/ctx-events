/** @jest-environment jsdom */
import React, { act } from 'react';
import { createRoot } from 'react-dom/client';
import Edit from './edit';

let mockSavedMeta;
let mockInitialMeta;

jest.mock('@wordpress/block-editor', () => ({ useBlockProps: () => ({}) }));
jest.mock('@wordpress/i18n', () => ({ __: (text) => text }));
jest.mock('@wordpress/core-data', () => ({
	useEntityProp: () => {
		const React = require('react');
		const [meta, setMeta] = React.useState(mockInitialMeta);
		mockSavedMeta = meta;
		return [meta, setMeta];
	},
}));
jest.mock('@wordpress/components', () => {
	const React = require('react');
	const wrap = ({ children }) => React.createElement('div', null, children);
	return {
		Button: wrap, CheckboxControl: wrap, Flex: wrap, FlexBlock: wrap,
		SelectControl: wrap,
		TextControl: ({ label, value, onChange, onFocus, onBlur, type }) =>
			React.createElement('input', { 'aria-label': label, value, onChange: (event) => onChange(event.target.value), onFocus, onBlur, type }),
	};
});

test.each([
	[{ _type: 'fixed' }, ''],
	[{ _type: 'fixed', _value: 1000 }, '10.00'],
])('fixed amounts can be typed for a coupon with metadata %p', async (initialMeta, initialDisplay) => {
	mockInitialMeta = initialMeta;
	globalThis.IS_REACT_ACT_ENVIRONMENT = true;
	const container = document.createElement('div');
	document.body.appendChild(container);
	const root = createRoot(container);
	await act(async () => root.render(<Edit context={{ postType: 'ctx-event-coupon' }} />));
	const input = container.querySelector('[aria-label="Discount Amount"]');
	expect(input.value).toBe(initialDisplay);
	await act(async () => input.focus());
	const setValue = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set;
	for (const value of ['', '1', '12', '12,', '12,5', '12,50']) {
		await act(async () => {
			setValue.call(input, value);
			input.dispatchEvent(new Event('input', { bubbles: true }));
		});
		expect(input.value).toBe(value);
	}
	expect(mockSavedMeta._value).toBe(1250);
	await act(async () => input.blur());
	expect(input.value).toBe('12.50');
	await act(async () => root.unmount());
	container.remove();
});
