export type ErrorCode =
	| 'invalid_json_response'
	| 'permission_denied'
	| 'file_too_large'
	| 'server_image_limit'
	| 'image_unreadable'
	| 'upload_failed'
	| 'not_found'
	| 'timeout'
	| 'network_error'
	| 'unsupported_format'
	| 'write_failed'
	| 'clipboard_failed'
	| 'original_missing'
	| 'backup_missing'
	| 'backup_unverified'
	| 'no_backup'
	| 'encode_failed'
	| 'source_changed'
	| 'busy'
	| 'restore_failed'
	| 'restore_unfinished'
	| 'regen_failed'
	| 'purge_failed'
	| 'settings_save_failed'
	| 'unknown';

export interface FriendlyError {
	code: ErrorCode;
	friendly: string;
	action: string;
	technical: string;
}

type RestError = { code?: string; data?: { status?: number } };

export class OptimizationFallbackError extends Error {
	constructor( readonly browserError: unknown, readonly serverError: unknown ) {
		super( 'Browser copy and server fallback failed' );
	}
}

export function canUseServerAfterBrowserSave( err: unknown ): boolean {
	const { code, data } = ( err ?? {} ) as RestError;
	return data?.status === 413 || ( ! code && ( data?.status === 415 || data?.status === 422 ) ) || [
		'kilobyte_io_invalid_mime',
		'kilobyte_io_invalid_image',
		'kilobyte_io_animated_image',
		'kilobyte_io_image_too_large',
		'kilobyte_io_upload_too_large',
		'kilobyte_io_server_image_limit',
		'kilobyte_io_source_changed',
	].includes( code ?? '' );
}

function extractTechnicalMessage( err: unknown ): string {
	if ( ! err ) {
		return 'Unknown error';
	}
	if ( typeof err === 'string' ) {
		return err;
	}
	if ( typeof err === 'object' ) {
		const record = err as Record< string, unknown >;
		const code = typeof record.code === 'string' ? `[${ record.code }] ` : '';
		const msg =
			typeof record.message === 'string'
				? record.message
				: err instanceof Error
				? err.message
				: 'Operation failed';
		const detail = ( record.data as { technical?: unknown } )?.technical;
		return `${ code }${ msg }${ typeof detail === 'string' && detail ? ` (${ detail })` : '' }`.trim();
	}
	return String( err );
}

