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
		var el = e.target.closest && e.target.closest( '.q-btip, .q-ttip' );
		if ( el ) {
			show( el );
		}
	} );
	document.addEventListener( 'mouseout', function ( e ) {
		var el = e.target.closest && e.target.closest( '.q-btip, .q-ttip' );
		if ( el && ! el.contains( e.relatedTarget ) ) {
			hide( el );
		}
	} );
	document.addEventListener( 'focusin', function ( e ) {
		if ( e.target.classList && ( e.target.classList.contains( 'q-btip' ) || e.target.classList.contains( 'q-ttip' ) ) ) {
			show( e.target );
		}
	} );
	document.addEventListener( 'focusout', function ( e ) {
		if ( e.target.classList && ( e.target.classList.contains( 'q-btip' ) || e.target.classList.contains( 'q-ttip' ) ) ) {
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
	// Latin digits in Arabic too, like the numbers PHP prints.
	const LANG = document.documentElement.lang ? document.documentElement.lang + ( /^ar/.test( document.documentElement.lang ) ? '-u-nu-latn' : '' ) : undefined;
	let sizes   = [];
	try { sizes = JSON.parse( box.querySelector( '[data-q-sizes]' ).textContent ); } catch ( e ) {}
	const update = () => {
		let sum = 0;
		box.querySelectorAll( '[data-q-pay]' ).forEach( ( input ) => {
			const rm = input.closest( '.q-roles-edit__row' )?.querySelector( '.q-roles-edit__remove input' );
			if ( rm && rm.checked ) {
				return; // Ticked for removal.
			}
			const v = parseFloat( String( input.value ).replace( /\s/g, '' ).replace( ',', '.' ) );
			if ( isFinite( v ) && v > 0 ) {
				sum += v;
			}
		} );
		total.textContent = sum ? sum.toLocaleString( LANG, { maximumFractionDigits: 3 } ) + ' TND' : '—';
		let pick = null;
		sizes.forEach( ( s ) => { if ( sum >= s.from ) { pick = s; } } );
		size.textContent = sum && pick ? '· ' + pick.label + ' · +' + pick.xp.toLocaleString( LANG ) + ' XP' : '';
	};
	box.addEventListener( 'input', update );
	box.addEventListener( 'change', update );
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
	document.querySelectorAll( 'dialog.q-finder, dialog.q-addrole, dialog.q-pitch' ).forEach( ( box ) => {
		box.querySelectorAll( '[data-q-close]' ).forEach( ( x ) => x.addEventListener( 'click', () => box.close() ) );
		box.addEventListener( 'click', ( e ) => { if ( e.target === box ) { box.close(); } } );
	} );

	// Pitch pop-up: a role's button picks that role; the price follows the role's pay; max 3 samples.
	const pitch = document.getElementById( 'q-pitch' );
	if ( pitch ) {
		const sel = pitch.querySelector( '[data-q-pitch-select]' );
		const pay = pitch.querySelector( '[data-q-pitch-pay]' );
		const fillPay = () => {
			const o = sel && sel.selectedOptions[ 0 ];
			if ( o && pay ) {
				pay.value = o.dataset.pay || '';
			}
		};
		if ( sel ) {
			sel.addEventListener( 'change', fillPay );
		}
		document.querySelectorAll( '[data-q-pitch-role]' ).forEach( ( b ) => b.addEventListener( 'click', () => {
			if ( sel ) {
				sel.value = b.dataset.qPitchRole;
				fillPay();
			}
		} ) );
	}
	// Sample pickers (snipes and project pitches): at most data-max Solo quests.
	document.querySelectorAll( '[data-q-pitch-solos]' ).forEach( ( grid ) => {
		const max   = parseInt( grid.dataset.max, 10 ) || 3;
		const boxes = Array.from( grid.querySelectorAll( 'input[type=checkbox]' ) );
		grid.addEventListener( 'change', () => {
			const full = boxes.filter( ( c ) => c.checked ).length >= max;
			boxes.forEach( ( c ) => { c.disabled = full && ! c.checked; } );
		} );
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
		if ( c.recommended ) { // 0.58.0: a boosted profile in a reserved spot.
			top.appendChild( el( 'span', 'q-rec', c.recommended ) );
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

// Finances: progress chart. Running total (lines) or amount per day / month (bars).
// Data comes from Quest_Finances::chart() in data-q-finchart; one y-axis, money in TND.
document.addEventListener( 'DOMContentLoaded', () => {
	document.querySelectorAll( '[data-q-finchart]' ).forEach( ( box ) => {
		let data;
		try {
			data = JSON.parse( box.dataset.qFinchart );
		} catch ( e ) {
			return;
		}
		const plot = box.querySelector( '[data-plot]' );
		const modes = box.querySelector( '.q-fchart__modes' );
		const buckets = data.buckets || [];
		if ( ! plot || ! buckets.length ) {
			return;
		}
		const NS = 'http://www.w3.org/2000/svg';
		const lang = document.documentElement.lang ? document.documentElement.lang + ( /^ar/.test( document.documentElement.lang ) ? '-u-nu-latn' : '' ) : undefined;
		const rtl = document.documentElement.dir === 'rtl';
		const money = ( m ) => new Intl.NumberFormat( lang, { minimumFractionDigits: 3, maximumFractionDigits: 3 } ).format( m / data.minor ) + ' ' + data.currency;
		const short = ( m ) => new Intl.NumberFormat( lang, { notation: 'compact', maximumFractionDigits: 1 } ).format( m / data.minor );
		const keys = data.series.map( ( s ) => s.key );
		// Running totals per series.
		const totals = {};
		keys.forEach( ( k ) => {
			let run = 0;
			totals[ k ] = buckets.map( ( b ) => ( run += b.values[ k ] ) );
		} );
		let mode = 'total';
		let active = -1;
		const tip = document.createElement( 'div' );
		tip.className = 'q-fchart__tip';
		tip.hidden = true;
		plot.style.position = 'relative';

		const el = ( name, attrs, parent ) => {
			const n = document.createElementNS( NS, name );
			Object.entries( attrs ).forEach( ( [ k, v ] ) => n.setAttribute( k, v ) );
			if ( parent ) {
				parent.appendChild( n );
			}
			return n;
		};
		// A round step for the y-axis (1, 2 or 5 × 10^n), so gridlines land on round numbers.
		const niceStep = ( v ) => {
			const p = Math.pow( 10, Math.floor( Math.log10( v ) ) );
			const f = v / p;
			return ( f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10 ) * p;
		};

		const draw = () => {
			const W = Math.max( 280, plot.clientWidth );
			const H = W < 520 ? 220 : 280;
			const pad = { t: 12, r: 12, b: 28, l: 52 };
			const iw = W - pad.l - pad.r;
			const ih = H - pad.t - pad.b;
			const vals = mode === 'total' ? keys.map( ( k ) => totals[ k ] ) : keys.map( ( k ) => buckets.map( ( b ) => b.values[ k ] ) );
			const flat = vals.flat();
			const hi = Math.max( 0, ...flat );
			const lo = Math.min( 0, ...flat );
			const stepV = niceStep( ( hi - lo ) / 4 || data.minor * 25 );
			const top = Math.max( stepV, Math.ceil( hi / stepV ) * stepV );
			const low = Math.floor( lo / stepV ) * stepV;
			const span = top - low;
			const y = ( v ) => pad.t + ih - ( ( v - low ) / span ) * ih;
			const n = buckets.length;
			const band = iw / n;
			const xc = ( i ) => {
				const x = pad.l + band * i + band / 2;
				return rtl ? W - x : x;
			};
			plot.textContent = '';
			const svg = el( 'svg', { viewBox: `0 0 ${ W } ${ H }`, class: 'q-fchart__svg', 'aria-hidden': 'true' }, plot );
			// Gridlines + y labels on each round step.
			for ( let v = low; v <= top + 1; v += stepV ) {
				const gy = y( v );
				el( 'line', { x1: rtl ? pad.r : pad.l, x2: rtl ? W - pad.l : W - pad.r, y1: gy, y2: gy, class: 'q-fchart__grid' + ( Math.abs( v ) < 1 ? ' is-zero' : '' ) }, svg );
				const t = el( 'text', { x: rtl ? W - pad.l + 8 : pad.l - 8, y: gy + 4, class: 'q-fchart__ylab', 'text-anchor': rtl ? 'start' : 'end' }, svg );
				t.textContent = short( v );
			}
			// X labels: thin them so they never collide (about 56px each).
			const every = Math.max( 1, Math.ceil( n / Math.max( 1, Math.floor( iw / 56 ) ) ) );
			buckets.forEach( ( b, i ) => {
				if ( i % every && i !== n - 1 ) {
					return;
				}
				if ( i === n - 1 && i % every && ( n - 1 ) % every < every / 2 ) {
					return;
				}
				const t = el( 'text', { x: xc( i ), y: H - 8, class: 'q-fchart__xlab', 'text-anchor': 'middle' }, svg );
				t.textContent = b.label;
			} );
			// Marks.
			if ( mode === 'total' ) {
				keys.forEach( ( k, s ) => {
					const pts = totals[ k ].map( ( v, i ) => [ xc( i ), y( v ) ] );
					if ( s === 0 ) {
						const area = 'M' + pts.map( ( p ) => p.join( ',' ) ).join( 'L' ) + `L${ pts[ n - 1 ][ 0 ] },${ y( Math.max( 0, low ) ) }L${ pts[ 0 ][ 0 ] },${ y( Math.max( 0, low ) ) }Z`;
						el( 'path', { d: area, class: 'q-fchart__area' }, svg );
					}
					el( 'path', { d: 'M' + pts.map( ( p ) => p.join( ',' ) ).join( 'L' ), class: `q-fchart__line q-fchart__line--${ s }` }, svg );
					// End marker + direct label on the last point.
					const last = pts[ n - 1 ];
					el( 'circle', { cx: last[ 0 ], cy: last[ 1 ], r: 4, class: `q-fchart__dot q-fchart__dot--${ s }` }, svg );
				} );
			} else {
				const gap = 2;
				const bw = Math.max( 2, Math.min( 28, ( band - 6 ) / keys.length - gap ) );
				keys.forEach( ( k, s ) => {
					buckets.forEach( ( b, i ) => {
						const v = b.values[ k ];
						if ( ! v ) {
							return;
						}
						const x0 = xc( i ) - ( keys.length * ( bw + gap ) - gap ) / 2 + s * ( bw + gap );
						const y0 = y( Math.max( 0, v ) );
						const h = Math.max( 1, Math.abs( y( v ) - y( 0 ) ) );
						const r = Math.min( 4, bw / 2, h );
						// Rounded at the data end, square on the baseline.
						const d = v >= 0
							? `M${ x0 },${ y0 + h }V${ y0 + r }Q${ x0 },${ y0 } ${ x0 + r },${ y0 }H${ x0 + bw - r }Q${ x0 + bw },${ y0 } ${ x0 + bw },${ y0 + r }V${ y0 + h }Z`
							: `M${ x0 },${ y0 }V${ y0 + h - r }Q${ x0 },${ y0 + h } ${ x0 + r },${ y0 + h }H${ x0 + bw - r }Q${ x0 + bw },${ y0 + h } ${ x0 + bw },${ y0 + h - r }V${ y0 }Z`;
						el( 'path', { d, class: `q-fchart__bar q-fchart__bar--${ s }` }, svg );
					} );
				} );
			}
			// Crosshair (moved on hover / keys).
			const cross = el( 'line', { x1: 0, x2: 0, y1: pad.t, y2: pad.t + ih, class: 'q-fchart__cross', visibility: 'hidden' }, svg );
			const hit = el( 'rect', { x: rtl ? pad.r : pad.l, y: 0, width: iw, height: H, fill: 'transparent' }, svg );
			const show = ( i ) => {
				active = i;
				if ( i < 0 ) {
					tip.hidden = true;
					cross.setAttribute( 'visibility', 'hidden' );
					return;
				}
				const b = buckets[ i ];
				cross.setAttribute( 'x1', xc( i ) );
				cross.setAttribute( 'x2', xc( i ) );
				cross.setAttribute( 'visibility', 'visible' );
				tip.textContent = '';
				const h = document.createElement( 'b' );
				h.textContent = b.long;
				tip.appendChild( h );
				data.series.forEach( ( s, si ) => {
					const row = document.createElement( 'span' );
					row.className = 'q-fchart__tiprow';
					const key = document.createElement( 'i' );
					key.className = `q-fchart__key q-fchart__key--${ si }`;
					const txt = document.createElement( 'span' );
					txt.textContent = `${ s.name }: ${ money( b.values[ s.key ] ) } · ${ data.i18n.total } ${ money( totals[ s.key ][ i ] ) }`;
					row.append( key, txt );
					tip.appendChild( row );
				} );
				tip.hidden = false;
				const px = ( xc( i ) / W ) * plot.clientWidth;
				const tw = tip.offsetWidth;
				tip.style.left = Math.min( Math.max( 0, px - tw / 2 ), plot.clientWidth - tw ) + 'px';
			};
			const at = ( ev ) => {
				const r = svg.getBoundingClientRect();
				let x = ( ( ev.clientX - r.left ) / r.width ) * W;
				x = rtl ? W - x : x;
				return Math.max( 0, Math.min( n - 1, Math.floor( ( x - pad.l ) / band ) ) );
			};
			hit.addEventListener( 'pointermove', ( ev ) => show( at( ev ) ) );
			hit.addEventListener( 'pointerdown', ( ev ) => show( at( ev ) ) );
			svg.addEventListener( 'pointerleave', () => show( -1 ) );
			plot.appendChild( tip );
			plot._show = show;
			if ( active >= 0 ) {
				show( Math.min( active, n - 1 ) );
			}
		};

		plot.addEventListener( 'keydown', ( ev ) => {
			const fwd = rtl ? 'ArrowLeft' : 'ArrowRight';
			const back = rtl ? 'ArrowRight' : 'ArrowLeft';
			if ( ev.key !== fwd && ev.key !== back && ev.key !== 'Escape' ) {
				return;
			}
			ev.preventDefault();
			if ( ev.key === 'Escape' ) {
				plot._show( -1 );
				return;
			}
			const next = active < 0 ? buckets.length - 1 : active + ( ev.key === fwd ? 1 : -1 );
			plot._show( Math.max( 0, Math.min( buckets.length - 1, next ) ) );
		} );
		plot.addEventListener( 'blur', () => plot._show && plot._show( -1 ) );

		if ( modes ) {
			modes.hidden = false;
			modes.addEventListener( 'click', ( ev ) => {
				const btn = ev.target.closest( '[data-mode]' );
				if ( ! btn ) {
					return;
				}
				mode = btn.dataset.mode;
				modes.querySelectorAll( '[data-mode]' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b === btn ) ) );
				draw();
			} );
		}
		// Draw now if visible, and again whenever the box changes size (tab opened, window resized).
		let last = 0;
		new ResizeObserver( () => {
			if ( plot.clientWidth && plot.clientWidth !== last ) {
				last = plot.clientWidth;
				draw();
			}
		} ).observe( plot );
	} );
} );

/* 0.38.0: account menu closes on a click outside it or on Escape. */
( function () {
	const menu = document.querySelector( '[data-q-menu]' ); // The account menu, or the language menu for visitors.
	if ( ! menu ) {
		return;
	}
	document.addEventListener( 'click', ( e ) => {
		if ( menu.open && ! menu.contains( e.target ) ) {
			menu.open = false;
		}
	} );
	document.addEventListener( 'keydown', ( e ) => {
		if ( 'Escape' === e.key && menu.open ) {
			menu.open = false;
			menu.querySelector( 'summary' ).focus();
		}
	} );
}() );

/* 0.45.0: messenger. Contacts panel from the side rail + chat windows docked at the bottom (like Facebook).
   Markup from Quest_Messages::render(); data by AJAX polling. */
( function () {
	const root = document.querySelector( '[data-q-msgr]' );
	if ( ! root ) {
		return;
	}
	const t      = root.dataset;
	const panel  = root.querySelector( '.q-msgr__panel' );
	const list   = root.querySelector( '[data-q-msgr-list]' );
	const filter = root.querySelector( '[data-q-msgr-filter]' );
	const dock   = root.querySelector( '[data-q-msgr-dock]' );
	const toggle = document.querySelector( '[data-q-msgr-toggle]' );
	const badge  = document.querySelector( '[data-q-msgr-unread]' );
	const KEY    = 'quest-chats';
	const wins   = new Map(); // id → { el, last, min }
	let contacts = [];

	const post = ( action, data = {} ) => {
		const body = new FormData();
		body.append( 'action', 'quest_msg_' + action );
		body.append( 'nonce', t.nonce );
		Object.keys( data ).forEach( ( k ) => body.append( k, data[ k ] ) );
		return fetch( t.ajax, { method: 'POST', body, credentials: 'same-origin' } ).then( ( r ) => r.json() );
	};
	const el = ( tag, cls, text ) => {
		const n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( text !== undefined ) {
			n.textContent = text;
		}
		return n;
	};
	const pic = ( p, size ) => {
		const s = el( 'span', 'q-msgr__pic' );
		s.style.setProperty( '--s', size + 'px' );
		if ( p.avatar ) {
			const i = el( 'img' );
			i.src = p.avatar;
			i.alt = '';
			i.width = size;
			i.height = size;
			s.append( i );
		} else {
			s.textContent = p.initial || '?';
		}
		return s;
	};
	const save = () => {
		try {
			localStorage.setItem( KEY, JSON.stringify( [ ...wins ].map( ( [ id, w ] ) => [ id, w.min ? 1 : 0 ] ) ) );
		} catch ( e ) {}
	};
	const setUnread = ( n ) => {
		if ( ! badge ) {
			return;
		}
		badge.hidden = ! n;
		badge.textContent = n > 99 ? '99+' : String( n );
	};
	const maxWins = () => ( window.innerWidth <= 720 ? 1 : Math.max( 1, Math.min( 3, Math.floor( ( window.innerWidth - 120 ) / 340 ) ) ) );

	/* Contacts panel. */
	const renderList = () => {
		const q = ( filter.value || '' ).trim().toLowerCase();
		list.replaceChildren();
		const shown = contacts.filter( ( c ) => ! q || c.name.toLowerCase().includes( q ) );
		if ( ! shown.length ) {
			list.append( el( 'li', 'q-msgr__empty', q ? '—' : t.tEmpty ) );
			return;
		}
		shown.forEach( ( c ) => {
			const li  = el( 'li' );
			const btn = el( 'button', 'q-msgr__contact' + ( c.unread ? ' has-unread' : '' ) );
			btn.type = 'button';
			btn.dataset.qChat = c.id;
			const txt = el( 'span', 'q-msgr__ctext' );
			txt.append( el( 'b', '', c.name ), el( 'span', 'q-msgr__last', c.last ? c.last + ( c.lastAt ? ' · ' + c.lastAt : '' ) : '' ) );
			btn.append( pic( c, 40 ), txt );
			if ( c.unread ) {
				btn.append( el( 'span', 'q-count', String( c.unread ) ) );
			}
			li.append( btn );
			list.append( li );
		} );
	};
	const loadList = () => post( 'list' ).then( ( r ) => {
		if ( ! r.success ) {
			return;
		}
		contacts = r.data.contacts;
		setUnread( r.data.unread );
		renderList();
		contacts.forEach( ( c ) => {
			const w = wins.get( String( c.id ) );
			if ( w ) {
				w.el.classList.toggle( 'has-unread', w.min && c.unread > 0 );
			}
		} );
	} ).catch( () => {} );
	const openPanel = ( open ) => {
		panel.hidden = ! open;
		document.body.classList.toggle( 'q-msgr-open', open );
		if ( toggle ) {
			toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			toggle.classList.toggle( 'is-on', open );
		}
		if ( open ) {
			document.dispatchEvent( new CustomEvent( 'q:panel', { detail: 'msgr' } ) ); // the bell's panel closes
			loadList();
			filter.focus();
		} else if ( toggle && panel.contains( document.activeElement ) ) {
			toggle.focus();
		}
	};
	document.addEventListener( 'q:panel', ( e ) => {
		if ( 'msgr' !== e.detail && ! panel.hidden ) {
			openPanel( false );
		}
	} );
	toggle?.addEventListener( 'click', () => openPanel( panel.hidden ) );
	root.querySelector( '[data-q-msgr-close]' ).addEventListener( 'click', () => openPanel( false ) );
	filter.addEventListener( 'input', renderList );
	panel.addEventListener( 'keydown', ( e ) => {
		if ( 'Escape' === e.key ) {
			openPanel( false );
		}
	} );

	/* Chat windows. */
	const addMsgs = ( w, msgs ) => {
		msgs.forEach( ( m ) => {
			if ( m.id <= w.last ) {
				return;
			}
			w.last = m.id;
			const row = el( 'li', 'q-chat__msg ' + ( m.mine ? 'is-mine' : 'is-theirs' ) );
			row.append( el( 'span', 'q-chat__bubble' + ( m.gone ? ' is-gone' : '' ), m.body ) );
			if ( ! m.mine && ! m.gone && document.getElementById( 'q-reportbox' ) ) {
				const flag = el( 'button', 'q-chat__flag' );
				flag.type = 'button';
				flag.dataset.qReport = 'message';
				flag.dataset.id = m.id;
				flag.title = t.tReport;
				flag.setAttribute( 'aria-label', t.tReport );
				flag.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 21V4M5 4h12l-2.5 4L17 12H5"/></svg>';
				row.append( flag );
			}
			row.title = m.at;
			w.list.append( row );
		} );
		w.empty.hidden = w.list.children.length > 0;
		w.body.scrollTop = w.body.scrollHeight;
	};
	const fetchThread = ( id ) => {
		const w = wins.get( id );
		if ( ! w || w.busy ) {
			return Promise.resolve();
		}
		w.busy = true;
		return post( 'thread', { with: id, after: w.last } ).then( ( r ) => {
			w.busy = false;
			if ( ! r.success ) {
				return;
			}
			const p = r.data.person;
			w.name.textContent = p.name;
			w.name.href = p.url;
			w.picBox.replaceChildren( pic( p, 32 ) );
			w.form.hidden = ! r.data.canWrite;
			w.locked.hidden = r.data.canWrite;
			w.locked.textContent = r.data.closed ? t.tClosed : r.data.suspended ? t.tSuspended : t.tLocked;
			const fresh = r.data.messages.some( ( m ) => ! m.mine && m.id > w.last );
			addMsgs( w, r.data.messages );
			setUnread( r.data.unread );
			if ( fresh && ! panel.hidden ) {
				loadList(); // their unread mark goes away in the list too
			}
		} ).catch( () => { w.busy = false; } );
	};
	const setMin = ( id, min ) => {
		const w = wins.get( id );
		w.min = min;
		w.el.classList.toggle( 'is-min', min );
		w.minBtn.setAttribute( 'aria-expanded', min ? 'false' : 'true' );
		if ( ! min ) {
			w.el.classList.remove( 'has-unread' );
			fetchThread( id );
		}
		save();
	};
	const closeChat = ( id ) => {
		const w = wins.get( id );
		if ( w ) {
			w.el.remove();
			wins.delete( id );
			save();
		}
	};
	const openChat = ( id, min = false, focus = true ) => {
		id = String( id );
		if ( wins.has( id ) ) {
			setMin( id, false );
			if ( focus ) {
				wins.get( id ).input.focus();
			}
			return;
		}
		while ( wins.size >= maxWins() ) {
			closeChat( wins.keys().next().value );
		}
		const box  = el( 'section', 'q-chat' );
		box.setAttribute( 'aria-label', ( window.QuestText || {} ).chat || 'Chat' );
		const head = el( 'header', 'q-chat__head' );
		const picBox = el( 'span', 'q-chat__pic' );
		const name = el( 'a', 'q-chat__name', '…' );
		const minBtn = el( 'button', 'q-chat__btn' );
		minBtn.type = 'button';
		minBtn.setAttribute( 'aria-label', t.tMin );
		minBtn.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 12h14"/></svg>';
		const x = el( 'button', 'q-chat__btn' );
		x.type = 'button';
		x.setAttribute( 'aria-label', t.tClose );
		x.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';
		head.append( picBox, name, minBtn, x );
		const body  = el( 'div', 'q-chat__body' );
		const empty = el( 'p', 'q-chat__empty', t.tSay );
		const ul    = el( 'ul', 'q-chat__list' );
		ul.setAttribute( 'aria-live', 'polite' );
		const team  = el( 'p', 'q-chat__team', t.tTeam );
		body.append( team, empty, ul );
		const locked = el( 'p', 'q-chat__locked', t.tLocked );
		locked.hidden = true;
		const form  = el( 'form', 'q-chat__form' );
		const input = el( 'textarea' );
		input.rows = 1;
		input.maxLength = 2000;
		input.placeholder = t.tPh;
		input.setAttribute( 'aria-label', t.tPh );
		const send = el( 'button', 'q-chat__send' );
		send.type = 'submit';
		send.setAttribute( 'aria-label', t.tSend );
		send.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true"><path d="M3 20.5 21 12 3 3.5l2.5 7L15 12l-9.5 1.5z"/></svg>';
		const err = el( 'p', 'q-chat__err' );
		err.hidden = true;
		form.append( input, send );
		box.append( head, body, locked, err, form );
		dock.append( box );
		const w = { el: box, list: ul, body, empty, form, input, locked, name, picBox, minBtn, last: 0, min: false, busy: false };
		wins.set( id, w );

		head.addEventListener( 'click', ( e ) => {
			if ( w.min && ! e.target.closest( 'a, button' ) ) {
				setMin( id, false );
			}
		} );
		minBtn.addEventListener( 'click', () => setMin( id, ! w.min ) );
		x.addEventListener( 'click', () => closeChat( id ) );
		box.addEventListener( 'keydown', ( e ) => {
			if ( 'Escape' === e.key ) {
				closeChat( id );
			}
		} );
		input.addEventListener( 'input', () => {
			input.style.height = 'auto';
			input.style.height = Math.min( 120, input.scrollHeight ) + 'px';
		} );
		input.addEventListener( 'keydown', ( e ) => {
			if ( 'Enter' === e.key && ! e.shiftKey && ! e.isComposing ) {
				e.preventDefault();
				form.requestSubmit();
			}
		} );
		form.addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			const text = input.value.trim();
			if ( ! text || send.disabled ) {
				return;
			}
			send.disabled = true;
			err.hidden = true;
			post( 'send', { to: id, body: text } ).then( ( r ) => {
				send.disabled = false;
				if ( ! r.success ) {
					err.textContent = ( r.data && r.data.message ) || t.tFail;
					err.hidden = false;
					return;
				}
				input.value = '';
				input.style.height = 'auto';
				fetchThread( id ); // picks up the sent message and anything that came in meanwhile
			} ).catch( () => {
				send.disabled = false;
				err.textContent = t.tFail;
				err.hidden = false;
			} );
		} );
		save();
		fetchThread( id ).then( () => {
			if ( min ) {
				setMin( id, true );
			} else if ( focus ) {
				input.focus();
			}
		} );
	};

	document.addEventListener( 'click', ( e ) => {
		const b = e.target.closest( '[data-q-chat]' );
		if ( ! b ) {
			return;
		}
		e.preventDefault();
		openChat( b.dataset.qChat );
		if ( window.innerWidth <= 720 ) {
			openPanel( false );
		}
	} );

	// Chats left open on the last page come back (minimized ones stay minimized).
	try {
		( JSON.parse( localStorage.getItem( KEY ) || '[]' ) || [] ).slice( -maxWins() ).forEach( ( [ id, min ] ) => openChat( id, !! min, false ) );
	} catch ( e ) {}

	// The link in an email about a private message opens that chat.
	const linked = location.hash.match( /^#chat-(\d+)$/ );
	if ( linked ) {
		history.replaceState( null, '', location.pathname + location.search );
		openChat( linked[ 1 ] );
	}

	// Polling: open chats often, the unread count less often; nothing while the tab is hidden.
	let tick = 0;
	setInterval( () => {
		if ( document.hidden ) {
			return;
		}
		tick++;
		wins.forEach( ( w, id ) => {
			if ( ! w.min ) {
				fetchThread( id );
			}
		} );
		if ( 0 === tick % 4 ) {
			loadList();
		}
	}, 4000 );
}() );

/* 0.45.0: Follow button on profiles (works without JavaScript too). */
( function () {
	document.querySelectorAll( '[data-q-follow]' ).forEach( ( form ) => {
		form.addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			const btn  = form.querySelector( 'button' );
			const data = new FormData( form );
			data.set( 'action', 'quest_follow' );
			btn.disabled = true;
			fetch( document.querySelector( '[data-q-msgr]' )?.dataset.ajax || '/wp-admin/admin-ajax.php', { method: 'POST', body: data, credentials: 'same-origin' } )
				.then( ( r ) => r.json() )
				.then( ( r ) => {
					btn.disabled = false;
					if ( ! r.success ) {
						return;
					}
					const on = r.data.following;
					form.querySelector( '[name=follow]' ).value = on ? '' : '1';
					btn.textContent = on ? btn.dataset.on : btn.dataset.off;
					btn.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
					btn.classList.toggle( 'q-btn--ghost', on );
					btn.classList.toggle( 'q-btn--amber', ! on );
					let msg = form.parentElement.querySelector( '[data-q-chat]' );
					if ( on && ! msg ) {
						msg = document.createElement( 'button' );
						msg.type = 'button';
						msg.className = 'q-btn q-btn--ghost';
						msg.dataset.qChat = form.querySelector( '[name=user]' ).value;
						msg.textContent = form.dataset.msg || 'Message';
						form.after( msg );
					}
				} )
				.catch( () => { btn.disabled = false; form.submit(); } );
		} );
	} );
}() );

/* Showcase page: filter dropdowns, the All filters panel, quick toggles, image carousels and the tile row. */
( function () {
	const sc = document.querySelector( '[data-q-sc]' );
	if ( ! sc ) {
		return;
	}
	const drops = Array.from( sc.querySelectorAll( '[data-q-sc-drop]' ) );
	// One dropdown open at a time; a click outside or Escape closes it.
	drops.forEach( ( d ) => d.addEventListener( 'toggle', () => {
		if ( d.open ) {
			drops.forEach( ( o ) => { if ( o !== d ) { o.open = false; } } );
		}
	} ) );
	document.addEventListener( 'click', ( e ) => {
		drops.forEach( ( d ) => { if ( d.open && ! d.contains( e.target ) ) { d.open = false; } } );
	} );
	document.addEventListener( 'keydown', ( e ) => {
		if ( 'Escape' !== e.key ) {
			return;
		}
		drops.forEach( ( d ) => {
			if ( d.open ) {
				d.open = false;
				d.querySelector( 'summary' ).focus();
			}
		} );
	} );

	// Typing a custom budget picks "Custom".
	sc.querySelectorAll( '[data-q-sc-custom]' ).forEach( ( input ) => input.addEventListener( 'input', () => {
		const radio = input.closest( 'fieldset' ).querySelector( 'input[name="budget"][value="custom"]' );
		if ( radio ) {
			radio.checked = true;
		}
	} ) );

	// Quick toggles apply at once.
	sc.querySelectorAll( '[data-q-sc-auto]' ).forEach( ( box ) => box.addEventListener( 'change', () => box.form.submit() ) );

	// "Clear all": in a dropdown it clears that dropdown and applies; in the panel it only clears.
	sc.querySelectorAll( '[data-q-sc-clear]' ).forEach( ( btn ) => btn.addEventListener( 'click', () => {
		const scope = btn.closest( '.q-sc__panel' ) || btn.closest( 'form' );
		scope.querySelectorAll( 'input' ).forEach( ( input ) => {
			if ( 'checkbox' === input.type ) {
				input.checked = false;
			} else if ( 'radio' === input.type ) {
				input.checked = '' === input.value;
			} else if ( 'search' === input.type ) {
				input.value = '';
			}
		} );
		if ( btn.closest( '.q-sc__panel' ) ) {
			btn.form.submit();
		}
	} ) );

	// All filters: a side panel.
	const all = document.getElementById( 'q-sc-all' );
	const allBtn = sc.querySelector( '[data-q-sc-all]' );
	if ( all && allBtn && 'function' === typeof all.showModal ) {
		allBtn.addEventListener( 'click', () => all.showModal() );
		all.querySelectorAll( '[data-q-sc-close]' ).forEach( ( x ) => x.addEventListener( 'click', () => all.close() ) );
		all.addEventListener( 'click', ( e ) => { if ( e.target === all ) { all.close(); } } );
		all.addEventListener( 'close', () => allBtn.focus() );
	}

	// Card carousels: arrows move one image, dots follow the scroll.
	sc.querySelectorAll( '[data-q-carousel]' ).forEach( ( box ) => {
		const track = box.querySelector( '.q-sccard__track' );
		const dots = Array.from( box.querySelectorAll( '.q-sccard__dots i' ) );
		const rtl = 'rtl' === getComputedStyle( track ).direction;
		const index = () => Math.round( Math.abs( track.scrollLeft ) / Math.max( 1, track.clientWidth ) );
		const paint = () => {
			const i = index();
			dots.forEach( ( d, n ) => d.classList.toggle( 'is-on', n === i ) );
			box.querySelectorAll( '[data-step]' ).forEach( ( b ) => {
				const step = parseInt( b.dataset.step, 10 );
				b.hidden = ( step < 0 && 0 === i ) || ( step > 0 && i >= track.children.length - 1 );
			} );
		};
		box.querySelectorAll( '[data-step]' ).forEach( ( b ) => b.addEventListener( 'click', ( e ) => {
			e.preventDefault();
			track.scrollBy( { left: parseInt( b.dataset.step, 10 ) * track.clientWidth * ( rtl ? -1 : 1 ), behavior: 'smooth' } );
		} ) );
		track.addEventListener( 'scroll', () => window.requestAnimationFrame( paint ), { passive: true } );
		paint();
	} );
}() );

/* Rows that scroll sideways (Showcase tiles, Solo quest picker): arrows show when the row is wider than the page. */
( function () {
	document.querySelectorAll( '[data-q-sc-scroller]' ).forEach( ( wrap ) => {
		const row = wrap.querySelector( 'ul' );
		const prev = wrap.querySelector( '[data-dir="-1"]' );
		const next = wrap.querySelector( '[data-dir="1"]' );
		const rtl = 'rtl' === getComputedStyle( row ).direction;
		const paint = () => {
			const x = Math.abs( row.scrollLeft );
			prev.hidden = x < 4;
			next.hidden = x + row.clientWidth >= row.scrollWidth - 4;
		};
		[ prev, next ].forEach( ( b ) => b.addEventListener( 'click', () => {
			row.scrollBy( { left: parseInt( b.dataset.dir, 10 ) * row.clientWidth * 0.8 * ( rtl ? -1 : 1 ), behavior: 'smooth' } );
		} ) );
		row.addEventListener( 'scroll', () => window.requestAnimationFrame( paint ), { passive: true } );
		window.addEventListener( 'resize', paint );
		paint();
	} );
}() );

/* New service: picking a Solo quest reloads the form, so ask first when something was typed. */
( function () {
	const form = document.querySelector( '.q-svcform__form' );
	const row = document.querySelector( '.q-solopick__row' );
	if ( ! form || ! row ) {
		return;
	}
	const on = row.querySelector( '[aria-current]' );
	if ( on ) { // Keep the picked one in sight.
		const li = on.closest( 'li' );
		row.scrollLeft = li.offsetLeft - row.offsetLeft;
	}
	let typed = !! document.querySelector( '.q-svcform .q-alert' ); // Back with an error: the form holds what was typed.
	form.addEventListener( 'input', () => { typed = true; } );
	document.querySelectorAll( '[data-q-pick]' ).forEach( ( a ) => a.addEventListener( 'click', ( e ) => {
		if ( typed && ! window.confirm( row.dataset.confirmText ) ) {
			e.preventDefault();
		}
	} ) );
}() );

/* Service page: gallery thumbnails and the package tabs. */
( function () {
	document.querySelectorAll( '[data-q-svc-gallery]' ).forEach( ( g ) => {
		const slides = Array.from( g.querySelectorAll( '.q-svc__slide' ) );
		const thumbs = Array.from( g.querySelectorAll( '.q-svc__thumb' ) );
		thumbs.forEach( ( t ) => t.addEventListener( 'click', () => {
			const i = parseInt( t.dataset.i, 10 );
			slides.forEach( ( s, n ) => {
				s.hidden = n !== i;
				const v = s.querySelector( 'video' );
				if ( v && n !== i ) {
					v.pause();
				}
			} );
			thumbs.forEach( ( o ) => o.setAttribute( 'aria-pressed', String( o === t ) ) );
		} ) );
	} );
	document.querySelectorAll( '[data-q-svc-tabs]' ).forEach( ( list ) => {
		const tabs = Array.from( list.querySelectorAll( '[role="tab"]' ) );
		const pick = ( tab, focus ) => {
			tabs.forEach( ( t ) => {
				const on = t === tab;
				t.setAttribute( 'aria-selected', String( on ) );
				t.tabIndex = on ? 0 : -1;
				document.getElementById( t.getAttribute( 'aria-controls' ) ).hidden = ! on;
			} );
			if ( focus ) {
				tab.focus();
			}
		};
		tabs.forEach( ( t, i ) => {
			t.addEventListener( 'click', () => pick( t, false ) );
			t.addEventListener( 'keydown', ( e ) => {
				const rtl = 'rtl' === document.dir;
				const step = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1, Home: -i, End: tabs.length - 1 - i }[ e.key ];
				if ( undefined !== step ) {
					e.preventDefault();
					pick( tabs[ ( i + step + tabs.length ) % tabs.length ], true );
				}
			} );
		} );
	} );
}() );

