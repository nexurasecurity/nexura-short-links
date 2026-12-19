<?php
/**
 * Frontend Shortcodes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Nexura_Short_Links_Shortcodes {
	/**
	 * Constructor.
	 */
	public function __construct() {
		add_shortcode( 'nexura_shorten_link', array( $this, 'render_shorten_link_form' ) );
		add_shortcode( 'nexura_user_dashboard', array( $this, 'render_user_dashboard' ) );
		add_action( 'init', array( $this, 'handle_frontend_form_submission' ) );
		add_filter( 'the_content', array( $this, 'append_short_link_to_content' ) );
		add_filter( 'the_excerpt', array( $this, 'append_short_link_to_excerpt' ) );
	}
	/**
	 * Display short link box on singular posts/pages if enabled in Settings -> Display.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function append_short_link_to_content( $content ) {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$settings  = get_option( 'nexura_settings', array() );
		$post_type = get_post_type();
		$show_top  = ( 'post' === $post_type && ! empty( $settings['display_top_posts'] ) ) || ( 'page' === $post_type && ! empty( $settings['display_top_pages'] ) );
		$show_bot  = ( 'post' === $post_type && ! empty( $settings['display_bottom_posts'] ) ) || ( 'page' === $post_type && ! empty( $settings['display_bottom_pages'] ) );
		if ( ! $show_top && ! $show_bot ) {
			return $content;
		}
		$box = $this->get_post_short_link_html( get_the_ID(), $settings );
		if ( empty( $box ) ) {
			return $content;
		}
		if ( $show_top ) {
			$content = $box . $content;
		}
		if ( $show_bot ) {
			$content = $content . $box;
		}
		return $content;
	}
	/**
	 * Display short link box on excerpts if enabled in Settings -> Display.
	 *
	 * @param string $excerpt Post excerpt.
	 * @return string
	 */
	public function append_short_link_to_excerpt( $excerpt ) {
		if ( ! in_the_loop() || ! is_main_query() ) {
			return $excerpt;
		}
		$settings = get_option( 'nexura_settings', array() );
		$show_top = ! empty( $settings['display_top_excerpt'] );
		$show_bot = ! empty( $settings['display_bottom_excerpt'] );
		if ( ! $show_top && ! $show_bot ) {
			return $excerpt;
		}
		$box = $this->get_post_short_link_html( get_the_ID(), $settings );
		if ( empty( $box ) ) {
			return $excerpt;
		}
		if ( $show_top ) {
			$excerpt = $box . $excerpt;
		}
		if ( $show_bot ) {
			$excerpt = $excerpt . $box;
		}
		return $excerpt;
	}
	/**
	 * Get (or auto-create if enabled) the short link HTML badge for a post.
	 *
	 * @param int   $post_id  Post ID.
	 * @param array $settings Plugin settings.
	 * @return string
	 */
	private function get_post_short_link_html( $post_id, $settings ) {
		$link_id = (int) get_post_meta( $post_id, '_nexura_short_link_id', true );
		$link    = $link_id ? $this->get_link( $link_id ) : null;
		// Only create a link when none exists: a link that was switched off must stay off.
		if ( ! $link && ! empty( $settings['auto_create_short_link'] ) && 'publish' === get_post_status( $post_id ) ) {
			$link = $this->get_link( Nexura_Short_Links_Helpers::create_post_link( get_post( $post_id ) ) );
		}
		if ( ! $link || 'active' !== $link->status ) {
			return '';
		}
		$short_url = Nexura_Short_Links_Helpers::get_short_url( $link->slug, $link->custom_domain );
		$rel       = 'noopener noreferrer' . ( $link->is_nofollow ? ' nofollow' : '' ) . ( $link->is_sponsored ? ' sponsored' : '' );
		return '<div class="nexura-post-short-link" style="margin:12px 0;padding:10px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;font-size:14px;"><strong>' . esc_html__( 'Short Link:', 'nexura-short-links' ) . '</strong> <a href="' . esc_url( $short_url ) . '" target="_blank" rel="' . esc_attr( $rel ) . '">' . esc_html( $short_url ) . '</a></div>';
	}
	/**
	 * Fetch a link row.
	 *
	 * @param int $link_id Link ID.
	 * @return object|null
	 */
	private function get_link( $link_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( "SELECT slug, custom_domain, status, is_nofollow, is_sponsored FROM {$wpdb->prefix}nexura_links WHERE id = %d", $link_id ) );
	}
	/**
	 * Render the shorten link form on frontend.
	 */
	public function render_shorten_link_form( $atts ) {
		ob_start();
		?>
		<div class="nexura-frontend-generator" style="max-width: 600px; margin: 0 auto; background: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid #e2e8f0;">
			<h3 style="margin-top: 0; text-align: center; color: #1e293b;"><?php
 esc_html_e( 'Shorten Your Link', 'nexura-short-links' ); ?></h3>
			
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			if ( isset( $_GET['nexura_success'] ) && isset( $_GET['link'] ) ) : 
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$short_link_slug = sanitize_text_field( wp_unslash( $_GET['link'] ) );
			?>
				<div style="background: #dcfce7; color: #166534; padding: 15px; border-radius: 6px; margin-bottom: 20px; text-align: center;">
					<strong><?php esc_html_e( 'Success!', 'nexura-short-links' ); ?></strong><br>
					<?php esc_html_e( 'Your short link is:', 'nexura-short-links' ); ?> 
					<a href="<?php echo esc_url( home_url( '/' . $short_link_slug ) ); ?>" target="_blank" style="font-weight: bold; color: #166534;">
						<?php echo esc_url( home_url( '/' . $short_link_slug ) ); ?>
					</a>
				</div>
			<?php endif; ?>
			<form method="post">
				<?php
 wp_nonce_field( 'nexura_frontend_add_link_nonce' ); ?>
				<input type="hidden" name="nexura_frontend_action" value="add_link">
				
				<div style="margin-bottom: 15px;">
					<input type="url" name="target_url" required placeholder="<?php esc_attr_e( 'Paste your long URL here...', 'nexura-short-links' ); ?>" style="width: 100%; padding: 12px 15px; border: 2px solid #cbd5e1; border-radius: 8px; font-size: 16px;">
				</div>
				
				<?php
 if ( is_user_logged_in() ) : ?>
					<div style="margin-bottom: 15px;">
						<input type="text" name="slug" placeholder="<?php esc_attr_e( 'Custom Alias (Optional)', 'nexura-short-links' ); ?>" style="width: 100%; padding: 12px 15px; border: 2px solid #cbd5e1; border-radius: 8px; font-size: 16px;">
						<small style="color: #64748b;"><?php
 esc_html_e( 'Only logged in users can use custom aliases.', 'nexura-short-links' ); ?></small>
					</div>
				<?php
 endif; ?>
				
				<button type="submit" style="width: 100%; padding: 12px 15px; background: #3b82f6; color: #fff; border: none; border-radius: 8px; font-size: 16px; font-weight: 600; cursor: pointer;">
					<?php
 esc_html_e( 'Shorten URL', 'nexura-short-links' ); ?>
				</button>
			</form>
			
			<?php
 if ( ! is_user_logged_in() ) : ?>
				<p style="text-align: center; margin-top: 15px; font-size: 14px; color: #64748b;">
					<?php
 esc_html_e( 'Want to manage your links or use custom aliases?', 'nexura-short-links' ); ?> 
					<a href="<?php
 echo esc_url( wp_login_url( get_permalink() ) ); ?>" style="color: #3b82f6; text-decoration: none; font-weight: 500;"><?php
 esc_html_e( 'Login or Register', 'nexura-short-links' ); ?></a>
				</p>
			<?php
 endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
	/**
	 * Handle frontend form submission.
	 */
	public function handle_frontend_form_submission() {
		if ( ! isset( $_POST['nexura_frontend_action'] ) || 'add_link' !== sanitize_text_field( wp_unslash( $_POST['nexura_frontend_action'] ) ) ) {
			return;
		}
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'nexura_frontend_add_link_nonce' ) ) {
			return;
		}
		global $wpdb;
		$target_url = isset( $_POST['target_url'] ) ? esc_url_raw( wp_unslash( $_POST['target_url'] ), array( 'http', 'https' ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by sanitize_slug().
		$slug       = ( is_user_logged_in() && isset( $_POST['slug'] ) ) ? Nexura_Short_Links_Helpers::sanitize_slug( wp_unslash( $_POST['slug'] ) ) : '';
		if ( empty( $target_url ) ) {
			return;
		}
		$slug    = Nexura_Short_Links_Helpers::unique_slug( $slug );
		$user_id  = get_current_user_id();
		$settings = get_option( 'nexura_settings', array() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$wpdb->prefix . 'nexura_links',
			array(
				'slug'       => $slug,
				'target_url' => $target_url,
				'title'      => '',
				'type'       => Nexura_Short_Links_Helpers::sanitize_type( isset( $settings['default_type'] ) ? $settings['default_type'] : '307' ),
				'notes'      => '',
				'user_id'    => $user_id,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
		);
		if ( ! $wpdb->insert_id ) {
			return;
		}
		// wp_get_referer() returns false here because the form posts to its own page.
		$referer      = wp_get_raw_referer();
		$redirect_url = add_query_arg(
			array(
				'nexura_success' => '1',
				'link'           => rawurlencode( $slug ),
			),
			$referer ? $referer : home_url( '/' )
		);
		wp_safe_redirect( $redirect_url );
		exit;
	}
	/**
	 * Render the user dashboard on frontend.
	 */
	public function render_user_dashboard( $atts ) {
		if ( ! is_user_logged_in() ) {
			return '<p>' . esc_html__( 'Please login to view your dashboard.', 'nexura-short-links' ) . '</p>';
		}
		global $wpdb;
		$user_id = get_current_user_id();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$links   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}nexura_links WHERE user_id = %d ORDER BY created_at DESC", $user_id ) );
		ob_start();
		?>
		<div class="nexura-user-dashboard">
			<h3><?php
 esc_html_e( 'Your Short Links', 'nexura-short-links' ); ?></h3>
			<?php
 if ( empty( $links ) ) : ?>
				<p><?php
 esc_html_e( 'You have not created any links yet.', 'nexura-short-links' ); ?></p>
			<?php
 else : ?>
				<table style="width: 100%; border-collapse: collapse; text-align: left;">
					<thead>
						<tr style="border-bottom: 2px solid #e2e8f0;">
							<th style="padding: 10px;"><?php
 esc_html_e( 'Short Link', 'nexura-short-links' ); ?></th>
							<th style="padding: 10px;"><?php
 esc_html_e( 'Destination', 'nexura-short-links' ); ?></th>
							<th style="padding: 10px;"><?php
 esc_html_e( 'Clicks', 'nexura-short-links' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
 foreach ( $links as $link ) : ?>
							<tr style="border-bottom: 1px solid #e2e8f0;">
								<td style="padding: 10px;">
									<a href="<?php
 echo esc_url( Nexura_Short_Links_Helpers::get_short_url( $link->slug, $link->custom_domain ) ); ?>" target="_blank">
										<?php
 echo esc_html( rawurldecode( $link->slug ) ); ?>
									</a>
								</td>
								<td style="padding: 10px;"><?php
 echo esc_url( $link->target_url ); ?></td>
								<td style="padding: 10px;"><?php
 echo absint( $link->clicks ); ?></td>
							</tr>
						<?php
 endforeach; ?>
					</tbody>
				</table>
			<?php
 endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
new Nexura_Short_Links_Shortcodes();
