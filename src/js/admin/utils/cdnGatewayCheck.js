/**
 * The browser side of the Google tag gateway check.
 *
 * A CDN that offers Google's tag gateway adds its loader only to responses
 * for requests that accept HTML, and a server that resolves its own name
 * internally never reaches the CDN at all, so the daily server-side scan can
 * miss it. When the settings app loads, and at most once a day, this asks
 * for the scanned page the way a browser does and posts it to the site's own
 * REST route. The server runs it through the same detector as the daily scan
 * and keeps only the finding. Nothing is detected here, and nothing leaves
 * the site.
 *
 * The check is silent: a page on another origin, a failed request or a
 * response that is not HTML ends it without a word to the user. A check that
 * fails is not tried again for a day, so a firewall that blocks the post does
 * not make every settings visit fetch and post the page again.
 */

/*WordPress*/
import { useEffect, useState } from '@wordpress/element';

/*Internal*/
import { postCdnGatewayCheck } from '../api/settings';
import SettingsService, {
	normaliseCdnGatewayFinding,
} from '../services/SettingsService';

/**
 * The largest page the server accepts, in bytes. Larger pages are not sent.
 */
export const MAX_PAGE_BYTES = 2097152;

/**
 * The size of a page as it is sent, in UTF-8 bytes, which is what the server measures.
 *
 * @param {string} html The page.
 * @return {number} The size in bytes.
 */
const byteLength = ( html ) => new TextEncoder().encode( html ).length;

/**
 * How long a failed check waits before it is tried again, in milliseconds.
 */
export const RETRY_AFTER_MS = 24 * 60 * 60 * 1000;

const FAILED_KEY = 'gtmkit-cdn-gateway-check-failed';

/**
 * Read the last failed attempt from storage.
 *
 * @param {Storage|null} storage The storage.
 * @return {{url: string, at: number}|null} The attempt, or null.
 */
const readFailure = ( storage ) => {
	try {
		const failure = JSON.parse( storage?.getItem( FAILED_KEY ) ?? 'null' );
		return failure && typeof failure.at === 'number' ? failure : null;
	} catch {
		return null;
	}
};

/**
 * Write or clear the last failed attempt. Storage that cannot be written
 * (private browsing, a full quota) leaves the check without a throttle.
 *
 * @param {Storage|null}                   storage The storage.
 * @param {{url: string, at: number}|null} failure The attempt, or null to clear it.
 */
const writeFailure = ( storage, failure ) => {
	try {
		if ( failure ) {
			storage?.setItem( FAILED_KEY, JSON.stringify( failure ) );
		} else {
			storage?.removeItem( FAILED_KEY );
		}
	} catch {}
};

/**
 * The browser's local storage, if it can be reached.
 *
 * @return {Storage|null} The storage.
 */
const localStore = () => {
	try {
		return window.localStorage;
	} catch {
		return null;
	}
};

let finding;
const listeners = new Set();

/**
 * The current gateway finding: the server's, until a browser check replaces it.
 *
 * @return {{found: boolean, path: string, container: string, cdn: string}|null} The finding.
 */
export const getCdnGatewayFinding = () =>
	finding === undefined ? SettingsService.getCdnGateway().finding : finding;

/**
 * Replace the current finding and tell every subscriber.
 *
 * @param {Object|null} next The new finding.
 */
const setFinding = ( next ) => {
	finding = normaliseCdnGatewayFinding( next );
	listeners.forEach( ( listener ) => listener( finding ) );
};

/**
 * Subscribe a component to the current gateway finding.
 *
 * @return {{found: boolean, path: string, container: string, cdn: string}|null} The finding.
 */
export const useCdnGatewayFinding = () => {
	const [ current, setCurrent ] = useState( getCdnGatewayFinding );

	useEffect( () => {
		listeners.add( setCurrent );
		return () => listeners.delete( setCurrent );
	}, [] );

	return current;
};

/**
 * Whether a URL is on the same origin as the admin page.
 *
 * @param {string} url The URL.
 * @return {boolean} True when same-origin.
 */
export const isSameOrigin = ( url ) => {
	try {
		return (
			new URL( url, window.location.href ).origin ===
			window.location.origin
		);
	} catch {
		return false;
	}
};

/**
 * Fetch the page and post it. Any failure ends the attempt quietly.
 *
 * @param {function(string, Object): Promise<Response>} fetchImpl The fetch implementation.
 * @param {function(string): Promise<Object>}           post      Posts the page to the REST route.
 * @param {string}                                      scanUrl   The page to check.
 * @return {Promise<boolean>} Whether a page was posted and a finding stored.
 */
const attemptCheck = async ( fetchImpl, post, scanUrl ) => {
	try {
		const response = await fetchImpl( scanUrl, {
			headers: { Accept: 'text/html' },
			credentials: 'omit',
		} );

		const contentType = response.headers?.get?.( 'content-type' ) || '';

		if ( ! response.ok || ! contentType.includes( 'text/html' ) ) {
			return false;
		}

		const html = await response.text();

		if ( ! html || byteLength( html ) > MAX_PAGE_BYTES ) {
			return false;
		}

		const result = await post( html );

		if ( result?.success !== true ) {
			return false;
		}

		setFinding( result.data?.finding ?? null );

		return true;
	} catch {
		return false;
	}
};

/**
 * Run the browser check when it is due.
 *
 * @param {Object}                                      [deps]         Injected for tests.
 * @param {function(string, Object): Promise<Response>} [deps.fetch]   The fetch implementation.
 * @param {function(string): Promise<Object>}           [deps.post]    Posts the page to the REST route.
 * @param {Object}                                      [deps.state]   The server state, as SettingsService gives it.
 * @param {Storage|null}                                [deps.storage] Where a failed attempt is remembered.
 * @param {function(): number}                          [deps.now]     The current time in milliseconds.
 * @return {Promise<boolean>} Whether a page was posted and a finding stored.
 */
export const runCdnGatewayCheck = async ( {
	fetch: fetchImpl = window.fetch.bind( window ),
	post = postCdnGatewayCheck,
	state = SettingsService.getCdnGateway(),
	storage = localStore(),
	now = Date.now,
} = {} ) => {
	if (
		! state.checkDue ||
		! state.scanUrl ||
		! isSameOrigin( state.scanUrl )
	) {
		return false;
	}

	const failure = readFailure( storage );

	if (
		failure &&
		failure.url === state.scanUrl &&
		now() - failure.at < RETRY_AFTER_MS
	) {
		return false;
	}

	const succeeded = await attemptCheck( fetchImpl, post, state.scanUrl );

	writeFailure(
		storage,
		succeeded ? null : { url: state.scanUrl, at: now() }
	);

	return succeeded;
};

/**
 * Forget the browser check's finding. For tests.
 */
export const resetCdnGatewayCheck = () => {
	finding = undefined;
	listeners.clear();
	writeFailure( localStore(), null );
};