/* 0.48.0: tutorial pop-up. The "?" button in the top bar (and "Take the tour" on Home) opens it;
   it also opens by itself once after the first sign-in, and the server remembers that it was shown. */
( function () {
	const box = document.querySelector( '[data-q-tutorial]' );
	if ( ! box || 'function' !== typeof box.showModal ) {
		return;
	}
	const steps = Array.from( box.querySelectorAll( '[data-q-tut-step]' ) );
	const dots  = Array.from( box.querySelectorAll( '[data-q-tut-go]' ) );
	const prev  = box.querySelector( '[data-q-tut-prev]' );
	const next  = box.querySelector( '[data-q-tut-next]' );
	const sound = ( name ) => window.QuestSound && window.QuestSound[ name ] && window.QuestSound[ name ]();
	let at = 0;
	let opener = null;

	const go = ( i ) => {
		at = Math.max( 0, Math.min( steps.length - 1, i ) );
		steps.forEach( ( s, n ) => { s.hidden = n !== at; } );
		dots.forEach( ( d, n ) => ( n === at ? d.setAttribute( 'aria-current', 'step' ) : d.removeAttribute( 'aria-current' ) ) );
		box.setAttribute( 'aria-labelledby', 'q-tut-title-' + at );
		prev.hidden = at === 0;
		next.textContent = at === steps.length - 1 ? next.dataset.done : next.dataset.next;
	};
	const open = ( from ) => {
		opener = from || document.activeElement;
		go( 0 );
		box.showModal();
		next.focus();
		sound( 'whoosh' );
	};

	next.addEventListener( 'click', () => {
		if ( at === steps.length - 1 ) {
			box.close();
			sound( 'chime' );
			// 0.58.0: finishing the tour is a coin "first step" (paid once, server side).
			const done = new FormData();
			done.append( 'action', 'quest_tutorial_done' );
			done.append( 'nonce', box.dataset.nonce || '' );
			fetch( box.dataset.ajax, { method: 'POST', body: done, credentials: 'same-origin' } ).catch( () => {} );
		} else {
			go( at + 1 );
			sound( 'blip' );
		}
	} );
	prev.addEventListener( 'click', () => { go( at - 1 ); sound( 'blip' ); } );
	dots.forEach( ( d ) => d.addEventListener( 'click', () => { go( parseInt( d.dataset.qTutGo, 10 ) ); sound( 'blip' ); } ) );
	box.querySelectorAll( '[data-q-tut-close]' ).forEach( ( x ) => x.addEventListener( 'click', () => box.close() ) );
	box.addEventListener( 'click', ( e ) => { if ( e.target === box ) { box.close(); } } );
	box.addEventListener( 'keydown', ( e ) => {
		const rtl = document.documentElement.dir === 'rtl';
		if ( e.key === ( rtl ? 'ArrowLeft' : 'ArrowRight' ) ) {
			e.preventDefault();
			go( at + 1 );
		} else if ( e.key === ( rtl ? 'ArrowRight' : 'ArrowLeft' ) ) {
			e.preventDefault();
			go( at - 1 );
		}
	} );
	box.addEventListener( 'close', () => {
		if ( opener && document.contains( opener ) && 'function' === typeof opener.focus ) {
			opener.focus();
		}
	} );
	document.querySelectorAll( '[data-q-tutorial-open]' ).forEach( ( b ) => b.addEventListener( 'click', () => open( b ) ) );

	// First visit after signing up: open once, and tell the server so it never pops up again.
	if ( box.hasAttribute( 'data-q-tutorial-auto' ) ) {
		const body = new FormData();
		body.append( 'action', 'quest_tutorial_seen' );
		body.append( 'nonce', box.dataset.nonce );
		fetch( box.dataset.ajax, { method: 'POST', body, credentials: 'same-origin' } ).catch( () => {} );
		window.setTimeout( () => open( null ), 700 );
	}
}() );

