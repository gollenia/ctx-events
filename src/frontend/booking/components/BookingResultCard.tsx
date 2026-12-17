import { Button, Flex } from '@contexis/wp-ui';
import { Card } from '@contexis/wp-ui/card';
import { useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';

const icons = {
	confirmed: 'M5 12l5 5L20 7',
	pending: 'M12 3a9 9 0 1 0 0 18 9 9 0 1 0 0-18M12 7v5l3 2',
	failed: 'M6 6l12 12M18 6 6 18',
	info: 'M12 11v6M12 7v.5',
	email: 'M2 5h20v14H2zM2 5l10 8 10-8',
};

type Props = {
	icon: keyof typeof icons;
	title: string;
	eventName?: string;
	reference?: string;
	wide?: boolean;
	children: ReactNode;
	onClose: () => void;
	onEdit?: () => void;
};

export function BookingResultCard({
	icon,
	title,
	eventName,
	reference,
	wide,
	children,
	onClose,
	onEdit,
}: Props) {
	const heading = useRef<HTMLHeadingElement>(null);
	useEffect(() => {
		heading.current?.focus();
	}, [title]);

	return (
		<section className="booking-success" aria-labelledby="booking-notice-title">
			<Card
				hover="none"
				className={
					wide
						? 'booking-success__card booking-success__card--wide'
						: 'booking-success__card'
				}
			>
				<Flex direction="column" gap="1.25rem" align="stretch">
					<div className="booking-success__header">
						<span
							className={`booking-success__icon booking-success__icon--${icon}`}
						>
							<svg
								aria-hidden="true"
								width="28"
								height="28"
								viewBox="0 0 24 24"
								fill="none"
								stroke="currentColor"
								strokeWidth="2"
								strokeLinecap="round"
								strokeLinejoin="round"
							>
								<path d={icons[icon]} />
							</svg>
						</span>
						<h2 id="booking-notice-title" ref={heading} tabIndex={-1}>
							{title}
						</h2>
						{eventName && <p>{eventName}</p>}
						{reference && (
							<p className="booking-success__reference">
								{__('Your booking reference', 'ctx-events')}{' '}
								<strong>{reference}</strong>
							</p>
						)}
					</div>
					{children}
					<Flex justify="center">
						<Button
							variant={onEdit ? 'primary' : 'secondary'}
							onClick={onEdit ?? onClose}
						>
							{onEdit
								? __('Review participants', 'ctx-events')
								: __('Close', 'ctx-events')}
						</Button>
					</Flex>
				</Flex>
			</Card>
		</section>
	);
}
