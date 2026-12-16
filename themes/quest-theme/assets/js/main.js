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

// Edit profile: preview chosen images right away, and flag forms with unsaved changes.
document.addEventListener( 'DOMContentLoaded', () => {
	document.querySelectorAll( '.q-edit input[type="file"][accept*="image"]' ).forEach( ( input ) => {
		input.addEventListener( 'change', () => {
			const file = input.files && input.files[ 0 ];
			if ( ! file || ! file.type.startsWith( 'image/' ) ) {
				return;
			}
			const field = input.closest( '.q-field' );
			let img = field.querySelector( 'img.q-thumb' );
			if ( ! img ) {
				img = document.createElement( 'img' );
				img.alt = '';
				img.className = 'q-thumb' + ( input.name === 'avatar' ? ' q-thumb--round' : input.name === 'banner' ? ' q-thumb--wide' : ' q-thumb--piece' );
				input.before( img );
			}
			if ( img.dataset.objectUrl ) {
				URL.revokeObjectURL( img.dataset.objectUrl );
			}
			img.dataset.objectUrl = URL.createObjectURL( file );
			img.src = img.dataset.objectUrl;
			img.classList.add( 'is-new' );
		} );
	} );

	// Main forms (Basics, CV, work days, Look) are saved with the Save button in the page header.
	const headerSave = document.querySelector( '[data-edit-save]' );
	const activeMainForm = () => {
		const panel = document.querySelector( '.q-tabpanel.is-active' ) || document;
		return panel.querySelector( 'form[data-main-form]' );
	};
	const refreshHeader = () => {
		if ( ! headerSave ) {
			return;
		}
		const form = activeMainForm();
		headerSave.hidden = ! form;
		const dirty = !! ( form && form.classList.contains( 'is-dirty' ) );
		headerSave.classList.toggle( 'is-dirty', dirty );
		headerSave.textContent = dirty ? headerSave.dataset.unsaved : headerSave.dataset.label;
	};
	if ( headerSave ) {
		document.documentElement.classList.add( 'has-header-save' );
		headerSave.addEventListener( 'click', () => {
			const form = activeMainForm();
			if ( form ) {
				form.requestSubmit();
			}
		} );
		document.querySelectorAll( '.q-tabs__tab' ).forEach( ( t ) => t.addEventListener( 'click', () => setTimeout( refreshHeader ) ) );
	}

	document.querySelectorAll( '.q-edit form' ).forEach( ( form ) => {
		const button = form.querySelector( 'button[type="submit"]' );
		if ( ! button || form.classList.contains( 'q-list__action' ) ) {
			return;
		}
		const isMain = form.hasAttribute( 'data-main-form' ) && headerSave;
		const markDirty = () => {
			if ( form.classList.contains( 'is-dirty' ) ) {
				return;
			}
			form.classList.add( 'is-dirty' );
			if ( isMain ) {
				refreshHeader();
				return;
			}
			const note = document.createElement( 'span' );
			note.className = 'q-unsaved';
			note.setAttribute( 'role', 'status' );
			note.textContent = button.dataset.unsaved || 'Unsaved changes: click to save';
			button.after( note );
		};
		form.addEventListener( 'input', markDirty );
		form.addEventListener( 'change', markDirty );
		form.addEventListener( 'submit', () => {
			const shown = isMain ? headerSave : button;
			shown.disabled = true;
			shown.textContent = shown.dataset.saving || 'Saving…';
		} );
	} );
	refreshHeader();
} );

// Schedule tab (own profile): click a day to open its panel, change availability or leave a note.
document.addEventListener( 'DOMContentLoaded', () => {
	const panel = document.querySelector( '[data-daypanel]' );
	if ( ! panel ) {
		return;
	}
	const form = panel.querySelector( 'form' );
	const title = panel.querySelector( '[data-daypanel-title]' );
	const from = panel.querySelector( '[data-daypanel-from]' );
	const to = panel.querySelector( '[data-daypanel-to]' );
	const note = panel.querySelector( '[data-daypanel-note]' );
	const pub = panel.querySelector( '[data-daypanel-public]' );
	let opener = null;

	const close = () => {
		panel.hidden = true;
		document.querySelectorAll( '.q-cal__day.is-selected' ).forEach( ( d ) => d.classList.remove( 'is-selected' ) );
		if ( opener ) {
			opener.focus();
		}
	};

	document.querySelectorAll( 'button.q-cal__day[data-day]' ).forEach( ( day ) => {
		day.addEventListener( 'click', () => {
			opener = day;
			document.querySelectorAll( '.q-cal__day.is-selected' ).forEach( ( d ) => d.classList.remove( 'is-selected' ) );
			day.classList.add( 'is-selected' );
			title.textContent = day.dataset.dayLabel;
			from.value = day.dataset.day;
			to.value = '';
			to.min = day.dataset.day;
			note.value = day.dataset.note || '';
			pub.checked = day.dataset.public === '1';
			const status = day.dataset.status === 'off' ? 'reset' : day.dataset.status;
			form.querySelectorAll( 'input[name="status"]' ).forEach( ( r ) => {
				r.checked = r.value === status;
			} );
			panel.hidden = false;
			const checked = form.querySelector( 'input[name="status"]:checked' );
			( checked || form.querySelector( 'input[name="status"]' ) ).focus();
		} );
	} );

	panel.querySelectorAll( '[data-daypanel-close]' ).forEach( ( b ) => b.addEventListener( 'click', close ) );
	panel.addEventListener( 'click', ( e ) => {
		if ( e.target === panel ) {
			close();
		}
	} );
	document.addEventListener( 'keydown', ( e ) => {
		if ( e.key === 'Escape' && ! panel.hidden ) {
			close();
		}
	} );
	form.addEventListener( 'submit', ( e ) => {
		if ( ! form.querySelector( 'input[name="status"]:checked' ) ) {
			e.preventDefault();
			form.querySelector( 'input[name="status"]' ).focus();
		}
	} );
} );

// Showcase picker: at most N badges.
document.querySelectorAll('.q-showcase__form').forEach(function (form) {
	var max = parseInt(form.dataset.max, 10) || 5;
	var count = form.querySelector('.js-showcase-count');
	function update(e) {
		var boxes = form.querySelectorAll('input[name="showcase_badges[]"]');
		var on = Array.prototype.filter.call(boxes, function (b) { return b.checked; });
		if (on.length > max && e && e.target) { e.target.checked = false; on.pop(); }
		if (count) { count.textContent = String(Math.min(on.length, max)); }
		form.classList.toggle('is-full', on.length >= max);
	}
	form.addEventListener('change', update);
	update();
});