/* 0.51.0: notifications. The bell in the top bar (0.52.0) opens a drop-down panel (Quest_Notify::render()).
   The unread count is polled every 30 s; opening an alert goes through /notifications/?go=ID, which marks it read. */
( function () {
	const panel  = document.querySelector( '[data-q-notif]' );
	const toggle = document.querySelector( '[data-q-notif-toggle]' );
	if ( ! panel || ! toggle ) {
		return;
	}
	const t     = panel.dataset;
	const list  = panel.querySelector( '[data-q-notif-list]' );
	const badge = document.querySelector( '[data-q-notif-unread]' );
	const all   = panel.querySelector( '[data-q-notif-readall]' );
	const post = ( action, data = {} ) => {
		const body = new FormData();
		body.append( 'action', 'quest_notif_' + action );
		body.append( 'nonce', t.nonce );
		Object.keys( data ).forEach( ( k ) => body.append( k, data[ k ] ) );
		return fetch( t.ajax, { method: 'POST', body, credentials: 'same-origin' } ).then( ( r ) => r.json() );
	};
	const el = ( tag, cls, text ) => {
		const n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( text !== undefined ) {
			n.textContent = text;
		}
		return n;
	};
	let last = Number( badge && ! badge.hidden ? parseInt( badge.textContent, 10 ) || 0 : 0 );
	const setUnread = ( n ) => {
		if ( badge ) {
			badge.hidden = ! n;
			badge.textContent = n > 99 ? '99+' : String( n );
		}
		if ( n > last && window.QuestSound && window.QuestSound.blip ) {
			try {
				window.QuestSound.blip(); // a new alert came in (muted when sounds are off)
			} catch ( e ) {}
		}
		last = n;
		all.hidden = ! n;
	};
	const render = ( items ) => {
		list.replaceChildren();
		if ( ! items.length ) {
			list.append( el( 'li', 'q-msgr__empty', t.tEmpty ) );
			return;
		}
		items.forEach( ( n ) => {
			const li = el( 'li' );
			const a  = el( 'a', 'q-notif__item' + ( n.unread ? ' is-unread' : '' ) );
			a.href = n.url;
			const pic = el( 'span', 'q-msgr__pic' );
			pic.style.setProperty( '--s', '40px' );
			if ( n.avatar ) {
				const i = el( 'img' );
				i.src = n.avatar;
				i.alt = '';
				i.width = 40;
				i.height = 40;
				pic.append( i );
			} else {
				pic.textContent = n.initial || 'Q';
			}
			const txt  = el( 'span', 'q-notif__text' );
			const when = el( 'time', 'q-notif__ago', n.ago );
			when.title = n.date;
			txt.append( el( 'span', '', n.text ), when );
			a.append( pic, txt );
			if ( n.unread ) {
				a.append( el( 'span', 'q-notif__dot' ) );
			}
			li.append( a );
			list.append( li );
		} );
	};
	const load = () => post( 'list' ).then( ( r ) => {
		if ( ! r.success ) {
			throw new Error();
		}
		setUnread( r.data.unread );
		render( r.data.items );
	} ).catch( () => {
		list.replaceChildren( el( 'li', 'q-msgr__empty', t.tFail ) );
	} );
	const open = ( on ) => {
		panel.hidden = ! on;
		toggle.setAttribute( 'aria-expanded', on ? 'true' : 'false' );
		if ( on ) {
			const head = document.querySelector( '.q-header' );
			if ( head ) { // Drop down right under the top bar, however tall it is (it wraps on phones).
				panel.style.setProperty( '--q-notif-top', Math.max( 0, head.getBoundingClientRect().bottom ) + 6 + 'px' );
			}
			document.dispatchEvent( new CustomEvent( 'q:panel', { detail: 'notif' } ) );
			load();
			panel.querySelector( '[data-q-notif-close]' ).focus();
		} else if ( panel.contains( document.activeElement ) ) {
			toggle.focus();
		}
	};
	document.addEventListener( 'q:panel', ( e ) => {
		if ( 'notif' !== e.detail && ! panel.hidden ) {
			open( false );
		}
	} );
	toggle.addEventListener( 'click', () => open( panel.hidden ) );
	document.addEventListener( 'click', ( e ) => { // a drop-down: a click anywhere else closes it
		if ( ! panel.hidden && ! panel.contains( e.target ) && ! toggle.contains( e.target ) ) {
			open( false );
		}
	} );
	panel.querySelector( '[data-q-notif-close]' ).addEventListener( 'click', () => open( false ) );
	panel.addEventListener( 'keydown', ( e ) => {
		if ( 'Escape' === e.key ) {
			open( false );
		}
	} );
	all.hidden = ! last;
	all.addEventListener( 'click', () => {
		post( 'read' ).then( ( r ) => {
			if ( r.success ) {
				setUnread( 0 );
				list.querySelectorAll( '.is-unread' ).forEach( ( a ) => a.classList.remove( 'is-unread' ) );
				list.querySelectorAll( '.q-notif__dot' ).forEach( ( d ) => d.remove() );
			}
		} ).catch( () => {} );
	} );
	const poll = () => {
		if ( document.hidden ) {
			return;
		}
		( panel.hidden ? post( 'list', { count: 1 } ).then( ( r ) => r.success && setUnread( r.data.unread ) ) : load() ).catch( () => {} );
	};
	setInterval( poll, 30000 );
	document.addEventListener( 'visibilitychange', poll );
}() );

