const { test, expect } = require('@playwright/test');

const HOST_PAGE = process.env.PLAYWRIGHT_BOOKING_PAGE;
const FREE_POST_ID = 101;
const PAID_POST_ID = 202;

const registrationFields = [
	{
		name: 'first_name',
		label: 'First name',
		required: true,
		width: 3,
		description: null,
		visibilityRule: null,
		type: 'input',
		inputType: 'text',
	},
	{
		name: 'last_name',
		label: 'Last name',
		required: true,
		width: 3,
		description: null,
		visibilityRule: null,
		type: 'input',
		inputType: 'text',
	},
	{
		name: 'email',
		label: 'Email',
		required: true,
		width: 6,
		description: null,
		visibilityRule: null,
		type: 'input',
		inputType: 'email',
	},
];

const registrationValues = {
	first_name: 'Max',
	last_name: 'Mustermann',
	email: 'max@example.com',
};

const attendeeFields = [
	{
		name: 'attendee_name',
		label: 'Attendee name',
		required: true,
		width: 6,
		description: null,
		visibilityRule: null,
		type: 'input',
		inputType: 'text',
	},
];

function createBookingData({
	postId,
	eventName,
	ticketId,
	ticketName,
	priceAmountCents,
	couponsEnabled = false,
	includeAttendees = false,
	gateways = [],
}) {
	return {
		eventName,
		eventStartDate: '2026-04-10 18:00:00',
		eventEndDate: '2026-04-10 20:00:00',
		eventDescription: 'Test event',
		tickets: [
			{
				id: ticketId,
				name: ticketName,
				price: {
					amountCents: priceAmountCents,
					currency: 'EUR',
				},
				available_quantity: 25,
				ticket_limit_per_booking: 4,
				booking_limit: 4,
			},
		],
		gateways,
		bookingForm: {
			id: postId * 10,
			type: 'booking',
			name: 'Booking form',
			description: null,
			fields: registrationFields,
		},
		attendeeForm: includeAttendees
			? {
					id: postId * 10 + 1,
					type: 'attendee',
					name: 'Attendee form',
					description: null,
					fields: attendeeFields,
				}
			: null,
		couponsEnabled,
		token: `token-${postId}`,
	};
}

const freeBookingData = createBookingData({
	postId: FREE_POST_ID,
	eventName: 'Free Test Event',
	ticketId: 'free-ticket',
	ticketName: 'Community Ticket',
	priceAmountCents: 0,
	gateways: [
		{ id: 'manual', title: 'Bank Transfer' },
		{ id: 'card', title: 'Credit Card' },
	],
});

const paidBookingData = createBookingData({
	postId: PAID_POST_ID,
	eventName: 'Paid Test Event',
	ticketId: 'paid-ticket',
	ticketName: 'Premium Ticket',
	priceAmountCents: 4900,
	couponsEnabled: true,
	includeAttendees: true,
	gateways: [
		{ id: 'manual', title: 'Bank Transfer' },
		{ id: 'card', title: 'Credit Card' },
	],
});

async function registerBookingApiMocks(page) {
	await page.route('**/wp-json/events/v3/events/*/prepare-booking**', async (route) => {
		const url = new URL(route.request().url());
		const match = url.pathname.match(/\/events\/v3\/events\/(\d+)\/prepare-booking$/);
		const postId = Number(match?.[1] ?? 0);

		if (postId === FREE_POST_ID) {
			await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(freeBookingData) });
			return;
		}

		if (postId === PAID_POST_ID) {
			await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(paidBookingData) });
			return;
		}

		await route.fulfill({ status: 404, contentType: 'application/json', body: JSON.stringify({ message: 'Unknown test event.' }) });
	});

	await page.route('**/wp-json/events/v3/bookings**', async (route) => {
		const payload = route.request().postDataJSON();

		if (payload.event_id === FREE_POST_ID) {
			await route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({
					reference: 'FREE-12345',
					payment: null,
					customerEmailStatus: 'sent',
				}),
			});
			return;
		}

		if (payload.event_id === PAID_POST_ID) {
			await route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({
					reference: 'PAID-98765',
					payment: {
						gateway: 'manual',
						status: 10,
						amount: {
							amountCents: 4900,
							currency: 'EUR',
						},
						bankData: {
							accountHolder: 'Contexis Events',
							iban: 'AT611904300234573201',
							bic: 'BKAUATWW',
							bankName: 'Test Bank',
						},
						instructions: 'Please transfer the amount within 7 days.',
					},
					customerEmailStatus: 'sent',
				}),
			});
			return;
		}

		await route.fulfill({ status: 400, contentType: 'application/json', body: JSON.stringify({ message: 'Unexpected booking payload.' }) });
	});

	await page.route('**/wp-json/events/v3/coupons/check**', async (route) => {
		const url = new URL(route.request().url());
		const code = url.searchParams.get('code');

		if (code === 'INVALID') {
			await route.fulfill({
				status: 400,
				contentType: 'application/json',
				body: JSON.stringify({
					message: 'Coupon code is invalid.',
				}),
			});
			return;
		}

		await route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify({
				name: 'TEST10',
				discount_type: 'fixed',
				discount_value: 1000,
				discount_amount: 1000,
			}),
		});
	});
}

