import assert from 'node:assert/strict';
import { chromium } from 'playwright';
import { after, before, test } from 'node:test';

const { KILOBYTE_WP_URL, KILOBYTE_WP_USER, KILOBYTE_WP_PASSWORD } = process.env;
assert.ok( KILOBYTE_WP_URL && KILOBYTE_WP_USER && KILOBYTE_WP_PASSWORD, 'Set the URL and admin login for a disposable WordPress install.' );
const origin = new URL( KILOBYTE_WP_URL );
const admin = new URL( 'wp-admin/upload.php?page=kilobyte-image-optimizer', origin ).href;
const restRoute = ( endpoint ) => ( url ) => (
	url.searchParams.get( 'rest_route' ) ?? url.pathname
).endsWith( '/kilobyte-io/v1/' + endpoint );

let browser;
let context;
before( async () => {
	browser = await chromium.launch();
	context = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
	const page = await context.newPage();
	await page.goto( new URL( 'wp-login.php', origin ).href );
	await page.locator( '#user_login' ).fill( KILOBYTE_WP_USER );
	await page.locator( '#user_pass' ).fill( KILOBYTE_WP_PASSWORD );
	await page.locator( '#wp-submit' ).click();
	await page.waitForURL( '**/wp-admin/**' );
	await page.close();
} );
after( async () => browser?.close() );

async function pickLocalPhoto( page, root ) {
	const jpeg = await page.evaluate( () => {
		const canvas = document.createElement( 'canvas' );
		canvas.width = 1200;
		canvas.height = 800;
		const drawing = canvas.getContext( '2d' );
		for ( let x = 0; x < canvas.width; ++x ) {
			drawing.fillStyle = 'rgb(' + ( x % 256 ) + ', 110, 200)';
			drawing.fillRect( x, 0, 1, canvas.height );
		}
		return canvas.toDataURL( 'image/jpeg', 1 ).split( ',' )[ 1 ];
	} );
	await root.locator( 'input[type=file]' ).setInputFiles( {
		name: 'preview-audit.jpg', mimeType: 'image/jpeg', buffer: Buffer.from( jpeg, 'base64' ),
	} );
}

test( 'the populated preview fits a phone and Clear returns keyboard focus to the picker', async ( t ) => {
	const page = await context.newPage();
	t.after( () => page.close() );
	await page.goto( admin );
	const root = page.locator( '#kilobyte-io-root' );
	await root.getByRole( 'tab', { name: 'Preview' } ).focus();
	await page.keyboard.press( 'ArrowRight' );
	assert.equal( await page.locator( ':focus' ).innerText(), 'Selective optimize' );
	await root.getByRole( 'tab', { name: 'Preview', exact: true } ).click();

	await pickLocalPhoto( page, root );
	const photos = root.locator( 'img[src^="blob:"]' );
	await photos.nth( 1 ).waitFor();
	assert.equal( ( await photos.nth( 0 ).boundingBox() ).y, ( await photos.nth( 1 ).boundingBox() ).y );

	for ( const width of [ 390, 320 ] ) {
		await page.setViewportSize( { width, height: 900 } );
		assert.equal( await page.evaluate( () => document.documentElement.scrollWidth ), width );
		assert.ok( ( await photos.nth( 1 ).boundingBox() ).y > ( await photos.nth( 0 ).boundingBox() ).y );
	}

	await root.getByRole( 'button', { name: 'Clear', exact: true } ).focus();
	await page.keyboard.press( 'Enter' );
	assert.equal( await page.locator( ':focus' ).innerText(), 'Choose from library' );
	assert.equal( await photos.count(), 0 );
} );

test( 'clearing a preview during compression puts keyboard focus on the re-enabled picker', async ( t ) => {
	const page = await context.newPage();
	t.after( () => page.close() );
	await page.route( ( url ) => url.pathname.endsWith( '/build/image-worker.js' ), ( route ) => route.fulfill( {
		contentType: 'application/javascript', body: 'self.onmessage = () => {};',
	} ) );
	await page.goto( admin );
	const root = page.locator( '#kilobyte-io-root' );
	await pickLocalPhoto( page, root );
	await root.getByText( 'Compressing image...' ).waitFor();
	const picker = root.getByRole( 'button', { name: 'Choose from library' } );
	assert.equal( await picker.isDisabled(), true );
	await root.getByRole( 'button', { name: 'Clear', exact: true } ).press( 'Enter' );
	await page.waitForFunction( () => document.activeElement?.textContent?.trim() === 'Choose from library', undefined, { timeout: 3000 } );
	assert.equal( await picker.isEnabled(), true );
} );

