/**
 * RootsPersona tree chart viewer: [rootspersona_chart].
 * The SVG is loaded into the page and moved by changing its viewBox:
 * drag (mouse, finger), wheel or two fingers to zoom, buttons, keyboard,
 * full screen, and a search that finds people by any part of their name.
 */
( function () {
	'use strict';

	function norm( s ) {
		return String( s || '' ).toLowerCase().replace( /ё/g, 'е' ).replace( /\s+/g, ' ' ).trim();
	}

	function Chart( root ) {
		this.root  = root;
		this.view  = root.querySelector( '.rp-treechart__view' );
		this.input = root.querySelector( '.rp-treechart__search' );
		this.found = root.querySelector( '.rp-treechart__found' );
		this.hits  = [];
		this.hit   = -1;
		this.texts = {};
		try {
			this.texts = JSON.parse( root.getAttribute( 'data-texts' ) || '{}' );
		} catch ( e ) {}
		this.links = { parents: {}, children: {}, spouses: {} };
		this.load();
		this.loadLinks();
	}

	/** Who is whose parent, child and spouse: chart-N-links.json, GEDCOM ids only. */
	Chart.prototype.loadLinks = function () {
		var self = this;
		var src  = this.root.getAttribute( 'data-links' );
		if ( ! src ) {
			return;
		}
		this.linksReady = fetch( src, { credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.ok ? r.json() : { f: [] };
			} )
			.then( function ( data ) {
				var l = self.links;
				function add( map, a, b ) {
					( map[ a ] = map[ a ] || [] ).push( b );
				}
				( data.f || [] ).forEach( function ( fam ) {
					var parents  = fam[0] || [];
					var children = fam[1] || [];
					parents.forEach( function ( p ) {
						children.forEach( function ( c ) {
							add( l.parents, c, p );
							add( l.children, p, c );
						} );
						parents.forEach( function ( q ) {
							if ( q !== p ) {
								add( l.spouses, p, q );
							}
						} );
					} );
				} );
			} )
			.catch( function () {} );
	};

	Chart.prototype.load = function () {
		var self = this;
		fetch( this.root.getAttribute( 'data-src' ), { credentials: 'same-origin' } )
			.then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( r.status );
				}
				return r.text();
			} )
			.then( function ( text ) {
				var doc = new DOMParser().parseFromString( text, 'image/svg+xml' );
				var svg = doc.documentElement;
				if ( ! svg || svg.nodeName.toLowerCase().indexOf( 'svg' ) === -1 ) {
					throw new Error( 'svg' );
				}
				svg = document.importNode( svg, true );
				svg.removeAttribute( 'width' );
				svg.removeAttribute( 'height' );
				svg.setAttribute( 'preserveAspectRatio', 'xMidYMid meet' );
				self.view.innerHTML = '';
				self.view.appendChild( svg );
				self.svg = svg;
				var vb = svg.viewBox.baseVal;
				self.full = { x: vb.x, y: vb.y, w: vb.width, h: vb.height };
				// Row labels of a chart drawn by the plugin: kept at the left edge of the view (see set()).
				self.rows = svg.querySelector( '.rp-treechart-rows' );
				// One entry per box: the person's link, or the group of an unlinked name.
				self.people = Array.prototype.map.call( svg.querySelectorAll( 'text' ), function ( t ) {
					return { el: t.closest( '.rp-treechart-person' ) || t.parentNode, text: norm( t.textContent ), skip: !! t.closest( '.rp-treechart-rows, .rp-treechart-title' ) };
				} ).filter( function ( p ) {
					return p.text && ! p.skip;
				} );
				self.makeCard();
				self.start();
				self.bind();
				self.fromAddress();
			} )
			.catch( function () {
				self.view.innerHTML = '<p class="rp-treechart__loading">' + ( self.root.getAttribute( 'data-error' ) || 'The chart could not be loaded.' ) + '</p>';
			} );
	};

	/** First view: the whole height of the chart, from its middle. */
	Chart.prototype.start = function () {
		var r = this.view.getBoundingClientRect();
		var f = this.full;
		var h = f.h;
		var w = h * ( r.width / Math.max( r.height, 1 ) );
		if ( w >= f.w ) {
			this.fit();
			return;
		}
		this.set( { x: f.x + ( f.w - w ) / 2, y: f.y, w: w, h: h } );
	};

	Chart.prototype.fit = function () {
		var r = this.view.getBoundingClientRect();
		var f = this.full;
		var aspect = r.width / Math.max( r.height, 1 );
		var w = Math.max( f.w, f.h * aspect );
		var h = w / aspect;
		this.set( { x: f.x + ( f.w - w ) / 2, y: f.y + ( f.h - h ) / 2, w: w, h: h } );
	};

	Chart.prototype.set = function ( v ) {
		// Not smaller than a few boxes, not much larger than the whole chart.
		var f = this.full;
		var minW = Math.min( f.w, 300 );
		var maxW = Math.max( f.w, f.h ) * 1.5;
		if ( v.w < minW || v.w > maxW ) {
			var k = ( v.w < minW ? minW : maxW ) / v.w;
			v = { x: v.x + v.w * ( 1 - k ) / 2, y: v.y + v.h * ( 1 - k ) / 2, w: v.w * k, h: v.h * k };
		}
		this.v = v;
		this.svg.setAttribute( 'viewBox', v.x + ' ' + v.y + ' ' + v.w + ' ' + v.h );
		if ( this.rows ) {
			// Generation labels follow the left edge, at the same size on screen.
			var k = v.w / Math.max( this.view.getBoundingClientRect().width, 1 );
			this.rows.setAttribute( 'transform', 'translate(' + Math.max( 0, v.x - f.x ) + ' 0)' );
			this.rows.setAttribute( 'font-size', Math.max( 10, Math.min( 40, 14 * k ) ) );
		}
	};

	/** Chart units per screen pixel. */
	Chart.prototype.unit = function () {
		var r = this.view.getBoundingClientRect();
		return Math.max( this.v.w / Math.max( r.width, 1 ), this.v.h / Math.max( r.height, 1 ) );
	};

	/** Screen point → chart point. */
	Chart.prototype.point = function ( cx, cy ) {
		var r = this.view.getBoundingClientRect();
		var u = this.unit();
		var ox = this.v.x - ( r.width * u - this.v.w ) / 2;
		var oy = this.v.y - ( r.height * u - this.v.h ) / 2;
		return { x: ox + ( cx - r.left ) * u, y: oy + ( cy - r.top ) * u };
	};

	Chart.prototype.zoom = function ( k, cx, cy ) {
		var r = this.view.getBoundingClientRect();
		if ( cx === undefined ) {
			cx = r.left + r.width / 2;
			cy = r.top + r.height / 2;
		}
		var p = this.point( cx, cy );
		var v = this.v;
		this.set( { x: p.x - ( p.x - v.x ) * k, y: p.y - ( p.y - v.y ) * k, w: v.w * k, h: v.h * k } );
	};

	Chart.prototype.pan = function ( dx, dy ) {
		var u = this.unit();
		this.set( { x: this.v.x - dx * u, y: this.v.y - dy * u, w: this.v.w, h: this.v.h } );
	};

	Chart.prototype.bind = function () {
		var self = this;
		var view = this.view;
		var ptrs = {};
		var moved = 0;
		var last = null;
		var pinch = null;

		view.addEventListener( 'wheel', function ( e ) {
			e.preventDefault();
			var k = Math.pow( 1.0015, e.deltaY * ( e.deltaMode === 1 ? 30 : 1 ) );
			self.zoom( k, e.clientX, e.clientY );
		}, { passive: false } );

		view.addEventListener( 'pointerdown', function ( e ) {
			ptrs[ e.pointerId ] = { x: e.clientX, y: e.clientY };
			moved = 0;
			last = { x: e.clientX, y: e.clientY };
			var ids = Object.keys( ptrs );
			if ( ids.length === 2 ) {
				var a = ptrs[ ids[0] ];
				var b = ptrs[ ids[1] ];
				pinch = { d: Math.hypot( a.x - b.x, a.y - b.y ) };
			}
		} );
		view.addEventListener( 'pointermove', function ( e ) {
			if ( ! ptrs[ e.pointerId ] ) {
				return;
			}
			ptrs[ e.pointerId ] = { x: e.clientX, y: e.clientY };
			var ids = Object.keys( ptrs );
			if ( ids.length === 2 && pinch ) {
				var a = ptrs[ ids[0] ];
				var b = ptrs[ ids[1] ];
				var d = Math.hypot( a.x - b.x, a.y - b.y );
				if ( d > 0 && pinch.d > 0 ) {
					self.zoom( pinch.d / d, ( a.x + b.x ) / 2, ( a.y + b.y ) / 2 );
				}
				pinch.d = d;
				moved += 10;
				return;
			}
			var dx = e.clientX - last.x;
			var dy = e.clientY - last.y;
			moved += Math.abs( dx ) + Math.abs( dy );
			last = { x: e.clientX, y: e.clientY };
			if ( moved > 4 ) {
				if ( ! view.hasPointerCapture( e.pointerId ) ) {
					view.setPointerCapture( e.pointerId );
				}
				view.classList.add( 'is-dragging' );
				self.pan( dx, dy );
			}
		} );
		function up( e ) {
			delete ptrs[ e.pointerId ];
			if ( Object.keys( ptrs ).length < 2 ) {
				pinch = null;
			}
			view.classList.remove( 'is-dragging' );
		}
		view.addEventListener( 'pointerup', up );
		view.addEventListener( 'pointercancel', up );
		// A drag is not a click on a person.
		view.addEventListener( 'click', function ( e ) {
			if ( moved > 4 ) {
				e.preventDefault();
				e.stopPropagation();
			}
		}, true );

		// A click on a person lights up their family line; Ctrl / Cmd / Shift / middle
		// click keeps the browser's own behaviour (the page, in a new tab or window).
		view.addEventListener( 'click', function ( e ) {
			if ( self.card.contains( e.target ) ) {
				return;
			}
			var a = e.target.closest ? e.target.closest( 'a.rp-treechart-person' ) : null;
			if ( ! a ) {
				self.clear();
				return;
			}
			if ( e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button ) {
				return;
			}
			e.preventDefault();
			if ( self.selected === a.getAttribute( 'data-rp-person' ) && e.detail ) {
				// A second click on the chosen person opens the page.
				window.location.href = self.href( a );
				return;
			}
			self.select( a );
		} );

		view.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && self.selected ) {
				e.preventDefault();
				self.clear();
				return;
			}
			var step = 60;
			var keys = {
				ArrowLeft: function () { self.pan( step, 0 ); },
				ArrowRight: function () { self.pan( -step, 0 ); },
				ArrowUp: function () { self.pan( 0, step ); },
				ArrowDown: function () { self.pan( 0, -step ); },
				'+': function () { self.zoom( 0.8 ); },
				'=': function () { self.zoom( 0.8 ); },
				'-': function () { self.zoom( 1.25 ); },
				'0': function () { self.fit(); }
			};
			if ( keys[ e.key ] ) {
				e.preventDefault();
				keys[ e.key ]();
			}
		} );

		this.root.querySelectorAll( '.rp-treechart__btn' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				var act = b.getAttribute( 'data-act' );
				if ( 'in' === act ) {
					self.zoom( 0.7 );
				} else if ( 'out' === act ) {
					self.zoom( 1 / 0.7 );
				} else if ( 'fit' === act ) {
					self.fit();
				} else if ( 'next' === act ) {
					self.next();
				} else if ( 'full' === act ) {
					self.fullscreen();
				}
			} );
		} );

		var timer = null;
		this.input.addEventListener( 'input', function () {
			clearTimeout( timer );
			timer = setTimeout( function () {
				self.search( self.input.value );
			}, 250 );
		} );
		this.input.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				self.next();
			}
		} );

		window.addEventListener( 'resize', function () {
			self.set( self.v );
		} );
		document.addEventListener( 'fullscreenchange', function () {
			setTimeout( function () {
				self.set( self.v );
			}, 50 );
		} );
	};

	Chart.prototype.search = function ( q ) {
		var words = norm( q ).split( ' ' ).filter( Boolean );
		this.hits.forEach( function ( p ) {
			p.el.classList.remove( 'rp-treechart-hit', 'rp-treechart-current' );
		} );
		this.hits = [];
		this.hit  = -1;
		if ( ! words.length || norm( q ).length < 2 ) {
			this.found.textContent = '';
			this.root.classList.remove( 'is-searching' );
			return;
		}
		// Whole words first ("Иван" before "Ивановна"), then the beginnings of words, then anywhere.
		this.hits = this.people.map( function ( p, i ) {
			var tokens = p.text.split( /[\s()<>,.\-]+/ );
			var score  = 0;
			var all    = words.every( function ( w ) {
				if ( tokens.indexOf( w ) !== -1 ) {
					score += 2;
					return true;
				}
				if ( tokens.some( function ( t ) { return t.indexOf( w ) === 0; } ) ) {
					score += 1;
					return true;
				}
				return p.text.indexOf( w ) !== -1;
			} );
			return all ? { p: p, s: score, i: i } : null;
		} ).filter( Boolean ).sort( function ( a, b ) {
			return b.s - a.s || a.i - b.i;
		} ).map( function ( h ) {
			return h.p;
		} );
		this.hits.forEach( function ( p ) {
			p.el.classList.add( 'rp-treechart-hit' );
		} );
		this.root.classList.toggle( 'is-searching', this.hits.length > 0 );
		this.found.textContent = this.hits.length ? '' : '0';
		if ( this.hits.length ) {
			this.next();
		}
	};

	Chart.prototype.next = function () {
		if ( ! this.hits.length ) {
			return;
		}
		if ( this.hit >= 0 ) {
			this.hits[ this.hit ].el.classList.remove( 'rp-treechart-current' );
		}
		this.hit = ( this.hit + 1 ) % this.hits.length;
		var el = this.hits[ this.hit ].el;
		el.classList.add( 'rp-treechart-current' );
		this.found.textContent = ( this.hit + 1 ) + ' / ' + this.hits.length;
		this.show( el );
	};

	/** Centre a box and zoom so that a few boxes around it are readable. */
	Chart.prototype.show = function ( el ) {
		var r   = el.getBoundingClientRect();
		var vr  = this.view.getBoundingClientRect();
		var a   = this.point( r.left, r.top );
		var b   = this.point( r.right, r.bottom );
		var cx  = ( a.x + b.x ) / 2;
		var cy  = ( a.y + b.y ) / 2;
		var bw  = Math.max( b.x - a.x, 1 );
		var w   = Math.max( bw * 6, 800 );
		var h   = w * vr.height / Math.max( vr.width, 1 );
		this.set( { x: cx - w / 2, y: cy - h / 2, w: w, h: h } );
	};

	/* ------------------------------------------------------------------ */
	/* A chosen person: ancestors, descendants and spouses lit up, a card. */
	/* ------------------------------------------------------------------ */

	Chart.prototype.makeCard = function () {
		var self = this;
		var t    = this.texts;
		var card = document.createElement( 'div' );
		card.className = 'rp-treechart__card';
		card.hidden = true;
		card.innerHTML = '<button type="button" class="rp-treechart__card-x"></button>'
			+ '<img class="rp-treechart__card-photo" alt="" hidden/>'
			+ '<div class="rp-treechart__card-name"></div>'
			+ '<ul class="rp-treechart__card-counts"></ul>'
			+ '<div class="rp-treechart__card-acts"><a class="rp-treechart__card-open"></a>'
			+ '<button type="button" class="rp-treechart__card-all"></button></div>';
		var x = card.querySelector( '.rp-treechart__card-x' );
		x.textContent = '×';
		x.setAttribute( 'aria-label', t.close || 'Close' );
		x.title = t.close || 'Close';
		card.querySelector( '.rp-treechart__card-open' ).textContent = t.open || 'Open the page';
		card.querySelector( '.rp-treechart__card-all' ).textContent = t.all || 'Show them all';
		x.addEventListener( 'click', function () {
			self.clear();
		} );
		card.querySelector( '.rp-treechart__card-all' ).addEventListener( 'click', function () {
			self.showAll();
		} );
		// The card is not part of the chart: no dragging or zooming from it.
		[ 'pointerdown', 'wheel', 'dblclick' ].forEach( function ( type ) {
			card.addEventListener( type, function ( e ) {
				e.stopPropagation();
			} );
		} );
		this.view.appendChild( card );
		this.card  = card;
		this.boxes = Array.prototype.map.call( this.svg.querySelectorAll( 'a.rp-treechart-person' ), function ( a ) {
			return { el: a, id: a.getAttribute( 'data-rp-person' ) };
		} );
	};

	Chart.prototype.href = function ( a ) {
		return a.getAttribute( 'href' ) || a.getAttributeNS( 'http://www.w3.org/1999/xlink', 'href' ) || '';
	};

	/** Everyone reached from id through one kind of link (parents or children). */
	function reach( map, id ) {
		var seen  = {};
		var queue = ( map[ id ] || [] ).slice();
		while ( queue.length ) {
			var n = queue.shift();
			if ( ! seen[ n ] && n !== id ) {
				seen[ n ] = true;
				queue.push.apply( queue, map[ n ] || [] );
			}
		}
		return seen;
	}

	var MARKS = [ 'rp-treechart-sel', 'rp-treechart-anc', 'rp-treechart-desc', 'rp-treechart-sp' ];

	Chart.prototype.select = function ( a ) {
		var id   = a.getAttribute( 'data-rp-person' );
		var anc  = reach( this.links.parents, id );
		var desc = reach( this.links.children, id );
		var sp   = {};
		( this.links.spouses[ id ] || [] ).forEach( function ( s ) {
			sp[ s ] = true;
		} );
		var count = { anc: {}, desc: {}, sp: {} };
		this.boxes.forEach( function ( b ) {
			b.el.classList.remove.apply( b.el.classList, MARKS );
			var mark = b.id === id ? 'sel' : anc[ b.id ] ? 'anc' : desc[ b.id ] ? 'desc' : sp[ b.id ] ? 'sp' : '';
			if ( mark ) {
				b.el.classList.add( 'rp-treechart-' + mark );
				if ( count[ mark ] ) {
					count[ mark ][ b.id ] = true;
				}
			}
		} );
		this.selected = id;
		this.root.classList.add( 'is-selecting' );
		this.fillCard( a, count );
		this.address( id );
	};

	/** The address carries the chosen person (#person=I123), to be shared or bookmarked. */
	Chart.prototype.address = function ( id ) {
		if ( window.history && window.history.replaceState ) {
			var url = window.location.href.split( '#' )[0] + ( id ? '#person=' + encodeURIComponent( id ) : '' );
			window.history.replaceState( window.history.state, '', url );
		}
	};

	/** Opened with #person=I123: that person chosen, with their family line lit up, in the middle. */
	Chart.prototype.fromAddress = function () {
		var self = this;
		var m    = /[#&]person=([^&]+)/.exec( window.location.hash );
		if ( ! m ) {
			return;
		}
		var id  = decodeURIComponent( m[1] );
		var box = this.boxes.filter( function ( b ) {
			return b.id === id;
		} )[0];
		if ( ! box ) {
			return;
		}
		// The family links may still be on their way.
		( this.linksReady || Promise.resolve() ).then( function () {
			self.select( box.el );
			self.show( box.el );
		} );
	};

	Chart.prototype.fillCard = function ( a, count ) {
		var card = this.card;
		var t    = this.texts;
		// The name and years as the box shows them, line by line.
		var lines = [];
		Array.prototype.forEach.call( a.querySelectorAll( 'text' ), function ( text ) {
			var spans = text.querySelectorAll( 'tspan' );
			if ( spans.length ) {
				Array.prototype.forEach.call( spans, function ( s ) {
					if ( s.textContent.trim() ) {
						lines.push( s.textContent.trim() );
					}
				} );
			} else if ( text.textContent.trim() ) {
				lines.push( text.textContent.trim() );
			}
		} );
		// The box breaks lines where it runs out of width: name, then years, then a note.
		var label = lines.join( ' ' ).replace( /\s+/g, ' ' ).replace( /-\s+/g, '-' );
		card.querySelector( '.rp-treechart__card-name' ).textContent = label.replace( /\s*(\((?=[\d?.\s-])|<)/g, '\n$1' ).trim();
		var img   = card.querySelector( '.rp-treechart__card-photo' );
		var image = a.querySelector( 'image' );
		var src   = image ? ( image.getAttribute( 'href' ) || image.getAttributeNS( 'http://www.w3.org/1999/xlink', 'href' ) ) : '';
		img.hidden = ! src;
		if ( src ) {
			img.src = new URL( src, new URL( this.root.getAttribute( 'data-src' ), window.location.href ) ).href;
		} else {
			img.removeAttribute( 'src' );
		}
		var list = card.querySelector( '.rp-treechart__card-counts' );
		list.innerHTML = '';
		[ [ 'anc', t.anc || 'Ancestors on the chart: %s' ], [ 'desc', t.desc || 'Descendants on the chart: %s' ], [ 'sp', t.sp || 'Spouses: %s' ] ].forEach( function ( row ) {
			var n = Object.keys( count[ row[0] ] ).length;
			if ( n || 'sp' !== row[0] ) {
				var li = document.createElement( 'li' );
				li.className = 'rp-treechart__card-' + row[0];
				li.textContent = row[1].replace( '%s', String( n ) );
				list.appendChild( li );
			}
		} );
		card.querySelector( '.rp-treechart__card-open' ).href = this.href( a );
		card.querySelector( '.rp-treechart__card-all' ).hidden = ! ( Object.keys( count.anc ).length || Object.keys( count.desc ).length || Object.keys( count.sp ).length );
		card.hidden = false;
	};

	Chart.prototype.clear = function () {
		if ( ! this.selected ) {
			return;
		}
		this.boxes.forEach( function ( b ) {
			b.el.classList.remove.apply( b.el.classList, MARKS );
		} );
		this.selected = null;
		this.root.classList.remove( 'is-selecting' );
		this.card.hidden = true;
		this.address( '' );
	};

	/** Fit the chosen person and everyone lit up into the view. */
	Chart.prototype.showAll = function () {
		var self = this;
		var box  = null;
		this.boxes.forEach( function ( b ) {
			if ( ! MARKS.some( function ( m ) { return b.el.classList.contains( m ); } ) ) {
				return;
			}
			var r = b.el.getBoundingClientRect();
			var p = self.point( r.left, r.top );
			var q = self.point( r.right, r.bottom );
			box = box
				? { x1: Math.min( box.x1, p.x ), y1: Math.min( box.y1, p.y ), x2: Math.max( box.x2, q.x ), y2: Math.max( box.y2, q.y ) }
				: { x1: p.x, y1: p.y, x2: q.x, y2: q.y };
		} );
		if ( ! box ) {
			return;
		}
		var vr     = this.view.getBoundingClientRect();
		var aspect = vr.width / Math.max( vr.height, 1 );
		var pad    = Math.max( box.x2 - box.x1, box.y2 - box.y1 ) * 0.06 + 40;
		var w      = box.x2 - box.x1 + pad * 2;
		var h      = box.y2 - box.y1 + pad * 2;
		if ( w / h < aspect ) {
			w = h * aspect;
		} else {
			h = w / aspect;
		}
		var cx = ( box.x1 + box.x2 ) / 2;
		var cy = ( box.y1 + box.y2 ) / 2;
		this.set( { x: cx - w / 2, y: cy - h / 2, w: w, h: h } );
	};

	Chart.prototype.fullscreen = function () {
		var el = this.root;
		if ( document.fullscreenElement ) {
			document.exitFullscreen();
		} else if ( el.requestFullscreen ) {
			el.requestFullscreen();
		} else {
			el.classList.toggle( 'is-full' );
			this.set( this.v );
		}
	};

	function init() {
		document.querySelectorAll( '.rp-treechart[data-src]' ).forEach( function ( el ) {
			if ( ! el.rpChart ) {
				el.rpChart = new Chart( el );
			}
		} );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