/* 0.56.0: a click (or tap) on the page outside the open side panel closes it: Messages, Co-pilot and the Alerts bell.
   Each panel already closes on a 'q:panel' event that isn't its own, so this sends one named 'outside'.
   pointerdown runs before any click, so a button that opens something still works after the close. */
( function () {
	const keep = [
		'[data-q-msgr]', // the Messages panel and the chat windows docked at the bottom
		'[data-q-cop]', // the Co-pilot panel
		'[data-q-notif]', // the Alerts drop-down
		'[data-q-msgr-toggle]',
		'[data-q-notif-toggle]',
		'a[href="#q-copilot-panel"]',
		'dialog',
	].join( ',' );
	const isOpen = () => document.querySelector( '.q-msgr__panel:not([hidden]), .q-cop__panel:not([hidden]), [data-q-notif]:not([hidden])' );
	document.addEventListener( 'pointerdown', ( e ) => {
		if ( e.button > 0 || ! isOpen() ) {
			return;
		}
		if ( e.clientX >= document.documentElement.clientWidth ) {
			return; // the page scroll bar
		}
		const t = e.target;
		if ( ! ( t instanceof Element ) || t.closest( keep ) ) {
			return;
		}
		document.dispatchEvent( new CustomEvent( 'q:panel', { detail: 'outside' } ) );
	} );
}() );

