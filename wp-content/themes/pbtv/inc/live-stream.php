<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin page slug and Settings API option group of the live stream settings.
 */
const PBTV_LIVE_STREAM_PAGE = 'pbtv-live-stream';

/**
 * Gets the hosts a live stream embed may point to.
 *
 * @return string[]
 */
function pbtv_live_stream_allowed_hosts(): array {
	/**
	 * Filters the hosts a live stream embed may point to. Subdomains of
	 * these hosts are accepted too.
	 *
	 * @param string[] $hosts Allowed hosts.
	 */
	return (array) apply_filters( 'pbtv_live_stream_allowed_hosts', array( 'streamyard.com' ) );
}

/**
 * Extracts the player URL from a StreamYard embed code.
 *
 * Accepts either the full `<iframe>` embed code or the bare watch URL, and
 * only returns https URLs on an allowed host, so whatever an editor pastes
 * can never turn into an arbitrary iframe or script on the front-end.
 *
 * @param string $embed Embed code or URL.
 *
 * @return string The player URL, or an empty string when none is valid.
 */
function pbtv_live_stream_embed_url( string $embed ): string {
	$embed = trim( $embed );

	if ( '' === $embed ) {
		return '';
	}

	$url = $embed;

	if ( str_contains( $embed, '<' ) ) {
		$processor = new WP_HTML_Tag_Processor( $embed );
		$url       = $processor->next_tag( 'iframe' ) ? (string) $processor->get_attribute( 'src' ) : '';
	}

	$parts = wp_parse_url( $url );

	if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) || empty( $parts['host'] ) ) {
		return '';
	}

	$host = strtolower( $parts['host'] );

	foreach ( pbtv_live_stream_allowed_hosts() as $allowed_host ) {
		$allowed_host = strtolower( (string) $allowed_host );

		if ( $host === $allowed_host || str_ends_with( $host, '.' . $allowed_host ) ) {
			return esc_url_raw( $url, array( 'https' ) );
		}
	}

	return '';
}

/**
 * Gets the player URL of the live stream when it is enabled and valid.
 *
 * @return string The player URL, or an empty string when the live stream
 *                should not be displayed.
 */
function pbtv_live_stream_active_url(): string {
	if ( ! get_option( 'pbtv_live_stream_enabled', false ) ) {
		return '';
	}

	return pbtv_live_stream_embed_url( (string) get_option( 'pbtv_live_stream_embed', '' ) );
}

/**
 * Sanitizes the embed code, keeping only an `<iframe>` (or a bare URL).
 *
 * @param mixed $value Submitted embed code.
 *
 * @return string
 */
function pbtv_live_stream_sanitize_embed( $value ): string {
	// Core runs the sanitize callback twice when the option is first added.
	static $notified = false;

	$value = wp_kses(
		trim( (string) $value ),
		array(
			'iframe' => array(
				'src'             => true,
				'width'           => true,
				'height'          => true,
				'title'           => true,
				'style'           => true,
				'frameborder'     => true,
				'allow'           => true,
				'allowfullscreen' => true,
			),
		)
	);

	if ( '' !== $value && '' === pbtv_live_stream_embed_url( $value ) && ! $notified ) {
		$notified = true;

		add_settings_error(
			'pbtv_live_stream_embed',
			'pbtv_live_stream_invalid_embed',
			__( 'The embed code does not contain a valid StreamYard player URL (https://streamyard.com/…). The live stream will not be displayed until it is fixed.', 'pbtv' )
		);
	}

	return $value;
}

/**
 * Registers the live stream options with the Settings API.
 *
 * @return void
 */
function pbtv_live_stream_register_settings(): void {
	register_setting(
		PBTV_LIVE_STREAM_PAGE,
		'pbtv_live_stream_enabled',
		array(
			'type'              => 'boolean',
			'default'           => false,
			'sanitize_callback' => 'rest_sanitize_boolean',
		)
	);

	register_setting(
		PBTV_LIVE_STREAM_PAGE,
		'pbtv_live_stream_embed',
		array(
			'type'              => 'string',
			'default'           => '',
			'sanitize_callback' => 'pbtv_live_stream_sanitize_embed',
		)
	);

	add_settings_section( 'pbtv_live_stream_main', '', '__return_false', PBTV_LIVE_STREAM_PAGE );

	add_settings_field(
		'pbtv_live_stream_enabled',
		__( 'Display live stream', 'pbtv' ),
		'pbtv_live_stream_render_enabled_field',
		PBTV_LIVE_STREAM_PAGE,
		'pbtv_live_stream_main',
		array( 'label_for' => 'pbtv_live_stream_enabled' )
	);

	add_settings_field(
		'pbtv_live_stream_embed',
		__( 'StreamYard embed code', 'pbtv' ),
		'pbtv_live_stream_render_embed_field',
		PBTV_LIVE_STREAM_PAGE,
		'pbtv_live_stream_main',
		array( 'label_for' => 'pbtv_live_stream_embed' )
	);
}

add_action( 'admin_init', 'pbtv_live_stream_register_settings' );

/**
 * Adds the "Transmissão" page to the admin menu.
 *
 * @return void
 */
function pbtv_live_stream_admin_menu(): void {
	add_menu_page(
		__( 'Transmissão', 'pbtv' ),
		__( 'Transmissão', 'pbtv' ),
		'manage_options',
		PBTV_LIVE_STREAM_PAGE,
		'pbtv_live_stream_render_settings_page',
		'dashicons-video-alt2',
		61
	);
}

