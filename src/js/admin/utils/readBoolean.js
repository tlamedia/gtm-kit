/**
 * Read a stored switch the way the server reads it.
 *
 * A switch can be stored as a real boolean or, when an older release or
 * another tool wrote it, as a number or a string such as "on" or "off". The
 * server accepts and coerces exactly these forms, so reading them the same
 * way here keeps the screen showing what the site does.
 */

const TRUE_STRINGS = [ '1', 'true', 'on', 'yes' ];
const FALSE_STRINGS = [ '', '0', 'false', 'off', 'no' ];

/**
 * What a stored value means as a boolean, if anything.
 *
 * Strings are read case-insensitively and with surrounding whitespace ignored.
 *
 * @param {*} value The stored value.
 * @return {boolean|null} True or false, or null when the value has no readable meaning.
 */
export const readBoolean = ( value ) => {
	if ( typeof value === 'boolean' ) {
		return value;
	}

	if ( value === null || value === 1 || value === 0 ) {
		return value === 1;
	}

	if ( typeof value !== 'string' ) {
		return null;
	}

	const normalised = value.trim().toLowerCase();

	if ( TRUE_STRINGS.includes( normalised ) ) {
		return true;
	}

	return FALSE_STRINGS.includes( normalised ) ? false : null;
};

/**
 * Read a stored value as a boolean, falling back to a plain truth test for a
 * value with no readable meaning.
 *
 * @param {*} value The stored value.
 * @return {boolean} The value as a boolean.
 */
export const toBoolean = ( value ) => readBoolean( value ) ?? Boolean( value );

/**
 * Whether a stored switch is on. A value with no readable meaning is off.
 *
 * @param {*} value The stored value.
 * @return {boolean} True when the switch is on.
 */
export const isOn = ( value ) => readBoolean( value ) === true;
