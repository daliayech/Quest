// Quest profile motion: shader banner, sticky tab dock, scroll line, count-ups, letter reveals, pointer light.
// Everything here is decoration: the page reads the same without it, and reduced motion turns it off.
( function () {
	'use strict';

	const root = document.documentElement;
	// Latin digits in Arabic too, like the numbers PHP prints.
	const LANG = document.documentElement.lang ? document.documentElement.lang + ( /^ar/.test( document.documentElement.lang ) ? '-u-nu-latn' : '' ) : undefined;
	const RM = window.matchMedia( '(prefers-reduced-motion: reduce)' );
	const ARABIC = /[\u0600-\u06FF]/;
	const lerp = ( a, b, t ) => a + ( b - a ) * t;
	const clamp = ( v, a, b ) => Math.min( b, Math.max( a, v ) );
	// map(): turn a value in one range into the matching value in another (clamped).
	const map = ( v, a, b, c, d ) => c + ( d - c ) * clamp( ( v - a ) / ( b - a ), 0, 1 );
	const easeOut = ( t ) => 1 - Math.pow( 1 - t, 3 );

	const start = () => {
		rewards();
		if ( ! document.querySelector( '.q-profile' ) ) {
			// Pages outside profiles (such as a Solo quest page) still need the like, save, share and comment buttons.
			if ( document.querySelector( '[data-q-feed], form[data-confirm]' ) ) {
				tools( ! RM.matches );
			}
			return;
		}
		const motion = ! RM.matches && 'IntersectionObserver' in window;
		if ( motion ) {
			root.classList.add( 'q-fx' );
		}

		/* ---- Text splitting ---- */
		document.querySelectorAll( '[data-q-split]' ).forEach( ( el ) => {
			const text = el.textContent.trim();
			el.setAttribute( 'aria-label', text );
			el.textContent = '';
			// Arabic letters join up, so an Arabic heading moves word by word instead of letter by letter.
			( ARABIC.test( text ) ? text.split( /(?<=\s)/ ) : Array.from( text ) ).forEach( ( c, i ) => {
				const s = document.createElement( 'span' );
				s.className = 'q-ch';
				s.setAttribute( 'aria-hidden', 'true' );
				s.style.setProperty( '--i', i );
				s.textContent = c;
				el.appendChild( s );
			} );
		} );

		// The showcased title decodes from random glyphs, left to right, once on load.
		const title = document.querySelector( '[data-q-decode]' );
		if ( title && motion && ! ARABIC.test( title.textContent ) ) {
			const final = title.textContent;
			const glyphs = '01<>/#*+=$%&ABCDEFX';
			const t0 = performance.now();
			title.setAttribute( 'aria-label', final );
			const run = ( now ) => {
				const shown = Math.floor( clamp( ( now - t0 - 250 ) / 70, 0, final.length ) );
				let out = final.slice( 0, shown );
				for ( let i = shown; i < final.length; i++ ) {
					out += final[ i ] === ' ' ? ' ' : glyphs[ ( Math.random() * glyphs.length ) | 0 ];
				}
				title.textContent = out;
				if ( shown < final.length ) {
					requestAnimationFrame( run );
				}
			};
			requestAnimationFrame( run );
		}

		/* ---- Viewport detection: count numbers up and fill stat bars the first time they show ---- */
		const countUp = ( el ) => {
			const to = parseFloat( el.dataset.qCount );
			if ( ! isFinite( to ) || to === 0 ) {
				return;
			}
			const fmt = new Intl.NumberFormat( LANG );
			const t0 = performance.now();
			const step = ( now ) => {
				const p = easeOut( clamp( ( now - t0 ) / 1100, 0, 1 ) );
				el.textContent = fmt.format( Math.round( to * p ) );
				if ( p < 1 ) {
					requestAnimationFrame( step );
				}
			};
			requestAnimationFrame( step );
		};
		if ( motion ) {
			const seen = new IntersectionObserver( ( entries ) => {
				entries.forEach( ( e ) => {
					if ( ! e.isIntersecting ) {
						return;
					}
					seen.unobserve( e.target );
					if ( e.target.dataset.qCount !== undefined ) {
						countUp( e.target );
					} else {
						e.target.classList.add( 'is-seen' );
					}
				} );
			}, { threshold: 0.35 } );
			document.querySelectorAll( '[data-q-count], [data-q-fill]' ).forEach( ( el ) => seen.observe( el ) );
		}

		/* ---- Sticky dock: mini identity once the header scrolls away, amber line follows the scroll ---- */
		const dock = document.querySelector( '[data-q-dock]' );
		const head = document.querySelector( '.q-profile__id' );
		const banner = document.querySelector( '.q-profile__banner' );
		const sky = { scroll: 0, tx: 0.5, ty: 0.4 };
		if ( dock && head && 'IntersectionObserver' in window ) {
			const headObs = new IntersectionObserver( ( [ e ] ) => {
				dock.classList.toggle( 'is-stuck', ! e.isIntersecting && e.boundingClientRect.top < 0 );
			} );
			headObs.observe( head );

			// When a tab is picked while the dock is stuck, bring the top of the new section into view.
			dock.addEventListener( 'click', ( e ) => {
				if ( e.target.closest( '.q-tabs__tab' ) && dock.classList.contains( 'is-stuck' ) ) {
					const y = dock.getBoundingClientRect().top + window.scrollY - ( parseFloat( getComputedStyle( dock ).top ) || 0 ) + 1;
					window.scrollTo( { top: y, behavior: RM.matches ? 'auto' : 'smooth' } );
				}
			} );
		}
		const prog = dock && dock.querySelector( '.q-dock__prog' );
		let sp = 0;
		let spTarget = 0;
		let spRaf = 0;
		const spStep = () => {
			sp = RM.matches ? spTarget : lerp( sp, spTarget, 0.15 );
			prog.style.setProperty( '--q-sp', sp.toFixed( 4 ) );
			spRaf = Math.abs( sp - spTarget ) > 0.0005 ? requestAnimationFrame( spStep ) : 0;
		};
		const onScroll = () => {
			const max = root.scrollHeight - window.innerHeight;
			spTarget = max > 0 ? clamp( window.scrollY / max, 0, 1 ) : 0;
			if ( prog && ! spRaf ) {
				spRaf = requestAnimationFrame( spStep );
			}
			sky.scroll = banner ? map( window.scrollY, 0, banner.offsetHeight + 80, 0, 1 ) : 0;
		};
		window.addEventListener( 'scroll', onScroll, { passive: true } );
		onScroll();

		/* ---- Portfolio: a light follows the pointer, smoothed with lerp ---- */
		if ( motion ) {
			document.querySelectorAll( '.q-piece__media' ).forEach( ( media ) => {
				let tx = 50, ty = 50, x = 50, y = 50, raf = 0;
				const step = () => {
					x = lerp( x, tx, 0.18 );
					y = lerp( y, ty, 0.18 );
					media.style.setProperty( '--q-mx', x + '%' );
					media.style.setProperty( '--q-my', y + '%' );
					raf = Math.abs( x - tx ) + Math.abs( y - ty ) > 0.2 ? requestAnimationFrame( step ) : 0;
				};
				media.addEventListener( 'pointermove', ( e ) => {
					const r = media.getBoundingClientRect();
					tx = ( e.clientX - r.left ) / r.width * 100;
					ty = ( e.clientY - r.top ) / r.height * 100;
					if ( ! raf ) {
						raf = requestAnimationFrame( step );
					}
				} );
			} );
		}

		tools( motion );

		/* ---- Banner video: plays only while on screen; reduced motion keeps it still ---- */
		const bv = document.querySelector( '[data-q-bvideo]' );
		if ( bv ) {
			const play = () => bv.play().catch( () => {} );
			if ( RM.matches ) {
				bv.removeAttribute( 'autoplay' );
				bv.pause();
			} else if ( 'IntersectionObserver' in window ) {
				new IntersectionObserver( ( [ e ] ) => ( e.isIntersecting ? play() : bv.pause() ) ).observe( bv );
			}
			RM.addEventListener && RM.addEventListener( 'change', () => ( RM.matches ? bv.pause() : play() ) );
		}


		/* ---- Shader banner: rain over a neon city; light follows the pointer, fog thickens as you scroll ---- */
		const cv = document.querySelector( '[data-q-sky]' );
		if ( cv ) {
			sky.canvas = cv;
			startSky( sky );
		}
	};

	// Not decoration: filter chips (Manage and Feed) and the Feed's like, comment, share and save buttons.
	// Likes and saves are stored through admin-ajax (quest_feed_react).
	function tools( motion ) {
		// Post composer: show the chosen photo or video before posting.
		document.querySelectorAll( '[data-q-compose]' ).forEach( ( form ) => {
			const input = form.querySelector( '[data-q-media]' );
			const box = form.querySelector( '[data-q-preview]' );
			input.addEventListener( 'change', () => {
				box.textContent = '';
				const f = input.files && input.files[ 0 ];
				box.hidden = ! f;
				if ( ! f ) {
					return;
				}
				const el = document.createElement( f.type.startsWith( 'video/' ) ? 'video' : 'img' );
				el.src = URL.createObjectURL( f );
				if ( 'VIDEO' === el.tagName ) {
					el.muted = true;
					el.controls = true;
				}
				const x = document.createElement( 'button' );
				x.type = 'button';
				x.className = 'q-compose__remove';
				x.textContent = '×';
				x.setAttribute( 'aria-label', ( window.QuestText || {} ).remove || 'Remove' );
				x.addEventListener( 'click', () => {
					input.value = '';
					box.textContent = '';
					box.hidden = true;
				} );
				box.append( el, x );
			} );
			form.addEventListener( 'submit', () => {
				const b = form.querySelector( '[type=submit]' );
				b.disabled = true; // No double posts while a video uploads.
			} );
		} );
		// "Post a Solo quest": every [data-q-open-solo] button opens the pop-up form.
		const soloBox = document.getElementById( 'solo-form' );
		if ( soloBox && 'function' === typeof soloBox.showModal ) {
			let opener = null;
			const openSolo = ( btn ) => {
				opener = btn || null;
				if ( ! soloBox.open ) {
					soloBox.showModal();
				}
				const first = soloBox.querySelector( 'input[name="solo_title"]' );
				if ( first ) {
					first.focus();
				}
			};
			document.querySelectorAll( '[data-q-open-solo]' ).forEach( ( btn ) => btn.addEventListener( 'click', () => openSolo( btn ) ) );
			// The home page's "Create a quest" button (creators) lands on the profile with #post-solo.
			if ( window.location.hash === '#post-solo' ) {
				history.replaceState( null, '', window.location.pathname + window.location.search );
				openSolo( null );
			}
			soloBox.querySelectorAll( '[data-q-close]' ).forEach( ( x ) => x.addEventListener( 'click', () => soloBox.close() ) );
			soloBox.addEventListener( 'click', ( e ) => {
				if ( e.target === soloBox ) {
					soloBox.close(); // A click on the dimmed backdrop closes it.
				}
			} );
			soloBox.addEventListener( 'close', () => {
				if ( opener && opener.isConnected ) {
					opener.focus();
				}
			} );
			if ( soloBox.hasAttribute( 'data-q-autopen' ) || '#post-solo' === window.location.hash ) { // #post-solo: the Showcase's "Show your own work" link.
				openSolo( null ); // The form came back with an error: show it again, filled in.
			}
		}
		document.querySelectorAll( '[data-q-solo]' ).forEach( ( form ) => form.addEventListener( 'submit', () => {
			const b = form.querySelector( '[type=submit]' );
			window.setTimeout( () => {
				b.disabled = true; // No double posts while images upload.
			}, 0 );
		} ) );
		document.querySelectorAll( 'form[data-confirm]' ).forEach( ( f ) => f.addEventListener( 'submit', ( e ) => {
			if ( ! window.confirm( f.dataset.confirm ) ) {
				e.preventDefault();
			}
		} ) );
		// A shared link (#post-123) opens the Feed tab and scrolls to that post.
		if ( /^#post-\d+$/.test( location.hash ) ) {
			const target = document.querySelector( location.hash );
			const tab = document.querySelector( '[data-tab="feed"]' );
			if ( target && tab ) {
				tab.click();
				window.setTimeout( () => target.scrollIntoView( { block: 'start' } ), 50 );
			}
		}

		// After commenting on an Overview Solo card (#solo-123): show it with its comments open.
		if ( /^#solo-\d+$/.test( location.hash ) ) {
			const card = document.querySelector( location.hash );
			if ( card ) {
				const older = card.closest( '[hidden]' );
				if ( older && older.id ) {
					const toggle = document.querySelector( '[data-q-toggle="' + older.id + '"]' );
					if ( toggle ) {
						toggle.click();
					}
				}
				const btn = card.querySelector( '[data-q-react="comment"]' );
				const box = btn && document.getElementById( btn.getAttribute( 'aria-controls' ) );
				if ( box ) {
					btn.setAttribute( 'aria-expanded', 'true' );
					box.hidden = false;
				}
				window.setTimeout( () => card.scrollIntoView( { block: 'center' } ), 50 );
			}
		}

		document.querySelectorAll( '[data-q-filters]' ).forEach( ( bar ) => {
			const scope = bar.parentElement;
			const items = Array.from( scope.querySelectorAll( '[data-q-group]' ) );
			const none = scope.querySelector( '[data-q-none]' );
			bar.hidden = false;
			bar.addEventListener( 'click', ( e ) => {
				const btn = e.target.closest( '[data-q-filter]' );
				if ( ! btn ) {
					return;
				}
				const f = btn.dataset.qFilter;
				bar.querySelectorAll( '[data-q-filter]' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b === btn ) ) );
				let shown = 0;
				items.forEach( ( it ) => {
					const on = 'all' === f || ( 'saved' === f ? it.hasAttribute( 'data-q-saved' ) : it.dataset.qGroup === f );
					it.hidden = ! on;
					shown += on ? 1 : 0;
				} );
				if ( none ) {
					none.hidden = shown > 0;
				}
			} );
		} );

		const fmt = new Intl.NumberFormat( LANG );
		document.querySelectorAll( '[data-q-feed]' ).forEach( ( feed ) => feed.addEventListener( 'click', ( e ) => {
			const btn = e.target.closest( '[data-q-react]' );
			if ( ! btn ) {
				return;
			}
			const kind = btn.dataset.qReact;
			if ( 'like' === kind || 'save' === kind ) {
				const on = 'true' !== btn.getAttribute( 'aria-pressed' );
				btn.setAttribute( 'aria-pressed', String( on ) );
				const out = btn.querySelector( '[data-n-out]' );
				if ( out ) { // Show the change at once; the server's count replaces it.
					out.textContent = fmt.format( Math.max( 0, ( parseInt( out.textContent.replace( /\D/g, '' ), 10 ) || 0 ) + ( on ? 1 : -1 ) ) );
				}
				const item = btn.closest( '.q-post' );
				if ( 'save' === kind && item ) {
					item.toggleAttribute( 'data-q-saved', on );
				}
				const body = new URLSearchParams( { action: 'quest_feed_react', nonce: feed.dataset.nonce, post_id: btn.dataset.id, kind, on: on ? '1' : '' } );
				fetch( feed.dataset.ajax, { method: 'POST', credentials: 'same-origin', body } )
					.then( ( r ) => r.json() )
					.then( ( r ) => {
						if ( r && r.success && out && 'count' in r.data ) {
							out.textContent = fmt.format( r.data.count );
						}
					} )
					.catch( () => {} );
				if ( on && motion ) {
					btn.classList.remove( 'is-pop' );
					void btn.offsetWidth; // Restart the pop.
					btn.classList.add( 'is-pop' );
				}
				if ( on && window.QuestSound && 'like' === kind ) {
					window.QuestSound.blip();
				}
			} else if ( 'comment' === kind ) {
				const box = document.getElementById( btn.getAttribute( 'aria-controls' ) );
				const open = 'true' !== btn.getAttribute( 'aria-expanded' );
				btn.setAttribute( 'aria-expanded', String( open ) );
				if ( box ) {
					box.hidden = ! open;
				}
			} else if ( 'share' === kind ) {
				if ( btn.hasAttribute( 'data-share-feed' ) && window.QuestShare ) {
					window.QuestShare( btn ); // The pop-up in main.js: on their feed, or the link.
					return;
				}
				const url = new URL( btn.dataset.url, location.href ).href;
				if ( navigator.share ) {
					navigator.share( { title: btn.dataset.title, url } ).catch( () => {} );
				} else if ( window.QuestCopy ) {
					window.QuestCopy( url ).then( () => {
						const label = btn.querySelector( '[data-share-label]' );
						const was = label.textContent;
						label.textContent = btn.dataset.done;
						window.setTimeout( () => {
							label.textContent = was;
						}, 1800 );
					} ).catch( () => {} );
				}
			}
		} ) );
	}

	/* ---- On any page: the "+XP" pop-up, then the level-up (or rank) hologram ---- */
	function rewards() {
		const motion = ! RM.matches;
		const toast = document.querySelector( '[data-q-xptoast]' );
		const lu = document.querySelector( '[data-q-levelup]' );
		const showToast = () => {
			document.body.appendChild( toast );
			window.setTimeout( () => {
				toast.hidden = false;
				if ( ! lu && window.QuestSound && window.QuestSound.blip ) {
					window.QuestSound.blip();
				}
				requestAnimationFrame( () => toast.classList.add( 'is-in' ) );
			}, motion ? 400 : 0 );
			let timer = window.setTimeout( () => hide(), 7000 );
			const hide = () => {
				toast.classList.remove( 'is-in' );
				window.setTimeout( () => ( toast.hidden = true ), motion ? 300 : 0 );
			};
			// Stay while the pointer or keyboard focus is on it, so the link can be read and used.
			toast.addEventListener( 'mouseenter', () => window.clearTimeout( timer ) );
			toast.addEventListener( 'focusin', () => window.clearTimeout( timer ) );
			toast.addEventListener( 'mouseleave', () => ( timer = window.setTimeout( hide, 2500 ) ) );
		};
		if ( toast ) { // After the hologram, if there is one, so the two don't overlap.
			if ( lu ) {
				document.addEventListener( 'q-levelup-closed', showToast, { once: true } );
			} else {
				showToast();
			}
		}
		if ( lu ) { // Beams in, the number counts up, sparks burst out in amber.
			window.setTimeout( () => levelUp( lu, motion && 'IntersectionObserver' in window ), motion ? 650 : 0 );
		}
	}

	function levelUp( box, motion ) {
		const card = box.querySelector( '.q-levelup__card' );
		const num = box.querySelector( '[data-q-levelup-num]' );
		const from = parseInt( box.dataset.from, 10 ) || 0;
		const to = parseInt( box.dataset.to, 10 ) || 0;
		const back = document.activeElement;
		const fmt = new Intl.NumberFormat( LANG );

		document.body.appendChild( box ); // Out of the page layout so nothing can clip it.
		if ( motion ) {
			box.classList.add( 'is-fx' );
		}
		box.hidden = false;
		card.focus( { preventScroll: true } );
		if ( window.QuestSound ) {
			window.QuestSound.chime();
		}

		if ( motion && num && to > from ) {
			const t0 = performance.now() + 550;
			const dur = Math.min( 1400, 500 + ( to - from ) * 60 );
			num.textContent = fmt.format( from );
			const tick = ( now ) => {
				const p = clamp( ( now - t0 ) / dur, 0, 1 );
				num.textContent = fmt.format( Math.round( lerp( from, to, easeOut( p ) ) ) );
				if ( p < 1 ) {
					requestAnimationFrame( tick );
				}
			};
			requestAnimationFrame( tick );
		}

		// Sparks fly out from the number once it lands.
		if ( motion && card.animate ) {
			window.setTimeout( () => {
				const ring = box.querySelector( '.q-levelup__num' );
				const cr = card.getBoundingClientRect();
				const rr = ring.getBoundingClientRect();
				const cx = rr.left - cr.left + rr.width / 2;
				const cy = rr.top - cr.top + rr.height / 2;
				for ( let i = 0; i < 22; i++ ) {
					const s = document.createElement( 'span' );
					s.className = 'q-levelup__spark';
					s.style.left = cx + 'px';
					s.style.top = cy + 'px';
					card.appendChild( s );
					const a = ( i / 22 ) * Math.PI * 2 + Math.random() * 0.3;
					const d = map( Math.random(), 0, 1, 80, 190 );
					s.animate( [
						{ transform: 'translate(-50%,-50%) scale(1.4)', opacity: 1 },
						{ transform: `translate(calc(-50% + ${ Math.cos( a ) * d }px), calc(-50% + ${ Math.sin( a ) * d }px)) scale(0)`, opacity: 0 },
					], { duration: map( Math.random(), 0, 1, 700, 1200 ), easing: 'cubic-bezier(.16,1,.3,1)', fill: 'forwards' } ).onfinish = () => s.remove();
				}
			}, 1050 );
		}

		const close = () => {
			if ( box.classList.contains( 'is-closing' ) ) {
				return;
			}
			document.removeEventListener( 'keydown', onKey );
			const done = () => {
				box.hidden = true;
				document.dispatchEvent( new CustomEvent( 'q-levelup-closed' ) );
				box.classList.remove( 'is-closing' );
				if ( back && back.focus ) {
					back.focus( { preventScroll: true } );
				}
			};
			if ( motion ) {
				box.classList.add( 'is-closing' );
				window.setTimeout( done, 240 );
			} else {
				done();
			}
		};
		const onKey = ( e ) => {
			if ( 'Escape' === e.key ) {
				close();
			} else if ( 'Tab' === e.key ) { // Keep focus inside the window.
				const f = Array.from( card.querySelectorAll( 'a[href], button' ) );
				if ( ! f.length ) {
					return;
				}
				const first = f[ 0 ];
				const last = f[ f.length - 1 ];
				if ( e.shiftKey && ( document.activeElement === first || document.activeElement === card ) ) {
					e.preventDefault();
					last.focus();
				} else if ( ! e.shiftKey && document.activeElement === last ) {
					e.preventDefault();
					first.focus();
				}
			}
		};
		document.addEventListener( 'keydown', onKey );
		box.querySelectorAll( '[data-q-levelup-close]' ).forEach( ( b ) => b.addEventListener( 'click', ( e ) => {
			if ( 'BUTTON' === b.tagName ) {
				e.preventDefault();
			}
			close();
		} ) );
		box.addEventListener( 'click', ( e ) => {
			if ( e.target === box ) {
				close();
			}
		} );
	}

	const VS = 'attribute vec2 p;void main(){gl_Position=vec4(p,0.,1.);}';
	const FS = [
		'precision mediump float;',
		'uniform vec2 R;uniform float T;uniform vec2 M;uniform float S;uniform vec3 A;',
		'float h1(float n){return fract(sin(n*127.1)*43758.5453);}',
		'float h2(vec2 p){return fract(sin(dot(p,vec2(127.1,311.7)))*43758.5453);}',
		'float noise(vec2 p){vec2 i=floor(p),f=fract(p);f=f*f*(3.-2.*f);return mix(mix(h2(i),h2(i+vec2(1,0)),f.x),mix(h2(i+vec2(0,1)),h2(i+vec2(1,1)),f.x),f.y);}',
		'float fbm(vec2 p){float v=0.,a=.5;for(int i=0;i<4;i++){v+=a*noise(p);p*=2.03;a*=.5;}return v;}',
		// One row of buildings: random heights, lit windows that flicker, a neon edge on each roof.
		'vec3 city(vec2 uv,float layer,vec3 col,vec3 base){',
		' float sc=10.+layer*9.;',
		' float x=uv.x*sc+layer*37.+(M.x-.5)*(1.5-layer*.4);',
		' float id=floor(x);float fx=fract(x);',
		' float hgt=.18+h1(id+layer*13.)*(.42-layer*.12)+step(.86,h1(id*3.1+layer))*.16;',
		' hgt*=.95-layer*.18;',
		' float gap=step(.06,fx)*step(fx,.94);',
		' float b=step(uv.y,hgt)*gap;',
		' vec2 w=vec2(fx*6.,uv.y*sc*3.4);vec2 wi=floor(w);',
		' float lit=step(.62,h2(wi+id*7.+layer))*step(.25,fract(w.x))*step(fract(w.x),.75)*step(.3,fract(w.y))*step(fract(w.y),.8);',
		' float fl=.75+.25*sin(T*(1.+h2(wi)*3.)+h2(wi+3.)*6.);',
		' vec3 wc=mix(vec3(1.,.31,.85),vec3(.49,.95,1.),h2(wi+id));',
		' wc=mix(wc,A,step(.85,h2(wi*1.7+id)));',
		' vec3 c=mix(base,wc*fl*(1.-layer*.35),lit*step(uv.y,hgt-.02));',
		' c+=col*smoothstep(.006,0.,abs(uv.y-hgt))*gap*(1.-layer*.5)*.9;',
		' return vec3(b)*c+(1.-b)*vec3(-1.);',
		'}',
		'void main(){',
		' vec2 uv=gl_FragCoord.xy/R;float ar=R.x/R.y;',
		' vec3 c=mix(vec3(.43,.0,.56),vec3(.11,.03,.34),smoothstep(.0,.45,uv.y));c=mix(c,vec3(.02,.01,.10),smoothstep(.45,1.,uv.y));',
		' vec2 g=vec2((uv.x-M.x)*ar,uv.y-.62-(M.y-.5)*.2);',
		' c+=vec3(.75,.12,.95)*exp(-dot(g,g)*7.)*.55+A*exp(-dot(g,g)*28.)*.35;',
		' c+=vec3(.55,.1,.75)*exp(-abs(uv.y-.2)*9.)*.35;',
		' for(int i=2;i>=0;i--){float l=float(i);',
		'  vec3 r=city(uv,l,mix(vec3(.62,.2,1.),A,.35),mix(vec3(.015,.01,.06),vec3(.12,.05,.32),l*.42));',
		'  if(r.x>=0.){c=mix(r,vec3(.33,.06,.5),l*.22);}',
		' }',
		' float f=fbm(vec2(uv.x*3.+T*.04,uv.y*6.-T*.02));',
		' c=mix(c,vec3(.42,.12,.66),smoothstep(.55,.0,uv.y)*(.35+.45*S)*f);',
		' vec2 ru=vec2(uv.x*ar*90.,uv.y*2.6+T*1.7);float col=floor(ru.x);float rr=fract(ru.y+h1(col)*9.);',
		' c+=vec3(.6,.7,1.)*step(.965,h1(col*1.3))*smoothstep(.0,.04,rr)*smoothstep(.22,.04,rr)*.22;',
		' c*=.94+.06*sin(gl_FragCoord.y*1.6);',
		' c*=mix(1.,.55,S*.6);',
		' c*=1.-.35*pow(length((uv-.5)*vec2(1.,.8)),2.);',
		' gl_FragColor=vec4(c,1.);',
		'}',
	].join( '\n' );

	function startSky( sky ) {
		const cv = sky.canvas;
		const banner = cv.parentElement;
		const gl = cv.getContext( 'webgl', { antialias: false } );
		if ( ! gl ) {
			return; // No WebGL: the SVG city stays.
		}
		const compile = ( type, src ) => {
			const s = gl.createShader( type );
			gl.shaderSource( s, src );
			gl.compileShader( s );
			if ( ! gl.getShaderParameter( s, gl.COMPILE_STATUS ) ) {
				throw new Error( gl.getShaderInfoLog( s ) );
			}
			return s;
		};
		let prog;
		try {
			prog = gl.createProgram();
			gl.attachShader( prog, compile( gl.VERTEX_SHADER, VS ) );
			gl.attachShader( prog, compile( gl.FRAGMENT_SHADER, FS ) );
			gl.linkProgram( prog );
			if ( ! gl.getProgramParameter( prog, gl.LINK_STATUS ) ) {
				throw new Error( gl.getProgramInfoLog( prog ) );
			}
		} catch ( err ) {
			return; // Keep the SVG city.
		}
		gl.useProgram( prog );
		gl.bindBuffer( gl.ARRAY_BUFFER, gl.createBuffer() );
		gl.bufferData( gl.ARRAY_BUFFER, new Float32Array( [ -1, -1, 3, -1, -1, 3 ] ), gl.STATIC_DRAW );
		const loc = gl.getAttribLocation( prog, 'p' );
		gl.enableVertexAttribArray( loc );
		gl.vertexAttribPointer( loc, 2, gl.FLOAT, false, 0, 0 );
		const U = ( n ) => gl.getUniformLocation( prog, n );
		const uR = U( 'R' ), uT = U( 'T' ), uM = U( 'M' ), uS = U( 'S' ), uA = U( 'A' );

		const amber = () => {
			const v = getComputedStyle( root ).getPropertyValue( '--q-amber' ).trim();
			const n = /^#[0-9a-f]{6}$/i.test( v ) ? parseInt( v.slice( 1 ), 16 ) : 0xff8a1f;
			return [ ( n >> 16 & 255 ) / 255, ( n >> 8 & 255 ) / 255, ( n & 255 ) / 255 ];
		};
		let acc = amber();
		let mx = 0.5, my = 0.4, ss = 0, running = false, visible = true;

		const draw = ( now ) => {
			mx = lerp( mx, sky.tx, 0.05 );
			my = lerp( my, sky.ty, 0.05 );
			ss = lerp( ss, sky.scroll, 0.1 );
			gl.uniform2f( uR, cv.width, cv.height );
			gl.uniform1f( uT, RM.matches ? 12 : now / 1000 );
			gl.uniform2f( uM, mx, my );
			gl.uniform1f( uS, RM.matches ? sky.scroll : ss );
			gl.uniform3f( uA, acc[ 0 ], acc[ 1 ], acc[ 2 ] );
			gl.drawArrays( gl.TRIANGLES, 0, 3 );
		};
		const size = () => {
			const d = Math.min( window.devicePixelRatio || 1, 1.5 );
			cv.width = Math.max( 1, Math.round( cv.clientWidth * d ) );
			cv.height = Math.max( 1, Math.round( cv.clientHeight * d ) );
			gl.viewport( 0, 0, cv.width, cv.height );
		};
		const loop = ( now ) => {
			if ( ! running ) {
				return;
			}
			draw( now );
			requestAnimationFrame( loop );
		};
		// Runs only while the banner is on screen, the tab is visible and motion is allowed.
		const update = () => {
			const want = visible && ! document.hidden && ! RM.matches;
			if ( want && ! running ) {
				running = true;
				requestAnimationFrame( loop );
			} else if ( ! want ) {
				running = false;
				draw( performance.now() );
			}
		};

		banner.classList.add( 'has-sky' );
		size();
		draw( 0 );
		const skyResize = new ResizeObserver( () => {
			size();
			if ( ! running ) {
				draw( performance.now() );
			}
		} );
		skyResize.observe( cv );
		const skyView = new IntersectionObserver( ( [ e ] ) => {
			visible = e.isIntersecting;
			update();
		} );
		skyView.observe( cv );
		document.addEventListener( 'visibilitychange', update );
		if ( RM.addEventListener ) {
			RM.addEventListener( 'change', update );
		}
		// Dark mode changes the amber shade a little.
		const skyTheme = new MutationObserver( () => {
			acc = amber();
			if ( ! running ) {
				draw( performance.now() );
			}
		} );
		skyTheme.observe( root, { attributes: true, attributeFilter: [ 'data-theme' ] } );
		banner.addEventListener( 'pointermove', ( e ) => {
			const r = cv.getBoundingClientRect();
			sky.tx = ( e.clientX - r.left ) / r.width;
			sky.ty = 1 - ( e.clientY - r.top ) / r.height;
		} );
		banner.addEventListener( 'pointerleave', () => {
			sky.tx = 0.5;
			sky.ty = 0.4;
		} );
		window.addEventListener( 'scroll', () => {
			if ( RM.matches && visible ) {
				draw( performance.now() ); // Reduced motion: still show the right fog, one frame at a time.
			}
		}, { passive: true } );
		update();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
