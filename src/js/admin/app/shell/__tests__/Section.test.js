/**
 * Covers the section card layout: a two-column section stacks its help panel
 * below the fields by default and only places it beside them through a
 * container query on the card body, so the switch follows the space the card
 * actually has rather than the viewport. Single-column sections stay a plain
 * stack.
 */

import { describe, expect, it, vi } from 'vitest';

import { render, screen } from '@testing-library/react';

import Section from '../Section';
import { LAYOUTS } from '../../../registry/capabilities';
import { SettingsDataContext } from '../../../context/SettingsDataContext';
import { getSectionItems } from '../../../registry/assemble';

vi.mock( '../../../registry/assemble', () => ( {
	getSectionItems: vi.fn(),
} ) );

vi.mock( '../ContentBlock', () => ( {
	__esModule: true,
	default: ( { block } ) => <p>{ block.text }</p>,
} ) );

const CONTAINER_CLASS = '[container-type:inline-size]';
const WIDE = '[@container(min-width:720px)]:';

const renderSection = ( layout ) =>
	render(
		<SettingsDataContext.Provider value={ { settings: {} } }>
			<Section
				section={ {
					capability: 'setup',
					id: 'example',
					label: 'Example section',
					layout,
				} }
			/>
		</SettingsDataContext.Provider>
	);

describe( 'Section layout', () => {
	it( 'stacks the help panel below the fields until the card is wide enough', () => {
		getSectionItems.mockReturnValue( {
			items: [],
			aside: [ { type: 'paragraph', text: 'Help text' } ],
		} );
		const { container } = renderSection( LAYOUTS.TWO_COLUMN );

		const body = container.getElementsByClassName( CONTAINER_CLASS );
		expect( body ).toHaveLength( 1 );

		const row = body[ 0 ].firstElementChild;
		expect( row ).toHaveClass(
			'gtmkit-flex-col',
			`${ WIDE }gtmkit-flex-row`
		);
		expect( row ).not.toHaveClass( 'gtmkit-flex-row' );

		const help = screen.getByText( 'Help text' ).closest( 'aside' );
		expect( help ).toHaveClass(
			'gtmkit-w-full',
			`${ WIDE }gtmkit-w-[340px]`,
			`${ WIDE }gtmkit-shrink-0`
		);
		expect( help ).not.toHaveClass( 'gtmkit-w-[340px]' );
	} );

	it( 'renders a single-column section as a plain stack without a container', () => {
		getSectionItems.mockReturnValue( { items: [], aside: [] } );
		const { container } = renderSection( LAYOUTS.SINGLE );

		expect(
			container.getElementsByClassName( CONTAINER_CLASS )
		).toHaveLength( 0 );
		expect( container.querySelector( 'aside' ) ).toBeNull();
	} );

	it( 'falls back to a single column when a two-column section has no help content', () => {
		getSectionItems.mockReturnValue( { items: [], aside: [] } );
		const { container } = renderSection( LAYOUTS.TWO_COLUMN );

		expect(
			container.getElementsByClassName( CONTAINER_CLASS )
		).toHaveLength( 0 );
	} );
} );
