/**
 * The message shown for a save the server rejected as invalid names each
 * setting the way the settings screen shows it: by its label and where it
 * sits, not by its option key.
 */

import { describe, expect, it } from 'vitest';

import { getRejectedSaveMessage } from '../rejectedSaveMessage';
import { APIError, ValidationError } from '../errors';

const rejected = ( params ) =>
	new ValidationError(
		'Your changes were not saved, because of option keys.',
		params,
		'gtmkit_settings_rejected'
	);

describe( 'getRejectedSaveMessage', () => {
	it( 'names one setting by its label, page and section', () => {
		const message = getRejectedSaveMessage(
			rejected( {
				'general.datalayer_page_type': 'Type mismatch',
			} )
		);

		expect( message ).toContain(
			'“Page type” in Events & data layer › Post Data Settings'
		);
		expect( message ).toContain( '1 setting has a value' );
		expect( message ).toContain( 'Change it and save again.' );
		expect( message ).toContain( 'Support' );
		expect( message ).not.toContain( 'datalayer_page_type' );
	} );

	it( 'names every setting when several are rejected', () => {
		const message = getRejectedSaveMessage(
			rejected( {
				'general.datalayer_page_type': 'Type mismatch',
				'integrations.woocommerce_integration': 'Type mismatch',
			} )
		);

		expect( message ).toContain( '2 settings have values' );
		expect( message ).toContain(
			'“Page type” in Events & data layer › Post Data Settings and “Track WooCommerce” in Commerce › WooCommerce'
		);
		expect( message ).toContain( 'Change them and save again.' );
	} );

	it( 'drops the trailing colon some labels carry', () => {
		const message = getRejectedSaveMessage(
			rejected( { 'general.gtm_id': 'Invalid value for gtm_id' } )
		);

		expect( message ).toContain( '“GTM Container ID” in Setup' );
	} );

	it( 'falls back to the key for a setting with no field', () => {
		const message = getRejectedSaveMessage(
			rejected( { 'general.no_such_setting': 'Type mismatch' } )
		);

		expect( message ).toContain( 'general.no_such_setting' );
	} );

	it( 'leaves other errors to the generic handling', () => {
		expect(
			getRejectedSaveMessage(
				new ValidationError( 'Nope', {}, 'gtmkit_gateway_refused' )
			)
		).toBeNull();
		expect(
			getRejectedSaveMessage( rejected( {} ) ),
			'Without settings to name, the server message stands.'
		).toBeNull();
		expect( getRejectedSaveMessage( new APIError( 'Nope' ) ) ).toBeNull();
	} );
} );
