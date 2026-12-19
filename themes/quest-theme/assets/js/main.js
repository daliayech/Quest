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
	// Links elsewhere on the page that point at a tab (#quests, ...) open that tab.
	document.addEventListener( 'click', ( e ) => {
		const a = e.target.closest( 'a[href^="#"]:not(.q-tabs__tab)' );
		const tab = a && tabs.find( ( t ) => '#' + t.dataset.tab === a.getAttribute( 'href' ) );
		if ( tab ) {
			e.preventDefault();
			tab.click();
			tab.scrollIntoView( { block: 'nearest' } );
		}
	} );
	// Old links to the Manage tab open Quests, which replaced it.
	show( 'manage' === location.hash.slice( 1 ) ? 'quests' : location.hash.slice( 1 ) );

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
			if ( ! field ) {
				return;
			}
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
	// Live at the end of <body> so no tab window (cut corners clip their contents) can cut the pop-up off.
	document.body.appendChild( panel );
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

// Theme switch (white by default, dark on request) and UI sounds with a mute button.
( () => {
	const root = document.documentElement;
	const store = ( key, value ) => { try { localStorage.setItem( key, value ); } catch ( e ) {} };
	let ctx = null;
	const soundOn = () => root.getAttribute( 'data-sound' ) !== 'off';
	const audio = () => {
		if ( ! ctx ) {
			try { ctx = new ( window.AudioContext || window.webkitAudioContext )(); } catch ( e ) { ctx = null; }
		}
		return ctx;
	};
	const tone = ( freq, dur, type, at, vol ) => {
		if ( ! soundOn() ) {
			return; // Muted: don't even create the audio context.
		}
		const c = audio();
		if ( ! c ) {
			return;
		}
		const t = c.currentTime + ( at || 0 );
		const o = c.createOscillator();
		const g = c.createGain();
		o.type = type || 'square';
		o.frequency.setValueAtTime( freq, t );
		g.gain.setValueAtTime( vol || 0.03, t );
		g.gain.exponentialRampToValueAtTime( 0.0001, t + dur );
		o.connect( g );
		g.connect( c.destination );
		o.start( t );
		o.stop( t + dur );
	};
	const Sound = {
		blip: () => { tone( 1320, 0.05, 'square', 0, 0.022 ); tone( 1980, 0.04, 'sine', 0.03, 0.018 ); },
		// Retro coin pickup: a short note jumping up to a ringing higher one.
		coin: () => { tone( 987.8, 0.07, 'square', 0, 0.02 ); tone( 1318.5, 0.32, 'square', 0.065, 0.02 ); },
		// Opening a section: a soft two-note glass "tick" (sine tones, gentle attack, filtered), not a sweep.
		whoosh: () => {
			if ( ! soundOn() ) {
				return;
			}
			const c = audio();
			if ( ! c ) {
				return;
			}
			if ( c.state === 'suspended' ) {
				c.resume();
			}
			const t = c.currentTime;
			const filter = c.createBiquadFilter();
			filter.type = 'lowpass';
			filter.frequency.setValueAtTime( 3200, t );
			filter.connect( c.destination );
			[ [ 880, 0 ], [ 1318.5, 0.06 ] ].forEach( ( [ freq, at ] ) => {
				[ 0, 4 ].forEach( ( detune ) => {
					const o = c.createOscillator();
					const g = c.createGain();
					o.type = 'sine';
					o.frequency.setValueAtTime( freq, t + at );
					o.detune.setValueAtTime( detune, t + at );
					g.gain.setValueAtTime( 0.0001, t + at );
					g.gain.linearRampToValueAtTime( 0.03, t + at + 0.012 );
					g.gain.exponentialRampToValueAtTime( 0.0001, t + at + 0.32 );
					o.connect( g );
					g.connect( filter );
					o.start( t + at );
					o.stop( t + at + 0.34 );
				} );
			} );
		},
		chime: () => { [ 523, 659, 784, 1047, 1319 ].forEach( ( f, i ) => tone( f, 0.4, 'triangle', i * 0.09, 0.045 ) ); },
	};
	window.QuestSound = Sound; // Other scripts (level-up later) can play sounds too.

	document.addEventListener( 'DOMContentLoaded', () => {
		const themeBtn = document.querySelector( '[data-theme-toggle]' );
		const soundBtn = document.querySelector( '[data-sound-toggle]' );
		const sync = () => {
			if ( themeBtn ) {
				themeBtn.setAttribute( 'aria-pressed', String( root.getAttribute( 'data-theme' ) === 'dark' ) );
			}
			if ( soundBtn ) {
				soundBtn.setAttribute( 'aria-pressed', String( soundOn() ) );
			}
		};
		sync();
		if ( themeBtn ) {
			themeBtn.addEventListener( 'click', () => {
				const dark = root.getAttribute( 'data-theme' ) !== 'dark';
				if ( dark ) {
					root.setAttribute( 'data-theme', 'dark' );
				} else {
					root.removeAttribute( 'data-theme' );
				}
				store( 'quest-theme', dark ? 'dark' : 'light' );
				sync();
			} );
		}
		if ( soundBtn ) {
			soundBtn.addEventListener( 'click', () => {
				const on = ! soundOn();
				if ( on ) {
					root.removeAttribute( 'data-sound' );
				} else {
					root.setAttribute( 'data-sound', 'off' );
				}
				store( 'quest-sound', on ? 'on' : 'off' );
				sync();
			} );
		}

		// Sounds: a coin pickup when a tab opens, a blip on buttons and calendar days.
		document.addEventListener( 'click', ( e ) => {
			const el = e.target.closest( 'a, button, [role="tab"], .q-cal__day' );
			if ( ! el ) {
				return;
			}
			if ( el.matches( '.q-tabs__tab, [role="tab"]' ) ) {
				Sound.coin(); // Tabs (Overview, About...): the coin pickup the user asked for.
			} else if ( el.matches( '.q-btn, button, .q-cal__day, .q-ibtn' ) ) {
				Sound.blip();
			}
		} );
	} );
} )();