export function toFriendlyError( err: unknown ): FriendlyError {
	if ( err instanceof OptimizationFallbackError ) {
		const browser = toFriendlyError( err.browserError );
		const server = toFriendlyError( err.serverError );
		return {
			...server,
			friendly: browser.friendly === server.friendly ? server.friendly : `${ browser.friendly } ${ server.friendly }`,
			technical: `${ browser.technical }\n${ server.technical }`,
		};
	}

	const technical = extractTechnicalMessage( err );
	const lower = technical.toLowerCase();
	const { code, data } = ( err ?? {} ) as RestError;

	if ( code === 'kilobyte_io_upload_too_large' || data?.status === 413 || /\bhttp 413\b/.test( lower )
		|| lower.includes( 'payload too large' ) || lower.includes( 'entity too large' )
	) {
		return {
			code: 'file_too_large',
			friendly: 'The optimized copy exceeds your site’s upload limit.',
			action: 'Set smaller maximum dimensions in Preference or use Optimize with site settings.',
			technical,
		};
	}

	if ( code === 'kilobyte_io_image_too_large' || lower.includes( 'image_too_large' ) ) {
		return {
			code: 'file_too_large',
			friendly: 'This photo exceeds the image processing limit.',
			action: 'Resize the photo in an image editor and try again with the smaller file.',
			technical,
		};
	}

	if ( code === 'kilobyte_io_server_image_limit' ) {
		return {
			code: 'server_image_limit',
			friendly: 'Your server has too little memory to process this photo.',
			action: 'Try a smaller version of the photo or ask your host to check the PHP memory limit.',
			technical,
		};
	}

	if ( code === 'kilobyte_io_invalid_image' || ( ! code && data?.status === 422 ) ) {
		return {
			code: 'image_unreadable',
			friendly: 'WordPress could not read this image.',
			action: 'Check that the original opens. Try the site settings or re-save the photo as JPEG or PNG.',
			technical,
		};
	}

	if ( code === 'kilobyte_io_invalid_mime' || ( ! code && data?.status === 415 ) ) {
		return {
			code: 'unsupported_format',
			friendly: 'Your site cannot process this image format.',
			action: 'Try a different format in Preview or re-save the original as JPEG or PNG.',
			technical,
		};
	}

	if ( code === 'kilobyte_io_missing_file' || code === 'kilobyte_io_upload_error' ) {
		return {
			code: 'upload_failed',
			friendly: 'WordPress did not receive the complete optimized copy.',
			action: 'Try saving the copy again. If it keeps failing, ask your host to check uploads.',
			technical,
		};
	}

	if ( lower.includes( 'kilobyte_io_settings_save_failed' ) ) {
		return {
			code: 'settings_save_failed',
			friendly: 'WordPress could not save your preferences. Your changes are still here.',
			action: 'Try again. If the problem continues, ask your host to check that WordPress can save settings.',
			technical,
		};
	}

	if (
		lower.includes( 'not a valid json response' ) ||
		lower.includes( 'unexpected token <' ) ||
		lower.includes( 'invalid_json' )
	) {
		return {
			code: 'invalid_json_response',
			friendly: 'Your server sent back an unexpected response while saving this photo.',
			action: 'Try again. If the problem continues, share the details below with your site administrator.',
			technical,
		};
	}

	if ( lower.includes( 'kilobyte_io_missing_backup' ) ) {
		return {
			code: 'backup_missing',
			friendly: 'WordPress could not find the saved original.',
			action: 'Recover the file from your site backup, then retry the restore.',
			technical,
		};
	}
	if ( code === 'kilobyte_io_backup_unverified' ) {
		return {
			code: 'backup_unverified',
			friendly: 'WordPress could not verify the saved backup. The current image was kept.',
			action: 'Recover an intact backup or ask your host to check the image processing limit, then retry.',
			technical,
		};
	}
	if ( lower.includes( 'kilobyte_io_no_backup' ) ) {
		return {
			code: 'no_backup',
			friendly: 'There is no optimized copy to restore for this image.',
			action: 'Refresh the Media Library to check whether the image has already been restored.',
			technical,
		};
	}
	if (
		lower.includes( '401' ) ||
		lower.includes( '403' ) ||
		lower.includes( 'rest_forbidden' ) ||
		lower.includes( 'rest_cookie_invalid_nonce' ) ||
		lower.includes( 'cookie check failed' ) ||
		lower.includes( 'permission' )
	) {
		return {
			code: 'permission_denied',
			friendly: 'Your WordPress session expired or your account cannot modify media files.',
			action: 'Sign in again and retry. If you still cannot edit the image, ask its owner or your site administrator.',
			technical,
		};
	}

	if (
		lower.includes( '404' ) ||
		lower.includes( 'not found' ) ||
		lower.includes( 'missing_attachment' ) ||
		lower.includes( 'missing_source' )
	) {
		return {
			code: 'not_found',
			friendly: 'WordPress could not open this file from the Media Library.',
			action: 'Check your media storage or recover the file from a site backup, then retry.',
			technical,
		};
	}

	if ( lower.includes( 'wordpress rest request timed out' ) ) {
		return {
			code: 'timeout',
			friendly: 'WordPress took too long to respond.',
			action: 'Try again. If it keeps happening, ask your host to check your site.',
			technical,
		};
	}

	if ( lower.includes( 'timed out' ) || lower.includes( 'abort' ) || lower.includes( '504' ) ) {
		return {
			code: 'timeout',
			friendly: 'This photo took too long to load or save.',
			action: 'Check your internet connection and try again.',
			technical,
		};
	}

	if (
		lower.includes( 'failed to fetch' ) ||
		lower.includes( 'networkerror' ) ||
		lower.includes( 'fetch_error' )
	) {
		return {
			code: 'network_error',
			friendly: 'Your browser could not reach your WordPress site.',
			action: 'Check your internet connection and confirm your site is online, then try again.',
			technical,
		};
	}

	if ( lower.includes( 'animated_image' ) ) {
		return {
			code: 'unsupported_format',
			friendly: 'This image contains animation.',
			action: 'Choose a still image to preview compression.',
			technical,
		};
	}

	if ( lower.includes( 'gif_structure_unreadable' ) ) {
		return {
			code: 'unsupported_format',
			friendly: 'The browser could not read the full GIF.',
			action: 'Reopen the GIF to check that it displays correctly, or try another image.',
			technical,
		};
	}

	if ( lower.includes( 'kilobyte_io_encode_failed' ) ) {
		return {
			code: 'encode_failed',
			friendly: 'Your site could not make a smaller copy of this image.',
			action: 'Check that the original opens in the Media Library. Try a different format in Preview or ask your host to check image support.',
			technical,
		};
	}

	if (
		lower.includes( 'unsupported' ) ||
		lower.includes( 'invalid_mime' ) ||
		lower.includes( 'decode' ) ||
		lower.includes( 'imagebitmap' )
	) {
		return {
			code: 'unsupported_format',
			friendly: 'This file format cannot be compressed in your browser.',
			action: 'Skip this file or re-save it as a standard JPEG or PNG.',
			technical,
		};
	}

	if ( lower.includes( 'clipboard_failed' ) ) {
		return {
			code: 'clipboard_failed',
			friendly: 'The summary could not be copied.',
			action: 'Check your browser clipboard permission and try again.',
			technical,
		};
	}

	if ( lower.includes( 'original_missing' ) ) {
		return {
			code: 'original_missing',
			friendly: 'WordPress could not open the original. Your optimized copy was kept.',
			action: 'Recover the original or ask your host to check that WordPress can open it, then try again.',
			technical,
		};
	}

	if ( lower.includes( 'source_changed' ) ) {
		return {
			code: 'source_changed',
			friendly: 'WordPress could not match the source image to the file used for this preview.',
			action: 'Open the image again or optimize with your site settings.',
			technical,
		};
	}
	if ( lower.includes( 'kilobyte_io_busy' ) || lower.includes( 'kilobyte_io_locked' ) ) {
		return {
			code: 'busy',
			friendly: 'WordPress could not start processing this image.',
			action: 'Wait for any current jobs to finish, then retry. Ask your host to check database locks if the problem continues.',
			technical,
		};
	}

	if ( lower.includes( 'restore_failed' ) ) {
		return {
			code: 'restore_failed',
			friendly: 'The original image could not be restored.',
			action: 'Try again. If it still fails, share the details below with your site administrator.',
			technical,
		};
	}

	if ( lower.includes( 'restore_unfinished' ) ) {
		return {
			code: 'restore_unfinished',
			friendly: 'The original is back in the Media Library.',
			action: 'Retry the restore to finish updating its status.',
			technical,
		};
	}

	if ( lower.includes( 'regen_failed' ) ) {
		return {
			code: 'regen_failed',
			friendly: 'WordPress could not regenerate all thumbnails.',
			action: 'Check that WordPress can open the image and write to its uploads folder, then retry.',
			technical,
		};
	}

	if ( lower.includes( 'purge_failed' ) ) {
		return {
			code: 'purge_failed',
			friendly: 'WordPress could not clear the legacy backup references.',
			action: 'Check that WordPress can read its uploads folder and save settings, then retry.',
			technical,
		};
	}

	if ( lower.includes( 'write_failed' ) || lower.includes( 'could not write' ) ) {
		return {
			code: 'write_failed',
			friendly: 'WordPress could not save the optimized file to your uploads folder.',
			action: 'Check folder permissions or available disk space on your hosting account.',
			technical,
		};
	}

	return {
		code: 'unknown',
		friendly: 'Something went wrong while processing this photo.',
		action: 'Try again. If the issue repeats, share the technical details below with your developer or host.',
		technical,
	};
}
