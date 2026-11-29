import apiFetch, { type APIFetchOptions } from '@wordpress/api-fetch';
import { MAX_IMAGE_BYTES } from './rasterEncoder';
import type {
	LibraryStats,
	OptimizeResponse,
	PluginSettings,
	QueueMode,
	QueuePage,
	RestoreResponse,
} from '../domain/types';

const BASE = '/kilobyte-io/v1';
const READ_TIMEOUT_MS = 45_000;
const WRITE_TIMEOUT_MS = 120_000;

async function withRestDeadline< T >(
	work: ( signal: AbortSignal ) => Promise< T >,
	timeoutMs: number,
	parent?: AbortSignal | null
): Promise< T > {
	const controller = new AbortController();
	const abort = () => controller.abort();
	parent?.addEventListener( 'abort', abort, { once: true } );
	const timeout = window.setTimeout( abort, timeoutMs );

	try {
		return await new Promise< T >( ( resolve, reject ) => {
			const stop = () => reject( parent?.aborted
				? new DOMException( 'WordPress REST request cancelled.', 'AbortError' )
				: new Error( 'WordPress REST request timed out.' ) );
			if ( parent?.aborted ) {
				stop();
				return;
			}
			controller.signal.addEventListener( 'abort', stop, { once: true } );
			work( controller.signal ).then( resolve, reject );
		} );
	} finally {
		window.clearTimeout( timeout );
		parent?.removeEventListener( 'abort', abort );
	}
}

function requestJson< T >( options: APIFetchOptions< true > ): Promise< T > {
	const deadline = options.method === 'POST' ? WRITE_TIMEOUT_MS : READ_TIMEOUT_MS;
	return withRestDeadline( ( signal ) => apiFetch< T >( { ...options, signal } ), deadline, options.signal );
}

async function refreshNonce( signal: AbortSignal ): Promise< boolean > {
	const { nonceEndpoint, nonceMiddleware } = apiFetch;
	if ( ! nonceEndpoint || ! nonceMiddleware ) {
		return false;
	}
	try {
		const response = await fetch( nonceEndpoint, { credentials: 'same-origin', signal } );
		const nonce = response.ok ? ( await response.text() ).trim() : '';
		if ( ! nonce || nonce === '0' || nonce === '-1' ) {
			return false;
		}
		nonceMiddleware.nonce = nonce;
		return true;
	} catch {
		return false;
	}
}

