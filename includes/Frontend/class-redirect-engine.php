<?php
/**
 * Redirect Engine
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Nexura_Short_Links_Redirect_Engine {
	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'template_redirect', array( $this, 'process_redirect' ), 1 );
	}
	/**
	 * Process the redirect if a short link matches.
	 */
	public function process_redirect() {
		if ( is_admin() ) {
			return;
		}
		// Percent-encoded characters must survive (non-Latin slugs, forwarded parameters), so sanitize_text_field() cannot be used here.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only used in prepared queries and in URLs that are escaped on output.
		$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$uri_parts    = explode( '?', $request_uri, 2 );
		$request_path = trim( $uri_parts[0], '/' );
		$query_string = isset( $uri_parts[1] ) ? $uri_parts[1] : '';
		$home_path    = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home_path && 0 === strpos( $request_path . '/', $home_path . '/' ) ) {
			$request_path = substr( $request_path, strlen( $home_path ) );
		}
		$slug = trim( (string) $request_path, '/' );
		if ( '' === $slug ) {
			return;
		}
		global $wpdb;
		$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		// Query for the slug and custom domain
		// First try exact match on custom domain, then fallback to empty custom domain
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$link = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}nexura_links WHERE slug = %s AND custom_domain = %s AND status = 'active' LIMIT 1", $slug, $host ) );
		if ( ! $link ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$link = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}nexura_links WHERE slug = %s AND (custom_domain = '' OR custom_domain IS NULL) AND status = 'active' LIMIT 1", $slug ) );
		}
		if ( ! $link ) {
			return; // No active link found, let WordPress handle the 404 or routing normally
		}
		$settings   = get_option( 'nexura_settings', array() );
		$ip_address = $this->get_request_ip( $settings );
		// Keep browsers and proxies from caching the response; a cached redirect would bypass tracking, routing and expiry.
		nocache_headers();
		// Check Blocked IPs
		$blocked_ips_str = isset( $settings['blocked_ips'] ) ? $settings['blocked_ips'] : '';
		if ( ! empty( $blocked_ips_str ) ) {
			// Handle comma or newline separated
			$blocked_ips_str = str_replace( ',', "\n", $blocked_ips_str );
			$blocked_ips     = array_map( 'trim', explode( "\n", str_replace( "\r", '', $blocked_ips_str ) ) );
			if ( in_array( $ip_address, $blocked_ips, true ) ) {
				wp_die( esc_html__( 'Access Denied', 'nexura-short-links' ), esc_html__( 'Access Denied', 'nexura-short-links' ), array( 'response' => 403 ) );
			}
		}
		// Check Expiration
		if ( ! empty( $link->expire_at ) && current_time( 'Y-m-d H:i:s' ) > $link->expire_at ) {
			wp_die( esc_html__( 'This link has expired.', 'nexura-short-links' ), esc_html__( 'Link Expired', 'nexura-short-links' ), array( 'response' => 410 ) );
		}
		// Check Password Protection
		if ( ! empty( $link->password ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( isset( $_POST['nexura_password'] ) && hash_equals( $link->password, sanitize_text_field( wp_unslash( $_POST['nexura_password'] ) ) ) ) {
				// Password correct, proceed
			} else {
				$this->render_password_form( $link );
				exit;
			}
		}
		// -------------------------------------------------------
		// Detect visitor device & country FIRST (needed for both
		// traffic routing AND click logging).
		// -------------------------------------------------------
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		// Bots, link-preview fetchers and HEAD requests are redirected, but never routed or logged.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$is_head = isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === $_SERVER['REQUEST_METHOD'];
		if ( $is_head || preg_match( '/(?<!cu)bot|crawl|slurp|spider|mediapartners|facebookexternalhit|meta-externalagent|whatsapp\/|embedly|lighthouse|headlesschrome|^curl\/|^wget\/|python-requests/i', $user_agent ) ) {
			$this->do_redirect( $link, $link->target_url, $query_string, $settings );
		}

		// Device detection. Tablets first: iPads also send "Mobile", and Android tablets are Android without "Mobile".
		$device = 'Desktop';
		if ( preg_match( '/Tablet|iPad|Playbook|Kindle|Silk(?!.*Mobile)|Android(?!.*Mobile)/i', $user_agent ) ) {
			$device = 'Tablet';
		} elseif ( preg_match( '/Mobile|Android|iPhone|iPod|BlackBerry|Windows Phone/i', $user_agent ) ) {
			$device = 'Mobile';
		}

		// Country detection — the external geo API is only needed for a country rule or for non-anonymous analytics.
		$anonymise          = isset( $settings['anonymise_clicks'] ) ? $settings['anonymise_clicks'] : 'do_not_anonymise';
		$needs_country_rule = false;
		if ( ! empty( $link->routing_rules ) ) {
			$parsed_rules = json_decode( $link->routing_rules, true );
			if ( is_array( $parsed_rules ) ) {
				foreach ( $parsed_rules as $r ) {
					if ( isset( $r['type'] ) && 'country' === $r['type'] ) {
						$needs_country_rule = true;
						break;
					}
				}
			}
		}
		$country = 'Unknown';
		if ( $needs_country_rule || ( $link->is_tracking && 'anonymise_all' !== $anonymise ) ) {
			$country = $this->get_visitor_country( $ip_address );
		}

		// Log the click
		if ( $link->is_tracking ) {
			$this->log_click( $link, $ip_address, $user_agent, $device, $country, $settings );
		}

		// Handle Traffic Routing
		$target_url = $link->target_url;
		if ( ! empty( $link->routing_rules ) ) {
			$rules = json_decode( $link->routing_rules, true );
			if ( is_array( $rules ) ) {
				foreach ( $rules as $rule ) {
					if ( 'country' === $rule['type'] && strtoupper( $country ) === strtoupper( $rule['value'] ) ) {
						$target_url = $rule['url'];
						break;
					} elseif ( 'device' === $rule['type'] && strtolower( $device ) === strtolower( $rule['value'] ) ) {
						$target_url = $rule['url'];
						break;
					}
				}
			}
		}
		$this->do_redirect( $link, $target_url, $query_string, $settings );
	}
	/**
	 * Append a query string to a URL, keeping an existing query and fragment intact.
	 *
	 * @param string $url   URL.
	 * @param string $query Query string without the leading "?".
	 * @return string
	 */
	private function append_query( $url, $query ) {
		if ( '' === $query ) {
			return $url;
		}
		$parts    = explode( '#', $url, 2 );
		$fragment = isset( $parts[1] ) ? '#' . $parts[1] : '';
		$base     = rtrim( $parts[0], '?&' );
		return $base . ( false === strpos( $base, '?' ) ? '?' : '&' ) . $query . $fragment;
	}
	/**
	 * Add forwarded and UTM parameters, send the visitor to the destination and stop.
	 *
	 * @param object $link         Link row object.
	 * @param string $target_url   Destination URL.
	 * @param string $query_string Raw query string of the request.
	 * @param array  $settings     Plugin settings.
	 */
	private function do_redirect( $link, $target_url, $query_string, $settings ) {
		if ( $link->forward_params ) {
			$target_url = $this->append_query( $target_url, $query_string );
		}
		$utms = array();
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $utm_key ) {
			if ( ! empty( $link->$utm_key ) ) {
				$utms[ $utm_key ] = $link->$utm_key;
			}
		}
		$target_url = $this->append_query( $target_url, http_build_query( $utms, '', '&' ) );
		if ( 'cloak' === $link->type ) {
			$this->render_cloak_page( $target_url, $link->title, $link->is_nofollow, $settings );
			exit;
		} elseif ( 'meta' === $link->type ) {
			$this->render_meta_page( $target_url, $link->title, $link->is_nofollow, $settings );
			exit;
		}
		$status_code = in_array( $link->type, array( '301', '302', '307' ), true ) ? (int) $link->type : 307;
		// After the password form, 303 makes the browser switch to GET. A 307 would re-send the password to the destination.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST['nexura_password'] ) ) {
			$status_code = 303;
		}
		if ( $link->is_nofollow ) {
			header( 'X-Robots-Tag: noindex, nofollow', true );
		}
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Short links intentionally redirect to external destinations.
		wp_redirect( $target_url, $status_code );
		exit;
	}
	/**
	 * Detect the visitor's country code (ISO 3166-1 alpha-2).
	 *
	 * Priority:
	 *  1. Cloudflare CF-IPCountry header (zero latency).
	 *  2. X-Country-Code header (some proxies / CDNs).
	 *  3. ip-api.com free JSON API with a 24-hour transient cache per IP.
	 *  4. Fallback: 'Unknown'.
	 *
	 * External service used: ip-api.com (https://ip-api.com)
	 * Data sent: visitor IP address. No API key required.
	 * Caching: result cached in WordPress transients for 24 hours per IP.
	 *
	 * @param string $ip_address Visitor IP address.
	 * @return string Two-letter country code or 'Unknown'.
	 */
	private function get_visitor_country( $ip_address ) {
		// 1. Cloudflare header — instant, no API call needed.
		if ( ! empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
			$cf_country = strtoupper( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) );
			if ( 'XX' !== $cf_country && 2 === strlen( $cf_country ) ) {
				return $cf_country;
			}
		}
		// 2. Generic header some load-balancers/CDNs set.
		if ( ! empty( $_SERVER['HTTP_X_COUNTRY_CODE'] ) ) {
			$hdr_country = strtoupper( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_COUNTRY_CODE'] ) ) );
			if ( 2 === strlen( $hdr_country ) ) {
				return $hdr_country;
			}
		}
		// Skip API for local / reserved IPs.
		if ( $this->is_local_ip( $ip_address ) ) {
			return 'Unknown';
		}
		// 3. ip-api.com — cached per IP for 24 hours.
		$transient_key = 'nexura_geo_' . md5( $ip_address );
		$cached        = get_transient( $transient_key );
		if ( false !== $cached ) {
			return $cached;
		}
		$response = wp_remote_get(
			'http://ip-api.com/json/' . rawurlencode( $ip_address ) . '?fields=countryCode',
			array(
				'timeout'    => 3,
				'user-agent' => 'nexura-short-links/' . NEXURA_SHORT_LINKS_VERSION,
			)
		);
		$country = 'Unknown';
		if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( ! empty( $body['countryCode'] ) && 2 === strlen( $body['countryCode'] ) ) {
				$country = strtoupper( $body['countryCode'] );
			}
		}
		// Cache for 24 hours — IP country rarely changes. Failed lookups are retried after an hour.
		set_transient( $transient_key, $country, 'Unknown' === $country ? HOUR_IN_SECONDS : DAY_IN_SECONDS );
		return $country;
	}
	/**
	 * Check whether an IP is a local / private / reserved address.
	 * We skip the geo API for these since they are not routable on the internet.
	 *
	 * @param string $ip IP address string.
	 * @return bool
	 */
	private function is_local_ip( $ip ) {
		return in_array(
			filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ),
			array( false, null ),
			true
		);
	}
	/**
	 * Render Password Form.
	 */
	private function render_password_form( $link ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$error = isset( $_POST['nexura_password'] ) ? '<p style="color:red; margin-bottom: 15px;">' . esc_html__( 'Incorrect password.', 'nexura-short-links' ) . '</p>' : '';
		$title = $link->title ? $link->title : __( 'Protected Link', 'nexura-short-links' );
		status_header( 200 );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?> style="height: 100%;">
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="robots" content="noindex, nofollow">
			<title><?php echo esc_html( $title ); ?></title>
			<meta name="viewport" content="width=device-width, initial-scale=1">
		</head>
		<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen-Sans, Ubuntu, Cantarell, 'Helvetica Neue', sans-serif; background: #f1f5f9; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0;">
			<div class="nsl-box" style="background: #fff; padding: 40px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); text-align: center; max-width: 400px; width: 90%;">
				<h2 style="margin-top:0; color: #1e293b;"><?php esc_html_e( 'Enter Password', 'nexura-short-links' ); ?></h2>
				<p style="color: #64748b; margin-bottom: 25px;"><?php esc_html_e( 'This link is password protected.', 'nexura-short-links' ); ?></p>
				<?php echo wp_kses_post( $error ); ?>
				<form method="post">
					<input type="password" name="nexura_password" placeholder="<?php esc_attr_e( 'Password', 'nexura-short-links' ); ?>" required style="width: 100%; padding: 12px; border: 1px solid #cbd5e1; border-radius: 6px; margin-bottom: 15px; box-sizing: border-box;">
					<button type="submit" style="background: #5b5cff; color: #fff; border: none; padding: 12px; border-radius: 6px; width: 100%; cursor: pointer; font-size: 16px; font-weight: 500;"><?php esc_html_e( 'Access Link', 'nexura-short-links' ); ?></button>
				</form>
			</div>
		</body>
		</html>
		<?php
	}
	/**
	 * Render Cloak Page (Iframe).
	 */
	private function render_cloak_page( $target_url, $title, $is_nofollow, $settings ) {
		$title = $title ? $title : __( 'Loading...', 'nexura-short-links' );
		status_header( 200 );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<title><?php echo esc_html( $title ); ?></title>
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<?php if ( $is_nofollow ) : ?>
				<meta name="robots" content="noindex, nofollow">
			<?php endif; ?>
			<?php $this->render_tracking_pixels( $settings ); ?>
		</head>
		<body style="margin: 0; padding: 0; height: 100vh; overflow: hidden;">
			<iframe src="<?php echo esc_url( $target_url ); ?>" sandbox="allow-scripts allow-same-origin allow-forms allow-popups" style="width: 100%; height: 100%; border: none;"></iframe>
		</body>
		</html>
		<?php
	}
	/**
	 * Render Meta Refresh Page.
	 */
	private function render_meta_page( $target_url, $title, $is_nofollow, $settings ) {
		$title = $title ? $title : __( 'Redirecting...', 'nexura-short-links' );
		// Give the tracking pixels a moment to fire before leaving the page.
		$delay = empty( $settings['fb_pixel'] ) && empty( $settings['ga_id'] ) ? 0 : 1;
		status_header( 200 );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<title><?php echo esc_html( $title ); ?></title>
			<meta http-equiv="refresh" content="<?php echo esc_attr( $delay ); ?>;url=<?php echo esc_url( $target_url ); ?>">
			<?php if ( $is_nofollow ) : ?>
				<meta name="robots" content="noindex, nofollow">
			<?php endif; ?>
			<?php $this->render_tracking_pixels( $settings ); ?>
		</head>
		<body>
			<p><?php esc_html_e( 'If you are not redirected automatically, follow this link:', 'nexura-short-links' ); ?> <a href="<?php echo esc_url( $target_url ); ?>"><?php echo esc_html( $target_url ); ?></a></p>
		</body>
		</html>
		<?php
	}
	/**
	 * Output tracking pixels (FB/GA) if configured.
	 */
	private function render_tracking_pixels( $settings ) {
		if ( ! empty( $settings['fb_pixel'] ) ) {
			$fb_id = $settings['fb_pixel'];
			?>
			<!-- Meta Pixel Code -->
			<?php echo '<scr' . 'ipt>'; ?>
			!function(f,b,e,v,n,t,s)
			{if(f.fbq)return;n=f.fbq=function(){n.callMethod?
			n.callMethod.apply(n,arguments):n.queue.push(arguments)};
			if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
			n.queue=[];t=b.createElement(e);t.async=!0;
			t.src=v;s=b.getElementsByTagName(e)[0];
			s.parentNode.insertBefore(t,s)}(window, document,'script',
			'https://connect.facebook.net/en_US/fbevents.js');
			fbq('init', '<?php echo esc_js( $fb_id ); ?>');
			fbq('track', 'PageView');
			<?php echo '</scr' . 'ipt>'; ?>
			<noscript><img height='1' width='1' style='display:none' src='https://www.facebook.com/tr?id=<?php echo esc_attr( $fb_id ); ?>&ev=PageView&noscript=1'/></noscript>
			<!-- End Meta Pixel Code -->
			<?php
		}
		if ( ! empty( $settings['ga_id'] ) ) {
			$ga_id = $settings['ga_id'];
			?>
			<!-- Google Analytics -->
			<?php echo '<scr' . 'ipt async src="https://www.googletagmanager.com/gtag/js?id=' . esc_attr( $ga_id ) . '"></scr' . 'ipt>'; ?>
			<?php echo '<scr' . 'ipt>'; ?>
				window.dataLayer = window.dataLayer || [];
				function gtag(){dataLayer.push(arguments);}
				gtag('js', new Date());
				gtag('config', '<?php echo esc_js( $ga_id ); ?>');
			<?php echo '</scr' . 'ipt>'; ?>
			<!-- End Google Analytics -->
			<?php
		}
	}
	/**
	 * Helper to get Request IP Address based on settings.
	 */
	private function get_request_ip( $settings = array() ) {
		$ip_method = isset( $settings['get_ips_method'] ) ? $settings['get_ips_method'] : 'remote_addr';
		$ip_address = '';
		if ( 'recommended' === $ip_method ) {
			$remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			if ( ! empty( $remote_addr ) && ! $this->is_local_ip( $remote_addr ) ) {
				$ip_address = $remote_addr;
			} elseif ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
				$ip_address = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
			} elseif ( ! empty( $_SERVER['HTTP_X_REAL_IP'] ) ) {
				$ip_address = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ) );
			} elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
				$ip_address = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
			} else {
				$ip_address = $remote_addr;
			}
		} elseif ( 'x_forwarded' === $ip_method && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$ip_address = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
		} elseif ( 'cloudflare' === $ip_method && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$ip_address = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		} elseif ( 'x_real_ip' === $ip_method && ! empty( $_SERVER['HTTP_X_REAL_IP'] ) ) {
			$ip_address = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ) );
		} else {
			$ip_address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		}
		// In some cases, HTTP_X_FORWARDED_FOR returns multiple IPs (comma separated). Get the first one.
		$ips = explode( ',', $ip_address );
		return trim( $ips[0] );
	}
	/**
	 * Log the click in the database.
	 *
	 * @param object $link       Link row object.
	 * @param string $ip_address Visitor IP address.
	 * @param string $user_agent Visitor user-agent string.
	 * @param string $device     Detected device type.
	 * @param string $country    Detected country code.
	 * @param array  $settings   Plugin settings.
	 */
	private function log_click( $link, $ip_address, $user_agent, $device, $country, $settings ) {
		global $wpdb;
		// Check IP Anonymisation before unique-click check & insert.
		$anonymise = isset( $settings['anonymise_clicks'] ) ? $settings['anonymise_clicks'] : 'do_not_anonymise';
		$is_unique = false;
		if ( 'do_not_anonymise' === $anonymise && ! empty( $ip_address ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$already_clicked = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}nexura_clicks WHERE link_id = %d AND ip_address = %s LIMIT 1", $link->id, $ip_address ) );
			$is_unique       = empty( $already_clicked );
		}
		// Update total (and unique) clicks
		if ( $is_unique ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}nexura_links SET clicks = clicks + 1, unique_clicks = unique_clicks + 1 WHERE id = %d", $link->id ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}nexura_links SET clicks = clicks + 1 WHERE id = %d", $link->id ) );
		}
		// Insert click log
		$referrer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ), array_merge( wp_allowed_protocols(), array( 'android-app' ) ) ) : '';
		$host     = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$uri      = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		// Parse browser & platform from user agent.
		// Order matters: more specific strings must be checked before generic ones.
		$browser  = 'Unknown';
		$platform = 'Unknown';
		if ( preg_match( '/MSIE|Trident/i', $user_agent ) ) {
			$browser = 'Internet Explorer';
		} elseif ( preg_match( '/Edg(A|iOS)?\//i', $user_agent ) ) {
			// Modern Chromium-based Edge sends "Edg/" (no trailing 'e').
			$browser = 'Edge';
		} elseif ( preg_match( '/Edge/i', $user_agent ) ) {
			// Legacy EdgeHTML.
			$browser = 'Edge';
		} elseif ( preg_match( '/OPR\/|OPiOS/i', $user_agent ) ) {
			// Modern Opera (Chromium-based) sends "OPR/".
			$browser = 'Opera';
		} elseif ( preg_match( '/Opera/i', $user_agent ) ) {
			$browser = 'Opera';
		} elseif ( preg_match( '/Firefox|FxiOS/i', $user_agent ) ) {
			$browser = 'Firefox';
		} elseif ( preg_match( '/Chrome|CriOS/i', $user_agent ) ) {
			// Must come after Edge and Opera checks.
			$browser = 'Chrome';
		} elseif ( preg_match( '/Safari/i', $user_agent ) ) {
			// Must come after Chrome check.
			$browser = 'Safari';
		}
		// iOS sends "like Mac OS X" and Android sends "Linux", so both must be checked before the desktop systems.
		if ( preg_match( '/windows|win32/i', $user_agent ) ) {
			$platform = 'Windows';
		} elseif ( preg_match( '/iphone|ipad|ipod/i', $user_agent ) ) {
			$platform = 'iOS';
		} elseif ( preg_match( '/android/i', $user_agent ) ) {
			$platform = 'Android';
		} elseif ( preg_match( '/macintosh|mac os x/i', $user_agent ) ) {
			$platform = 'Mac';
		} elseif ( preg_match( '/linux/i', $user_agent ) ) {
			$platform = 'Linux';
		}
		// Apply IP / Personal Data Anonymisation
		if ( 'anonymise_all' === $anonymise ) {
			$ip_address = 'Anonymous';
			$referrer   = 'Anonymous';
			$user_agent = 'Anonymous';
			$country    = 'Anonymous';
			$browser    = 'Anonymous';
			$device     = 'Anonymous';
			$platform   = 'Anonymous';
		} elseif ( 'anonymise_ip' === $anonymise ) {
			$ip_address = 'Anonymous';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$wpdb->prefix . 'nexura_clicks',
			array(
				'link_id'    => $link->id,
				'ip_address' => $ip_address,
				'country'    => $country,
				'browser'    => $browser,
				'device'     => $device,
				'platform'   => $platform,
				'host'       => $host,
				'uri'        => $uri,
				'referrer'   => $referrer,
				'user_agent' => $user_agent,
				'is_bot'     => 0,
				// Always UTC, whatever timezone the database server uses.
				'created_at' => current_time( 'mysql', true ),
			),
			array(
				'%d',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%d',
				'%s',
			)
		);
	}
}
new Nexura_Short_Links_Redirect_Engine();
