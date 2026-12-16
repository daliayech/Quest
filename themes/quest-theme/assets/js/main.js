// Quest theme scripts.
document.documentElement.classList.add( 'js' );

document.addEventListener( 'DOMContentLoaded', () => {
	// Sign-up: the name label says "Company name" when Company is picked.
	const nameLabel = document.querySelector( '[data-company][data-person]' );
	document.querySelectorAll( 'input[name="account_type"]' ).forEach( ( radio ) => {
		radio.addEventListener( 'change', () => {
			if ( nameLabel ) {
				nameLabel.textContent = radio.value === 'company' ? nameLabel.dataset.company : nameLabel.dataset.person;
			}
		} );
	} );

	// Onboarding: count specialties and stop at the maximum.
	const box = document.querySelector( '.q-specialties' );
	if ( box ) {
		const max = parseInt( box.dataset.max, 10 ) || 10;
		const counter = box.querySelector( '[data-count]' );
		const boxes = Array.from( box.querySelectorAll( 'input[type="checkbox"]' ) );
		const update = () => {
			const count = boxes.filter( ( b ) => b.checked ).length;
			counter.textContent = count;
			boxes.forEach( ( b ) => { b.disabled = ! b.checked && count >= max; } );
			box.classList.toggle( 'is-full', count >= max );
		};
		boxes.forEach( ( b ) => b.addEventListener( 'change', update ) );
		update();
	}
} );

// Edit profile: tabs that follow the URL hash (#basics, #portfolio, ...).
document.addEventListener( 'DOMContentLoaded', () => {
	const tabs = Array.from( document.querySelectorAll( '.q-tabs__tab' ) );
	if ( ! tabs.length ) {
		return;
	}
	const show = ( key ) => {
		const target = tabs.find( ( t ) => t.dataset.tab === key ) ? key : tabs[ 0 ].dataset.tab;
		tabs.forEach( ( t ) => t.classList.toggle( 'is-active', t.dataset.tab === target ) );
		document.querySelectorAll( '.q-tabpanel' ).forEach( ( p ) => p.classList.toggle( 'is-active', p.id === target ) );
	};
	tabs.forEach( ( t ) => t.addEventListener( 'click', ( e ) => {
		e.preventDefault();
		history.replaceState( null, '', '#' + t.dataset.tab );
		show( t.dataset.tab );
	} ) );
	show( location.hash.slice( 1 ) );

	// Picking a custom colour selects the "custom" option.
	const custom = document.querySelector( '[data-accent-custom]' );
	const customRadio = document.querySelector( '[data-accent-custom-radio]' );
	if ( custom && customRadio ) {
		custom.addEventListener( 'input', () => { customRadio.checked = true; } );
	}
} );