test( 'a stalled totals request surfaces a retry action', async ( t ) => {
	const page = await context.newPage();
	t.after( () => page.close() );
	await page.clock.install();
	const stats = restRoute( 'stats' );
	await page.route( stats, () => {} );
	await page.goto( admin + '#bulk' );
	await page.getByText( 'Loading image totals...' ).waitFor();
	await page.clock.fastForward( 3000 );
	await page.getByText( '3s elapsed' ).waitFor();
	await page.clock.fastForward( 46_000 );
	await page.getByText( 'WordPress took too long to respond.', { exact: false } ).waitFor( { timeout: 5000 } );
	await page.unroute( stats );
	await page.getByRole( 'button', { name: 'Reload image totals' } ).click();
	await page.getByText( 'Transfer savings' ).waitFor();
} );

test( 'an older totals request timing out keeps the totals from a newer request visible', async ( t ) => {
	const page = await context.newPage();
	t.after( () => page.close() );
	await page.clock.install();
	let requests = 0;
	await page.route( restRoute( 'stats' ), ( route ) => {
		if ( ++requests > 1 ) {
			return route.continue();
		}
	} );
	const firstRequest = page.waitForRequest( ( request ) => restRoute( 'stats' )( new URL( request.url() ) ) );
	await page.goto( admin + '#bulk' );
	await firstRequest;
	await page.evaluate( () => window.dispatchEvent( new Event( 'kilobyte:optimized' ) ) );
	const savings = page.getByText( 'Transfer savings' );
	await savings.waitFor();
	await page.clock.fastForward( 46_000 );
	await page.evaluate( () => new Promise( ( resolve ) => requestAnimationFrame( () => requestAnimationFrame( resolve ) ) ) );
	assert.equal( await savings.isVisible(), true );
	assert.equal( await page.getByRole( 'button', { name: 'Reload image totals' } ).count(), 0 );
} );

test( 'a stalled preference save keeps the edit available for retry', async ( t ) => {
	const page = await context.newPage();
	t.after( () => page.close() );
	await page.clock.install();
	await page.route( restRoute( 'settings' ), () => {} );
	await page.goto( admin + '#preference' );
	const root = page.locator( '#kilobyte-io-root' );
	await root.getByLabel( 'Optimize images automatically on upload' ).click();
	await root.getByRole( 'button', { name: 'Save preference' } ).click();
	const busy = root.getByRole( 'button', { name: 'Saving...' } );
	await busy.waitFor();
	assert.equal( await busy.isDisabled(), true );
	await page.clock.fastForward( 121_000 );
	await root.getByText( 'Could not save your preferences. Your changes are still here.' ).waitFor();
	assert.equal( await root.getByRole( 'button', { name: 'Save preference' } ).isEnabled(), true );
} );

test( 'a queue scan announces progress, stops, and resumes from its cursor', async ( t ) => {
	const page = await context.newPage();
	t.after( () => page.close() );
	const queue = restRoute( 'queue' );
	await page.route( queue, () => {} );
	await page.goto( admin + '#bulk' );
	const root = page.locator( '#kilobyte-io-root' );
	await root.getByRole( 'button', { name: /Optimize remaining images|Check for new or changed images/ } ).click();
	await root.getByRole( 'status' ).filter( { hasText: 'Finding images in your Media Library' } ).waitFor( { timeout: 5000 } );
	await root.getByRole( 'progressbar', { name: 'Image optimization progress' } ).waitFor();
	await root.getByRole( 'button', { name: 'Stop', exact: true } ).click();
	const resume = root.getByRole( 'button', { name: /Continue/ } );
	await resume.waitFor();
	await page.unroute( queue );
	await page.route( queue, ( route ) => route.fulfill( { json: { items: [], next_before: 0 } } ) );
	await resume.click();
	await root.getByText( 'There are no images left for this action.' ).waitFor();
} );
