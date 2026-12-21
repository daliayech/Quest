/**
 * Quest AI co-pilot: the rail panel, "Write with AI" on text boxes, and Edit profile > Co-pilot.
 * Talks to admin-ajax.php (quest_copilot_*). The AI's replies are rendered as DOM nodes, never innerHTML.
 */
( () => {
	const root = document.querySelector( '[data-q-cop]' );
	if ( ! root ) {
		return;
	}
	const d = root.dataset;
	const fmt = ( s, v ) => s.replace( /%[ds]/, v );

	const post = async ( action, data ) => {
		const body = new FormData();
		body.append( 'action', 'quest_copilot_' + action );
		body.append( 'nonce', d.nonce );
		Object.entries( data || {} ).forEach( ( [ k, v ] ) => body.append( k, v ) );
		let json = null;
		try {
			const res = await fetch( d.ajax, { method: 'POST', body, credentials: 'same-origin' } );
			json = await res.json();
		} catch ( e ) {
			return { ok: false, message: d.tFail };
		}
		if ( json && json.success ) {
			return { ok: true, data: json.data };
		}
		return { ok: false, message: ( json && json.data && json.data.message ) || d.tFail, data: json && json.data };
	};

	/* ---------- Light formatting: paragraphs, lists, **bold**, [links](url) ---------- */
	const inline = ( parent, text ) => {
		const re = /\*\*([^*]+)\*\*|\[([^\]]+)\]\(([^)\s]+)\)/g;
		let at = 0;
		let m;
		while ( ( m = re.exec( text ) ) ) {
			parent.append( text.slice( at, m.index ) );
			if ( m[ 1 ] ) {
				const b = document.createElement( 'strong' );
				b.textContent = m[ 1 ];
				parent.append( b );
			} else {
				let url = null;
				try {
					url = new URL( m[ 3 ], location.origin );
				} catch ( e ) {}
				if ( url && ( 'https:' === url.protocol || url.origin === location.origin ) ) {
					const a = document.createElement( 'a' );
					a.href = url.href;
					a.textContent = m[ 2 ];
					if ( url.origin !== location.origin ) {
						a.target = '_blank';
						a.rel = 'noopener nofollow';
					}
					parent.append( a );
				} else {
					parent.append( m[ 2 ] );
				}
			}
			at = re.lastIndex;
		}
		parent.append( text.slice( at ) );
	};
	const render = ( el, text ) => {
		el.textContent = '';
		String( text ).replace( /\r/g, '' ).split( /\n{2,}/ ).forEach( ( block ) => {
			const lines = block.split( '\n' ).filter( ( l ) => l.trim() );
			if ( ! lines.length ) {
				return;
			}
			const bullet = lines.every( ( l ) => /^\s*[-*•]\s+/.test( l ) );
			const number = lines.every( ( l ) => /^\s*\d+[.)]\s+/.test( l ) );
			if ( bullet || number ) {
				const list = document.createElement( number ? 'ol' : 'ul' );
				lines.forEach( ( l ) => {
					const li = document.createElement( 'li' );
					inline( li, l.replace( /^\s*([-*•]|\d+[.)])\s+/, '' ) );
					list.append( li );
				} );
				el.append( list );
				return;
			}
			const p = document.createElement( 'p' );
			lines.forEach( ( l, i ) => {
				if ( i ) {
					p.append( document.createElement( 'br' ) );
				}
				inline( p, l.replace( /^#+\s*/, '' ) );
			} );
			el.append( p );
		} );
	};

	/* ---------- Status line ---------- */
	let status = {};
	try {
		status = JSON.parse( d.status || '{}' );
	} catch ( e ) {}
	const statusEl = root.querySelector( '[data-q-cop-status]' );
	const showStatus = ( s ) => {
		if ( s ) {
			status = s;
		}
		if ( ! statusEl ) {
			return;
		}
		const nokey = ! status.own && status.off;
		statusEl.textContent = status.own ? fmt( d.tOwn, status.engine ) : ( nokey ? d.tNokey : fmt( d.tLeft, status.left ) );
		statusEl.classList.toggle( 'is-low', nokey || ( ! status.own && status.left <= 5 ) );
	};
	showStatus();

	/* ---------- Panel ---------- */
	const panel = root.querySelector( '#q-copilot-panel' );
	const log = root.querySelector( '[data-q-cop-log]' );
	const hello = root.querySelector( '[data-q-cop-hello]' );
	const form = root.querySelector( '[data-q-cop-form]' );
	const input = root.querySelector( '[data-q-cop-input]' );
	const toggles = () => document.querySelectorAll( 'a[href="#q-copilot-panel"]' );
	let loaded = false;
	let busy = false;

	const bubble = ( role, text ) => {
		const el = document.createElement( 'div' );
		el.className = 'q-cop__msg q-cop__msg--' + role;
		if ( 'ai' === role ) {
			render( el, text );
			const copy = document.createElement( 'button' );
			copy.type = 'button';
			copy.className = 'q-cop__copy';
			copy.textContent = d.tCopy;
			copy.addEventListener( 'click', () => {
				navigator.clipboard.writeText( text ).then( () => {
					copy.textContent = d.tCopied;
					setTimeout( () => ( copy.textContent = d.tCopy ), 1500 );
				} );
			} );
			el.append( copy );
		} else {
			el.textContent = text;
		}
		hello.hidden = true;
		log.append( el );
		log.scrollTop = log.scrollHeight;
		return el;
	};

	const open = ( on ) => {
		panel.hidden = ! on;
		toggles().forEach( ( t ) => {
			t.setAttribute( 'aria-expanded', on ? 'true' : 'false' );
			t.classList.toggle( 'is-on', on );
		} );
		if ( on ) {
			const head = document.querySelector( '.q-header' );
			if ( head ) { // The button is in the top bar: drop down right under it, however tall it is.
				panel.style.setProperty( '--q-cop-top', Math.max( 0, head.getBoundingClientRect().bottom ) + 6 + 'px' );
			}
			document.dispatchEvent( new CustomEvent( 'q:panel', { detail: 'copilot' } ) ); // Messages and Alerts close
			input.focus();
			if ( ! loaded ) {
				loaded = true;
				post( 'history' ).then( ( r ) => {
					if ( r.ok ) {
						r.data.lines.forEach( ( l ) => bubble( 'assistant' === l.role ? 'ai' : 'user', l.text ) );
						showStatus( r.data.status );
					}
				} );
			}
		} else if ( panel.contains( document.activeElement ) ) {
			const t = toggles()[ 0 ];
			if ( t ) {
				t.focus();
			}
		}
	};
	toggles().forEach( ( t ) => {
		t.setAttribute( 'aria-controls', 'q-copilot-panel' );
		t.setAttribute( 'aria-expanded', 'false' );
		t.addEventListener( 'click', ( e ) => {
			e.preventDefault();
			open( panel.hidden );
		} );
	} );
	document.addEventListener( 'q:panel', ( e ) => {
		if ( 'copilot' !== e.detail && ! panel.hidden ) {
			open( false );
		}
	} );
	// Older messenger code doesn't announce itself: close when its panel opens.
	document.querySelectorAll( '[data-q-msgr-toggle], [data-q-notif-toggle]' ).forEach( ( t ) => t.addEventListener( 'click', () => ! panel.hidden && open( false ) ) );
	root.querySelector( '[data-q-cop-close]' ).addEventListener( 'click', () => open( false ) );
	// It drops down from the top bar, so a click anywhere else closes it (like the bell).
	document.addEventListener( 'click', ( e ) => {
		if ( ! panel.hidden && ! panel.contains( e.target ) && ! [ ...toggles() ].some( ( t ) => t.contains( e.target ) ) && ! e.target.closest( '.q-dialog, dialog' ) ) {
			open( false );
		}
	} );
	panel.addEventListener( 'keydown', ( e ) => {
		if ( 'Escape' === e.key ) {
			open( false );
		}
	} );
	if ( '#q-copilot-panel' === location.hash || '#copilot-open' === location.hash ) {
		open( true );
	}

	const ctx = () => ( { ctx_type: d.ctxType, ctx_id: d.ctxId, ctx_title: document.title } );

	const send = async ( text ) => {
		text = text.trim();
		if ( ! text || busy ) {
			return;
		}
		if ( ! status.own && status.off ) { // no Quest AI and no key: point to the key form instead of sending
			const box = root.querySelector( '[data-q-cop-nokey]' );
			hello.hidden = false;
			box.hidden = false;
			box.querySelector( 'a' ).focus();
			return;
		}
		busy = true;
		bubble( 'user', text );
		const wait = document.createElement( 'div' );
		wait.className = 'q-cop__msg q-cop__msg--ai q-cop__msg--wait';
		wait.textContent = d.tThinking;
		log.append( wait );
		log.scrollTop = log.scrollHeight;
		const r = await post( 'send', Object.assign( { message: text, mode: 'chat' }, ctx() ) );
		wait.remove();
		busy = false;
		if ( r.ok ) {
			bubble( 'ai', r.data.text );
			showStatus( r.data.status );
		} else {
			const err = document.createElement( 'div' );
			err.className = 'q-cop__msg q-cop__msg--err';
			err.textContent = r.message;
			log.append( err );
			log.scrollTop = log.scrollHeight;
			if ( r.data && r.data.status ) {
				showStatus( r.data.status );
			}
		}
	};
	const grow = () => {
		input.style.height = 'auto';
		input.style.height = Math.min( input.scrollHeight, 160 ) + 'px';
	};
	input.addEventListener( 'input', grow );
	input.addEventListener( 'keydown', ( e ) => {
		if ( 'Enter' === e.key && ! e.shiftKey && ! e.isComposing ) {
			e.preventDefault();
			form.requestSubmit();
		}
	} );
	form.addEventListener( 'submit', ( e ) => {
		e.preventDefault();
		const text = input.value;
		input.value = '';
		grow();
		send( text );
	} );
	root.querySelectorAll( '[data-q-cop-starter]' ).forEach( ( b ) => b.addEventListener( 'click', () => send( b.textContent ) ) );
	root.querySelector( '[data-q-cop-clear]' ).addEventListener( 'click', async () => {
		if ( ! window.confirm( d.tClear ) ) {
			return;
		}
		const r = await post( 'clear' );
		if ( r.ok ) {
			log.querySelectorAll( '.q-cop__msg' ).forEach( ( m ) => m.remove() );
			hello.hidden = false;
		}
	} );

	/* ---------- Write with AI ---------- */
	const dialog = root.querySelector( '[data-q-cop-dialog]' );
	const wform = root.querySelector( '[data-q-cop-wform]' );
	const wask = root.querySelector( '[data-q-cop-wask]' );
	const wfor = root.querySelector( '[data-q-cop-wfor]' );
	const werr = root.querySelector( '[data-q-cop-werr]' );
	const wstatus = root.querySelector( '[data-q-cop-wstatus]' );
	const wgo = root.querySelector( '[data-q-cop-wgo]' );
	let target = null;

	const labelOf = ( ta ) => {
		const bits = [];
		const lab = ( ta.id && document.querySelector( 'label[for="' + CSS.escape( ta.id ) + '"]' ) ) || ta.closest( 'label' );
		const labText = lab && ( lab.querySelector( '.q-field__label' ) || lab );
		if ( labText && labText !== ta ) {
			bits.push( labText.textContent.replace( /\s+/g, ' ' ).trim().slice( 0, 120 ) );
		}
		const legend = ta.closest( 'fieldset' ) && ta.closest( 'fieldset' ).querySelector( 'legend' );
		if ( legend ) {
			bits.push( legend.textContent.trim().slice( 0, 80 ) );
		}
		if ( ta.getAttribute( 'aria-label' ) ) {
			bits.push( ta.getAttribute( 'aria-label' ) );
		}
		if ( ! bits.length && ta.placeholder ) {
			bits.push( ta.placeholder );
		}
		const box = ta.closest( 'section, .q-card, .q-panel, form, dialog' );
		const head = box && box.querySelector( 'h1, h2, h3' );
		if ( head ) {
			bits.push( 'in "' + head.textContent.replace( /\s+/g, ' ' ).trim().slice( 0, 80 ) + '"' );
		}
		bits.push( 'field name: ' + ( ta.name || 'text' ) );
		return [ ...new Set( bits ) ].join( ' · ' );
	};

	const fill = ( ta, text ) => {
		const before = ta.value;
		ta.value = text;
		ta.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		ta.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		const btn = ta.qCopBtn;
		if ( ! btn ) {
			return;
		}
		if ( btn.qNote ) {
			btn.qNote.remove();
		}
		const note = document.createElement( 'span' );
		note.className = 'q-cop-wnote';
		note.setAttribute( 'role', 'status' );
		note.textContent = d.tFilled;
		const undo = document.createElement( 'button' );
		undo.type = 'button';
		undo.textContent = d.tUndo;
		undo.addEventListener( 'click', () => {
			ta.value = before;
			ta.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			note.remove();
			ta.focus();
		} );
		note.append( undo );
		btn.after( note );
		btn.qNote = note;
		ta.focus();
	};

	const openWrite = ( ta ) => {
		target = ta;
		werr.hidden = true;
		const nokey = ! status.own && status.off;
		root.querySelector( '[data-q-cop-wnokey]' ).hidden = ! nokey;
		// Nothing to write with yet: show only the way to add a key.
		[ wgo, wask.closest( '.q-field' ), wform.querySelector( '.q-cop__quick' ) ].forEach( ( el ) => ( el.style.display = nokey ? 'none' : '' ) );
		wstatus.textContent = status.own ? fmt( d.tOwn, status.engine ) : ( nokey ? '' : fmt( d.tLeft, status.left ) );
		wfor.textContent = fmt( d.tFor, labelOf( ta ).split( ' · field name' )[ 0 ] );
		wask.value = '';
		wgo.disabled = false;
		dialog.showModal();
		( nokey ? root.querySelector( '[data-q-cop-wnokey] a' ) : wask ).focus();
	};
	const runWrite = async ( ask ) => {
		if ( ! target || ! ask.trim() ) {
			wask.focus();
			return;
		}
		werr.hidden = true;
		wgo.disabled = true;
		wgo.textContent = d.tThinking;
		const r = await post( 'send', Object.assign( { message: ask, mode: 'field', field_label: labelOf( target ), field_text: target.value }, ctx() ) );
		wgo.disabled = false;
		wgo.textContent = wgo.dataset.label || wgo.textContent;
		if ( r.ok ) {
			showStatus( r.data.status );
			dialog.close();
			fill( target, r.data.text );
		} else {
			werr.textContent = r.message;
			werr.hidden = false;
		}
	};
	if ( dialog ) {
		wgo.dataset.label = wgo.textContent;
		wform.addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			runWrite( wask.value );
		} );
		root.querySelector( '[data-q-cop-wcancel]' ).addEventListener( 'click', () => dialog.close() );
		root.querySelectorAll( '[data-q-cop-quick]' ).forEach( ( b ) => b.addEventListener( 'click', () => runWrite( b.dataset.qCopQuick ) ) );
	}

	const eligible = ( ta ) => ta instanceof HTMLTextAreaElement && ! ta.qCopBtn && ! ta.disabled && ! ta.readOnly && ! ta.hasAttribute( 'data-q-noai' ) && ! ta.closest( '[data-q-cop], .q-msgr, #wpadminbar' );
	const attach = ( ta ) => {
		if ( ! eligible( ta ) ) {
			return;
		}
		const btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'q-cop-wbtn';
		btn.innerHTML = '<span aria-hidden="true">✦</span> ';
		btn.append( d.tWrite );
		btn.addEventListener( 'click', () => openWrite( ta ) );
		ta.qCopBtn = btn;
		ta.after( btn );
	};
	document.querySelectorAll( '.q-main textarea, dialog textarea' ).forEach( attach );
	document.addEventListener( 'focusin', ( e ) => attach( e.target ) ); // boxes added later (new rows, pop-ups)

	/* ---------- Edit profile > Co-pilot ---------- */
	const set = document.querySelector( '[data-q-copset]' );
	if ( set ) {
		const prov = set.querySelector( '[data-q-copset-provider]' );
		const key = set.querySelector( '[data-q-copset-key]' );
		const hint = set.querySelector( '[data-q-copset-hint]' );
		const link = set.querySelector( '[data-q-copset-link]' );
		const mwrap = set.querySelector( '[data-q-copset-mwrap]' );
		const model = set.querySelector( '[data-q-copset-model]' );
		const err = set.querySelector( '[data-q-copset-err]' );
		const ok = set.querySelector( '[data-q-copset-ok]' );
		const say = ( good, text ) => {
			err.hidden = good;
			ok.hidden = ! good;
			( good ? ok : err ).textContent = text;
		};
		const syncProv = () => {
			const o = prov.selectedOptions[ 0 ];
			hint.textContent = o.dataset.hint;
			link.href = o.dataset.keys;
		};
		prov.addEventListener( 'change', () => {
			syncProv();
			mwrap.style.display = 'none';
			model.textContent = '';
		} );
		syncProv();
		const busyBtn = async ( btn, fn ) => {
			const label = btn.textContent;
			btn.disabled = true;
			btn.textContent = d.tThinking;
			await fn();
			btn.disabled = false;
			btn.textContent = label;
		};
		set.querySelector( '[data-q-copset-test]' ).addEventListener( 'click', ( e ) => busyBtn( e.currentTarget, async () => {
			const r = await post( 'key_test', { provider: prov.value, key: key.value } );
			if ( ! r.ok ) {
				say( false, r.message );
				return;
			}
			const keep = model.value;
			model.textContent = '';
			Object.entries( r.data.models ).forEach( ( [ id, label ] ) => {
				const o = document.createElement( 'option' );
				o.value = id;
				o.textContent = label === id ? id : label + ' (' + id + ')';
				model.append( o );
			} );
			model.value = r.data.models[ keep ] ? keep : ( r.data.models[ r.data.default ] ? r.data.default : model.options[ 0 ].value );
			mwrap.style.display = '';
			say( true, set.dataset.tOk || '✓ ' + Object.keys( r.data.models ).length + ' models' );
		} ) );
		set.querySelector( '[data-q-copset-save]' ).addEventListener( 'click', ( e ) => busyBtn( e.currentTarget, async () => {
			const r = await post( 'key_save', { provider: prov.value, key: key.value, model: model.value } );
			if ( ! r.ok ) {
				say( false, r.message );
				return;
			}
			location.reload();
		} ) );
		const rm = set.querySelector( '[data-q-copset-remove]' );
		if ( rm ) {
			rm.addEventListener( 'click', ( e ) => busyBtn( e.currentTarget, async () => {
				const r = await post( 'key_remove' );
				if ( r.ok ) {
					location.reload();
				} else {
					say( false, r.message );
				}
			} ) );
		}
	}
} )();