/* Badge tooltips: hover or focus a badge to see its name and how it is earned.
   One floating box on <body>, so panels with cut corners can't clip it. */
( function () {
	var box = null;
	var current = null;
	function show( el ) {
		if ( current && current !== el ) {
			current.removeAttribute( 'aria-describedby' );
		}
		current = el;
		if ( ! box ) {
			box = document.createElement( 'div' );
			box.className = 'q-tipbox';
			box.setAttribute( 'role', 'tooltip' );
			box.id = 'q-tipbox';
			document.body.appendChild( box );
		}
		box.textContent = '';
		var name = document.createElement( 'strong' );
		name.textContent = el.getAttribute( 'data-tip-name' ) || '';
		var kind = document.createElement( 'span' );
		kind.className = 'q-tipbox__kind';
		kind.textContent = el.getAttribute( 'data-tip-kind' ) || '';
		var how = document.createElement( 'span' );
		how.textContent = el.getAttribute( 'data-tip' ) || '';
		box.appendChild( name );
		box.appendChild( kind );
		box.appendChild( how );
		el.setAttribute( 'aria-describedby', 'q-tipbox' );
		box.classList.add( 'is-on' );
		var r = el.getBoundingClientRect();
		var b = box.getBoundingClientRect();
		var left = Math.min( Math.max( 8, r.left + r.width / 2 - b.width / 2 ), window.innerWidth - b.width - 8 );
		var top = r.top - b.height - 10;
		if ( top < 8 ) {
			top = r.bottom + 10;
		}
		box.style.left = left + 'px';
		box.style.top = top + 'px';
	}
	function hide( el ) {
		if ( el && el !== current ) {
			return; // another badge's tip is showing; leave it
		}
		if ( box ) {
			box.classList.remove( 'is-on' );
		}
		var target = el || current;
		if ( target ) {
			target.removeAttribute( 'aria-describedby' );
		}
		if ( ! el || el === current ) {
			current = null;
		}
	}
	document.addEventListener( 'mouseover', function ( e ) {
		var el = e.target.closest && e.target.closest( '.q-btip' );
		if ( el ) {
			show( el );
		}
	} );
	document.addEventListener( 'mouseout', function ( e ) {
		var el = e.target.closest && e.target.closest( '.q-btip' );
		if ( el && ! el.contains( e.relatedTarget ) ) {
			hide( el );
		}
	} );
	document.addEventListener( 'focusin', function ( e ) {
		if ( e.target.classList && e.target.classList.contains( 'q-btip' ) ) {
			show( e.target );
		}
	} );
	document.addEventListener( 'focusout', function ( e ) {
		if ( e.target.classList && e.target.classList.contains( 'q-btip' ) ) {
			hide( e.target );
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key ) {
			hide( null );
		}
	} );
	window.addEventListener( 'scroll', function () { hide( null ); }, { passive: true } );
}() );

