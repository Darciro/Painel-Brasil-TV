/**
 * Floating live stream player (see inc/live-stream.php).
 *
 * Makes the player draggable (pointer and arrow keys), and wires up the
 * minimize, expand and close controls. Position and state are kept in
 * sessionStorage, per stream, so they survive navigation between pages.
 */

( () => {
	const player = document.querySelector( '[data-pbtv-live]' );
	const handle = player?.querySelector( '[data-pbtv-live-handle]' );
	const iframe = player?.querySelector( 'iframe' );
	const launcher = document.querySelector( '[data-pbtv-live-launcher]' );

	if ( ! player || ! handle || ! iframe || ! launcher ) {
		return;
	}

	const storageKey = `pbtv-live:${ player.dataset.streamKey || '' }`;
	const streamUrl = iframe.getAttribute( 'src' );
	const KEY_STEP = 16;
	const KEY_STEP_LARGE = 64;

	const state = Object.assign(
		{ x: null, y: null, expanded: false, minimized: false, closed: false },
		readState()
	);

	function readState() {
		try {
			return JSON.parse( window.sessionStorage.getItem( storageKey ) ) || {};
		} catch {
			return {};
		}
	}

	function saveState() {
		try {
			window.sessionStorage.setItem( storageKey, JSON.stringify( state ) );
		} catch {
			// Storage can be unavailable (e.g. private mode); state just won't persist.
		}
	}

	/**
	 * Keeps the player fully inside the viewport and applies the position.
	 */
	function applyPosition() {
		if ( null === state.x || null === state.y ) {
			player.style.removeProperty( 'left' );
			player.style.removeProperty( 'top' );
			player.style.removeProperty( 'right' );
			player.style.removeProperty( 'bottom' );
			return;
		}

		const maxX = Math.max( 0, document.documentElement.clientWidth - player.offsetWidth );
		const maxY = Math.max( 0, window.innerHeight - player.offsetHeight );

		state.x = Math.min( Math.max( 0, state.x ), maxX );
		state.y = Math.min( Math.max( 0, state.y ), maxY );

		player.style.left = `${ state.x }px`;
		player.style.top = `${ state.y }px`;
		player.style.right = 'auto';
		player.style.bottom = 'auto';
	}

	function render() {
		player.classList.toggle( 'is-expanded', state.expanded && ! state.minimized );
		player.classList.toggle( 'is-minimized', state.minimized );
		player.classList.toggle( 'is-closed', state.closed );
		launcher.hidden = ! state.closed;

		player.querySelector( '[data-pbtv-live-action="expand"]' )?.setAttribute( 'aria-pressed', String( state.expanded ) );
		player.querySelector( '[data-pbtv-live-action="minimize"]' )?.setAttribute( 'aria-pressed', String( state.minimized ) );

		// Unload the stream while closed so it stops playing and using bandwidth.
		const targetSrc = state.closed ? 'about:blank' : streamUrl;

		if ( iframe.getAttribute( 'src' ) !== targetSrc ) {
			iframe.setAttribute( 'src', targetSrc );
		}

		applyPosition();
		window.requestAnimationFrame( applyPosition );
	}

	const actions = {
		minimize() {
			state.minimized = ! state.minimized;
		},
		expand() {
			state.expanded = ! state.expanded;
		},
		close() {
			state.closed = true;
		},
	};

	player.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '[data-pbtv-live-action]' );
		const action = actions[ button?.dataset.pbtvLiveAction ];

		if ( ! action ) {
			return;
		}

		action();
		saveState();
		render();

		if ( state.closed ) {
			launcher.focus();
		}
	} );

	launcher.addEventListener( 'click', () => {
		state.closed = false;
		saveState();
		render();
		handle.focus();
	} );

	// Pointer dragging (mouse, touch and pen).
	let drag = null;

	handle.addEventListener( 'pointerdown', ( event ) => {
		if ( event.button !== 0 ) {
			return;
		}

		const rect = player.getBoundingClientRect();

		drag = {
			pointerId: event.pointerId,
			offsetX: event.clientX - rect.left,
			offsetY: event.clientY - rect.top,
		};

		handle.setPointerCapture( event.pointerId );
		player.classList.add( 'is-dragging' );
	} );

	handle.addEventListener( 'pointermove', ( event ) => {
		if ( ! drag || event.pointerId !== drag.pointerId ) {
			return;
		}

		state.x = event.clientX - drag.offsetX;
		state.y = event.clientY - drag.offsetY;
		applyPosition();
	} );

	const endDrag = ( event ) => {
		if ( ! drag || event.pointerId !== drag.pointerId ) {
			return;
		}

		drag = null;
		player.classList.remove( 'is-dragging' );
		saveState();
	};

	handle.addEventListener( 'pointerup', endDrag );
	handle.addEventListener( 'pointercancel', endDrag );

	// Keyboard moving.
	handle.addEventListener( 'keydown', ( event ) => {
		const step = event.shiftKey ? KEY_STEP_LARGE : KEY_STEP;
		const delta = {
			ArrowLeft: [ -step, 0 ],
			ArrowRight: [ step, 0 ],
			ArrowUp: [ 0, -step ],
			ArrowDown: [ 0, step ],
		}[ event.key ];

		if ( ! delta ) {
			return;
		}

		event.preventDefault();

		const rect = player.getBoundingClientRect();

		state.x = rect.left + delta[ 0 ];
		state.y = rect.top + delta[ 1 ];
		applyPosition();
		saveState();
	} );

	// Re-clamp once size changes settle (expand/minimize transitions, viewport resizes).
	player.addEventListener( 'transitionend', applyPosition );

	let resizeFrame = 0;

	window.addEventListener( 'resize', () => {
		window.cancelAnimationFrame( resizeFrame );
		resizeFrame = window.requestAnimationFrame( applyPosition );
	} );

	player.classList.add( 'is-enhanced' );
	render();
} )();
