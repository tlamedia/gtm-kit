/**
 * The settings app reads a stored switch the way the server does, so a value
 * the server stores as on is never shown or treated as off, and the reverse.
 */

import { describe, expect, it } from 'vitest';

import { isOn, readBoolean, toBoolean } from '../readBoolean';

describe( 'readBoolean', () => {
	it.each( [
		[ true, true ],
		[ false, false ],
		[ 1, true ],
		[ 0, false ],
		[ '1', true ],
		[ '0', false ],
		[ 'true', true ],
		[ 'false', false ],
		[ 'on', true ],
		[ 'off', false ],
		[ 'yes', true ],
		[ 'no', false ],
		[ 'ON', true ],
		[ 'False', false ],
		[ ' yes ', true ],
		[ '\tNo\n', false ],
		[ '', false ],
		[ null, false ],
	] )( 'reads %j as %s', ( value, expected ) => {
		expect( readBoolean( value ) ).toBe( expected );
		expect( toBoolean( value ) ).toBe( expected );
		expect( isOn( value ) ).toBe( expected );
	} );

	it.each( [
		[ 'maybe' ],
		[ '0.0' ],
		[ '1e0' ],
		[ '00' ],
		[ '1.0' ],
		[ 2 ],
		[ -1 ],
		[ 1.5 ],
		[ [] ],
		[ [ 'on' ] ],
		[ {} ],
		[ undefined ],
	] )( 'has no meaning for %j', ( value ) => {
		expect( readBoolean( value ) ).toBeNull();
		expect( isOn( value ) ).toBe( false );
	} );

	it( 'falls back to a plain truth test for an unreadable value', () => {
		expect( toBoolean( 'maybe' ) ).toBe( true );
		expect( toBoolean( undefined ) ).toBe( false );
	} );
} );