/* 0.58.0: coin counter in the top bar. Its missions box closes on Escape or a click outside;
   "+N coins" notes slide in for a few seconds after a reward. */
( function () {
	const menu = document.querySelector( '[data-q-coinmenu]' );
	if ( menu ) {
		document.addEventListener( 'pointerdown', ( e ) => {
			if ( menu.open && ! menu.contains( e.target ) ) {
				menu.open = false;
			}
		} );
		menu.addEventListener( 'keydown', ( e ) => {
			if ( 'Escape' === e.key && menu.open ) {
				menu.open = false;
				menu.querySelector( 'summary' ).focus();
			}
		} );
	}
	const toasts = document.querySelector( '[data-q-cointoasts]' );
	if ( toasts ) {
		if ( window.QuestSound && window.QuestSound.chime ) {
			window.setTimeout( () => window.QuestSound.chime(), 400 );
		}
		window.setTimeout( () => toasts.classList.add( 'is-gone' ), 6000 );
		window.setTimeout( () => toasts.remove(), 6800 );
	}
}() );

/* 0.59.0: "Copy" buttons (invite link) and the boost start time: picking a time picks "Later". */
( function () {
	document.addEventListener( 'click', ( e ) => {
		const btn = e.target.closest( '[data-q-copy]' );
		if ( ! btn ) {
			return;
		}
		const field = document.getElementById( btn.dataset.qCopy );
		if ( ! field ) {
			return;
		}
		const done = () => {
			const was = btn.textContent;
			btn.textContent = btn.dataset.qCopied || was;
			window.setTimeout( () => { btn.textContent = was; }, 1600 );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( field.value ).then( done, () => { field.select(); } );
		} else {
			field.select();
			try { document.execCommand( 'copy' ); done(); } catch ( err ) { /* the text stays selected for Ctrl+C */ }
		}
	} );
	document.addEventListener( 'input', ( e ) => {
		if ( e.target.matches( '[data-q-boost-at]' ) ) {
			const later = e.target.form && e.target.form.querySelector( 'input[name="when"][value="later"]' );
			if ( later ) {
				later.checked = true;
			}
		}
	} );
}() );

