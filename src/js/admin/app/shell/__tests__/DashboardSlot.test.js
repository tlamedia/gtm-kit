/**
 * The dashboard slot is the one place an add-on can put a card on the
 * dashboard, so these tests pin the contract an add-on relies on: the slot's
 * name, that a fill registered under it is rendered, that an empty slot adds
 * nothing to the page, and that a card that throws is contained.
 */
import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { Fill, SlotFillProvider } from '@wordpress/components';

import DashboardSlot, { DASHBOARD_SLOT } from '../DashboardSlot';

describe( 'DashboardSlot', () => {
	it( 'has a stable name add-ons can fill', () => {
		expect( DASHBOARD_SLOT ).toBe( 'gtmkit.dashboard' );
	} );

	it( 'renders the cards add-ons register', () => {
		render(
			<SlotFillProvider>
				<DashboardSlot />
				<Fill name={ DASHBOARD_SLOT }>
					<div>First add-on card</div>
				</Fill>
				<Fill name={ DASHBOARD_SLOT }>
					<div>Second add-on card</div>
				</Fill>
			</SlotFillProvider>
		);

		expect( screen.getByText( 'First add-on card' ) ).toBeTruthy();
		expect( screen.getByText( 'Second add-on card' ) ).toBeTruthy();
	} );

	it( 'renders nothing when no add-on fills it', () => {
		const { container } = render(
			<SlotFillProvider>
				<DashboardSlot />
			</SlotFillProvider>
		);

		expect( container.innerHTML ).toBe( '' );
	} );

	it( 'ignores fills registered for another slot', () => {
		render(
			<SlotFillProvider>
				<DashboardSlot />
				<Fill name="somewhere.else">
					<div>Not a dashboard card</div>
				</Fill>
			</SlotFillProvider>
		);

		expect( screen.queryByText( 'Not a dashboard card' ) ).toBeNull();
	} );

	it( 'keeps a card that throws from taking the page down', () => {
		const Broken = () => {
			throw new Error( 'card failed' );
		};

		render(
			<SlotFillProvider>
				<div>Rest of the dashboard</div>
				<DashboardSlot />
				<Fill name={ DASHBOARD_SLOT }>
					<Broken />
				</Fill>
			</SlotFillProvider>
		);

		expect( screen.getByText( 'Rest of the dashboard' ) ).toBeTruthy();
		expect( console ).toHaveErrored();
	} );
} );