// Header search: members appear as you type. Arrow keys move, Enter opens, Escape closes.
document.addEventListener( 'DOMContentLoaded', () => {
	const form = document.querySelector( '[data-q-search]' );
	if ( ! form ) {
		return;
	}
	const input = form.querySelector( 'input[name="q"]' );
	const list = form.querySelector( '.q-search__list' );
	let timer = 0;
	let active = -1;
	let last = '';
	let req = 0;

	const items = () => Array.from( list.querySelectorAll( '[role="option"]' ) );
	const close = () => {
		list.hidden = true;
		input.setAttribute( 'aria-expanded', 'false' );
		input.removeAttribute( 'aria-activedescendant' );
		active = -1;
	};
	const mark = ( i ) => {
		const all = items();
		active = all.length ? ( i + all.length ) % all.length : -1;
		all.forEach( ( el, n ) => el.setAttribute( 'aria-selected', String( n === active ) ) );
		if ( active >= 0 ) {
			input.setAttribute( 'aria-activedescendant', all[ active ].id );
		}
	};
	const row = ( m, n ) => {
		const li = document.createElement( 'li' );
		li.setAttribute( 'role', 'option' );
		li.id = 'q-search-opt-' + n;
		li.setAttribute( 'aria-selected', 'false' );
		const a = document.createElement( 'a' );
		a.href = m.url;
		a.tabIndex = -1;
		const pic = document.createElement( 'span' );
		pic.className = 'q-search__pic';
		if ( m.avatar ) {
			const img = document.createElement( 'img' );
			img.src = m.avatar;
			img.alt = '';
			pic.append( img );
		} else {
			pic.textContent = m.initial;
		}
		const txt = document.createElement( 'span' );
		txt.className = 'q-search__txt';
		const b = document.createElement( 'b' );
		b.textContent = m.name;
		const sub = document.createElement( 'span' );
		sub.textContent = [ m.verified ? m.type + ' ✓' : m.type, m.level ? 'LV ' + m.level : '', m.line ].filter( Boolean ).join( ' · ' );
		if ( m.quest ) {
			li.classList.add( 'is-quest' );
		}
		txt.append( b, sub );
		a.append( pic, txt );
		li.append( a );
		return li;
	};
	const label = ( text ) => {
		const li = document.createElement( 'li' );
		li.className = 'q-search__group';
		li.setAttribute( 'role', 'presentation' );
		li.textContent = text;
		return li;
	};
	const more = ( href, text ) => {
		const li = document.createElement( 'li' );
		li.className = 'q-search__foot';
		const a = document.createElement( 'a' );
		a.href = href;
		a.textContent = text;
		li.append( a );
		return li;
	};
	const show = ( data ) => {
		list.textContent = '';
		const people = data.items || [];
		const quests = data.quests || [];
		let n = 0;
		if ( quests.length ) {
			list.append( label( form.dataset.questsLabel || 'Quests' ) );
			quests.forEach( ( q ) => list.append( row( q, n++ ) ) );
			list.append( more( data.quest_more, ( form.dataset.allQuests || 'See all quests' ) + ' (' + data.quest_total + ')' ) );
		}
		if ( people.length ) {
			if ( quests.length ) {
				list.append( label( form.dataset.membersLabel || 'Members' ) );
			}
			people.forEach( ( m ) => list.append( row( m, n++ ) ) );
			list.append( more( data.more, form.dataset.all + ( data.total ? ' (' + data.total + ')' : '' ) ) );
		}
		if ( ! people.length && ! quests.length ) {
			const foot = document.createElement( 'li' );
			foot.className = 'q-search__foot';
			foot.textContent = form.dataset.none;
			list.append( foot );
		}
		list.hidden = false;
		input.setAttribute( 'aria-expanded', 'true' );
		active = -1;
	};

	input.addEventListener( 'input', () => {
		const q = input.value.trim();
		window.clearTimeout( timer );
		if ( q.length < 2 ) {
			close();
			last = q;
			return;
		}
		timer = window.setTimeout( () => {
			if ( q === last && ! list.hidden ) {
				return;
			}
			last = q;
			const mine = ++req;
			fetch( form.dataset.ajax + '?action=quest_member_search&q=' + encodeURIComponent( q ), { credentials: 'same-origin' } )
				.then( ( r ) => r.json() )
				.then( ( r ) => {
					if ( mine === req && r && r.success ) { // Ignore answers to older keystrokes.
						show( r.data );
					}
				} )
				.catch( () => {} );
		}, 200 );
	} );
	input.addEventListener( 'keydown', ( e ) => {
		if ( list.hidden ) {
			return;
		}
		if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
			e.preventDefault();
			mark( active + ( 'ArrowDown' === e.key ? 1 : -1 ) );
		} else if ( 'Enter' === e.key && active >= 0 ) {
			e.preventDefault();
			window.location.href = items()[ active ].querySelector( 'a' ).href;
		} else if ( 'Escape' === e.key ) {
			close();
		}
	} );
	input.addEventListener( 'focus', () => {
		if ( list.childElementCount && input.value.trim().length >= 2 ) {
			list.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
		}
	} );
	document.addEventListener( 'click', ( e ) => {
		if ( ! form.contains( e.target ) ) {
			close();
		}
	} );
} );

