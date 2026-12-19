<?php
/**
 * Auto-Generate Links
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Nexura_Short_Links_Auto_Generator {
	public function __construct() {
		add_action( 'save_post', array( $this, 'auto_generate_shortlink' ), 10, 2 );
	}
	/**
	 * Create a short link the first time an enabled post type is published.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function auto_generate_shortlink( $post_id, $post ) {
		if ( 'publish' !== $post->post_status || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$settings           = get_option( 'nexura_settings', array() );
		$enabled_post_types = isset( $settings['auto_create_types'] ) && is_array( $settings['auto_create_types'] ) ? $settings['auto_create_types'] : array();
		if ( ! empty( $settings['auto_create_posts'] ) ) {
			$enabled_post_types[] = 'post';
		}
		if ( ! empty( $settings['auto_create_pages'] ) ) {
			$enabled_post_types[] = 'page';
		}
		if ( ! in_array( $post->post_type, $enabled_post_types, true ) ) {
			return;
		}
		// Check if already generated
		if ( get_post_meta( $post_id, '_nexura_short_link_id', true ) ) {
			return;
		}
		Nexura_Short_Links_Helpers::create_post_link( $post );
	}
}
new Nexura_Short_Links_Auto_Generator();
