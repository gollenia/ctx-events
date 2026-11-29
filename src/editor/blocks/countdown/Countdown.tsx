import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { formatDate, formatTime } from '@events/i18n';
import type { CountdownAttributes } from './types';
import { useNextEvent } from './useNextEvent';

export function formatCountdownDate(start: string, format: CountdownAttributes['dateFormat'] = 'date'): string {
	const noYear = format === 'dateNoYear' || format === 'dateTimeNoYear';
	const date = formatDate(start, noYear ? { month: 'long', day: 'numeric' } : undefined);
	return format === 'dateTime' || format === 'dateTimeNoYear'
		? sprintf(__('%1$s at %2$s', 'ctx-events'), date, formatTime(start))
		: date;
}

function LiveCountdown({ start }: { start: string }) {
	const [now, setNow] = useState(() => Date.now());
	useEffect(() => {
		setNow(Date.now());
		const timer = window.setInterval(() => setNow(Date.now()), 1000);
		return () => window.clearInterval(timer);
	}, [start]);
	const seconds = Math.max(0, Math.ceil((Date.parse(start) - now) / 1000));
	const days = Math.floor(seconds / 86400);
	const hours = Math.floor((seconds % 86400) / 3600);
	const minutes = Math.floor((seconds % 3600) / 60);
	const rest = seconds % 60;
	const pad = (value: number) => String(value).padStart(2, '0');
	return <span>{days} {_n('day', 'days', days, 'ctx-events')} {pad(hours)}:{pad(minutes)}:{pad(rest)}</span>;
}

export default function Countdown({ attributes }: { attributes: CountdownAttributes }) {
	const result = useNextEvent(attributes);
	if (result.status === 'loading') return <span>{__('Loading…', 'ctx-events')}</span>;
	if (result.status === 'error') return <span>{__('The event search failed.', 'ctx-events')}</span>;
	if (!result.start) return <span>{__('No matching events found.', 'ctx-events')}</span>;
	return attributes.displayMode === 'date'
		? <time dateTime={result.start}>{formatCountdownDate(result.start, attributes.dateFormat)}</time>
		: <LiveCountdown start={result.start} />;
}
