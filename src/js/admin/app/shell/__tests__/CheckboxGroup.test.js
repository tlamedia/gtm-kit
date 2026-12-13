/**
 * Covers the checkbox group used for the user-roles exclusion list: every item
 * renders with its label, and the grid caps at two columns but collapses to
 * one when the column is too narrow, so labels never overlap. The help text
 * is allowed to wrap instead of running under neighbouring content.
 */

import { describe, expect, it, vi } from 'vitest';

import { render, screen } from '@testing-library/react';

import { getShellCompositeControl } from '../fields/composite';

vi.mock( '../../../hooks/useSettingField', () => ( {
	useSettingField: () => [ [ 'editor' ], vi.fn() ],
} ) );

vi.mock( '../../../registry/controls', async ( importOriginal ) => ( {
	...( await importOriginal() ),
	resolveItems: () => [
		{ role: 'administrator', name: 'Administrator' },
		{ role: 'editor', name: 'Editor' },
		{ role: 'shop_accountant', name: 'Shop Accountant' },
	],
} ) );

const CheckboxGroup = getShellCompositeControl( 'checkbox-group' );

const renderGroup = () =>
	render(
		<CheckboxGroup
			field={ {
				key: 'general.exclude_user_roles',
				label: 'Exclude user roles',
				help: 'Choose the roles to exclude from tracking.',
				itemsSource: 'userRoles',
			} }
			disabled={ false }
		/>
	);

describe( 'Checkbox group', () => {
	it( 'renders a labelled checkbox for every item, reflecting the stored value', () => {
		renderGroup();

		expect( screen.getByLabelText( 'Administrator' ) ).not.toBeChecked();
		expect( screen.getByLabelText( 'Editor' ) ).toBeChecked();
		expect( screen.getByLabelText( 'Shop Accountant' ) ).not.toBeChecked();
	} );

	it( 'lays items out in a grid that drops to one column when narrow', () => {
		renderGroup();

		const grid = screen
			.getByLabelText( 'Administrator' )
			.closest( '.gtmkit-grid' );
		expect( grid ).toHaveClass(
			'gtmkit-grid-cols-[repeat(auto-fit,minmax(max(10rem,calc((100%_-_1.5rem)/2)),1fr))]'
		);
		expect( grid ).not.toHaveClass( 'gtmkit-grid-cols-2' );
	} );

	it( 'lets the help text wrap', () => {
		renderGroup();

		const help = screen.getByText(
			'Choose the roles to exclude from tracking.'
		);
		expect( help.closest( '.gtmkit-whitespace-nowrap' ) ).toBeNull();
	} );
} );