/* Quest sheet: live total and quest size while the company types the role pay. */
( function () {
	const box = document.querySelector( '[data-q-roles]' );
	if ( ! box ) {
		return;
	}
	const total = box.querySelector( '[data-q-total]' );
	const size  = box.querySelector( '[data-q-size]' );
	let sizes   = [];
	try { sizes = JSON.parse( box.querySelector( '[data-q-sizes]' ).textContent ); } catch ( e ) {}
	const update = () => {
		let sum = 0;
		box.querySelectorAll( '[data-q-pay]' ).forEach( ( input ) => {
			const v = parseFloat( String( input.value ).replace( /\s/g, '' ).replace( ',', '.' ) );
			if ( isFinite( v ) && v > 0 ) {
				sum += v;
			}
		} );
		total.textContent = sum ? sum.toLocaleString( undefined, { maximumFractionDigits: 3 } ) + ' TND' : '—';
		let pick = null;
		sizes.forEach( ( s ) => { if ( sum >= s.from ) { pick = s; } } );
		size.textContent = sum && pick ? '· ' + pick.label + ' · +' + pick.xp.toLocaleString() + ' XP' : '';
	};
	box.addEventListener( 'input', update );
	update();
}() );

/* 0.20.0: Co-op objectives as a list you build one by one (quest sheet). */
( function () {
	document.querySelectorAll( '[data-q-objlist]' ).forEach( ( box ) => {
		const list  = box.querySelector( '[data-q-objitems]' );
		const input = box.querySelector( '[data-q-objnew]' );
		const add   = box.querySelector( '[data-q-objadd]' );
		const empty = box.querySelector( '[data-q-objempty]' );
		const max   = parseInt( box.dataset.max, 10 ) || 12;
		const btn   = ( cls, attr, label, text ) => {
			const b = document.createElement( 'button' );
			b.type = 'button';
			b.className = cls;
			b.setAttribute( attr, '' );
			b.setAttribute( 'aria-label', label );
			b.textContent = text;
			return b;
		};
		const refresh = () => {
			const items = list.querySelectorAll( '.q-objlist__item' );
			items.forEach( ( li, i ) => { li.querySelector( '.q-objlist__n' ).textContent = String( i + 1 ).padStart( 2, '0' ); } );
			empty.hidden = items.length > 0;
			const full = items.length >= max;
			input.disabled = full;
			add.disabled = full;
		};
		const push = () => {
			const text = input.value.trim();
			if ( ! text || list.children.length >= max ) {
				input.focus();
				return;
			}
			const li = document.createElement( 'li' );
			li.className = 'q-objlist__item';
			const n = document.createElement( 'span' );
			n.className = 'q-objlist__n';
			n.setAttribute( 'aria-hidden', 'true' );
			const field = document.createElement( 'input' );
			field.type = 'text';
			field.name = 'objectives[]';
			field.maxLength = 160;
			field.value = text;
			field.setAttribute( 'aria-label', box.dataset.item || 'Objective' );
			li.append( n, field,
				btn( 'q-objlist__btn', 'data-q-objup', box.dataset.up || 'Move up', '↑' ),
				btn( 'q-objlist__btn', 'data-q-objdown', box.dataset.down || 'Move down', '↓' ),
				btn( 'q-objlist__btn q-objlist__btn--del', 'data-q-objdel', box.dataset.remove || 'Remove', '×' ) );
			list.appendChild( li );
			input.value = '';
			refresh();
			if ( ! input.disabled ) {
				input.focus();
			}
		};
		add.addEventListener( 'click', push );
		input.addEventListener( 'keydown', ( e ) => {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				push();
			}
		} );
		list.addEventListener( 'keydown', ( e ) => {
			if ( 'Enter' === e.key && e.target.matches( 'input' ) ) {
				e.preventDefault(); // Don't submit the whole sheet from a row.
			}
		} );
		list.addEventListener( 'click', ( e ) => {
			const b  = e.target.closest( 'button' );
			const li = b && b.closest( '.q-objlist__item' );
			if ( ! li ) {
				return;
			}
			if ( b.hasAttribute( 'data-q-objdel' ) ) {
				const next = li.nextElementSibling || li.previousElementSibling;
				li.remove();
				( next ? next.querySelector( 'input' ) : input ).focus();
			} else if ( b.hasAttribute( 'data-q-objup' ) && li.previousElementSibling ) {
				list.insertBefore( li, li.previousElementSibling );
				b.focus();
			} else if ( b.hasAttribute( 'data-q-objdown' ) && li.nextElementSibling ) {
				list.insertBefore( li.nextElementSibling, li );
				b.focus();
			}
			refresh();
		} );
		refresh();
	} );
}() );

