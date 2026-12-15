import type { Event } from '../../types/types';

export type ManagedEvent = Omit<Event, 'id'> & {
	id: number | string;
	type?: 'real' | 'virtual' | 'detached';
	eventId?: number | null;
	seriesId?: number | null;
	canEdit?: boolean;
	canManageBookings?: boolean;
};
