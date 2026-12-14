/**
 * Region codes for Consent Mode defaults.
 */

/**
 * The countries of the European Economic Area (the 27 EU member states plus
 * Iceland, Liechtenstein and Norway), the United Kingdom and Switzerland, as
 * ISO 3166-1 alpha-2 codes. Greece is `GR`, its ISO code, not the EU's `EL`.
 *
 * @type {ReadonlyArray<string>}
 */
export const EEA_UK_CH_REGION_CODES = Object.freeze( [
	'AT',
	'BE',
	'BG',
	'HR',
	'CY',
	'CZ',
	'DK',
	'EE',
	'FI',
	'FR',
	'DE',
	'GR',
	'HU',
	'IE',
	'IT',
	'LV',
	'LT',
	'LU',
	'MT',
	'NL',
	'PL',
	'PT',
	'RO',
	'SK',
	'SI',
	'ES',
	'SE',
	'IS',
	'LI',
	'NO',
	'GB',
	'CH',
] );

/**
 * Split comma-separated region text into upper-case codes, dropping empty entries.
 *
 * @param {string} text The text in the Region field.
 * @return {string[]} The codes.
 */
export const parseRegionCodes = ( text ) =>
	String( text ?? '' )
		.split( ',' )
		.map( ( code ) => code.trim().toUpperCase() )
		.filter( ( code ) => code.length > 0 );

/**
 * Add preset codes to a list: the existing codes first, in their order, then
 * each preset code the list does not have yet.
 *
 * @param {string[]} current The codes already in the list.
 * @param {string[]} preset  The codes to add.
 * @return {string[]} The merged list.
 */
export const mergeRegionCodes = ( current, preset ) => {
	const merged = [ ...current ];
	preset.forEach( ( code ) => {
		if ( ! merged.includes( code ) ) {
			merged.push( code );
		}
	} );
	return merged;
};