/* 0.61.0: the Report pop-up, opened from any flag button ([data-q-report="post|comment|service|profile|message"]). */
( function () {
	const box = document.getElementById( 'q-reportbox' );
	if ( ! box || 'function' !== typeof box.showModal ) {
		return;
	}
	const form  = box.querySelector( '[data-q-report-form]' );
	const title = box.querySelector( '#q-reportbox-title' );
	const err   = box.querySelector( '[data-q-report-err]' );
	const done  = box.querySelector( '[data-q-report-done]' );
	const send  = form.querySelector( '[type=submit]' );
	let what    = null;

	const fail = ( text ) => {
		err.textContent = text || box.dataset.tFail;
		err.hidden = false;
	};
	document.addEventListener( 'click', ( e ) => {
		const b = e.target.closest( '[data-q-report]' );
		if ( ! b ) {
			return;
		}
		e.preventDefault();
		what = { kind: b.dataset.qReport, object: b.dataset.id };
		form.reset();
		form.hidden = false;
		done.hidden = true;
		err.hidden = true;
		title.textContent = title.dataset[ what.kind ] || '';
		box.querySelector( '[data-for="message"]' ).hidden = 'message' !== what.kind;
		box.showModal();
		form.querySelector( 'input[type=radio]' ).focus();
	} );
	// "Something else" needs a few words.
	form.addEventListener( 'change', () => {
		form.elements.details.required = 'other' === form.elements.reason.value;
	} );
	form.addEventListener( 'submit', ( e ) => {
		e.preventDefault();
		if ( send.disabled ) {
			return;
		}
		const data = new FormData( form );
		data.append( 'action', 'quest_report' );
		data.append( 'nonce', box.dataset.nonce );
		data.append( 'kind', what.kind );
		data.append( 'object', what.object );
		send.disabled = true;
		err.hidden = true;
		fetch( box.dataset.ajax, { method: 'POST', body: data, credentials: 'same-origin' } ).then( ( r ) => r.json() ).then( ( r ) => {
			if ( ! r.success ) {
				fail( r.data && r.data.message );
				return;
			}
			form.hidden = true;
			done.hidden = false;
			done.focus();
		} ).catch( () => fail() ).finally( () => {
			send.disabled = false;
		} );
	} );
	box.querySelectorAll( '[data-q-close]' ).forEach( ( x ) => x.addEventListener( 'click', () => box.close() ) );
	box.addEventListener( 'click', ( e ) => {
		if ( e.target === box ) {
			box.close();
		}
	} );
}() );

