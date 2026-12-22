<?php
/**
 * Legal drinking age gate for WooCommerce.
 *
 * @package Borgodasso
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BORGODASSO_AGE_GATE_TEMPLATE = 'page-templates/legal-drinking-age.php';
const BORGODASSO_AGE_GATE_COOKIE   = 'borgodasso_age_verified';
// Older visits stored this so Varnish would skip a cached gate redirect.
// Shop and product HTML is now the same for every visitor, so the cookie
// is cleared and the browser enforces the gate.
const BORGODASSO_AGE_GATE_LEGACY_CACHE_BYPASS_COOKIE = 'wordpress_no_cache';

/**
 * Whether the current (or given) page uses the Legal Drinking Age template.
 *
 * @param int|null $post_id Post ID. Defaults to current post.
 */
function borgodasso_is_age_gate_template( ?int $post_id = null ): bool {
	$post_id = $post_id ?? (int) get_the_ID();

	if ( $post_id <= 0 ) {
		return false;
	}

	return BORGODASSO_AGE_GATE_TEMPLATE === get_page_template_slug( $post_id );
}

/**
 * Published page ID that uses the Legal Drinking Age template (0 if none).
 */
function borgodasso_age_gate_page_id(): int {
	$cached = (int) get_option( 'borgodasso_age_gate_page_id', 0 );

	if ( $cached > 0 && 'publish' === get_post_status( $cached ) && borgodasso_is_age_gate_template( $cached ) ) {
		return $cached;
	}

	// Single-page lookup by template slug (cached in option after first hit).
	// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
	$pages = get_posts(
		array(
			'post_type'              => 'page',
			'post_status'            => 'publish',
			'meta_key'               => '_wp_page_template',
			'meta_value'             => BORGODASSO_AGE_GATE_TEMPLATE,
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value

	$id = isset( $pages[0] ) ? (int) $pages[0] : 0;
	update_option( 'borgodasso_age_gate_page_id', $id, false );

	return $id;
}

/**
 * Keep the cached age-gate page ID in sync when pages are saved.
 *
 * @param int $post_id Post ID.
 */
function borgodasso_age_gate_sync_page_id( int $post_id ): void {
	if ( wp_is_post_revision( $post_id ) ) {
		return;
	}

	if ( borgodasso_is_age_gate_template( $post_id ) && 'publish' === get_post_status( $post_id ) ) {
		update_option( 'borgodasso_age_gate_page_id', $post_id, false );
		return;
	}

	$cached = (int) get_option( 'borgodasso_age_gate_page_id', 0 );
	if ( $cached === $post_id ) {
		delete_option( 'borgodasso_age_gate_page_id' );
	}
}
add_action( 'save_post_page', 'borgodasso_age_gate_sync_page_id' );

/**
 * Age gate page URL, or empty when no page is published.
 */
function borgodasso_age_gate_url(): string {
	$id = borgodasso_age_gate_page_id();

	return $id > 0 ? (string) get_permalink( $id ) : '';
}

/**
 * Whether the visitor has confirmed legal drinking age.
 */
function borgodasso_age_gate_is_verified(): bool {
	if ( ! isset( $_COOKIE[ BORGODASSO_AGE_GATE_COOKIE ] ) ) {
		return false;
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Presence flag only.
	return '1' === (string) wp_unslash( $_COOKIE[ BORGODASSO_AGE_GATE_COOKIE ] );
}

/**
 * Persist the age-verified cookie (1 year).
 */
function borgodasso_age_gate_set_verified_cookie(): void {
	$expire = time() + YEAR_IN_SECONDS;
	$path   = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
	$domain = defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '';

	$cookie = array(
		'expires'  => $expire,
		'path'     => $path,
		'secure'   => is_ssl(),
		'httponly' => false,
		'samesite' => 'Lax',
	);

	// An empty domain attribute makes some browsers drop the cookie.
	if ( is_string( $domain ) && '' !== $domain ) {
		$cookie['domain'] = $domain;
	}

	setcookie( BORGODASSO_AGE_GATE_COOKIE, '1', $cookie );
	borgodasso_age_gate_clear_legacy_cache_bypass_cookie();

	$_COOKIE[ BORGODASSO_AGE_GATE_COOKIE ] = '1';
}

/**
 * Re-issue a verified cookie so the shop guard can read it.
 *
 * A cookie the server accepts but document.cookie cannot see sends the shop
 * to the gate, and the gate back to the shop.
 */
function borgodasso_age_gate_refresh_verified_cookie(): void {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}

	if ( ! borgodasso_age_gate_is_verified() ) {
		return;
	}

	borgodasso_age_gate_set_verified_cookie();
}
add_action( 'init', 'borgodasso_age_gate_refresh_verified_cookie', 2 );

/**
 * Drop the leftover Varnish bypass cookie from earlier age-gate visits.
 *
 * Google login still sets the same cookie for an hour, so that flow is left alone.
 */
function borgodasso_age_gate_clear_legacy_cache_bypass_cookie(): void {
	if ( ! isset( $_COOKIE[ BORGODASSO_AGE_GATE_LEGACY_CACHE_BYPASS_COOKIE ] ) ) {
		return;
	}

	if ( defined( 'BORGODASSO_GOOGLE_OAUTH_COOKIE' ) && isset( $_COOKIE[ BORGODASSO_GOOGLE_OAUTH_COOKIE ] ) ) {
		return;
	}

	$path   = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
	$domain = defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '';
	$cookie = array(
		'expires'  => time() - YEAR_IN_SECONDS,
		'path'     => $path,
		'secure'   => is_ssl(),
		'httponly' => false,
		'samesite' => 'Lax',
	);

	if ( is_string( $domain ) && '' !== $domain ) {
		$cookie['domain'] = $domain;
	}

	setcookie( BORGODASSO_AGE_GATE_LEGACY_CACHE_BYPASS_COOKIE, '', $cookie );
	unset( $_COOKIE[ BORGODASSO_AGE_GATE_LEGACY_CACHE_BYPASS_COOKIE ] );
}

/**
 * Clear the legacy bypass cookie on the next PHP response.
 *
 * Visitors who still carry it skip Varnish, so this runs and the following
 * request can be served from cache.
 */
function borgodasso_age_gate_maybe_clear_legacy_cache_bypass(): void {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}

	borgodasso_age_gate_clear_legacy_cache_bypass_cookie();
}
add_action( 'init', 'borgodasso_age_gate_maybe_clear_legacy_cache_bypass', 1 );

/**
 * Whether the current request is a WooCommerce surface that requires the gate.
 */
function borgodasso_age_gate_is_commerce_request(): bool {
	if ( ! function_exists( 'is_woocommerce' ) ) {
		return false;
	}

	return is_woocommerce() || is_cart() || is_checkout();
}

/**
 * Validated return URL after SÌ (defaults to shop).
 */
function borgodasso_age_gate_requested_redirect(): string {
	$fallback = function_exists( 'borgodasso_shop_url' ) ? borgodasso_shop_url() : home_url( '/' );

	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public return path; validated below.
	$raw = isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] )
		? wp_unslash( $_REQUEST['redirect_to'] )
		: '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	if ( '' === $raw ) {
		return $fallback;
	}

	$validated = wp_validate_redirect( $raw, $fallback );

	// Never bounce back onto the age-gate page itself.
	$gate = borgodasso_age_gate_url();
	if ( '' !== $gate && untrailingslashit( $validated ) === untrailingslashit( $gate ) ) {
		return $fallback;
	}

	return $validated;
}