export const wpRestClient = {
	getStats(): Promise< LibraryStats > {
		return requestJson( { path: `${ BASE }/stats` } );
	},

	getQueuePage( mode: QueueMode, before: number, signal: AbortSignal ): Promise< QueuePage > {
		return requestJson( {
			path: `${ BASE }/queue?mode=${ mode }&before=${ before }&per_page=40`,
			signal,
		} );
	},

	async fetchImageBlob(
		url: string,
		onProgress?: ( loaded: number, total: number ) => void,
		signal?: AbortSignal
	): Promise< Blob > {
		let targetUrl = url;
		try {
			const parsed = new URL( url, window.location.href );
			if ( parsed.host === window.location.host ) {
				parsed.protocol = window.location.protocol;
				targetUrl = parsed.href;
			}
		} catch {
			// Keep original URL if unparseable.
		}

		const controller = new AbortController();
		const abort = () => controller.abort();
		signal?.addEventListener( 'abort', abort, { once: true } );
		if ( signal?.aborted ) {
			abort();
		}
		const timeout = window.setTimeout( abort, 45_000 );
		try {
			const resp = await fetch( targetUrl, {
				credentials: 'same-origin',
				signal: controller.signal,
			} );
			if ( ! resp.ok ) {
				throw new Error( `HTTP ${ resp.status } fetching image` );
			}

			const contentLength = Number( resp.headers.get( 'content-length' ) || 0 );
			if ( contentLength > MAX_IMAGE_BYTES ) {
				throw new Error( 'image_too_large' );
			}
			if ( resp.body && typeof resp.body.getReader === 'function' ) {
				const reader = resp.body.getReader();
				const chunks: Uint8Array< ArrayBuffer >[] = [];
				let loaded = 0;

				while ( true ) {
					const { done, value } = await reader.read();
					if ( done ) {
						break;
					}
					if ( value ) {
						chunks.push( value );
						loaded += value.byteLength;
						if ( loaded > MAX_IMAGE_BYTES ) {
							await reader.cancel();
							throw new Error( 'image_too_large' );
						}
						onProgress?.( loaded, contentLength );
					}
				}

				const mime = resp.headers.get( 'content-type' ) || 'application/octet-stream';
				return new Blob( chunks, { type: mime } );
			}

			throw new Error( 'This browser could not read the image in bounded chunks.' );
		} catch ( err: any ) {
			if ( err?.name === 'AbortError' && ! signal?.aborted ) {
				throw new Error( 'Timed out loading image from Media Library.' );
			}
			throw err;
		} finally {
			window.clearTimeout( timeout );
			controller.abort();
			signal?.removeEventListener( 'abort', abort );
		}
	},

	async uploadOptimized(
		id: number,
		file: File,
		filename: string,
		options: { preview?: boolean; sourceHash?: string } = {}
	): Promise< OptimizeResponse > {
		const body = new FormData();
		body.append( 'file', file, filename );
		if ( options.preview ) {
			body.append( 'preview', '1' );
		}
		if ( options.sourceHash ) {
			body.append( 'source_hash', options.sourceHash );
		}
		const request = {
			path: `${ BASE }/optimize/${ id }`,
			method: 'POST',
			body,
		};
		return withRestDeadline( async ( signal ) => {
			const send = async ( allowRefresh: boolean ): Promise< Response > => {
				try {
					// Keep HTTP status even when a proxy sends HTML or the nonce needs refreshing.
					return await apiFetch( { ...request, parse: false, signal } );
				} catch ( error ) {
					if ( ! ( error instanceof Response ) ) {
						throw error;
					}
					const parsed = error.headers.get( 'content-type' )?.includes( 'json' )
						? await error.json().catch( () => null )
						: null;
					if ( allowRefresh && parsed?.code === 'rest_cookie_invalid_nonce' && await refreshNonce( signal ) ) {
						return send( false );
					}
					throw {
						code: parsed?.code,
						message: parsed?.message ?? `HTTP ${ error.status } saving optimized image`,
						data: { ...parsed?.data, status: error.status },
					};
				}
			};
			const response = await send( true );
			return response.json().catch( () => {
				throw { code: 'invalid_json', message: 'WordPress did not return a valid JSON response.' };
			} );
		}, WRITE_TIMEOUT_MS );
	},

	optimizeOnServer( id: number, retryUpload = false ): Promise< OptimizeResponse > {
		return requestJson( {
			path: `${ BASE }/optimize-server/${ id }`,
			method: 'POST',
			data: retryUpload ? { retry_upload: true } : undefined,
		} );
	},

	markSkipped( id: number, sourceHash: string ): Promise< { status: string } > {
		return requestJson( {
			path: `${ BASE }/skip/${ id }`,
			method: 'POST',
			data: { source_hash: sourceHash },
		} );
	},

	regenerateThumbnails( id: number ): Promise< { id: number; sizes: number } > {
		return requestJson( {
			path: `${ BASE }/regenerate/${ id }`,
			method: 'POST',
		} );
	},

	restoreAttachment( id: number ): Promise< RestoreResponse > {
		return requestJson( {
			path: `${ BASE }/restore/${ id }`,
			method: 'POST',
		} );
	},

	saveSettings( settings: Partial< PluginSettings > ): Promise< PluginSettings > {
		return requestJson( {
			path: `${ BASE }/settings`,
			method: 'POST',
			data: settings,
		} );
	},
};
