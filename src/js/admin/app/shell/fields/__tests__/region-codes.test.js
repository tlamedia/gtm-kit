/**
 * Covers the Region field's "Add EEA, UK and Switzerland" button: it fills an
 * empty field with the 32 codes, merges into an existing list without
 * duplicates while keeping the user's own codes first and in order, changes
 * nothing when every code is already there, keeps typed text that has not been
 * committed yet, and is disabled with the field.
 */

import { describe, expect, it, vi } from 'vitest';

import { render, screen, fireEvent } from '@testing-library/react';
import { useState } from '@wordpress/element';

import { SettingsDataContext } from '../../../../context/SettingsDataContext';
import { getShellControl } from '../controls';
import { EEA_UK_CH_REGION_CODES } from '../../../../constants/consentRegions';

const RegionCodes = getShellControl( 'region-codes' );

const FIELD = {
	key: 'general.gcm_region',
	control: 'region-codes',
	label: 'Region',
	placeholder: 'e.g. DK, DE, US-CA',
	help: 'Limit defaults to specific countries or regions.',
};

const BUTTON = 'Add EEA, UK and Switzerland';

function Harness( { initial, disabled, onWrite } ) {
	const [ settings, setSettings ] = useState( {
		general: { gcm_region: initial },
	} );
	const updateStateSettings = ( group, key, value ) => {
		onWrite( value );
		setSettings( ( prev ) => ( {
			...prev,
			[ group ]: { ...prev[ group ], [ key ]: value },
		} ) );
	};
	return (
		<SettingsDataContext.Provider
			value={ { settings, updateStateSettings } }
		>
			<RegionCodes field={ FIELD } disabled={ disabled } />
		</SettingsDataContext.Provider>
	);
}

function renderField( initial = [], disabled = false ) {
	const onWrite = vi.fn();
	render(
		<Harness
			initial={ initial }
			disabled={ disabled }
			onWrite={ onWrite }
		/>
	);
	return {
		onWrite,
		input: screen.getByRole( 'textbox', { name: 'Region' } ),
		button: screen.getByRole( 'button', { name: BUTTON } ),
	};
}

describe( 'region codes preset button', () => {
	it( 'holds the 32 EEA, UK and Switzerland codes, each once', () => {
		expect( EEA_UK_CH_REGION_CODES ).toHaveLength( 32 );
		expect( new Set( EEA_UK_CH_REGION_CODES ).size ).toBe( 32 );
		expect( EEA_UK_CH_REGION_CODES ).toContain( 'GR' );
		expect( EEA_UK_CH_REGION_CODES ).not.toContain( 'EL' );
		EEA_UK_CH_REGION_CODES.forEach( ( code ) =>
			expect( code ).toMatch( /^[A-Z]{2}$/ )
		);
	} );

	it( 'fills an empty field with the 32 codes', () => {
		const { onWrite, input, button } = renderField( [] );

		fireEvent.click( button );

		expect( onWrite ).toHaveBeenCalledTimes( 1 );
		expect( onWrite ).toHaveBeenLastCalledWith( [
			...EEA_UK_CH_REGION_CODES,
		] );
		expect( input ).toHaveValue( EEA_UK_CH_REGION_CODES.join( ', ' ) );
	} );

	it( 'keeps the user’s own codes first and in order, without duplicates', () => {
		const { onWrite, button } = renderField( [ 'US-CA', 'DK', 'BR' ] );

		fireEvent.click( button );

		const written = onWrite.mock.calls[ 0 ][ 0 ];
		expect( written.slice( 0, 3 ) ).toEqual( [ 'US-CA', 'DK', 'BR' ] );
		expect( written ).toHaveLength( 34 );
		expect( new Set( written ).size ).toBe( written.length );
		expect( written.slice( 3 ) ).toEqual(
			EEA_UK_CH_REGION_CODES.filter( ( code ) => code !== 'DK' )
		);
	} );

	it( 'changes nothing when every code is already there', () => {
		const { onWrite, input, button } = renderField( [
			...EEA_UK_CH_REGION_CODES,
		] );

		fireEvent.click( button );
		fireEvent.click( button );

		expect( onWrite ).not.toHaveBeenCalled();
		expect( input ).toHaveValue( EEA_UK_CH_REGION_CODES.join( ', ' ) );
	} );

	it( 'keeps typed text that was not committed yet', () => {
		const { onWrite, input, button } = renderField( [] );

		fireEvent.change( input, { target: { value: 'us-ca, ' } } );
		fireEvent.click( button );

		const written = onWrite.mock.calls[ 0 ][ 0 ];
		expect( written[ 0 ] ).toBe( 'US-CA' );
		expect( written ).toHaveLength( 33 );
	} );

	it( 'shows the help text', () => {
		renderField( [] );

		expect( screen.getByText( FIELD.help ) ).toBeInTheDocument();
	} );

	it( 'is disabled with the field', () => {
		const { onWrite, input, button } = renderField( [], true );

		expect( input ).toBeDisabled();
		expect( button ).toBeDisabled();

		fireEvent.click( button );
		expect( onWrite ).not.toHaveBeenCalled();
	} );
} );