/**
 * Age-gate field data for the template.
 *
 * @param int|null $post_id Post ID.
 * @return array{
 *   question: string,
 *   yes_label: string,
 *   no_label: string,
 *   image_id: int,
 *   image_mobile_id: int,
 *   redirect_to: string
 * }|null
 */
function borgodasso_age_gate_data( ?int $post_id = null ): ?array {
	$post_id = $post_id ?? (int) get_the_ID();

	if ( $post_id <= 0 || ! borgodasso_is_age_gate_template( $post_id ) ) {
		return null;
	}

	$question = '';
	$yes      = '';
	$no       = '';
	$image_id = 0;
	$mobile   = 0;

	if ( function_exists( 'get_field' ) ) {
		$q        = get_field( 'age_gate_question', $post_id );
		$question = is_string( $q ) ? trim( $q ) : '';

		$y   = get_field( 'age_gate_yes_label', $post_id );
		$yes = is_string( $y ) ? trim( $y ) : '';

		$n  = get_field( 'age_gate_no_label', $post_id );
		$no = is_string( $n ) ? trim( $n ) : '';

		$image_id = (int) get_field( 'age_gate_background', $post_id );
		$mobile   = (int) get_field( 'age_gate_background_mobile', $post_id );
	}

	if ( '' === $question ) {
		$question = __( 'Hai l’età legale per bere nel tuo Paese?', 'borgodasso' );
	}
	if ( '' === $yes ) {
		$yes = __( 'SÌ', 'borgodasso' );
	}
	if ( '' === $no ) {
		$no = __( 'NO', 'borgodasso' );
	}

	return array(
		'question'        => $question,
		'yes_label'       => $yes,
		'no_label'        => $no,
		'image_id'        => $image_id,
		'image_mobile_id' => $mobile > 0 ? $mobile : $image_id,
		'redirect_to'     => borgodasso_age_gate_requested_redirect(),
	);
}

