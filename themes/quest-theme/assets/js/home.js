// Quest home page motion: the 3D logo hologram, its WebGL light beam, and the scroll effects.
// Techniques: shader, lerp (smooth pointer follow), map (scroll value → rotation, light, progress),
// easing, text splitting, viewport detection and a sticky section. All of it is decoration:
// the page reads the same without it, and reduced motion turns it off.
( function () {
	'use strict';

	const root = document.documentElement;
	const ARABIC = /[\u0600-\u06FF]/;
	// Latin digits in Arabic too, like the numbers PHP prints.
	const LANG = document.documentElement.lang ? document.documentElement.lang + ( /^ar/.test( document.documentElement.lang ) ? '-u-nu-latn' : '' ) : undefined;
	const RM = window.matchMedia( '(prefers-reduced-motion: reduce)' );
	const lerp = ( a, b, t ) => a + ( b - a ) * t;
	const clamp = ( v, a, b ) => Math.min( b, Math.max( a, v ) );
	const map = ( v, a, b, c, d ) => c + ( d - c ) * clamp( ( v - a ) / ( b - a ), 0, 1 );
	const easeOut = ( t ) => 1 - Math.pow( 1 - t, 3 );

	const start = () => {
		const home = document.querySelector( '[data-q-home]' );
		if ( ! home ) {
			return;
		}
		const motion = ! RM.matches && 'IntersectionObserver' in window;
		if ( motion ) {
			root.classList.add( 'q-hfx' );
		}

		/* ---- Text splitting: each letter rises in on its own delay ---- */
		home.querySelectorAll( '[data-q-split]' ).forEach( ( el ) => {
			const text = el.textContent.trim();
			el.setAttribute( 'aria-label', text );
			el.textContent = '';
			let i = 0;
			text.split( /(\s+)/ ).forEach( ( part ) => {
				if ( /^\s+$/.test( part ) ) {
					el.appendChild( document.createTextNode( ' ' ) );
					return;
				}
				// Letters of one word stay together so lines only break between words.
				const word = document.createElement( 'span' );
				word.style.display = 'inline-block';
				word.setAttribute( 'aria-hidden', 'true' );
				( ARABIC.test( part ) ? [ part ] : Array.from( part ) ).forEach( ( c ) => { // Arabic letters join up: keep the word whole.
					const s = document.createElement( 'span' );
					s.className = 'q-ch';
					s.style.setProperty( '--i', i++ );
					s.textContent = c;
					word.appendChild( s );
				} );
				el.appendChild( word );
			} );
		} );
		const heroTitle = home.querySelector( '.q-home__title' );
		if ( heroTitle ) {
			window.setTimeout( () => heroTitle.classList.add( 'is-in' ), motion ? 120 : 0 );
		}

		/* ---- The eyebrow decodes from random glyphs, left to right ---- */
		const eyebrow = home.querySelector( '[data-q-decode]' );
		if ( eyebrow && motion && ! ARABIC.test( eyebrow.textContent ) ) {
			const final = eyebrow.textContent;
			const glyphs = '01<>/#*+=$%&ABCDEFX';
			const t0 = performance.now();
			eyebrow.setAttribute( 'aria-label', final );
			const run = ( now ) => {
				const shown = Math.floor( clamp( ( now - t0 - 200 ) / 45, 0, final.length ) );
				let out = final.slice( 0, shown );
				for ( let i = shown; i < final.length; i++ ) {
					out += final[ i ] === ' ' ? ' ' : glyphs[ ( Math.random() * glyphs.length ) | 0 ];
				}
				eyebrow.textContent = out;
				if ( shown < final.length ) {
					requestAnimationFrame( run );
				}
			};
			requestAnimationFrame( run );
		}

		/* ---- Viewport detection: sections beam in, numbers count up ---- */
		const countUp = ( el ) => {
			const to = parseFloat( el.dataset.qCount );
			if ( ! isFinite( to ) || to === 0 ) {
				return;
			}
			const fmt = new Intl.NumberFormat( LANG );
			const t0 = performance.now();
			const step = ( now ) => {
				const p = easeOut( clamp( ( now - t0 ) / 1300, 0, 1 ) );
				el.textContent = fmt.format( Math.round( to * p ) );
				if ( p < 1 ) {
					requestAnimationFrame( step );
				}
			};
			requestAnimationFrame( step );
		};
		const sections = home.querySelectorAll( '[data-q-reveal]' );
		sections.forEach( ( sec ) => {
			sec.querySelectorAll( '.q-panel, .q-home__rank' ).forEach( ( el, n ) => el.style.setProperty( '--n', n ) );
		} );
		if ( motion ) {
			const io = new IntersectionObserver( ( entries ) => {
				entries.forEach( ( e ) => {
					if ( ! e.isIntersecting ) {
						return;
					}
					const sec = e.target;
					sec.classList.add( 'is-in' );
					sec.querySelectorAll( '[data-q-split]' ).forEach( ( el ) => el.classList.add( 'is-in' ) );
					sec.querySelectorAll( '[data-q-count]' ).forEach( countUp );
					io.unobserve( sec );
				} );
			}, { rootMargin: '0px 0px -15% 0px', threshold: 0.08 } );
			sections.forEach( ( sec ) => io.observe( sec ) );
		} else {
			sections.forEach( ( sec ) => sec.classList.add( 'is-in' ) );
			home.querySelectorAll( '[data-q-split]' ).forEach( ( el ) => el.classList.add( 'is-in' ) );
		}

		/* ---- Sticky "How a quest works": the step in the middle of the screen lights up ---- */
		const how = home.querySelector( '[data-q-how]' );
		const steps = how ? Array.from( how.querySelectorAll( '[data-q-how-step]' ) ) : [];
		const howNum = how && how.querySelector( '[data-q-how-num]' );
		const howBar = how && how.querySelector( '.q-home__how-bar' );
		if ( steps.length && motion ) {
			let current = -1;
			const setStep = ( i ) => {
				if ( i === current ) {
					return;
				}
				current = i;
				steps.forEach( ( s, n ) => s.classList.toggle( 'is-on', n === i ) );
				if ( howNum ) {
					howNum.textContent = String( i + 1 ).padStart( 2, '0' );
					howNum.classList.remove( 'is-swap' );
					void howNum.offsetWidth; // restart the swap animation
					howNum.classList.add( 'is-swap' );
				}
			};
			const stepIo = new IntersectionObserver( ( entries ) => {
				entries.forEach( ( e ) => {
					if ( e.isIntersecting ) {
						setStep( steps.indexOf( e.target ) );
					}
				} );
			}, { rootMargin: '-45% 0px -45% 0px' } );
			steps.forEach( ( s ) => stepIo.observe( s ) );
			setStep( 0 );
		}

		/* ---- Scroll tracking: top progress line (lerp) and the How bar (map) ---- */
		const prog = home.querySelector( '.q-home__prog' );
		let sp = 0, spTarget = 0, spRaf = 0;
		const spStep = () => {
			sp = motion ? lerp( sp, spTarget, 0.15 ) : spTarget;
			prog.style.setProperty( '--q-sp', sp.toFixed( 4 ) );
			spRaf = Math.abs( sp - spTarget ) > 0.0005 ? requestAnimationFrame( spStep ) : 0;
		};
		const holo = home.querySelector( '[data-q-holo]' );
		const hero = home.querySelector( '.q-home__hero' );
		const view = { scroll: 0, tx: 0, ty: 0, mx: 0.5 };
		const onScroll = () => {
			const max = root.scrollHeight - window.innerHeight;
			spTarget = max > 0 ? clamp( window.scrollY / max, 0, 1 ) : 0;
			if ( prog && ! spRaf ) {
				spRaf = requestAnimationFrame( spStep );
			}
			if ( howBar && how ) {
				const r = how.getBoundingClientRect();
				howBar.style.setProperty( '--q-hp', map( window.innerHeight * 0.5, r.top, r.bottom, 0, 1 ).toFixed( 3 ) );
			}
			// 0 while the hologram is fully on screen, 1 once it has scrolled away (works on phones too,
			// where the hologram sits below the text).
			view.scroll = holo ? map( -holo.getBoundingClientRect().top, -80, holo.offsetHeight, 0, 1 ) : 0;
		};
		window.addEventListener( 'scroll', onScroll, { passive: true } );
		window.addEventListener( 'resize', onScroll, { passive: true } );
		onScroll();

		/* ---- Feature cards: a soft light follows the pointer, smoothed with lerp ---- */
		if ( motion ) {
			home.querySelectorAll( '.q-home__feat' ).forEach( ( card ) => {
				let tx = 50, ty = 50, x = 50, y = 50, raf = 0;
				const step = () => {
					x = lerp( x, tx, 0.18 );
					y = lerp( y, ty, 0.18 );
					card.style.setProperty( '--q-mx', x + '%' );
					card.style.setProperty( '--q-my', y + '%' );
					raf = Math.abs( x - tx ) + Math.abs( y - ty ) > 0.2 ? requestAnimationFrame( step ) : 0;
				};
				card.addEventListener( 'pointermove', ( e ) => {
					const r = card.getBoundingClientRect();
					tx = ( e.clientX - r.left ) / r.width * 100;
					ty = ( e.clientY - r.top ) / r.height * 100;
					if ( ! raf ) {
						raf = requestAnimationFrame( step );
					}
				} );
			} );
		}

		/* ---- Hire / Work switch (visitors): swaps the line and the sign-up button ---- */
		const hw = home.querySelector( '[data-q-hw]' );
		if ( hw ) {
			const btns = Array.from( hw.querySelectorAll( '[data-q-hw-btn]' ) );
			const pick = ( side ) => {
				btns.forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b.dataset.qHwBtn === side ) ) );
				home.querySelectorAll( '[data-q-hw-panel]' ).forEach( ( p ) => { p.hidden = p.dataset.qHwPanel !== side; } );
			};
			btns.forEach( ( b ) => b.addEventListener( 'click', () => {
				pick( b.dataset.qHwBtn );
				if ( window.QuestSound && window.QuestSound.blip ) {
					window.QuestSound.blip();
				}
			} ) );
		}

		if ( holo ) {
			hologram( holo, hero, view, motion );
		}
	};

	/* ---- The hologram: tilts toward the pointer, sways on its own, turns as you scroll ---- */
	function hologram( holo, hero, view, motion ) {
		const obj = holo.querySelector( '[data-q-holo-obj]' );
		const beam = holo.querySelector( '[data-q-holo-beam]' );
		const gl = beam ? startBeam( beam ) : null;
		if ( gl ) {
			holo.classList.add( 'has-beam' );
			const base = holo.querySelector( '[data-q-holo-base]' );
			const aim = () => {
				const c = beam.getBoundingClientRect();
				const b = base ? base.getBoundingClientRect() : null;
				if ( b && c.width && c.height ) {
					gl.setSource( ( b.left + b.width / 2 - c.left ) / c.width, 1 - ( b.top + b.height / 2 - c.top ) / c.height );
				}
			};
			aim();
			if ( 'ResizeObserver' in window ) {
				new ResizeObserver( aim ).observe( holo );
			}
		}
		let rx = -6, ry = -18, running = false, visible = true;

		const pose = ( now ) => {
			const t = now / 1000;
			const s = view.scroll;
			// Idle sway + pointer tilt + a quarter turn as the hero scrolls away (map).
			const wantY = Math.sin( t * 0.45 ) * 24 + view.tx * 28 + map( s, 0, 1, 0, 70 );
			const wantX = -6 + Math.sin( t * 0.7 ) * 4 - view.ty * 14 + map( s, 0, 1, 0, 18 );
			rx = lerp( rx, wantX, 0.06 );
			ry = lerp( ry, wantY, 0.06 );
			obj.style.setProperty( '--rx', rx.toFixed( 2 ) + 'deg' );
			obj.style.setProperty( '--ry', ry.toFixed( 2 ) + 'deg' );
			obj.style.setProperty( '--fy', ( Math.sin( t * 1.3 ) * 6 - map( s, 0, 1, 0, 40 ) ).toFixed( 2 ) + 'px' );
			obj.style.setProperty( '--sc', map( s, 0, 1, 1, 0.82 ).toFixed( 3 ) );
			if ( gl ) {
				view.mx = lerp( view.mx, 0.5 + view.tx * 0.5, 0.05 );
				gl.draw( t, view.mx, view.scroll );
			}
		};
		const loop = ( now ) => {
			if ( ! running ) {
				return;
			}
			pose( now );
			requestAnimationFrame( loop );
		};
		// Runs only while the hologram is on screen, the tab is visible and motion is allowed.
		const update = () => {
			const want = motion && visible && ! document.hidden && ! RM.matches;
			if ( want && ! running ) {
				running = true;
				requestAnimationFrame( loop );
			} else if ( ! want ) {
				running = false;
			}
		};
		if ( gl ) {
			gl.draw( 3, 0.5, 0 ); // A still frame for reduced motion and before the loop starts.
		}
		if ( 'IntersectionObserver' in window ) {
			new IntersectionObserver( ( [ e ] ) => {
				visible = e.isIntersecting;
				update();
			} ).observe( holo );
		}
		document.addEventListener( 'visibilitychange', update );
		if ( RM.addEventListener ) {
			RM.addEventListener( 'change', update );
		}
		( hero || holo ).addEventListener( 'pointermove', ( e ) => {
			const rig = holo.querySelector( '[data-q-holo-rig]' ) || holo;
			const r = rig.getBoundingClientRect();
			view.tx = clamp( ( e.clientX - ( r.left + r.width / 2 ) ) / ( r.width / 2 ), -1.5, 1.5 );
			view.ty = clamp( ( e.clientY - ( r.top + r.height / 2 ) ) / ( r.height / 2 ), -1.5, 1.5 );
		} );
		( hero || holo ).addEventListener( 'pointerleave', () => {
			view.tx = 0;
			view.ty = 0;
		} );
		update();
	}

	/* ---- Shader: the projector's light beam, rising dust and light rays ---- */
	const VS = 'attribute vec2 p;void main(){gl_Position=vec4(p,0.,1.);}';
	const FS = [
		'precision mediump float;',
		'uniform vec2 R;uniform float T;uniform float M;uniform float S;uniform vec2 C;',
		'float h(vec2 p){return fract(sin(dot(p,vec2(127.1,311.7)))*43758.5453);}',
		'float n(vec2 p){vec2 i=floor(p),f=fract(p);f=f*f*(3.-2.*f);',
		' return mix(mix(h(i),h(i+vec2(1,0)),f.x),mix(h(i+vec2(0,1)),h(i+vec2(1,1)),f.x),f.y);}',
		'void main(){',
		' vec2 uv=gl_FragCoord.xy/R;',
		' vec2 src=C;float ar=R.x/R.y;',
		' float dy=uv.y-src.y;',
		' float lean=(M-.5)*.18*max(dy,0.);',
		' float dx=abs(uv.x-src.x-lean)*ar;',
		' float w=.025+max(dy,0.)*.42;',
		' float cone=smoothstep(w,w*.15,dx)*step(0.,dy)*(1.-smoothstep(.05,.9,dy));',
		' float rays=.65+.35*sin((uv.x-src.x-lean)*ar/max(dy,.02)*22.+T*.8);',
		' float fog=n(vec2(uv.x*ar*7.,uv.y*3.-T*.5))*.6+n(vec2(uv.x*ar*15.,uv.y*8.-T*1.1))*.4;',
		' vec2 g=uv*vec2(26.*ar,26.)+vec2(0.,-T*.9);vec2 id=floor(g);vec2 f=fract(g)-.5;',
		' float spark=step(.9,h(id))*smoothstep(.12,0.,length(f+vec2(h(id+3.)-.5,0.)*.6));',
		' vec3 cyan=vec3(.13,.89,.96),mag=vec3(.69,.24,1.);',
		' vec3 col=mix(cyan,mag,clamp(dx/max(w,.001),0.,1.));',
		' vec3 c=col*cone*rays*(.35+.55*fog)*.75;',
		' c+=vec3(.85,1.,1.)*spark*cone*1.4;',
		' c+=cyan*exp(-length((uv-src)*vec2(ar,3.))*11.)*.9;',
		' c+=mag*exp(-abs(uv.y-src.y)*40.)*smoothstep(.45,0.,abs(uv.x-src.x)*ar)*.25;',
		' c*=1.-S*.55;',
		' c*=.92+.08*sin(gl_FragCoord.y*1.4+T*30.);',
		' float a=clamp(max(c.r,max(c.g,c.b)),0.,1.);',
		' gl_FragColor=vec4(c,a);',
		'}',
	].join( '\n' );

	function startBeam( cv ) {
		const gl = cv.getContext( 'webgl', { antialias: false, premultipliedAlpha: true, alpha: true } );
		if ( ! gl ) {
			return null; // No WebGL: the CSS light cone stays.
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
			return null;
		}
		gl.useProgram( prog );
		gl.bindBuffer( gl.ARRAY_BUFFER, gl.createBuffer() );
		gl.bufferData( gl.ARRAY_BUFFER, new Float32Array( [ -1, -1, 3, -1, -1, 3 ] ), gl.STATIC_DRAW );
		const loc = gl.getAttribLocation( prog, 'p' );
		gl.enableVertexAttribArray( loc );
		gl.vertexAttribPointer( loc, 2, gl.FLOAT, false, 0, 0 );
		const uR = gl.getUniformLocation( prog, 'R' );
		const uT = gl.getUniformLocation( prog, 'T' );
		const uM = gl.getUniformLocation( prog, 'M' );
		const uS = gl.getUniformLocation( prog, 'S' );
		const uC = gl.getUniformLocation( prog, 'C' );
		let last = [ 3, 0.5, 0 ];
		let src = [ 0.5, 0.13 ];

		const draw = ( t, mx, s ) => {
			last = [ t, mx, s ];
			gl.uniform2f( uR, cv.width, cv.height );
			gl.uniform1f( uT, t );
			gl.uniform1f( uM, mx );
			gl.uniform1f( uS, s );
			gl.uniform2f( uC, src[ 0 ], src[ 1 ] );
			gl.clearColor( 0, 0, 0, 0 );
			gl.clear( gl.COLOR_BUFFER_BIT );
			gl.drawArrays( gl.TRIANGLES, 0, 3 );
		};
		const size = () => {
			const d = Math.min( window.devicePixelRatio || 1, 1.5 );
			cv.width = Math.max( 1, Math.round( cv.clientWidth * d ) );
			cv.height = Math.max( 1, Math.round( cv.clientHeight * d ) );
			gl.viewport( 0, 0, cv.width, cv.height );
			draw( last[ 0 ], last[ 1 ], last[ 2 ] );
		};
		size();
		if ( 'ResizeObserver' in window ) {
			new ResizeObserver( size ).observe( cv );
		}
		// Where the beam starts: the projector disc (x, y from the bottom, 0–1 of the canvas).
		const setSource = ( x, y ) => {
			src = [ x, y ];
			draw( last[ 0 ], last[ 1 ], last[ 2 ] );
		};
		return { draw, setSource };
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
