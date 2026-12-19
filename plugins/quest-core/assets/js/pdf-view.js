/**
 * Quest CV viewer: reads a PDF in the browser and draws its pages as a page on the site.
 * Each [data-pdf] element gets its pages; data-pdf-pages limits how many (0 = all).
 * The text stays selectable and searchable (Ctrl+F) thanks to the text layer.
 */
import * as pdfjs from './vendor/pdfjs/pdf.min.js';

pdfjs.GlobalWorkerOptions.workerSrc = new URL( './vendor/pdfjs/pdf.worker.min.js', import.meta.url ).href;

async function renderPage( pdf, number, holder ) {
	const page = await pdf.getPage( number );
	const width = holder.clientWidth || 800;
	const viewport = page.getViewport( { scale: width / page.getViewport( { scale: 1 } ).width } );
	const ratio = window.devicePixelRatio || 1;

	const sheet = document.createElement( 'div' );
	sheet.className = 'q-pdf__page';
	sheet.style.setProperty( '--scale-factor', viewport.scale );
	sheet.style.aspectRatio = viewport.width + ' / ' + viewport.height;

	const canvas = document.createElement( 'canvas' );
	canvas.width = Math.floor( viewport.width * ratio );
	canvas.height = Math.floor( viewport.height * ratio );
	sheet.appendChild( canvas );

	const text = document.createElement( 'div' );
	text.className = 'textLayer';
	sheet.appendChild( text );
	holder.appendChild( sheet );

	await page.render( {
		canvasContext: canvas.getContext( '2d' ),
		viewport,
		transform: ratio !== 1 ? [ ratio, 0, 0, ratio, 0, 0 ] : null,
	} ).promise;

	try {
		await new pdfjs.TextLayer( { textContentSource: page.streamTextContent(), container: text, viewport } ).render();
	} catch ( e ) {
		// The picture of the page is enough if the text can't be read.
	}
}

async function show( el ) {
	const status = el.querySelector( '.q-pdf__status' );
	const limit = parseInt( el.dataset.pdfPages || '0', 10 );
	try {
		const pdf = el._pdf || ( el._pdf = await pdfjs.getDocument( el.dataset.pdf ).promise );
		el.querySelectorAll( '.q-pdf__page' ).forEach( ( p ) => p.remove() );
		const count = limit > 0 ? Math.min( limit, pdf.numPages ) : pdf.numPages;
		for ( let n = 1; n <= count; n++ ) {
			await renderPage( pdf, n, el );
		}
		if ( status ) {
			status.hidden = true;
		}
		el.dispatchEvent( new CustomEvent( 'quest:pdf-ready', { detail: { pages: pdf.numPages }, bubbles: true } ) );
	} catch ( e ) {
		if ( status ) {
			status.textContent = el.dataset.pdfError || 'This CV could not be shown. Use Download instead.';
		}
	}
}

function start( el ) {
	if ( el._started || ! el.offsetParent ) {
		return; // Hidden in a closed window: draw it when the window opens.
	}
	el._started = true;
	el._width = el.clientWidth;
	show( el );
}

const viewers = Array.from( document.querySelectorAll( '[data-pdf]' ) );
const startAll = () => requestAnimationFrame( () => viewers.forEach( start ) );
startAll();
document.addEventListener( 'DOMContentLoaded', startAll ); // after the windows are set up
window.addEventListener( 'hashchange', startAll );
document.addEventListener( 'toggle', startAll, true ); // a <details> box was opened

// Windows open by tab: draw a CV once its window becomes visible.
document.addEventListener( 'click', ( e ) => {
	if ( e.target.closest( '.q-tabs__tab' ) ) {
		startAll();
	}
} );

// Redraw sharply when the width changes a lot (rotating a phone, resizing the window).
let timer;
window.addEventListener( 'resize', () => {
	clearTimeout( timer );
	timer = setTimeout( () => viewers.forEach( ( el ) => {
		if ( el._started && el._pdf && Math.abs( el.clientWidth - el._width ) > 40 ) {
			el._width = el.clientWidth;
			show( el );
		}
	} ), 300 );
} );