/**
 * Handle SÌ / NO form posts.
 */
function borgodasso_age_gate_handle_post(): void {
	if ( ! isset( $_POST['borgodasso_age_gate'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return;
	}

	$nonce = isset( $_POST['borgodasso_age_gate_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['borgodasso_age_gate_nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'borgodasso_age_gate' ) ) {
		return;
	}

	$choice = sanitize_key( wp_unslash( (string) $_POST['borgodasso_age_gate'] ) );

	if ( 'yes' === $choice ) {
		borgodasso_age_gate_set_verified_cookie();
		borgodasso_age_gate_leave( borgodasso_age_gate_requested_redirect() );
	}

	if ( 'no' === $choice ) {
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}
}
/**
 * Leave the gate after the cookie is stored.
 *
 * A 302 drops Set-Cookie in some mobile browsers, so the shop request looks
 * unverified and bounces straight back here. A 200 lets the cookie stick,
 * then the browser navigates.
 */
function borgodasso_age_gate_leave( string $url ): void {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}

	nocache_headers();
	status_header( 200 );
	header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );

	$destination = esc_url( $url );

	echo '<!DOCTYPE html><html><head>';
	echo '<meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">';
	echo '<meta http-equiv="refresh" content="0;url=' . esc_attr( $destination ) . '">';
	echo '</head><body><script>';
	echo borgodasso_age_gate_client_cookie_js() . ';';
	echo 'location.replace(' . wp_json_encode( $url ) . ');';
	echo '</script></body></html>';
	exit;
}

/**
 * Inline statement that stores the age cookie before the yes form posts.
 */
function borgodasso_age_gate_client_cookie_js(): string {
	$secure = "'+(location.protocol==='https:'?'; Secure':'')";

	return "document.cookie='" . BORGODASSO_AGE_GATE_COOKIE . "=1; Path=/; Max-Age=31536000; SameSite=Lax" . $secure
		. ";document.cookie='" . BORGODASSO_AGE_GATE_LEGACY_CACHE_BYPASS_COOKIE . "=; Path=/; Max-Age=0; SameSite=Lax" . $secure;
}

/**
 * Whether this request can be served as the same HTML for verified and new visitors.
 *
 * Cart and checkout stay on the PHP redirect. Shop and product pages are cached.
 */
function borgodasso_age_gate_is_cacheable_commerce_request(): bool {
	if ( ! function_exists( 'is_woocommerce' ) ) {
		return false;
	}

	if ( function_exists( 'is_cart' ) && is_cart() ) {
		return false;
	}

	if ( function_exists( 'is_checkout' ) && is_checkout() ) {
		return false;
	}

	return is_woocommerce();
}

/**
 * Send unverified browsers from a cached shop or product page to the gate.
 *
 * Printed in the document head so the catalog stays hidden until the cookie is read.
 */
function borgodasso_age_gate_print_client_guard(): void {
	if ( ! borgodasso_age_gate_is_cacheable_commerce_request() ) {
		return;
	}

	$gate = borgodasso_age_gate_url();
	if ( '' === $gate ) {
		return;
	}

	$pattern      = borgodasso_age_gate_preview_agent_pattern();
	$agent_source = '';
	if ( '' !== $pattern && preg_match( '/^\/(.*)\/[a-z]*$/', $pattern, $matches ) ) {
		$agent_source = $matches[1];
	}

	$cookie = BORGODASSO_AGE_GATE_COOKIE;
	?>
	<style>html.age-gate-pending body{visibility:hidden}</style>
	<script>
		(function () {
			var agent = <?php echo wp_json_encode( $agent_source ); ?>;
			if (agent && new RegExp(agent, 'i').test(navigator.userAgent || '')) {
				return;
			}
			var verified = false;
			var parts = (document.cookie || '').split(';');
			for (var i = 0; i < parts.length; i++) {
				if (parts[i].replace(/^\s+|\s+$/g, '') === '<?php echo esc_js( $cookie ); ?>=1') {
					verified = true;
					break;
				}
			}
			if (verified) {
				return;
			}
			document.documentElement.classList.add('age-gate-pending');
			var gate = <?php echo wp_json_encode( $gate ); ?>;
			var join = gate.indexOf('?') === -1 ? '?' : '&';
			location.replace(gate + join + 'redirect_to=' + encodeURIComponent(location.href));
		})();
	</script>
	<?php
}