/* 0.69.0: the bug button in the top bar ([data-q-bug-open]) and its pop-up. */
( function () {
	const box = document.getElementById( 'q-bugbox' );
	if ( ! box || 'function' !== typeof box.showModal ) {
		return;
	}
	const form = box.querySelector( '[data-q-bug-form]' );
	const err  = box.querySelector( '[data-q-bug-err]' );
	const done = box.querySelector( '[data-q-bug-done]' );
	const send = form.querySelector( '[type=submit]' );

	const fail = ( text ) => {
		err.textContent = text || box.dataset.tFail;
		err.hidden = false;
	};
	document.querySelectorAll( '[data-q-bug-open]' ).forEach( ( b ) => b.addEventListener( 'click', () => {
		form.hidden = false; // Words typed but not sent yet are still there.
		done.hidden = true;
		err.hidden = true;
		box.showModal();
		form.elements.body.focus();
	} ) );
	form.addEventListener( 'submit', ( e ) => {
		e.preventDefault();
		if ( send.disabled ) {
			return;
		}
		const data = new FormData( form );
		data.append( 'action', 'quest_bug' );
		data.append( 'nonce', box.dataset.nonce );
		data.append( 'page', location.pathname );
		data.append( 'screen', window.innerWidth + 'x' + window.innerHeight );
		send.disabled = true;
		err.hidden = true;
		fetch( box.dataset.ajax, { method: 'POST', body: data, credentials: 'same-origin' } ).then( ( r ) => r.json() ).then( ( r ) => {
			if ( ! r.success ) {
				fail( r.data && r.data.message );
				return;
			}
			form.reset();
			form.hidden = true;
			done.hidden = false;
			done.focus();
		} ).catch( () => fail() ).finally( () => {
			send.disabled = false;
		} );
	} );
	box.querySelectorAll( '[data-q-close]' ).forEach( ( x ) => x.addEventListener( 'click', () => box.close() ) );
	box.addEventListener( 'click', ( e ) => {
		if ( e.target === box ) {
			box.close();
		}
	} );
}() );