/* 0.20.0: generic pop-ups ([data-q-open="id"]) and the Co-op creator finder. */
( function () {
	document.querySelectorAll( '[data-q-open]' ).forEach( ( b ) => {
		const box = document.getElementById( b.dataset.qOpen );
		if ( box && 'function' === typeof box.showModal ) {
			b.addEventListener( 'click', () => {
				box.showModal();
				const first = box.querySelector( 'input:not([type=hidden]), select, textarea' );
				if ( first ) {
					first.focus();
				}
			} );
		}
	} );
	document.querySelectorAll( 'dialog.q-finder, dialog.q-addrole' ).forEach( ( box ) => {
		box.querySelectorAll( '[data-q-close]' ).forEach( ( x ) => x.addEventListener( 'click', () => box.close() ) );
		box.addEventListener( 'click', ( e ) => { if ( e.target === box ) { box.close(); } } );
	} );

	const box = document.getElementById( 'q-finder' );
	if ( ! box || 'function' !== typeof box.showModal ) {
		return;
	}
	const d      = box.dataset;
	const form   = box.querySelector( '[data-q-finder-form]' );
	const list   = box.querySelector( '[data-q-finder-list]' );
	const status = box.querySelector( '[data-q-finder-status]' );
	const roleEl = box.querySelector( '[data-q-finder-role]' );
	const invite = box.querySelector( '[data-q-finder-invite]' );
	let timer = 0;
	let seq   = 0;

	const el = ( tag, cls, text ) => {
		const n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( null != text ) {
			n.textContent = text;
		}
		return n;
	};
	const card = ( c ) => {
		const li  = el( 'li', 'q-finder__card' );
		const pic = el( 'span', 'q-search__pic q-finder__pic' );
		if ( c.avatar ) {
			const img = el( 'img' );
			img.src = c.avatar;
			img.alt = '';
			img.loading = 'lazy';
			pic.appendChild( img );
		} else {
			pic.textContent = c.initial;
		}
		const body = el( 'div', 'q-finder__body' );
		const top  = el( 'p', 'q-finder__name' );
		const a    = el( 'a', '', c.name );
		a.href = c.url;
		a.target = '_blank';
		a.rel = 'noopener';
		top.append( a, el( 'span', 'q-finder__lv', 'LV ' + c.level ) );
		if ( c.rank ) {
			top.appendChild( el( 'span', 'q-rankchip q-rankchip--' + c.border, c.rank ) );
		}
		body.appendChild( top );
		const meta = el( 'p', 'q-finder__meta' );
		meta.appendChild( el( 'span', 'q-finder__overall', null != c.overall ? c.overall + '/100' : '—/100' ) );
		c.stats.forEach( ( s ) => meta.appendChild( el( 'span', 'q-finder__stat', s.label + ' ' + s.avg ) ) );
		meta.appendChild( el( 'span', 'q-finder__stat', d.coop + ' ' + c.coop ) );
		body.appendChild( meta );
		if ( c.specialties.length ) {
			body.appendChild( el( 'p', 'q-finder__spec', c.specialties.join( ' · ' ) ) );
		}
		if ( null !== c.free ) {
			body.appendChild( el( 'p', 'q-finder__free q-finder__free--' + ( c.free ? 'yes' : 'no' ), c.free ? d.free : d.busy ) );
		}
		const go = el( 'button', 'q-btn ' + ( c.on_quest ? 'q-btn--ghost' : 'q-btn--amber' ), c.on_quest ? d.on : d.invite );
		go.type = 'button';
		if ( c.on_quest ) {
			go.disabled = true;
		} else {
			go.addEventListener( 'click', () => {
				go.disabled = true;
				invite.querySelector( '[name=creator_id]' ).value = c.id;
				invite.submit();
			} );
		}
		li.append( pic, body, go );
		return li;
	};
	const run = () => {
		const mine = ++seq;
		const p = new URLSearchParams( new FormData( form ) );
		p.set( 'action', 'quest_creator_finder' );
		p.set( 'quest', d.quest );
		p.set( 'nonce', d.nonce );
		status.textContent = d.loading;
		box.setAttribute( 'aria-busy', 'true' );
		fetch( d.ajax + '?' + p.toString(), { credentials: 'same-origin' } )
			.then( ( r ) => r.json() )
			.then( ( res ) => {
				if ( mine !== seq ) {
					return;
				}
				box.removeAttribute( 'aria-busy' );
				list.textContent = '';
				if ( ! res || ! res.success ) {
					status.textContent = ( res && res.data && res.data.message ) || d.none;
					return;
				}
				const items = res.data.items || [];
				status.textContent = items.length ? d.count.replace( '%d', res.data.total ) : d.none;
				items.forEach( ( c ) => list.appendChild( card( c ) ) );
			} )
			.catch( () => {
				if ( mine === seq ) {
					box.removeAttribute( 'aria-busy' );
					status.textContent = d.none;
				}
			} );
	};
	const later = () => {
		clearTimeout( timer );
		timer = setTimeout( run, 250 );
	};
	form.addEventListener( 'input', later );
	form.addEventListener( 'change', later );
	form.addEventListener( 'submit', ( e ) => {
		e.preventDefault();
		run();
	} );
	document.querySelectorAll( '[data-q-finder]' ).forEach( ( b ) => b.addEventListener( 'click', () => {
		invite.querySelector( '[name=role]' ).value = b.dataset.qFinder;
		roleEl.textContent = b.dataset.roleTitle ? '· ' + b.dataset.roleTitle : '';
		const spec = form.querySelector( '[name=specialty]' );
		spec.value = b.dataset.roleSpec && '0' !== b.dataset.roleSpec ? b.dataset.roleSpec : '';
		list.textContent = '';
		box.showModal();
		form.querySelector( '[name=q]' ).focus();
		run();
	} ) );
}() );

