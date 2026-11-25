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
 * response that is not HTML ends it without a word to the user.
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
 * Run the browser check when it is due.
 *
 * @param {Object}                                      [deps]       Injected for tests.
 * @param {function(string, Object): Promise<Response>} [deps.fetch] The fetch implementation.
 * @param {function(string): Promise<Object>}           [deps.post]  Posts the page to the REST route.
 * @param {Object}                                      [deps.state] The server state, as SettingsService gives it.
 * @return {Promise<boolean>} Whether a page was posted and a finding stored.
 */
export const runCdnGatewayCheck = async ( {
	fetch: fetchImpl = window.fetch.bind( window ),
	post = postCdnGatewayCheck,
	state = SettingsService.getCdnGateway(),
} = {} ) => {
	if (
		! state.checkDue ||
		! state.scanUrl ||
		! isSameOrigin( state.scanUrl )
	) {
		return false;
	}

	try {
		const response = await fetchImpl( state.scanUrl, {
			headers: { Accept: 'text/html' },
			credentials: 'omit',
		} );

		const contentType = response.headers?.get?.( 'content-type' ) || '';

		if ( ! response.ok || ! contentType.includes( 'text/html' ) ) {
			return false;
		}

		const html = await response.text();

		if ( ! html || html.length > MAX_PAGE_BYTES ) {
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
 * Forget the browser check's finding. For tests.
 */
export const resetCdnGatewayCheck = () => {
	finding = undefined;
	listeners.clear();
};
