/*WordPress*/
import { __, _n, sprintf } from '@wordpress/i18n';

import { getAllFields } from '../registry/assemble';
import { getCapability, getSections } from '../registry/capabilities';
import { ValidationError } from './errors';

/**
 * The error code of a save the server rejected because of invalid values.
 */
export const REJECTED_SAVE_CODE = 'gtmkit_settings_rejected';

/**
 * Name a setting the way the settings screen shows it.
 *
 * Uses the field's label and the page and section it sits in. A setting with
 * no field on screen is named by its key, so it can still be found.
 *
 * @param {string} optionKey The setting, as `group.key`.
 * @return {string} The setting's name.
 */
const nameSetting = ( optionKey ) => {
	const field = getAllFields().find( ( { key } ) => key === optionKey );

	if ( ! field?.label ) {
		return optionKey;
	}

	const label = field.label.replace( /\s*:\s*$/, '' );
	const place = [
		getCapability( field.capability )?.label,
		getSections( field.capability ).find(
			( section ) => section.id === field.section
		)?.label,
	]
		.filter( Boolean )
		.join( ' › ' );

	return place
		? sprintf(
				/* translators: 1: the label of a setting, 2: the page and section it is in. */
				__( '“%1$s” in %2$s', 'gtm-kit' ),
				label,
				place
			)
		: sprintf(
				/* translators: %s: the label of a setting. */
				__( '“%s”', 'gtm-kit' ),
				label
			);
};

/**
 * Join names into a sentence list.
 *
 * @param {string[]} names The names.
 * @return {string} The list.
 */
const listNames = ( names ) =>
	names.length < 2
		? names.join( '' )
		: sprintf(
				/* translators: 1: a comma-separated list of settings, 2: the last setting. */
				__( '%1$s and %2$s', 'gtm-kit' ),
				names.slice( 0, -1 ).reduce( ( list, name ) =>
					sprintf(
						/* translators: 1: a list of settings, 2: the next setting. */
						__( '%1$s, %2$s', 'gtm-kit' ),
						list,
						name
					)
				),
				names[ names.length - 1 ]
			);

/**
 * The message for a save the server rejected because of invalid values.
 *
 * The server names settings by key, which is all it knows. This names them by
 * what the user sees, so they can find and change them.
 *
 * @param {Error} error The error the save failed with.
 * @return {string|null} The message, or null when the error is not such a rejection.
 */
export const getRejectedSaveMessage = ( error ) => {
	if (
		! ( error instanceof ValidationError ) ||
		error.serverCode !== REJECTED_SAVE_CODE ||
		! error.field ||
		typeof error.field !== 'object'
	) {
		return null;
	}

	const keys = Object.keys( error.field );

	if ( keys.length === 0 ) {
		return null;
	}

	return sprintf(
		/* translators: 1: a number of settings, 2: the settings, each with the page and section it is in. */
		_n(
			'Your changes were not saved, because %1$d setting has a value GTM Kit cannot accept: %2$s. Change it and save again. If that does not work, contact us from the Support page.',
			'Your changes were not saved, because %1$d settings have values GTM Kit cannot accept: %2$s. Change them and save again. If that does not work, contact us from the Support page.',
			keys.length,
			'gtm-kit'
		),
		keys.length,
		listNames( keys.map( nameSetting ) )
	);
};
