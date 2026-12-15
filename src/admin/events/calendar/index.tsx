import 'temporal-polyfill/global';
import '@schedule-x/theme-default/dist/index.css';
import type { DataFilterField } from '@events/datatable/Filter';
import { getLocale } from '@events/i18n';
import {
	type CalendarType,
	createCalendar,
	createViewMonthGrid,
	createViewWeek,
	createViewYearGrid,
	type PluginBase,
	type CalendarEvent as ScheduleEvent,
} from '@schedule-x/calendar';
import { createEventModalPlugin } from '@schedule-x/event-modal';
import apiFetch from '@wordpress/api-fetch';
import {
	createRoot,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { TimeScope } from '../../../types/types';
import type { EventAuthorScope } from '../useFetchEvents';
import CalendarHeader, { type ScheduleXCalendarApp } from './CalendarHeader';
import EventModalActions from './EventModalActions';
import type { CalendarEvent } from './types';
import { useStoredCalendarMonth } from './useStoredCalendarMonth';
import {
	type CalendarView,
	useStoredCalendarView,
} from './useStoredCalendarView';
import { getCreateEventUrl, getMonthFromScope } from './utils';

interface EventCalendarViewProps {
	authorScope: EventAuthorScope;
	filters: Array<DataFilterField>;
	scope: TimeScope;
}

const getFilterValue = (
	filters: Array<DataFilterField>,
	field: string,
): DataFilterField['value'] | null =>
	filters.find((filter) => filter.field === field)?.value ?? null;

const getTimezone = (): string =>
	Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';

const getCalendarLocale = (): string => {
	const locale = getLocale();
	return locale.toLowerCase().startsWith('de-') ? 'de-DE' : locale;
};

const isHexColor = (value: string | null): value is string =>
	Boolean(value && /^#[\da-f]{6}$/i.test(value));

const colorNameFor = (color: string, isDraft = false): string =>
	`ctx-event-${color.slice(1).toLowerCase()}${isDraft ? '-draft' : ''}`;

const lightenColor = (color: string, amount: number): string => {
	const channel = (offset: number): string => {
		const value = Number.parseInt(color.slice(offset, offset + 2), 16);
		return Math.round(value + (255 - value) * amount)
			.toString(16)
			.padStart(2, '0');
	};

	return `#${channel(1)}${channel(3)}${channel(5)}`;
};

const textColorFor = (color: string): string => {
	const red = Number.parseInt(color.slice(1, 3), 16);
	const green = Number.parseInt(color.slice(3, 5), 16);
	const blue = Number.parseInt(color.slice(5, 7), 16);
	const luminance = (red * 299 + green * 587 + blue * 114) / 1000;

	return luminance > 160 ? '#1d2327' : '#ffffff';
};

const registerCategoryColors = (
	events: Array<CalendarEvent>,
	calendars: Record<string, CalendarType>,
): void => {
	for (const event of events) {
		if (!isHexColor(event.color)) continue;

		const colorName = colorNameFor(event.color, event.isDraft);
		if (calendars[colorName]) continue;

		const main = event.isDraft ? lightenColor(event.color, 0.45) : event.color;
		const container = lightenColor(event.color, event.isDraft ? 0.94 : 0.88);
		calendars[colorName] = {
			colorName,
			lightColors: {
				main,
				container,
				onContainer: textColorFor(container),
			},
		};
		document.documentElement.style.setProperty(
			`--sx-color-${colorName}`,
			main,
		);
		document.documentElement.style.setProperty(
			`--sx-color-${colorName}-container`,
			container,
		);
		document.documentElement.style.setProperty(
			`--sx-color-on-${colorName}-container`,
			textColorFor(container),
		);
	}
};

const toScheduleEvent = (
	event: CalendarEvent,
	timezone: string,
): ScheduleEvent => ({
	id: event.id,
	title: `${event.recurrenceSeriesId ? '↻ ' : ''}${event.isDraft ? '✎ ' : ''}${event.title}`,
	description: event.description,
	location: event.locationName ?? undefined,
	people: event.personName ? [event.personName] : undefined,
	recurrenceSeriesId: event.recurrenceSeriesId,
	eventId: event.eventId ?? undefined,
	canEdit: event.canEdit,
	start: Temporal.Instant.from(event.startDate).toZonedDateTimeISO(timezone),
	end: Temporal.Instant.from(event.endDate).toZonedDateTimeISO(timezone),
	calendarId: isHexColor(event.color)
		? colorNameFor(event.color, event.isDraft)
		: event.isDraft
			? 'ctx-event-draft'
			: undefined,
});

const filtersKey = (filters: Array<DataFilterField>): string =>
	JSON.stringify(filters);

const createViewStoragePlugin = (
	onViewChange: (view: CalendarView) => void,
): PluginBase<'ctx-events-view-storage'> => {
	let calendarApp: any;

	return {
		name: 'ctx-events-view-storage',
		beforeRender: ($app) => {
			calendarApp = $app;
		},
		onRangeUpdate: () => {
			const view = calendarApp?.calendarState.view.value;
			if (view === 'month-grid' || view === 'week' || view === 'year-grid') {
				onViewChange(view);
			}
		},
	};
};

const EventCalendarView = ({ filters, scope, authorScope }: EventCalendarViewProps) => {
	const containerRef = useRef<HTMLDivElement | null>(null);
	const [isLoading, setIsLoading] = useState(false);
	const initialMonth = useMemo(() => getMonthFromScope(scope, []), [scope]);
	const { activeMonth, setActiveMonth } = useStoredCalendarMonth(
		'ctx-events:admin:events:calendar-month',
		initialMonth,
	);
	const { view: storedView, setView: setStoredView } = useStoredCalendarView(
		'ctx-events:admin:events:calendar-view',
	);
	const activeMonthRef = useRef(activeMonth);
	const storedViewRef = useRef(storedView);
	const currentFiltersKey = useMemo(() => filtersKey(filters), [filters]);

	activeMonthRef.current = activeMonth;
	storedViewRef.current = storedView;

	useEffect(() => {
		const container = containerRef.current;
		if (!container) return;

		const timezone = getTimezone();
		const calendars: Record<string, CalendarType> = {
			'ctx-event-draft': {
				colorName: 'ctx-event-draft',
				lightColors: {
					main: '#8c8f94',
					container: '#f1f2f3',
					onContainer: '#1d2327',
				},
			},
		};
		const eventModal = createEventModalPlugin();
		const viewStoragePlugin = createViewStoragePlugin(setStoredView);
		const eventRequests = new Map<string, Promise<Array<ScheduleEvent>>>();
		const selectedDate = Temporal.PlainDate.from({
			year: activeMonthRef.current.getFullYear(),
			month: activeMonthRef.current.getMonth() + 1,
			day: 1,
		});
		const calendar = createCalendar(
			{
				views: [createViewMonthGrid(), createViewWeek(), createViewYearGrid()],
				defaultView: storedViewRef.current,
				selectedDate,
				locale: getCalendarLocale(),
				timezone,
				firstDayOfWeek: 1,
				isResponsive: false,
				calendars,
				monthGridOptions: { nEventsPerDay: 8 },
				callbacks: {
					fetchEvents: async (range) => {
						const params = new URLSearchParams({
							context: 'edit',
							author_scope: authorScope,
							start_date: range.start.toInstant().toString(),
							end_date: range.end.toInstant().toString(),
						});
						const categories = getFilterValue(filters, 'categories');
						if (Array.isArray(categories)) {
							for (const category of categories) {
								params.append('categories', String(category));
							}
						}
						const location = getFilterValue(filters, 'location');
						if (location) params.append('location', String(location));
						const persons = getFilterValue(filters, 'persons');
						if (Array.isArray(persons) && persons.length > 0) {
							params.append('person', String(persons[0]));
						}

						const requestKey = params.toString();
						const pendingRequest = eventRequests.get(requestKey);
						if (pendingRequest) return pendingRequest;

						const request = (async (): Promise<Array<ScheduleEvent>> => {
							setIsLoading(true);
							eventModal.close();

							try {
								const calendarEvents = await apiFetch<Array<CalendarEvent>>({
									path: `/events/v3/events/calendar?${requestKey}`,
								});

								registerCategoryColors(calendarEvents, calendars);
								return calendarEvents.map((event) =>
									toScheduleEvent(event, timezone),
								);
							} finally {
								setIsLoading(false);
							}
						})();

						eventRequests.set(requestKey, request);
						try {
							return await request;
						} catch (error) {
							eventRequests.delete(requestKey);
							throw error;
						}
					},
					onClickDate: (date) => {
						window.location.href = getCreateEventUrl(
							new Date(date.year, date.month - 1, date.day),
						);
					},
					onSelectedDateUpdate: (date) => {
						setActiveMonth(new Date(date.year, date.month - 1, 1));
					},
				},
			},
			[eventModal, viewStoragePlugin],
		);
		const customComponentRoots = new Map<
			string,
			ReturnType<typeof createRoot>
		>();

		calendar._setCustomComponentFn('headerContent', (element, props) => {
			const componentId = element.dataset.ccid;
			const calendarApp = props.$app as ScheduleXCalendarApp | undefined;
			if (!componentId || !calendarApp) return;

			const root = createRoot(element);
			customComponentRoots.set(componentId, root);
			root.render(<CalendarHeader calendarApp={calendarApp} />);
		});

		calendar._setCustomComponentFn('eventModal', (element, props) => {
			const event = props.calendarEvent as ScheduleEvent | undefined;
			const componentId = element.dataset.ccid;
			if (!event || !componentId) return;

			const root = createRoot(element);
			customComponentRoots.set(componentId, root);
			root.render(
				<EventModalActions
					event={event}
					onCancelled={(eventId) => {
						eventModal.close();
						eventRequests.clear();
						calendar.events.remove(eventId);
					}}
				/>,
			);
		});
		calendar._setDestroyCustomComponentInstance((componentId) => {
			customComponentRoots.get(componentId)?.unmount();
			customComponentRoots.delete(componentId);
		});

		calendar.render(container);
		return () => {
			calendar.destroy();
			customComponentRoots.forEach((root) => {
				root.unmount();
			});
		};
	}, [currentFiltersKey, filters, authorScope, setActiveMonth, setStoredView]);

	return (
		<div className="ctx-events-calendar">
			<div className="ctx-events-calendar__mount" ref={containerRef} />
			{isLoading && (
				<div className="ctx-events-calendar__loading" role="status">
					<span className="ctx-events-calendar__spinner" aria-hidden="true" />
					{__('Loading calendar…', 'ctx-events')}
				</div>
			)}
		</div>
	);
};

export default EventCalendarView;