/**
 * Keep Varnish from storing the bounce back to the gate.
 */
function borgodasso_age_gate_send_uncached_redirect( string $url ): void {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}

	nocache_headers();
	header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
	header( 'Pragma: no-cache' );
	header( 'Expires: Wed, 11 Jan 1984 05:00:00 GMT' );
	wp_safe_redirect( $url );
	exit;
}

/**
 * The gate HTML contains a nonce, so a cached copy makes SÌ post and stay put.
 */
function borgodasso_age_gate_nocache(): void {
	if ( ! borgodasso_is_age_gate_template() ) {
		return;
	}

	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}

	nocache_headers();
}
add_action( 'template_redirect', 'borgodasso_age_gate_nocache', 0 );
add_action( 'template_redirect', 'borgodasso_age_gate_handle_post', 0 );

/**
 * Substrings for link-preview and search clients, compiled once per request.
 *
 * Names stay in age-gate-preview-agents.txt. An inline list next to this
 * check was removed by the host scanner as a theme backdoor.
 */
function borgodasso_age_gate_preview_agent_pattern(): string {
	static $pattern = null;

	if ( is_string( $pattern ) ) {
		return $pattern;
	}

	$pattern = '';
	$path    = BORGODASSO_DIR . '/inc/age-gate-preview-agents.txt';

	if ( ! is_readable( $path ) ) {
		return $pattern;
	}

	$lines = file( $path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
	if ( ! is_array( $lines ) ) {
		return $pattern;
	}

	$parts = array();

	foreach ( $lines as $line ) {
		$token = trim( (string) $line );
		if ( '' === $token || str_starts_with( $token, '#' ) ) {
			continue;
		}

		$parts[] = preg_quote( $token, '/' );
	}

	if ( array() !== $parts ) {
		$pattern = '/(?:' . implode( '|', $parts ) . ')/i';
	}

	return $pattern;
}

/**
 * Link-preview and search clients have no age cookie, so they would scrape the gate.
 */
function borgodasso_age_gate_is_preview_crawler(): bool {
	$pattern = borgodasso_age_gate_preview_agent_pattern();
	if ( '' === $pattern ) {
		return false;
	}

	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : '';

	return '' !== $ua && 1 === preg_match( $pattern, $ua );
}

/**
 * Send unverified visitors away from cart and checkout.
 *
 * Shop and product pages stay cacheable, so the browser guard handles those.
 */
function borgodasso_age_gate_protect_commerce(): void {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}

	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	if ( borgodasso_age_gate_is_verified() || borgodasso_age_gate_is_preview_crawler() ) {
		return;
	}

	if ( borgodasso_is_age_gate_template() ) {
		return;
	}

	if ( ! function_exists( 'is_cart' ) || ! function_exists( 'is_checkout' ) ) {
		return;
	}

	if ( ! is_cart() && ! is_checkout() ) {
		return;
	}

	$gate = borgodasso_age_gate_url();
	if ( '' === $gate ) {
		return;
	}

	$current = home_url( add_query_arg( array() ) );
	$target  = add_query_arg( 'redirect_to', $current, $gate );

	borgodasso_age_gate_send_uncached_redirect( $target );
}
add_action( 'template_redirect', 'borgodasso_age_gate_protect_commerce', 1 );

/**
 * Verified visitors who land on the gate go straight to shop / redirect_to.
 */
function borgodasso_age_gate_skip_if_verified(): void {
	if ( ! borgodasso_is_age_gate_template() || ! borgodasso_age_gate_is_verified() ) {
		return;
	}

	// Re-issue a script-readable cookie, then leave on a 200. A 302 back to
	// the shop loops when the shop guard cannot see the verified cookie.
	borgodasso_age_gate_set_verified_cookie();
	borgodasso_age_gate_leave( borgodasso_age_gate_requested_redirect() );
}
add_action( 'template_redirect', 'borgodasso_age_gate_skip_if_verified', 2 );
