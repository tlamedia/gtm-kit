/**
 * Covers the browser side of the Google tag gateway check: it runs only when
 * the server says it is due, only against a same-origin page, asks for the
 * page as a browser does, stays silent on every failure, and the status line
 * in the Google tag gateway section follows the finding.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, act } from '@testing-library/react';

const serverState = vi.hoisted( () => ( {
	value: { finding: null, checkDue: true, scanUrl: '' },
} ) );

vi.mock( '../../services/SettingsService', async ( importOriginal ) => {
	const actual = await importOriginal();
	return {
		...actual,
		__esModule: true,
		default: {
			getCdnGateway: () => serverState.value,
		},
	};
} );

vi.mock( '../../api/settings', () => ( {
	postCdnGatewayCheck: vi.fn(),
} ) );

import {
	runCdnGatewayCheck,
	resetCdnGatewayCheck,
	MAX_PAGE_BYTES,
	RETRY_AFTER_MS,
} from '../cdnGatewayCheck';
import { getComponent } from '../../registry/blocks/components';

const ORIGIN = window.location.origin;

const FOUND = {
	found: true,
	path: '/k7qz/',
	container: 'GTM-58ZM9SF',
	cdn: 'cloudflare',
};

const htmlResponse = (
	body = '<html><body></body></html>',
	type = 'text/html; charset=UTF-8',
	ok = true
) => ( {
	ok,
	headers: { get: () => type },
	text: async () => body,
} );

const due = ( overrides = {} ) => ( {
	finding: null,
	checkDue: true,
	scanUrl: `${ ORIGIN }/`,
	...overrides,
} );

beforeEach( () => {
	resetCdnGatewayCheck();
	serverState.value = due();
} );

afterEach( () => {
	vi.restoreAllMocks();
} );

describe( 'runCdnGatewayCheck', () => {
	it( 'fetches the scan URL as a browser would and posts the page once', async () => {
		const fetch = vi
			.fn()
			.mockResolvedValue( htmlResponse( '<html>page</html>' ) );
		const post = vi
			.fn()
			.mockResolvedValue( { success: true, data: { finding: FOUND } } );

		await expect(
			runCdnGatewayCheck( { fetch, post, state: due() } )
		).resolves.toBe( true );

		expect( fetch ).toHaveBeenCalledTimes( 1 );
		expect( fetch ).toHaveBeenCalledWith( `${ ORIGIN }/`, {
			headers: { Accept: 'text/html' },
			credentials: 'omit',
		} );
		expect( post ).toHaveBeenCalledTimes( 1 );
		expect( post ).toHaveBeenCalledWith( '<html>page</html>' );
	} );

	it( 'does nothing when the last check is less than a day old', async () => {
		const fetch = vi.fn();
		const post = vi.fn();

		await runCdnGatewayCheck( {
			fetch,
			post,
			state: due( { checkDue: false } ),
		} );

		expect( fetch ).not.toHaveBeenCalled();
		expect( post ).not.toHaveBeenCalled();
	} );

	it( 'skips a scan URL on another origin', async () => {
		const fetch = vi.fn();
		const post = vi.fn();

		await runCdnGatewayCheck( {
			fetch,
			post,
			state: due( { scanUrl: 'https://elsewhere.example/' } ),
		} );

		expect( fetch ).not.toHaveBeenCalled();
		expect( post ).not.toHaveBeenCalled();
	} );

	it( 'posts nothing when the response is not HTML', async () => {
		const post = vi.fn();

		await runCdnGatewayCheck( {
			fetch: vi
				.fn()
				.mockResolvedValue( htmlResponse( '{}', 'application/json' ) ),
			post,
			state: due(),
		} );
		await runCdnGatewayCheck( {
			fetch: vi
				.fn()
				.mockResolvedValue(
					htmlResponse( '<html></html>', 'text/html', false )
				),
			post,
			state: due(),
		} );

		expect( post ).not.toHaveBeenCalled();
	} );

	it( 'posts nothing for a page larger than the server accepts', async () => {
		const post = vi.fn();

		await runCdnGatewayCheck( {
			fetch: vi
				.fn()
				.mockResolvedValue(
					htmlResponse( 'x'.repeat( MAX_PAGE_BYTES + 1 ) )
				),
			post,
			state: due(),
		} );

		expect( post ).not.toHaveBeenCalled();
	} );

	it( 'measures the page in bytes, as the server does', async () => {
		const post = vi.fn();

		// Two bytes per character in UTF-8: under the limit in characters, over it in bytes.
		await runCdnGatewayCheck( {
			fetch: vi
				.fn()
				.mockResolvedValue(
					htmlResponse( 'é'.repeat( MAX_PAGE_BYTES / 2 + 1 ) )
				),
			post,
			state: due(),
		} );

		expect( post ).not.toHaveBeenCalled();
	} );

	it( 'stays silent when the fetch or the post fails', async () => {
		const error = vi.spyOn( console, 'error' );

		await expect(
			runCdnGatewayCheck( {
				fetch: vi
					.fn()
					.mockRejectedValue( new TypeError( 'Failed to fetch' ) ),
				post: vi.fn(),
				state: due(),
			} )
		).resolves.toBe( false );
		resetCdnGatewayCheck();
		await expect(
			runCdnGatewayCheck( {
				fetch: vi.fn().mockResolvedValue( htmlResponse() ),
				post: vi.fn().mockRejectedValue( new Error( 'forbidden' ) ),
				state: due(),
			} )
		).resolves.toBe( false );

		expect( error ).not.toHaveBeenCalled();
	} );

	it( 'waits a day after a failed attempt before trying the same page again', async () => {
		let time = 1_000_000;
		const now = () => time;
		const post = vi.fn().mockRejectedValue( new Error( 'blocked' ) );
		const fetch = vi.fn().mockResolvedValue( htmlResponse() );

		await runCdnGatewayCheck( { fetch, post, state: due(), now } );
		expect( post ).toHaveBeenCalledTimes( 1 );

		time += RETRY_AFTER_MS - 1;
		await runCdnGatewayCheck( { fetch, post, state: due(), now } );
		expect( fetch ).toHaveBeenCalledTimes( 1 );

		time += 1;
		await runCdnGatewayCheck( { fetch, post, state: due(), now } );
		expect( fetch ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'does not hold back a different page after a failure', async () => {
		const fetch = vi
			.fn()
			.mockResolvedValue( htmlResponse( '', 'text/plain' ) );

		await runCdnGatewayCheck( { fetch, post: vi.fn(), state: due() } );
		await runCdnGatewayCheck( {
			fetch,
			post: vi.fn(),
			state: due( { scanUrl: `${ ORIGIN }/other/` } ),
		} );

		expect( fetch ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'forgets a failure once a check succeeds', async () => {
		let time = 1_000_000;
		const now = () => time;
		const post = vi
			.fn()
			.mockRejectedValueOnce( new Error( 'blocked' ) )
			.mockResolvedValue( { success: true, data: { finding: FOUND } } );
		const fetch = vi.fn().mockResolvedValue( htmlResponse() );

		await runCdnGatewayCheck( { fetch, post, state: due(), now } );
		time += RETRY_AFTER_MS;
		await expect(
			runCdnGatewayCheck( { fetch, post, state: due(), now } )
		).resolves.toBe( true );
		await expect(
			runCdnGatewayCheck( { fetch, post, state: due(), now } )
		).resolves.toBe( true );

		expect( post ).toHaveBeenCalledTimes( 3 );
	} );

	it( 'still runs when storage cannot be used', async () => {
		const storage = {
			getItem: () => {
				throw new Error( 'denied' );
			},
			setItem: () => {
				throw new Error( 'denied' );
			},
			removeItem: () => {},
		};
		const post = vi.fn().mockRejectedValue( new Error( 'blocked' ) );
		const fetch = vi.fn().mockResolvedValue( htmlResponse() );

		await runCdnGatewayCheck( { fetch, post, state: due(), storage } );
		await runCdnGatewayCheck( { fetch, post, state: due(), storage } );

		expect( post ).toHaveBeenCalledTimes( 2 );
	} );
} );

describe( 'the Google tag gateway status line', () => {
	const Status = getComponent( 'cdn-gateway-status' );

	it( 'renders nothing while nothing is found', () => {
		const { container } = render( <Status /> );

		expect( container ).toBeEmptyDOMElement();
	} );

	it( 'states the path and links to the documentation while the loader is found', () => {
		serverState.value = due( { finding: FOUND, checkDue: false } );

		render( <Status /> );

		expect(
			screen.getByText(
				/A Google tag gateway at your CDN or host already serves this container from \/k7qz\/\./
			)
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'link', { name: 'Read what this means' } )
		).toHaveAttribute(
			'href',
			'https://gtmkit.com/documentation/google-tag-gateway/'
		);
		expect( document.body.textContent ).not.toMatch( /twice/i );
	} );

	it( 'appears once a browser check finds the loader', async () => {
		render( <Status /> );

		expect(
			screen.queryByText( /already serves this container/ )
		).toBeNull();

		await act( async () => {
			await runCdnGatewayCheck( {
				fetch: vi.fn().mockResolvedValue( htmlResponse() ),
				post: vi.fn().mockResolvedValue( {
					success: true,
					data: { finding: FOUND },
				} ),
				state: due(),
			} );
		} );

		expect(
			screen.getByText( /already serves this container from \/k7qz\// )
		).toBeInTheDocument();
	} );
} );
