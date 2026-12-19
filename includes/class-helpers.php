<?php
/**
 * Shared helpers used by the admin, frontend and redirect code.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Nexura_Short_Links_Helpers {
	/**
	 * Redirect types supported by the redirect engine.
	 */
	const REDIRECT_TYPES = array( '301', '302', '307', 'cloak', 'meta' );
	/**
	 * Return a supported redirect type, falling back to 307.
	 *
	 * @param string $type Raw type.
	 * @return string
	 */
	public static function sanitize_type( $type ) {
		$type = (string) $type;
		return in_array( $type, self::REDIRECT_TYPES, true ) ? $type : '307';
	}
	/**
	 * Sanitize a slug while keeping "/" separators, so prefixed slugs such as "go/promo" survive.
	 *
	 * @param string $slug Raw slug.
	 * @return string
	 */
	public static function sanitize_slug( $slug ) {
		$segments = array();
		foreach ( explode( '/', trim( (string) $slug ) ) as $segment ) {
			// Plain ASCII aliases keep their letter case; everything else is normalised by WordPress.
			$segment = preg_match( '/^[A-Za-z0-9_-]+$/', $segment ) ? $segment : sanitize_title( $segment );
			if ( '' !== $segment ) {
				$segments[] = $segment;
			}
		}
		return implode( '/', $segments );
	}
	/**
	 * Reduce user input such as "https://Go.Example.com/" to the bare host ("go.example.com").
	 *
	 * @param string $domain Raw domain.
	 * @return string
	 */
	public static function sanitize_domain( $domain ) {
		$domain = strtolower( trim( sanitize_text_field( $domain ) ) );
		$domain = preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $domain );
		$domain = preg_replace( '#[/?\#].*$#', '', $domain );
		return preg_match( '/^[a-z0-9.-]+(:\d+)?$/', $domain ) ? $domain : '';
	}
	/**
	 * Normalise a date or date-time string to MySQL format (site timezone).
	 *
	 * @param string $value Raw value, e.g. "2026-12-31", "2026-12-31T18:30" or "2026-12-31 18:30:00".
	 * @return string|null
	 */
	public static function sanitize_datetime( $value ) {
		$value = trim( sanitize_text_field( (string) $value ) );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2}))?)?$/', $value, $m ) ) {
			return null;
		}
		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		if ( ! isset( $m[4] ) ) {
			// Date only: valid until the end of that day.
			return $value . ' 23:59:59';
		}
		$second = isset( $m[6] ) ? $m[6] : '00';
		if ( (int) $m[4] > 23 || (int) $m[5] > 59 || (int) $second > 59 ) {
			return null;
		}
		return "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}:{$second}";
	}
	/**
	 * Build the public URL of a short link, honouring its custom domain.
	 *
	 * @param string $slug          Link slug.
	 * @param string $custom_domain Optional custom domain.
	 * @return string
	 */
	public static function get_short_url( $slug, $custom_domain = '' ) {
		$url = home_url( '/' . $slug );
		if ( empty( $custom_domain ) ) {
			return $url;
		}
		return preg_replace( '#^(https?://)[^/]+#i', '${1}' . $custom_domain, $url );
	}
	/**
	 * Return a slug that is not used by any other link.
	 *
	 * @param string $slug       Preferred slug. A random one is generated when empty.
	 * @param int    $exclude_id Link ID to ignore (when editing).
	 * @return string
	 */
	public static function unique_slug( $slug = '', $exclude_id = 0 ) {
		if ( '' === $slug ) {
			$settings = get_option( 'nexura_settings', array() );
			$length   = isset( $settings['slug_length'] ) ? absint( $settings['slug_length'] ) : 6;
			$length   = min( 20, max( 4, $length ) );
			$prefix   = isset( $settings['link_prefix'] ) ? self::sanitize_slug( $settings['link_prefix'] ) : '';
			do {
				$random = wp_generate_password( $length, false, false );
				$slug   = $prefix ? $prefix . '/' . $random : $random;
			} while ( self::slug_exists( $slug, $exclude_id ) );
			return $slug;
		}
		// The unique index covers the first 191 characters; leave room for a numeric suffix.
		$base   = substr( $slug, 0, 180 );
		$slug   = $base;
		$suffix = 1;
		while ( self::slug_exists( $slug, $exclude_id ) ) {
			$slug = $base . '-' . $suffix;
			++$suffix;
		}
		return $slug;
	}
	/**
	 * Check whether a slug is already taken.
	 *
	 * @param string $slug       Slug.
	 * @param int    $exclude_id Link ID to ignore.
	 * @return bool
	 */
	private static function slug_exists( $slug, $exclude_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}nexura_links WHERE slug = %s AND id != %d LIMIT 1", $slug, $exclude_id ) );
	}
	/**
	 * Create the automatic short link of a post using the default link options.
	 *
	 * @param WP_Post $post Post object.
	 * @return int Link ID, 0 on failure.
	 */
	public static function create_post_link( $post ) {
		global $wpdb;
		$settings = get_option( 'nexura_settings', array() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$wpdb->prefix . 'nexura_links',
			array(
				'slug'           => self::unique_slug(),
				'target_url'     => get_permalink( $post ),
				'title'          => mb_substr( $post->post_title, 0, 255 ),
				'type'           => self::sanitize_type( isset( $settings['default_type'] ) ? $settings['default_type'] : '307' ),
				'is_nofollow'    => empty( $settings['nofollow'] ) ? 0 : 1,
				'is_sponsored'   => empty( $settings['sponsored'] ) ? 0 : 1,
				'forward_params' => empty( $settings['parameter_forwarding'] ) ? 0 : 1,
				'is_tracking'    => ! isset( $settings['tracking'] ) || $settings['tracking'] ? 1 : 0,
				'notes'          => '',
				'user_id'        => (int) $post->post_author,
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%d', '%s' )
		);
		$link_id = (int) $wpdb->insert_id;
		if ( $link_id ) {
			update_post_meta( $post->ID, '_nexura_short_link_id', $link_id );
		}
		return $link_id;
	}
}