async function openBooking(page, postId) {
	await page.goto(HOST_PAGE);
	await page.evaluate((resolvedPostId) => {
		document.dispatchEvent(
			new CustomEvent('ctx:booking:open', {
				detail: { postId: resolvedPostId },
			}),
		);
	}, postId);

	await expect(page.getByTestId('booking-modal')).toBeVisible();
}

async function selectTicket(page, ticketId) {
	await page.getByTestId(`booking-ticket-${ticketId}-increment`).click();
	await page.getByTestId('booking-tickets-continue').click();
}

async function fillFieldByName(container, fieldName, value) {
	const field = container.getByTestId(`booking-field-${fieldName}`);
	const control = field.locator('input, textarea, select').first();

	if (typeof value === 'boolean') {
		if (value) {
			await control.check();
		} else {
			await control.uncheck();
		}
		return;
	}

	await control.fill(String(value));
}

async function fillRegistration(page) {
	const section = page.getByTestId('booking-section-registration');

	for (const [fieldName, value] of Object.entries(registrationValues)) {
		await fillFieldByName(section, fieldName, value);
	}

	await section.getByTestId('booking-registration-continue').click();
}

async function fillAttendees(page) {
	const section = page.getByTestId('booking-section-attendees');
	const attendee = section.getByTestId('booking-attendee-0');
	await fillFieldByName(attendee, 'attendee_name', 'Erika Beispiel');
	await section.getByTestId('booking-attendees-continue').click();
}

async function applyCoupon(page, code) {
	const coupon = page.getByTestId('booking-coupon');
	await coupon.locator('#booking-coupon-code').fill(code);
	await coupon.getByRole('button', { name: 'Check coupon' }).click();
}