add_action( 'admin_menu', 'pbtv_live_stream_admin_menu' );

/**
 * Renders the enable/disable checkbox.
 *
 * @return void
 */
function pbtv_live_stream_render_enabled_field(): void {
	?>
	<label>
		<input type="checkbox" id="pbtv_live_stream_enabled" name="pbtv_live_stream_enabled" value="1" <?php checked( (bool) get_option( 'pbtv_live_stream_enabled', false ) ); ?>>
		<?php esc_html_e( 'Show the floating live stream player on every page of the site', 'pbtv' ); ?>
	</label>
	<?php
}

/**
 * Renders the embed code textarea and the URL it resolves to.
 *
 * @return void
 */
function pbtv_live_stream_render_embed_field(): void {
	$embed = (string) get_option( 'pbtv_live_stream_embed', '' );
	$url   = pbtv_live_stream_embed_url( $embed );
	?>
	<textarea id="pbtv_live_stream_embed" name="pbtv_live_stream_embed" rows="6" class="large-text code" aria-describedby="pbtv_live_stream_embed_description"><?php echo esc_textarea( $embed ); ?></textarea>
	<p class="description" id="pbtv_live_stream_embed_description">
		<?php esc_html_e( 'In StreamYard, open the broadcast, click "Share" > "Embed" and paste the <iframe> code here. The bare watch URL is accepted too.', 'pbtv' ); ?>
	</p>
	<?php if ( $url ) : ?>
		<p>
			<?php esc_html_e( 'Player URL:', 'pbtv' ); ?>
			<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><code><?php echo esc_html( $url ); ?></code></a>
		</p>
	<?php endif; ?>
	<?php
}

/**
 * Renders the "Transmissão" settings page.
 *
 * @return void
 */
function pbtv_live_stream_render_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<?php settings_errors(); ?>
		<form action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" method="post">
			<?php
			settings_fields( PBTV_LIVE_STREAM_PAGE );
			do_settings_sections( PBTV_LIVE_STREAM_PAGE );
			submit_button();
			?>
		</form>
	</div>
	<?php
}

/**
 * Enqueues the floating player assets, only when the live stream is on.
 *
 * @return void
 */
function pbtv_live_stream_enqueue_assets(): void {
	if ( ! pbtv_live_stream_active_url() ) {
		return;
	}

	$version = wp_get_theme()->get( 'Version' );

	wp_enqueue_style(
		'pbtv-live-stream',
		get_theme_file_uri( 'assets/css/live-stream.css' ),
		array(),
		$version
	);

	wp_enqueue_script(
		'pbtv-live-stream',
		get_theme_file_uri( 'assets/js/live-stream.js' ),
		array(),
		$version,
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
}

add_action( 'wp_enqueue_scripts', 'pbtv_live_stream_enqueue_assets' );

/**
 * Prints the floating live stream player on every front-end page.
 *
 * @return void
 */
function pbtv_live_stream_render_player(): void {
	$url = pbtv_live_stream_active_url();

	if ( ! $url ) {
		return;
	}

	$icon = static fn( string $path ): string => '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg>';
	?>
	<aside class="pbtv-live" data-pbtv-live data-stream-key="<?php echo esc_attr( md5( $url ) ); ?>" aria-label="<?php esc_attr_e( 'Live stream', 'pbtv' ); ?>">
		<div class="pbtv-live__bar">
			<button type="button" class="pbtv-live__handle" data-pbtv-live-handle aria-label="<?php esc_attr_e( 'Move player. Drag it or use the arrow keys.', 'pbtv' ); ?>">
				<span class="pbtv-live__badge"><?php esc_html_e( 'Live', 'pbtv' ); ?></span>
				<span class="pbtv-live__title"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
			</button>
			<div class="pbtv-live__actions">
				<button type="button" class="pbtv-live__action" data-pbtv-live-action="minimize" aria-pressed="false" aria-label="<?php esc_attr_e( 'Minimize player', 'pbtv' ); ?>">
					<?php echo $icon( '<path d="M5 12h14"/>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup. ?>
				</button>
				<button type="button" class="pbtv-live__action" data-pbtv-live-action="expand" aria-pressed="false" aria-label="<?php esc_attr_e( 'Expand player', 'pbtv' ); ?>">
					<?php echo $icon( '<path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup. ?>
				</button>
				<button type="button" class="pbtv-live__action" data-pbtv-live-action="close" aria-label="<?php esc_attr_e( 'Close player', 'pbtv' ); ?>">
					<?php echo $icon( '<path d="M18 6 6 18M6 6l12 12"/>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup. ?>
				</button>
			</div>
		</div>
		<div class="pbtv-live__frame">
			<iframe
				src="<?php echo esc_url( $url ); ?>"
				title="<?php esc_attr_e( 'Live stream', 'pbtv' ); ?>"
				allow="autoplay; fullscreen; picture-in-picture; encrypted-media"
				referrerpolicy="strict-origin-when-cross-origin"
			></iframe>
		</div>
	</aside>
	<button type="button" class="pbtv-live-launcher" data-pbtv-live-launcher hidden>
		<span class="pbtv-live__badge"><?php esc_html_e( 'Live', 'pbtv' ); ?></span>
		<?php esc_html_e( 'Watch the live stream', 'pbtv' ); ?>
	</button>
	<?php
}

add_action( 'wp_footer', 'pbtv_live_stream_render_player' );