/* 0.22.0: show / hide toggles ([data-q-toggle="id"], e.g. older Solo quests on the Overview). */
( function () {
	document.querySelectorAll( '[data-q-toggle]' ).forEach( ( b ) => {
		const target = document.getElementById( b.dataset.qToggle );
		if ( ! target ) {
			return;
		}
		b.addEventListener( 'click', () => {
			const open = target.hidden;
			target.hidden = ! open;
			b.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			b.textContent = open ? b.dataset.hide : b.dataset.show;
		} );
	} );
}() );

/* 0.23.0: Co-op review forms show the live average of the scores (/20). */
( function () {
	document.querySelectorAll( '[data-q-scores]' ).forEach( ( box ) => {
		const out = box.parentElement.querySelector( '[data-q-avg]' );
		if ( ! out ) {
			return;
		}
		const update = () => {
			const vals = [ ...box.querySelectorAll( 'input' ) ].map( ( i ) => i.value ).filter( ( v ) => '' !== v ).map( Number ).filter( ( v ) => isFinite( v ) );
			out.textContent = vals.length ? out.dataset.label.replace( '%s', ( vals.reduce( ( a, b ) => a + b, 0 ) / vals.length ).toFixed( 1 ) ) : '';
		};
		box.addEventListener( 'input', update );
		update();
	} );
}() );