/* 0.71.0: copy a text. navigator.clipboard only exists on https, so other addresses use the older way. */
window.QuestCopy = ( text ) => {
	if ( navigator.clipboard ) {
		return navigator.clipboard.writeText( text );
	}
	const el = document.createElement( 'textarea' );
	el.value = text;
	el.style.cssText = 'position:fixed;opacity:0';
	( document.querySelector( 'dialog[open]' ) || document.body ).appendChild( el ); // Outside an open dialog nothing can be selected.
	const back = document.activeElement;
	el.select();
	const ok = document.execCommand( 'copy' );
	el.remove();
	back.focus();
	return ok ? Promise.resolve() : Promise.reject();
};

/* 0.71.0: the Share pop-up: on the member's own feed, or the link. fx.js opens it from a post's Share button. */
( function () {
	const box = document.getElementById( 'q-sharebox' );
	if ( ! box || 'function' !== typeof box.showModal ) {
		return;
	}
	const $    = ( name ) => box.querySelector( '[data-q-share-' + name + ']' );
	const form = $( 'form' );
	const err  = $( 'err' );
	const done = $( 'done' );
	const copy = $( 'copy' );
	const more = $( 'more' );
	const send = form.querySelector( '[type=submit]' );
	const copyText = copy.textContent;
	let from = null; // The button that opened it.

	const link = () => new URL( from.dataset.url, location.href ).href;
	const fail = ( text ) => {
		err.textContent = text || box.dataset.tFail;
		err.hidden = false;
	};
	const finish = ( isNew, url ) => {
		form.hidden = true;
		done.hidden = false;
		$( 'new' ).hidden = ! isNew;
		$( 'old' ).hidden = isNew;
		$( 'see' ).hidden = ! url;
		$( 'see' ).href = url || '#';
	};
	window.QuestShare = ( btn ) => {
		if ( from !== btn ) {
			form.reset(); // Words typed for the same post but not sent yet are still there.
		}
		from = btn;
		form.hidden = false;
		done.hidden = true;
		err.hidden = true;
		copy.textContent = copyText;
		more.hidden = ! navigator.share;
		$( 'by' ).textContent = btn.dataset.by;
		if ( btn.hasAttribute( 'data-shared' ) ) {
			finish( false, btn.dataset.shared );
		}
		box.showModal();
		if ( ! form.hidden ) {
			form.elements.text.focus();
		}
	};
	form.addEventListener( 'submit', ( e ) => {
		e.preventDefault();
		if ( send.disabled ) {
			return;
		}
		const btn = from;
		const body = new URLSearchParams( { action: 'quest_share', nonce: box.dataset.nonce, post_id: btn.dataset.id, text: form.elements.text.value } );
		send.disabled = true;
		err.hidden = true;
		fetch( box.dataset.ajax, { method: 'POST', body, credentials: 'same-origin' } ).then( ( r ) => r.json() ).then( ( r ) => {
			if ( ! r.success ) {
				if ( from === btn ) {
					fail( r.data && r.data.message );
				}
				return;
			}
			// The same post can be on the page more than once.
			document.querySelectorAll( '[data-q-react="share"][data-id="' + r.data.id + '"]' ).forEach( ( b ) => {
				b.dataset.shared = r.data.url;
				const n = b.querySelector( '[data-n-share]' );
				n.textContent = r.data.count;
				n.hidden = false;
			} );
			if ( from === btn ) {
				form.reset();
				finish( true, r.data.url );
				done.focus();
			}
		} ).catch( () => fail() ).finally( () => {
			send.disabled = false;
		} );
	} );
	$( 'see' ).addEventListener( 'click', ( e ) => {
		const to = new URL( e.currentTarget.href );
		if ( to.pathname === location.pathname && to.search === location.search ) { // Already on that page: load it again so the new post is there.
			e.preventDefault();
			location.hash = to.hash;
			location.reload();
		}
	} );
	copy.addEventListener( 'click', () => {
		window.QuestCopy( link() ).then( () => {
			copy.textContent = box.dataset.tCopied;
		} ).catch( () => fail( link() ) ); // Shown, so it can still be copied by hand.
	} );
	more.addEventListener( 'click', () => {
		navigator.share( { title: from.dataset.title, url: link() } ).catch( () => {} );
	} );
	box.querySelectorAll( '[data-q-close]' ).forEach( ( x ) => x.addEventListener( 'click', () => box.close() ) );
	box.addEventListener( 'click', ( e ) => {
		if ( e.target === box ) {
			box.close();
		}
	} );
}() );

/* 0.64.0: a new member who hasn't confirmed their email. The server refuses what has to wait; here it isn't
   even sent, so nothing typed is lost, and the bar with "Send it again" comes to the bottom of the screen. */
( function () {
	const bar = document.querySelector( '[data-q-confirm]' );
	if ( ! bar ) {
		return;
	}
	const allowed = JSON.parse( bar.dataset.allowed );
	const title   = bar.querySelector( '[data-q-confirm-title]' );
	const ask     = ( e ) => {
		e.preventDefault();
		e.stopImmediatePropagation();
		document.querySelectorAll( 'dialog[open]' ).forEach( ( d ) => d.close() ); // A dialog would cover the bar.
		title.firstElementChild.textContent = bar.dataset.ask;
		bar.classList.add( 'is-asked' );
		title.focus( { preventScroll: true } );
	};
	document.addEventListener( 'submit', ( e ) => {
		const action = e.target.querySelector( '[name="quest_action"]' );
		const waits  = action ? ! allowed.includes( action.value ) : e.target.matches( '[data-q-follow]' ) || e.target.querySelector( '[name="quest_coins_form"]' );
		if ( waits ) {
			ask( e );
		}
	}, true );
	document.addEventListener( 'click', ( e ) => {
		if ( e.target.closest( '[data-q-react="like"], [data-q-react="save"]' ) ) {
			ask( e );
		}
	}, true );
}() );
