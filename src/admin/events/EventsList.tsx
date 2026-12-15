import PostTable from '@events/datatable/DataTable';
import type { DataFilterField, DataViewConfig } from '@events/datatable/types';

import { __ } from '@wordpress/i18n';
import { Button, ButtonGroup } from '@wordpress/components';
import { useState } from '@wordpress/element';
import type { TimeScope } from '../../types/types';

import { createActions } from './actions';
import EventCalendarView from './calendar';
import { eventStatusItems } from './eventStatusItems';
import { fields } from './fields';
import { useFetchEvents, type EventAuthorScope } from './useFetchEvents';
import { useStoredView } from './useStoredView';

const getActiveScope = (filters: Array<DataFilterField>): TimeScope => {
	const dateFilter = filters.find((filter) => filter.field === 'date');
	return (dateFilter?.value as TimeScope | undefined) ?? 'future';
};

const EventsList = () => {
	const [authorScope, setAuthorScope] = useState<EventAuthorScope>('default');
	const filterConfig: Array<DataFilterField> = [
		{
			field: 'date',
			operator: 'is',
			value: 'future',
		},
		{
			field: 'status',
			operator: 'is',
			value: 'publish',
		},
	];

	const defaultView: DataViewConfig = {
		search: '',
		page: 1,
		perPage: 20,
		sort: { field: 'startDate', direction: 'asc' },
		filters: filterConfig,
		titleField: 'title',
		fields: [
			'title',
			'date',
			'location',
			'tags',
			'categories',
			'price',
			'bookable',
			'availability',
		],
		showRecurrences: true,
	};
	const { view, setView } = useStoredView(
		'ctx-events:admin:events:view',
		defaultView,
	);

	console.log('EventsList view', view);

	const { events, loading, statusItems, pagination, markDetached, removeOccurrence, effectiveAuthorScope } = useFetchEvents(view, authorScope);
	const selectAuthorScope = (scope: 'mine' | 'all') => {
		setAuthorScope(scope);
		setView((previous) => ({
			...previous,
			page: 1,
			filters: previous.filters.map((filter) =>
				filter.field === 'status' ? { ...filter, value: 'publish' } : filter,
			),
		}));
	};

	const handeViewChange = (updates: Partial<DataViewConfig>) => {
		setView((prev) => {
			const nextView = { ...prev, ...updates };
			if (updates.filters || updates.search !== undefined || updates.showRecurrences !== undefined) {
				nextView.page = 1;
			}
			return nextView;
		});
	};

	return (
		<PostTable
			data={events}
			fields={fields}
			view={view}
			actions={createActions(markDetached, removeOccurrence)}
			selectable
			search={true}
			onChangeView={handeViewChange}
			paginationInfo={pagination}
			isLoading={loading}
			searchLabel={__('Search Events...', 'ctx-events')}
			availableStatusItems={eventStatusItems(statusItems)}
			title={__('Events', 'ctx-events')}
			createLink="/wp-admin/post-new.php?post_type=ctx-event"
			createLinkLabel={__('New Event', 'ctx-events')}
			views={[{ id: 'calender', label: __('Calendar', 'ctx-events') }]}
		>
			<PostTable.Header />
			<ButtonGroup className="ctx-events-author-scope" aria-label={__('Event author', 'ctx-events')}>
				<Button variant={effectiveAuthorScope === 'mine' ? 'primary' : 'secondary'} onClick={() => selectAuthorScope('mine')}>
					{__('My events', 'ctx-events')}
				</Button>
				<Button variant={effectiveAuthorScope === 'all' ? 'primary' : 'secondary'} onClick={() => selectAuthorScope('all')}>
					{__('All events', 'ctx-events')}
				</Button>
			</ButtonGroup>

			{view.type === 'calender' ? (
				<EventCalendarView
					authorScope={authorScope}
					filters={view.filters}
					scope={getActiveScope(view.filters)}
				/>
			) : (
				<>
					<PostTable.StatusSelect />
					<PostTable.Filter />
					<PostTable.Table />
					<PostTable.Pagination />
				</>
			)}
		</PostTable>
	);
};

export default EventsList;