test.describe('booking app', () => {
	test.beforeEach(async ({ page, baseURL }) => {
		test.skip(
			!baseURL || !HOST_PAGE,
			'Set PLAYWRIGHT_BASE_URL and PLAYWRIGHT_BOOKING_PAGE to run booking Playwright tests.',
		);

		await registerBookingApiMocks(page);
	});

	test('uses the checkbox display text as its only visible label', async ({ page }) => {
		const data = structuredClone(freeBookingData);
		data.bookingForm.fields.push({
			name: 'consent', label: 'Consent', type: 'checkbox', width: 6,
			required: false, visibilityRule: null,
			description: 'Read the <a href="https://example.com/terms">terms</a><img src=x onerror="alert(1)">',
		});
		await page.route('**/wp-json/events/v3/events/*/prepare-booking**', (route) =>
			route.fulfill({ status: 200, json: data }),
		);
		await openBooking(page, FREE_POST_ID);
		await selectTicket(page, 'free-ticket');
		const field = page.getByTestId('booking-field-consent');
		await expect(field.getByRole('checkbox', { name: 'Read the terms' })).toBeVisible();
		await expect(field.getByText('Consent', { exact: true })).toHaveCount(0);
		await expect(field.getByRole('link', { name: 'terms' })).toHaveAttribute('href', 'https://example.com/terms');
		await expect(field.locator('img')).toHaveCount(0);
	});

	test('exposes address fields to browser autofill', async ({ page }) => {
		const data = structuredClone(freeBookingData);
		data.bookingForm.fields.push(
			{
				name: 'custom_address',
				label: 'Adresse',
				type: 'input',
				inputType: 'text',
				width: 6,
			},
			{
				name: 'custom_zip',
				label: 'Postleitzahl',
				type: 'input',
				inputType: 'text',
				width: 6,
			},
			{
				name: 'custom_city',
				label: 'Ort',
				type: 'input',
				inputType: 'text',
				width: 6,
			},
			{
				name: 'custom_name',
				label: 'Person',
				type: 'input',
				inputType: 'text',
				autoComplete: 'family-name',
				width: 6,
			},
		);
		await page.route(
			'**/wp-json/events/v3/events/*/prepare-booking**',
			(route) => route.fulfill({ status: 200, json: data }),
		);
		await openBooking(page, FREE_POST_ID);
		await selectTicket(page, 'free-ticket');
		for (const [name, autocomplete] of [
			['custom_address', 'address-line1'],
			['custom_zip', 'postal-code'],
			['custom_city', 'address-level2'],
			['custom_name', 'family-name'],
		]) {
			await expect(
				page.getByTestId(`booking-field-${name}`).locator('input'),
			).toHaveAttribute('autocomplete', autocomplete);
		}
	});


	test('completes a free booking flow with mocked backend', async ({ page }) => {
		await openBooking(page, FREE_POST_ID);
		await selectTicket(page, 'free-ticket');
		await fillRegistration(page);

		await expect(page.getByText('Confirm booking')).toBeVisible();
		await expect(page.getByTestId('booking-payment-gateways')).toHaveCount(0);
		await page.locator('input[name="privacy-consent"]').check();
		await page.getByTestId('booking-submit').click();

		await expect(page.getByTestId('booking-section-success')).toBeVisible();
		await expect(page.getByText('Booking confirmed!')).toBeVisible();
		await expect(page.getByText('FREE-12345')).toBeVisible();
	});

	test('shows payment methods when a contribution is added to a free booking', async ({ page }) => {
		const data = { ...freeBookingData, donationEnabled: true, donationAdvertisement: 'Support this event.' };
		await page.route('**/wp-json/events/v3/events/*/prepare-booking**', (route) => route.fulfill({ status: 200, json: data }));
		await openBooking(page, FREE_POST_ID);
		await selectTicket(page, 'free-ticket');
		await fillRegistration(page);
		await expect(page.getByTestId('booking-payment-gateways')).toHaveCount(0);
		await page.getByRole('button', { name: 'Add contribution' }).click();
		await page.locator('input[name="donation-amount"]').fill('10');
		await page.getByRole('button', { name: 'Apply contribution' }).click();
		await expect(page.getByTestId('booking-payment-gateways')).toBeVisible();
		await page.getByRole('button', { name: 'Remove contribution' }).click();
		await expect(page.getByTestId('booking-payment-gateways')).toHaveCount(0);
	});

	test('hides payment methods when a coupon covers the entire booking', async ({ page }) => {
		await page.route('**/wp-json/events/v3/coupons/check**', (route) => route.fulfill({
			status: 200,
			json: { name: 'FREE', discount_type: 'percent', discount_value: 100, discount_amount: 4900 },
		}));
		await openBooking(page, PAID_POST_ID);
		await selectTicket(page, 'paid-ticket');
		await fillAttendees(page);
		await fillRegistration(page);
		await expect(page.getByTestId('booking-payment-gateways')).toBeVisible();
		await applyCoupon(page, 'FREE');
		await expect(page.getByTestId('booking-payment-gateways')).toHaveCount(0);
		await expect(page.getByText('Confirm booking')).toBeVisible();
	});

	test('keeps the failed payment result and signed retry link after loading the event', async ({ page, baseURL }) => {
		await page.route('**/wp-json/events/v3/events/*/prepare-booking**', (route) =>
			route.fulfill({ json: paidBookingData }),
		);
		const url = new URL(HOST_PAGE, baseURL);
		url.searchParams.set('ctx_events_booking_reference', 'PAID-98765');
		url.searchParams.set('ctx_events_payment_status', 'failed');
		url.searchParams.set('ctx_events_payment_signature', 'test-signature');
		await page.goto(url.href);

		const result = page.getByTestId('booking-section-success');
		await expect(result.getByText('Your payment could not be completed')).toBeVisible();
		await expect(result.getByText('PAID-98765', { exact: true })).toBeVisible();
		await page.route('**/*ctx_events_booking_payment=*', (route) => route.fulfill({ contentType: 'text/html', body: 'Retry' }));
		await result.getByRole('button', { name: 'Retry payment' }).click();
		await page.waitForURL(/ctx_events_booking_payment=/);
		const params = new URL(page.url()).searchParams;
		expect(params.get('ctx_events_booking_payment')).toBe('PAID-98765');
		expect(params.get('ctx_events_payment_signature')).toBe('test-signature');
		expect(params.has('ctx_events_payment_status')).toBe(false);
	});

	test('shows the paid booking flow with attendees and payment summary', async ({ page }) => {
		await openBooking(page, PAID_POST_ID);
		await selectTicket(page, 'paid-ticket');
		await fillAttendees(page);
		await fillRegistration(page);

		await expect(page.getByTestId('booking-section-payment')).toBeVisible();
		const priceSummary = page.getByTestId('booking-price-summary');
		await expect(priceSummary).toBeVisible();
		await expect(page.getByTestId('booking-payment-gateways')).toBeVisible();
		await expect(page.getByLabel('Credit Card')).toBeVisible();
		await expect(priceSummary.getByText(/49[,.]00/).first()).toBeVisible();
		await page.locator('input[name="privacy-consent"]').check();
		await page.getByTestId('booking-submit').click();

		await expect(page.getByTestId('booking-section-success')).toBeVisible();
		await expect(page.getByText('PAID-98765', { exact: true })).toBeVisible();
		await expect(page.getByText('Please transfer the amount within 7 days.')).toBeVisible();
	});

	test('submits the selected payment method', async ({ page }) => {
		await openBooking(page, PAID_POST_ID);
		await selectTicket(page, 'paid-ticket');
		await fillAttendees(page);
		await fillRegistration(page);

		const gateways = page.getByTestId('booking-payment-gateways');
		await expect(gateways.getByLabel('Bank Transfer')).toBeChecked();
		await gateways.getByLabel('Credit Card').check();
		await expect(gateways.getByLabel('Credit Card')).toBeChecked();
		await page.locator('input[name="privacy-consent"]').check();
		const request = page.waitForRequest((request) =>
			request.url().includes('/wp-json/events/v3/bookings') && request.method() === 'POST',
		);
		await page.getByTestId('booking-submit').click();
		expect((await request).postDataJSON().gateway).toBe('card');
	});

	test('returns to tickets when the last attendee is removed', async ({ page }) => {
		await openBooking(page, PAID_POST_ID);
		await selectTicket(page, 'paid-ticket');

		const attendeeSection = page.getByTestId('booking-section-attendees');
		await attendeeSection.getByTestId('booking-attendee-remove-0').click();

		await expect(page.getByTestId('booking-section-tickets')).toBeVisible();
		await expect(page.getByTestId('booking-ticket-paid-ticket')).toContainText('0');
		await expect(page.getByTestId('booking-tickets-continue')).toBeDisabled();
	});

	test('applies a coupon discount in the paid booking flow', async ({ page }) => {
		await openBooking(page, PAID_POST_ID);
		await selectTicket(page, 'paid-ticket');
		await fillAttendees(page);
		await fillRegistration(page);

		await expect(page.getByTestId('booking-price-summary')).toBeVisible();
		await applyCoupon(page, 'TEST10');

		await expect(page.getByText(/Coupon "TEST10" is valid\./)).toBeVisible();
		await expect(page.getByText('Coupon discount')).toBeVisible();
		await expect(page.getByText('Total due')).toBeVisible();
		await expect(page.getByText(/39[,.]00/)).toBeVisible();
	});

	test('shows an error for an invalid coupon code', async ({ page }) => {
		await openBooking(page, PAID_POST_ID);
		await selectTicket(page, 'paid-ticket');
		await fillAttendees(page);
		await fillRegistration(page);

		await expect(page.getByTestId('booking-coupon')).toBeVisible();
		await applyCoupon(page, 'INVALID');

		await expect(
			page.getByText('Coupon code is invalid.'),
		).toBeVisible();
		await expect(page.getByText('Coupon discount')).toHaveCount(0);
	});
});
