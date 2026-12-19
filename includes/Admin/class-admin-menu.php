<?php
/**
 * Admin Menu Class
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Nexura_Short_Links_Admin_Menu {
	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_plugin_menu' ) );
		add_action( 'admin_init', array( $this, 'process_csv_export' ) );
		add_action( 'admin_init', array( $this, 'process_csv_import' ) );
		add_action( 'admin_init', array( $this, 'process_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
	}
	/**
	 * Get the required capability configured in plugin settings.
	 */
	private function get_required_cap() {
		$settings     = get_option( 'nexura_settings', array() );
		$allowed_caps = array( 'manage_options', 'edit_pages', 'publish_posts', 'edit_posts' );
		$cap          = isset( $settings['minimum_role'] ) ? $settings['minimum_role'] : 'manage_options';
		return in_array( $cap, $allowed_caps, true ) ? $cap : 'manage_options';
	}
	/**
	 * Process form submissions and GET actions before headers are sent.
	 */
	public function process_actions() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		if ( strpos( $page, 'nexura-short-links' ) !== 0 ) {
			return;
		}
		if ( ! current_user_can( $this->get_required_cap() ) ) {
			return;
		}
		$this->handle_form_submissions();
		$this->handle_list_table_post( $page );
		$this->handle_get_actions();
	}
	/**
	 * Handle the bulk actions and the search box of the list tables (POST), then redirect to a clean URL
	 * so that the search term survives sorting and pagination.
	 *
	 * @param string $page Current admin page slug.
	 */
	private function handle_list_table_post( $page ) {
		$plurals = array(
			'nexura-short-links'        => 'links',
			'nexura-short-links-groups' => 'groups',
		);
		if ( ! isset( $plurals[ $page ], $_POST['_wpnonce'], $_POST['s'] ) ) {
			return;
		}
		check_admin_referer( 'bulk-' . $plurals[ $page ] );
		$action = isset( $_POST['action'] ) ? sanitize_key( $_POST['action'] ) : '';
		if ( 'nexura-short-links' === $page && 'delete' === $action && ! empty( $_POST['link'] ) && is_array( $_POST['link'] ) ) {
			foreach ( array_filter( array_map( 'absint', $_POST['link'] ) ) as $link_id ) {
				$this->delete_link( $link_id );
			}
			wp_safe_redirect( admin_url( 'admin.php?page=nexura-short-links&deleted=1' ) );
			exit;
		}
		$args   = array( 'page' => $page );
		$search = sanitize_text_field( wp_unslash( $_POST['s'] ) );
		if ( '' !== $search ) {
			$args['s'] = rawurlencode( $search );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		foreach ( array( 'orderby', 'order', 'group_filter' ) as $key ) {
			if ( isset( $_GET[ $key ] ) ) {
				$args[ $key ] = sanitize_key( $_GET[ $key ] );
			}
		}
		// Keep the page number typed into the pagination box, unless the search changed.
		$previous = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( $previous === $search && isset( $_POST['paged'] ) && absint( $_POST['paged'] ) > 1 ) {
			$args['paged'] = absint( $_POST['paged'] );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
	/**
	 * Delete a link together with its click log.
	 *
	 * @param int $link_id Link ID.
	 */
	private function delete_link( $link_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $wpdb->prefix . 'nexura_links', array( 'id' => $link_id ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $wpdb->prefix . 'nexura_clicks', array( 'link_id' => $link_id ), array( '%d' ) );
	}
	/**
	 * Add plugin menu.
	 */
	public function add_plugin_menu() {
		$cap = $this->get_required_cap();
		add_menu_page(
			__( 'Nexura Short Links', 'nexura-short-links' ),
			__( 'Short Links', 'nexura-short-links' ),
			$cap,
			'nexura-short-links',
			array( $this, 'render_page' ),
			'dashicons-admin-links',
			30
		);
		add_submenu_page(
			'nexura-short-links',
			__( 'All Links', 'nexura-short-links' ),
			__( 'Links', 'nexura-short-links' ),
			$cap,
			'nexura-short-links',
			array( $this, 'render_page' )
		);
		add_submenu_page(
			'nexura-short-links',
			__( 'Dashboard', 'nexura-short-links' ),
			__( 'Dashboard', 'nexura-short-links' ),
			$cap,
			'nexura-short-links-dashboard',
			array( $this, 'render_dashboard_page' )
		);
		add_submenu_page(
			'nexura-short-links',
			__( 'Groups', 'nexura-short-links' ),
			__( 'Groups', 'nexura-short-links' ),
			$cap,
			'nexura-short-links-groups',
			array( $this, 'render_groups_page' )
		);
		add_submenu_page(
			'nexura-short-links',
			__( 'Tools', 'nexura-short-links' ),
			__( 'Tools', 'nexura-short-links' ),
			$cap,
			'nexura-short-links-tools',
			array( $this, 'render_tools_page' )
		);
		add_submenu_page(
			'nexura-short-links',
			__( 'Import', 'nexura-short-links' ),
			__( 'Import', 'nexura-short-links' ),
			$cap,
			'nexura-short-links-import',
			array( $this, 'render_import_page' )
		);
		add_submenu_page(
			'nexura-short-links',
			__( 'Resources', 'nexura-short-links' ),
			__( 'Resources', 'nexura-short-links' ),
			$cap,
			'nexura-short-links-resources',
			array( $this, 'render_resources_page' )
		);
		add_submenu_page(
			'nexura-short-links',
			__( 'Settings', 'nexura-short-links' ),
			__( 'Settings', 'nexura-short-links' ),
			'manage_options', // The minimum role applies to links only; plugin settings stay with administrators.
			'nexura-short-links-settings',
			array( $this, 'render_settings_page' )
		);
	}
	/**
	 * Enqueue admin scripts and styles.
	 */
	public function enqueue_admin_scripts( $hook ) {
		if ( strpos( $hook, 'nexura-short-links' ) === false ) {
			return;
		}
		wp_enqueue_style( 'nexura-short-links-admin', NEXURA_SHORT_LINKS_URL . 'assets/css/admin.css', array(), NEXURA_SHORT_LINKS_VERSION );
		wp_enqueue_style( 'nexura-short-links-datatables-css', NEXURA_SHORT_LINKS_URL . 'assets/css/vendor/jquery.dataTables.min.css', array(), '2.1.4' );
		wp_enqueue_script( 'nexura-short-links-chart-js', NEXURA_SHORT_LINKS_URL . 'assets/js/vendor/chart.js', array(), '4.5.1', true );
		wp_enqueue_script( 'nexura-short-links-datatables-js', NEXURA_SHORT_LINKS_URL . 'assets/js/vendor/jquery.dataTables.min.js', array( 'jquery' ), '2.1.4', true );
		wp_enqueue_script( 'nexura-short-links-qrcode', NEXURA_SHORT_LINKS_URL . 'assets/js/qrcode.js', array(), NEXURA_SHORT_LINKS_VERSION, true );
		wp_enqueue_script( 'nexura-short-links-admin-js', NEXURA_SHORT_LINKS_URL . 'assets/js/admin.js', array( 'jquery', 'nexura-short-links-datatables-js', 'nexura-short-links-qrcode' ), NEXURA_SHORT_LINKS_VERSION, true );
	}
	/**
	 * Process CSV Export
	 */
	public function process_csv_export() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		if ( isset( $_GET['page'] ) && 'nexura-short-links-tools' === $_GET['page'] && isset( $_GET['action'] ) && 'export_csv' === $_GET['action'] ) {
			if ( ! current_user_can( $this->get_required_cap() ) ) {
				return;
			}
			check_admin_referer( 'nexura_export_csv' );
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$links = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}nexura_links ORDER BY id DESC", ARRAY_A );
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename=nexura-short-links-export-' . gmdate( 'Y-m-d' ) . '.csv' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			$output = fopen( 'php://output', 'w' );
			fputcsv( $output, array( 'ID', 'Slug', 'Target URL', 'Title', 'Type', 'Group ID', 'Status', 'Is Nofollow', 'Is Sponsored', 'Forward Params', 'Is Tracking', 'Expire At', 'Password', 'Notes', 'Created At', 'UTM Source', 'UTM Medium', 'UTM Campaign', 'UTM Term', 'UTM Content', 'Custom Domain', 'Routing Rules' ), ',', '"', '' );
			foreach ( $links as $link ) {
				fputcsv(
					$output,
					array(
						$link['id'],
						$link['slug'],
						$link['target_url'],
						$link['title'],
						$link['type'],
						$link['group_id'],
						$link['status'],
						$link['is_nofollow'],
						$link['is_sponsored'],
						$link['forward_params'],
						$link['is_tracking'],
						$link['expire_at'],
						$link['password'],
						$link['notes'],
						$link['created_at'],
						$link['utm_source'],
						$link['utm_medium'],
						$link['utm_campaign'],
						$link['utm_term'],
						$link['utm_content'],
						$link['custom_domain'],
						$link['routing_rules'],
					),
					',',
					'"',
					''
				);
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $output );
			exit;
		}
	}
	/**
	 * Process CSV Import
	 */
	public function process_csv_import() {
		// Handle sample CSV download.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		if ( isset( $_GET['page'] ) && 'nexura-short-links-import' === $_GET['page'] && isset( $_GET['action'] ) && 'sample_csv' === $_GET['action'] ) {
			if ( ! current_user_can( $this->get_required_cap() ) ) {
				return;
			}
			check_admin_referer( 'nexura_sample_csv' );
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename=nexura-short-links-sample.csv' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			$output = fopen( 'php://output', 'w' );
			// Header row.
			fputcsv( $output, array( 'ID', 'Slug', 'Target URL', 'Title', 'Type', 'Group ID', 'Status', 'Is Nofollow', 'Is Sponsored', 'Forward Params', 'Is Tracking', 'Expire At', 'Password', 'Notes' ), ',', '"', '' );
			// Example data row.
			fputcsv( $output, array( '', 'my-link', 'https://example.com', 'My Sample Link', '307', '0', 'active', '0', '0', '0', '1', '', '', 'Sample note' ), ',', '"', '' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $output );
			exit;
		}
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$nexura_action = isset( $_POST['nexura_action'] ) ? sanitize_text_field( wp_unslash( $_POST['nexura_action'] ) ) : '';
		if ( 'import_csv' === $nexura_action && isset( $_FILES['csv_file'] ) ) {
			if ( ! current_user_can( $this->get_required_cap() ) ) {
				return;
			}
			check_admin_referer( 'nexura_import_csv' );
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			$file = $_FILES['csv_file'];
			if ( ! isset( $file['error'] ) || $file['error'] !== UPLOAD_ERR_OK || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=nexura-short-links-import&import_error=1' ) );
				exit;
			}
			$filetype = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], array( 'csv' => 'text/csv' ) );
			if ( empty( $filetype['ext'] ) || 'csv' !== $filetype['ext'] ) {
				wp_safe_redirect( admin_url( 'admin.php?page=nexura-short-links-import&import_error=1' ) );
				exit;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( ( $handle = fopen( $file['tmp_name'], 'r' ) ) !== false ) {
				global $wpdb;
				fgetcsv( $handle, 0, ',', '"', '' ); // Skip header
				$imported = 0;
				while ( ( $data = fgetcsv( $handle, 0, ',', '"', '' ) ) !== false ) {
					// Minimal validation
					$slug       = isset( $data[1] ) ? Nexura_Short_Links_Helpers::sanitize_slug( $data[1] ) : '';
					$target_url = isset( $data[2] ) ? esc_url_raw( $data[2] ) : '';
					if ( empty( $target_url ) ) {
						continue;
					}
					$created_at = ! empty( $data[14] ) ? Nexura_Short_Links_Helpers::sanitize_datetime( $data[14] ) : null;
					$rules      = ! empty( $data[21] ) ? json_decode( $data[21], true ) : array();
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$inserted = $wpdb->insert(
						$wpdb->prefix . 'nexura_links',
						array(
							'slug'           => Nexura_Short_Links_Helpers::unique_slug( $slug ),
							'target_url'     => $target_url,
							'title'          => isset( $data[3] ) ? mb_substr( sanitize_text_field( $data[3] ), 0, 255 ) : '',
							'type'           => Nexura_Short_Links_Helpers::sanitize_type( isset( $data[4] ) ? trim( $data[4] ) : '307' ),
							'group_id'       => isset( $data[5] ) ? absint( $data[5] ) : 0,
							'status'         => isset( $data[6] ) && 'inactive' === $data[6] ? 'inactive' : 'active',
							'is_nofollow'    => empty( $data[7] ) ? 0 : 1,
							'is_sponsored'   => empty( $data[8] ) ? 0 : 1,
							'forward_params' => empty( $data[9] ) ? 0 : 1,
							'is_tracking'    => empty( $data[10] ) ? 0 : 1,
							'expire_at'      => isset( $data[11] ) ? Nexura_Short_Links_Helpers::sanitize_datetime( $data[11] ) : null,
							'password'       => isset( $data[12] ) ? sanitize_text_field( $data[12] ) : '',
							'notes'          => isset( $data[13] ) ? sanitize_textarea_field( $data[13] ) : '',
							'user_id'        => get_current_user_id(),
							'created_at'     => $created_at ? $created_at : current_time( 'mysql' ),
							'utm_source'     => isset( $data[15] ) ? sanitize_text_field( $data[15] ) : '',
							'utm_medium'     => isset( $data[16] ) ? sanitize_text_field( $data[16] ) : '',
							'utm_campaign'   => isset( $data[17] ) ? sanitize_text_field( $data[17] ) : '',
							'utm_term'       => isset( $data[18] ) ? sanitize_text_field( $data[18] ) : '',
							'utm_content'    => isset( $data[19] ) ? sanitize_text_field( $data[19] ) : '',
							'custom_domain'  => isset( $data[20] ) ? Nexura_Short_Links_Helpers::sanitize_domain( $data[20] ) : '',
							'routing_rules'  => $this->encode_routing_rules( is_array( $rules ) ? $rules : array() ),
						)
					);
					if ( $inserted ) {
						++$imported;
					}
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				fclose( $handle );
				wp_safe_redirect( admin_url( 'admin.php?page=nexura-short-links-import&import_success=' . $imported ) );
				exit;
			}
		}
	}
	/**
	 * Handle form submissions (CRUD).
	 */
	private function handle_form_submissions() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		if ( ! isset( $_POST['nexura_action'] ) ) {
			return;
		}
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$nexura_action = sanitize_text_field( wp_unslash( $_POST['nexura_action'] ) );
		if ( 'add_link' === $nexura_action && check_admin_referer( 'nexura_add_link_nonce' ) ) {
			$this->save_link();
		}
		if ( 'edit_link' === $nexura_action && check_admin_referer( 'nexura_edit_link_nonce' ) ) {
			$this->update_link();
		}
		if ( 'add_group' === $nexura_action && check_admin_referer( 'nexura_add_group_nonce' ) ) {
			$this->save_group();
		}
		if ( 'edit_group' === $nexura_action && check_admin_referer( 'nexura_edit_group_nonce' ) ) {
			$this->update_group();
		}
	}
	/**
	 * Save a new group.
	 */
	private function save_group() {
		global $wpdb;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$name        = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$description = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';
		if ( empty( $name ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			$wpdb->prefix . 'nexura_groups',
			array(
				'name'        => $name,
				'description' => $description,
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s' )
		);
		wp_safe_redirect( admin_url( 'admin.php?page=nexura-short-links-groups&success=1' ) );
		exit;
	}
	/**
	 * Update an existing group.
	 */
	private function update_group() {
		global $wpdb;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$group_id    = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$name        = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$description = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';
		if ( empty( $name ) || empty( $group_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$wpdb->prefix . 'nexura_groups',
			array(
				'name'        => $name,
				'description' => $description,
			),
			array( 'id' => $group_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		wp_safe_redirect( admin_url( 'admin.php?page=nexura-short-links-groups&updated=1' ) );
		exit;
	}
	/**
	 * Validate routing rules and encode them for storage.
	 *
	 * @param array $rules List of arrays with the keys type, value and url.
	 * @return string JSON, or an empty string when there are no valid rules.
	 */
	private function encode_routing_rules( $rules ) {
		$clean = array();
		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || ! isset( $rule['type'], $rule['value'], $rule['url'] ) ) {
				continue;
			}
			$type  = sanitize_text_field( $rule['type'] );
			$value = sanitize_text_field( $rule['value'] );
			$url   = esc_url_raw( $rule['url'] );
			if ( in_array( $type, array( 'country', 'device' ), true ) && '' !== $value && '' !== $url ) {
				$clean[] = array(
					'type'  => $type,
					'value' => $value,
					'url'   => $url,
				);
			}
		}
		return $clean ? wp_json_encode( $clean ) : '';
	}
	/**
	 * Collect and sanitize the fields shared by the Add and Edit link forms.
	 * The nonce is verified in handle_form_submissions().
	 *
	 * @param int $link_id ID of the link being edited, 0 for a new link.
	 * @return array Column => value.
	 */
	private function get_posted_link_data( $link_id = 0 ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$post = wp_unslash( $_POST );
		$text = array();
		foreach ( array( 'title', 'type', 'slug', 'password', 'custom_domain', 'expire_at', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $key ) {
			$text[ $key ] = isset( $post[ $key ] ) && is_string( $post[ $key ] ) ? $post[ $key ] : '';
		}
		$rules = array();
		if ( isset( $post['routing_type'], $post['routing_value'], $post['routing_url'] ) && is_array( $post['routing_type'] ) ) {
			foreach ( $post['routing_type'] as $i => $rule_type ) {
				$rules[] = array(
					'type'  => $rule_type,
					'value' => isset( $post['routing_value'][ $i ] ) ? $post['routing_value'][ $i ] : '',
					'url'   => isset( $post['routing_url'][ $i ] ) ? $post['routing_url'][ $i ] : '',
				);
			}
		}
		return array(
			'slug'           => Nexura_Short_Links_Helpers::unique_slug( Nexura_Short_Links_Helpers::sanitize_slug( $text['slug'] ), $link_id ),
			'target_url'     => isset( $post['target_url'] ) ? esc_url_raw( $post['target_url'] ) : '',
			'title'          => mb_substr( sanitize_text_field( $text['title'] ), 0, 255 ),
			'type'           => Nexura_Short_Links_Helpers::sanitize_type( $text['type'] ),
			'group_id'       => isset( $post['group_id'] ) ? absint( $post['group_id'] ) : 0,
			'is_nofollow'    => isset( $post['is_nofollow'] ) ? 1 : 0,
			'is_sponsored'   => isset( $post['is_sponsored'] ) ? 1 : 0,
			'forward_params' => isset( $post['forward_params'] ) ? 1 : 0,
			'is_tracking'    => isset( $post['is_tracking'] ) ? 1 : 0,
			'expire_at'      => Nexura_Short_Links_Helpers::sanitize_datetime( $text['expire_at'] ),
			'password'       => sanitize_text_field( $text['password'] ),
			'notes'          => isset( $post['notes'] ) ? sanitize_textarea_field( $post['notes'] ) : '',
			'utm_source'     => sanitize_text_field( $text['utm_source'] ),
			'utm_medium'     => sanitize_text_field( $text['utm_medium'] ),
			'utm_campaign'   => sanitize_text_field( $text['utm_campaign'] ),
			'utm_term'       => sanitize_text_field( $text['utm_term'] ),
			'utm_content'    => sanitize_text_field( $text['utm_content'] ),
			'custom_domain'  => Nexura_Short_Links_Helpers::sanitize_domain( $text['custom_domain'] ),
			'routing_rules'  => $this->encode_routing_rules( $rules ),
		);
	}
	/**
	 * Save a new link to the database.
	 */
	private function save_link() {
		global $wpdb;
		$data  = $this->get_posted_link_data();
		$saved = false;
		if ( '' !== $data['target_url'] ) {
			$data['user_id']    = get_current_user_id();
			$data['created_at'] = current_time( 'mysql' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$saved = $wpdb->insert( $wpdb->prefix . 'nexura_links', $data );
		}
		// Redirect to avoid form resubmission
		wp_safe_redirect( admin_url( 'admin.php?page=nexura-short-links&' . ( $saved ? 'success=1' : 'save_error=1' ) ) );
		exit;
	}
	/**
	 * Update an existing link in the database.
	 */
	private function update_link() {
		global $wpdb;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$link_id = isset( $_POST['link_id'] ) ? absint( $_POST['link_id'] ) : 0;
		$data    = $this->get_posted_link_data( $link_id );
		$saved   = false;
		if ( $link_id && '' !== $data['target_url'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$saved = false !== $wpdb->update( $wpdb->prefix . 'nexura_links', $data, array( 'id' => $link_id ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=nexura-short-links&' . ( $saved ? 'updated=1' : 'save_error=1' ) ) );
		exit;
	}
	/**
	 * Handle GET actions (delete, toggle status).
	 */
	private function handle_get_actions() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		if ( ! isset( $_GET['action'] ) ) {
			return;
		}
		global $wpdb;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		if ( isset( $_GET['link'] ) ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			$link_id = absint( $_GET['link'] );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			if ( 'delete' === $_GET['action'] ) {
				check_admin_referer( 'nexura_delete_link_' . $link_id );
				$this->delete_link( $link_id );
				wp_safe_redirect( admin_url( 'admin.php?page=nexura-short-links&deleted=1' ) );
				exit;
			}
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			if ( 'reset_stats' === $_GET['action'] ) {
				check_admin_referer( 'nexura_reset_stats_' . $link_id );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->delete( $wpdb->prefix . 'nexura_clicks', array( 'link_id' => $link_id ), array( '%d' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$wpdb->prefix . 'nexura_links',
					array(
						'clicks'        => 0,
						'unique_clicks' => 0,
					),
					array( 'id' => $link_id ),
					array( '%d', '%d' ),
					array( '%d' )
				);
				wp_safe_redirect( admin_url( 'admin.php?page=nexura-short-links&reset_stats=1' ) );
				exit;
			}
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			if ( 'toggle_status' === $_GET['action'] ) {
				check_admin_referer( 'nexura_toggle_status_' . $link_id );
				// Get current status
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$current_status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}nexura_links WHERE id = %d", $link_id ) );
				$new_status     = ( 'active' === $current_status ) ? 'inactive' : 'active';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$wpdb->prefix . 'nexura_links',
					array( 'status' => $new_status ),
					array( 'id' => $link_id ),
					array( '%s' ),
					array( '%d' )
				);
				wp_safe_redirect( admin_url( 'admin.php?page=nexura-short-links' ) );
				exit;
			}
		}
		// Handle Group deletion
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		if ( 'delete' === $_GET['action'] && isset( $_GET['group'] ) ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			$group_id = absint( $_GET['group'] );
			check_admin_referer( 'nexura_delete_group_' . $group_id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $wpdb->prefix . 'nexura_groups', array( 'id' => $group_id ), array( '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $wpdb->prefix . 'nexura_links', array( 'group_id' => 0 ), array( 'group_id' => $group_id ), array( '%d' ), array( '%d' ) );
			wp_safe_redirect( admin_url( 'admin.php?page=nexura-short-links-groups&deleted=1' ) );
			exit;
		}
	}
	/**
	 * Render the admin page.
	 */
	public function render_page() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
		if ( 'add' === $action ) {
			$this->render_add_link_page();
			return;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		} elseif ( 'edit' === $action && isset( $_GET['link'] ) ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			$this->render_edit_link_page( absint( $_GET['link'] ) );
			return;
		}
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$current_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'links';
		?>
		<div class="wrap nexura-short-links-wrap">
			<?php
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
 if ( isset( $_GET['success'] ) && '1' === $_GET['success'] ) : ?>
				<div style="background: #eaf6ec; border-left: 4px solid #10b981; padding: 15px 20px; margin-bottom: 20px; border-radius: 4px; display: flex; justify-content: space-between; align-items: center;">
					<span style="color: #065f46; font-size: 14px;"><?php
 esc_html_e( 'Link data have been saved successfully!', 'nexura-short-links' ); ?></span>
					<button type="button" style="background: none; border: none; cursor: pointer; font-size: 20px;" onclick="this.parentElement.style.display='none';">&times;</button>
				</div>
			<?php
 endif; ?>
			
			<?php
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
 if ( isset( $_GET['updated'] ) && '1' === $_GET['updated'] ) : ?>
				<div style="background: #eaf6ec; border-left: 4px solid #10b981; padding: 15px 20px; margin-bottom: 20px; border-radius: 4px; display: flex; justify-content: space-between; align-items: center;">
					<span style="color: #065f46; font-size: 14px;"><?php
 esc_html_e( 'Link data updated successfully!', 'nexura-short-links' ); ?></span>
					<button type="button" style="background: none; border: none; cursor: pointer; font-size: 20px;" onclick="this.parentElement.style.display='none';">&times;</button>
				</div>
			<?php
 endif; ?>
			
			<?php
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
 if ( isset( $_GET['deleted'] ) && '1' === $_GET['deleted'] ) : ?>
				<div style="background: #fef2f2; border-left: 4px solid #ef4444; padding: 15px 20px; margin-bottom: 20px; border-radius: 4px; display: flex; justify-content: space-between; align-items: center;">
					<span style="color: #991b1b; font-size: 14px;"><?php
 esc_html_e( 'Link successfully deleted.', 'nexura-short-links' ); ?></span>
					<button type="button" style="background: none; border: none; cursor: pointer; font-size: 20px;" onclick="this.parentElement.style.display='none';">&times;</button>
				</div>
			<?php
 endif; ?>
			<?php
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
 if ( isset( $_GET['reset_stats'] ) && '1' === $_GET['reset_stats'] ) : ?>
				<div style="background: #eaf6ec; border-left: 4px solid #10b981; padding: 15px 20px; margin-bottom: 20px; border-radius: 4px; display: flex; justify-content: space-between; align-items: center;">
					<span style="color: #065f46; font-size: 14px;"><?php
 esc_html_e( 'Statistics successfully reset for the link.', 'nexura-short-links' ); ?></span>
					<button type="button" style="background: none; border: none; cursor: pointer; font-size: 20px;" onclick="this.parentElement.style.display='none';">&times;</button>
				</div>
			<?php
 endif; ?>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['save_error'] ) ) :
				?>
				<div style="background: #fef2f2; border-left: 4px solid #ef4444; padding: 15px 20px; margin-bottom: 20px; border-radius: 4px;">
					<span style="color: #991b1b; font-size: 14px;"><?php esc_html_e( 'The link could not be saved. Please check the target URL and try again.', 'nexura-short-links' ); ?></span>
				</div>
			<?php endif; ?>
			<?php
 if ( 'links' === $current_tab ) : ?>
				<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
					<h1 style="display:flex; align-items:center; gap: 15px; margin: 0; font-size: 24px; font-weight: 700; line-height: 1;">
						<?php
 esc_html_e( 'Links', 'nexura-short-links' ); ?>
						
						<a href="?page=nexura-short-links&action=add" class="nexura-btn" style="border: 1px solid #5b5cff; color: #5b5cff; background: transparent; font-size: 13px; padding: 4px 12px; border-radius: 6px;">
							<?php
 esc_html_e( 'Add New', 'nexura-short-links' ); ?>
						</a>
						<a href="?page=nexura-short-links-import" class="nexura-btn" style="border: 1px solid #5b5cff; color: #5b5cff; background: transparent; font-size: 13px; padding: 4px 12px; border-radius: 6px;">
							<?php
 esc_html_e( 'Import Links', 'nexura-short-links' ); ?>
						</a>
					</h1>
				</div>
			<?php
 endif; ?>
			<div class="nexura-short-links-content" <?php
 echo ( 'analytics' === $current_tab ) ? 'style="margin-top: 20px;"' : ''; ?>>
				<?php
				if ( 'links' === $current_tab ) {
					$this->render_links_tab();
				} elseif ( 'analytics' === $current_tab ) {
					$this->render_analytics_tab();
				}
				?>
			</div>
		</div>
		<?php
	}
	/**
	 * Render the full page Add Link form.
	 */
	private function render_add_link_page() {
		$settings       = get_option( 'nexura_settings', array() );
		$default_type   = isset( $settings['default_type'] ) ? $settings['default_type'] : '307';
		$def_nofollow   = isset( $settings['nofollow'] ) ? (int) $settings['nofollow'] : 0;
		$def_sponsored  = isset( $settings['sponsored'] ) ? (int) $settings['sponsored'] : 0;
		$def_forward    = isset( $settings['parameter_forwarding'] ) ? (int) $settings['parameter_forwarding'] : 0;
		$def_tracking   = isset( $settings['tracking'] ) ? (int) $settings['tracking'] : 1;
		?>
		<div class="wrap nexura-short-links-wrap nexura-add-link-page">
			<div style="display: flex; align-items: center; gap: 5px; margin-bottom: 20px; color: #64748b;">
				<a href="?page=nexura-short-links" style="text-decoration: none; color: #3b82f6; font-weight: 500;"><?php
 esc_html_e( 'Links', 'nexura-short-links' ); ?></a>
				<span>&gt;</span>
				<span><?php
 esc_html_e( 'New Link', 'nexura-short-links' ); ?></span>
			</div>
			<div style="background: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); border: 1px solid #e2e8f0; max-width: 1000px;">
				<form method="post">
					<?php
 wp_nonce_field( 'nexura_add_link_nonce' ); ?>
					<input type="hidden" name="nexura_action" value="add_link">
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Title', 'nexura-short-links' ); ?></label>
						<input type="text" name="title" placeholder="hello" class="nsl-input">
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Target URL', 'nexura-short-links' ); ?> <span style="color:red">*</span></label>
						<input type="url" name="target_url" required placeholder="https://example.com/target" class="nsl-input">
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Short URL', 'nexura-short-links' ); ?></label>
						<div style="display: flex; align-items: center;">
							<span style="background: #f8fafc; border: 1px solid #cbd5e1; border-right: none; padding: 10px 15px; border-radius: 6px 0 0 6px; color: #64748b;"><?php
 echo esc_url( home_url( '/' ) ); ?></span>
							<input type="text" name="slug" placeholder="e.g. he-np" style="border-radius: 0 6px 6px 0; flex: 1; max-width: 300px;" class="nsl-input">
						</div>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Redirection', 'nexura-short-links' ); ?></label>
						<select name="type" class="nsl-input" style="max-width: 200px;">
							<option value="307" <?php selected( $default_type, '307' ); ?>>307 (Temporary)</option>
							<option value="301" <?php selected( $default_type, '301' ); ?>>301 (Permanent)</option>
							<option value="302" <?php selected( $default_type, '302' ); ?>>302 (Temporary)</option>
							<option value="cloak" <?php selected( $default_type, 'cloak' ); ?>>Cloak (Iframe)</option>
							<option value="meta" <?php selected( $default_type, 'meta' ); ?>>Meta-Refresh</option>
						</select>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Groups', 'nexura-short-links' ); ?></label>
						<?php
						global $wpdb;
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$groups = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}nexura_groups ORDER BY name ASC" );
						if ( empty( $groups ) ) :
							?>
							<div style="color: #64748b; font-size: 13px;">
								<span class="dashicons dashicons-info" style="font-size: 16px; width: 16px; height: 16px; color: #3b82f6;"></span>
								No Group found. <a href="?page=nexura-short-links-groups" style="color: #3b82f6; text-decoration: none;">Create a new Group</a>.
							</div>
						<?php
 else : ?>
							<select name="group_id" class="nsl-input" style="max-width: 200px;">
								<option value="0"><?php
 esc_html_e( 'Select a Group', 'nexura-short-links' ); ?></option>
								<?php
 foreach ( $groups as $group ) : ?>
									<option value="<?php
 echo esc_attr( $group->id ); ?>"><?php
 echo esc_html( $group->name ); ?></option>
								<?php
 endforeach; ?>
							</select>
						<?php
 endif; ?>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'No Follow', 'nexura-short-links' ); ?></label>
						<label class="nsl-switch">
							<input type="checkbox" name="is_nofollow" value="1" <?php checked( $def_nofollow, 1 ); ?>>
							<span class="nsl-slider round"></span>
						</label>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Sponsored', 'nexura-short-links' ); ?></label>
						<label class="nsl-switch">
							<input type="checkbox" name="is_sponsored" value="1" <?php checked( $def_sponsored, 1 ); ?>>
							<span class="nsl-slider round"></span>
						</label>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Parameter Forwarding', 'nexura-short-links' ); ?></label>
						<label class="nsl-switch">
							<input type="checkbox" name="forward_params" value="1" <?php checked( $def_forward, 1 ); ?>>
							<span class="nsl-slider round"></span>
						</label>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Tracking', 'nexura-short-links' ); ?></label>
						<label class="nsl-switch">
							<input type="checkbox" name="is_tracking" value="1" <?php checked( $def_tracking, 1 ); ?>>
							<span class="nsl-slider round"></span>
						</label>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Dynamic Redirection (Traffic Routing)', 'nexura-short-links' ); ?></label>
						<div>
							<div style="color: #64748b; font-size: 13px; margin-bottom: 10px;">
								<span class="dashicons dashicons-info" style="font-size: 16px; width: 16px; height: 16px; color: #3b82f6;"></span>
								Want to redirect to different URLs based on geo location or device? Add rules below.
							</div>
							<div id="nsl-routing-rules" style="margin-bottom: 10px;"></div>
							<button type="button" class="nexura-btn" style="border: 1px solid #cbd5e1; background: #f8fafc;" onclick="addRoutingRule()">+ Add Rule</button>
						</div>
					</div>
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'UTM Parameters', 'nexura-short-links' ); ?></label>
						<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; max-width: 600px;">
							<input type="text" name="utm_source" placeholder="utm_source (e.g. facebook)" class="nsl-input">
							<input type="text" name="utm_medium" placeholder="utm_medium (e.g. social)" class="nsl-input">
							<input type="text" name="utm_campaign" placeholder="utm_campaign (e.g. summer_sale)" class="nsl-input">
							<input type="text" name="utm_term" placeholder="utm_term (e.g. shoes)" class="nsl-input">
							<input type="text" name="utm_content" placeholder="utm_content (e.g. logolink)" class="nsl-input">
						</div>
					</div>
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Custom Domain', 'nexura-short-links' ); ?></label>
						<input type="text" name="custom_domain" class="nsl-input" style="max-width: 300px;" autocomplete="off" data-lpignore="true" data-1p-ignore="true" placeholder="<?php
 esc_attr_e( 'Leave empty for default', 'nexura-short-links' ); ?>">
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Expiration Date', 'nexura-short-links' ); ?></label>
						<input type="datetime-local" name="expire_at" class="nsl-input" style="max-width: 240px;">
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Password Protection', 'nexura-short-links' ); ?></label>
						<div>
							<label class="nsl-switch">
								<input type="checkbox" id="nsl-enable-password-add" onchange="document.getElementById('nsl-password-wrapper-add').style.display = this.checked ? 'block' : 'none'; if(!this.checked) document.getElementById('nsl-password-input-add').value='';">
								<span class="nsl-slider round"></span>
							</label>
							<div id="nsl-password-wrapper-add" style="display: none; margin-top: 10px;">
								<input type="password" id="nsl-password-input-add" name="password" class="nsl-input" style="max-width: 300px;" autocomplete="new-password" placeholder="<?php
 esc_attr_e( 'Enter your password', 'nexura-short-links' ); ?>">
							</div>
						</div>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Notes', 'nexura-short-links' ); ?></label>
						<textarea name="notes" class="nsl-input" rows="3" style="width: 100%; max-width: 600px;"></textarea>
					</div>
					
					<div style="margin-top: 30px; display: flex; gap: 10px;">
						<button type="submit" class="nexura-btn nexura-btn-primary" style="background: #5b5cff; border-color: #5b5cff;"><?php
 esc_html_e( 'Save Link', 'nexura-short-links' ); ?></button>
						<a href="?page=nexura-short-links" class="nexura-btn" style="border: 1px solid #5b5cff; color: #5b5cff; background: transparent;"><?php
 esc_html_e( 'Cancel', 'nexura-short-links' ); ?></a>
					</div>
				</form>
			</div>
		</div>
		<?php
	}
	/**
	 * Render the Links tab.
	 */
	private function render_links_tab() {
		// Instantiate and display the list table
		require_once NEXURA_SHORT_LINKS_DIR . 'includes/Admin/class-links-list-table.php';
		$list_table = new Nexura_Short_Links_List_Table();
		$list_table->prepare_items();
		?>
		<div style="background: #fff; padding: 20px; border: 1px solid #ccd0d4; border-radius: 4px;">
			<form method="post">
				<?php
				$list_table->search_box( __( 'Search Links', 'nexura-short-links' ), 'search_id' );
				$list_table->display();
				?>
			</form>
		</div>
		<?php
		$this->render_qr_modal();
	}
	/**
	 * Render QR Code Modal.
	 */
	private function render_qr_modal() {
		?>
		<div id="nsl-qr-modal" class="nexura-modal-overlay" onclick="if(event.target===this) nslCloseQrModal();">
			<div class="nexura-modal" style="max-width: 420px; text-align: center;">
				<div class="nexura-modal-header">
					<h3 id="nsl-qr-title"><?php esc_html_e( 'QR Code', 'nexura-short-links' ); ?></h3>
					<button type="button" class="nexura-modal-close" onclick="nslCloseQrModal()">&times;</button>
				</div>
				<div class="nexura-modal-body">
					<p id="nsl-qr-url" style="font-family: monospace; font-size: 12px; color: #475569; word-break: break-all; margin: 0 0 16px; background: #f8fafc; padding: 8px 10px; border-radius: 6px; border: 1px solid #e2e8f0;"></p>
					<div style="display: flex; justify-content: center; margin-bottom: 18px;">
						<canvas id="nsl-qr-canvas" style="width: 240px; height: 240px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff;"></canvas>
					</div>
					<div style="display: flex; gap: 10px; justify-content: center;">
						<button type="button" class="nexura-btn nexura-btn-primary" style="background: #10b981; border-color: #10b981;" onclick="nslDownloadQr()">
							<span class="dashicons dashicons-download" style="margin-right: 6px;"></span>
							<?php esc_html_e( 'Download PNG', 'nexura-short-links' ); ?>
						</button>
						<button type="button" class="nexura-btn" style="border: 1px solid #cbd5e1; background: #f8fafc; color: #334155;" onclick="nslCloseQrModal()">
							<?php esc_html_e( 'Close', 'nexura-short-links' ); ?>
						</button>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
	/**
	 * Render the Analytics tab.
	 */
	private function render_analytics_tab() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total_links = (int) $wpdb->get_var( "SELECT COUNT(id) FROM {$wpdb->prefix}nexura_links" );
		if ( $total_links === 0 ) {
			?>
			<div style="text-align: center; padding: 50px 20px; max-width: 1000px; margin: 0 auto; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen-Sans, Ubuntu, Cantarell, 'Helvetica Neue', sans-serif;">
				<h1 style="font-size: 42px; font-weight: 800; color: #1e293b; margin-bottom: 15px; letter-spacing: -0.5px;">Welcome to Nexura Short Links</h1>
				<p style="font-size: 18px; color: #64748b; margin-bottom: 50px; max-width: 700px; margin-left: auto; margin-right: auto; line-height: 1.6;">
					The ultimate, most powerful URL Shortener Plugin for WordPress. Convert your long, ugly links into clean, memorable, and highly-trackable short links.
				</p>
				
				<div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 25px; text-align: left; background: #fff; padding: 40px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.02); border: 1px solid #e2e8f0;">
					<?php
					$features = array(
						'Create Short Links'             => array(
							'desc' => 'Easily create clean, memorable short links.',
							'icon' => 'dashicons-admin-links',
						),
						'Temporary (302) Redirects'      => array(
							'desc' => 'Standard temporary redirects for active campaigns.',
							'icon' => 'dashicons-redo',
						),
						'Temporary (307) Redirects'      => array(
							'desc' => 'Strict temporary redirects preserving HTTP methods.',
							'icon' => 'dashicons-update',
						),
						'Permanent (301) Redirects'      => array(
							'desc' => 'SEO-friendly permanent redirects for moved content.',
							'icon' => 'dashicons-external',
						),
						'Custom Slugs'                   => array(
							'desc' => 'Personalize your links with custom aliases.',
							'icon' => 'dashicons-edit',
						),
						'Forward URL Parameters'         => array(
							'desc' => 'Pass query strings directly to the destination URL.',
							'icon' => 'dashicons-migrate',
						),
						'Nofollow Links'                 => array(
							'desc' => 'Add nofollow attributes to protect your SEO ranking.',
							'icon' => 'dashicons-hidden',
						),
						'Simple Click Counting'          => array(
							'desc' => 'Track total hits for every short link generated.',
							'icon' => 'dashicons-chart-bar',
						),
						'Search Links'                   => array(
							'desc' => 'Quickly find links using the inbuilt search tool.',
							'icon' => 'dashicons-search',
						),
						'Group Short Links'              => array(
							'desc' => 'Organize your links into categories for easy management.',
							'icon' => 'dashicons-category',
						),
						'Auto-Create Links for Pages/Posts' => array(
							'desc' => 'Automatically generate short URLs for new content.',
							'icon' => 'dashicons-admin-post',
						),
						'UTM Presets (Builder)'          => array(
							'desc' => 'Append UTM parameters to track campaigns in Analytics.',
							'icon' => 'dashicons-tag',
						),
						'WooCommerce & EDD Integration'  => array(
							'desc' => 'Auto-create short links for products and other custom post types.',
							'icon' => 'dashicons-cart',
						),
						'Detailed Click Reporting'       => array(
							'desc' => 'Advanced analytics including location, device, and browser.',
							'icon' => 'dashicons-chart-pie',
						),
						'Password Protected Links'       => array(
							'desc' => 'Secure your destination URLs with a custom password.',
							'icon' => 'dashicons-lock',
						),
						'Expiring Links'                 => array(
							'desc' => 'Set an expiration date and time for time-sensitive links.',
							'icon' => 'dashicons-clock',
						),
						'Traffic Routing (Geo/Device)'   => array(
							'desc' => 'Redirect users dynamically based on their country or device.',
							'icon' => 'dashicons-admin-site-alt3',
						),
						'Generate QR Codes'              => array(
							'desc' => 'Instantly download high-quality QR codes for your links.',
							'icon' => 'dashicons-smartphone',
						),
						'Retargeting (FB Pixel & GA)'    => array(
							'desc' => 'Fire tracking pixels before redirecting to build audiences.',
							'icon' => 'dashicons-megaphone',
						),
						'Access Control (Roles)'         => array(
							'desc' => 'Restrict who can create and manage short links.',
							'icon' => 'dashicons-admin-users',
						),
						'Cloaked (Iframe) Redirects'     => array(
							'desc' => 'Hide the destination URL and keep your domain in the address bar.',
							'icon' => 'dashicons-visibility',
						),
						'Meta-Refresh Redirects'         => array(
							'desc' => 'Use an HTML intermediate page for complex redirections.',
							'icon' => 'dashicons-update-alt',
						),
						'Auto-Generate for CPTs'         => array(
							'desc' => 'Support for Custom Post Types link generation.',
							'icon' => 'dashicons-admin-generic',
						),
						'Custom Slug Length'             => array(
							'desc' => 'Define the default character length for generated slugs.',
							'icon' => 'dashicons-editor-code',
						),
						'Filter Robots / Bot Clicks'     => array(
							'desc' => 'Automatically exclude bot traffic from your analytics.',
							'icon' => 'dashicons-shield',
						),
						'IP Restriction (Blacklist)'     => array(
							'desc' => 'Block specific IP addresses from accessing your links.',
							'icon' => 'dashicons-dismiss',
						),
						'Custom Domains'                 => array(
							'desc' => 'Use a separate, branded domain for your short URLs.',
							'icon' => 'dashicons-admin-network',
						),
						'Anonymize Personal Data (GDPR)' => array(
							'desc' => 'Store clicks without IP addresses or any other personal data.',
							'icon' => 'dashicons-privacy',
						),
					);
					foreach ( $features as $title => $data ) {
						echo '<div>';
						echo '<div style="display: flex; align-items: center; color: #1e293b; font-size: 15px; font-weight: 600; margin-bottom: 5px;">';
						echo '<span class="dashicons ' . esc_attr( $data['icon'] ) . '" style="color: #10b981; font-size: 20px; width: 20px; height: 20px; margin-right: 8px;"></span>';
						echo esc_html( $title );
						echo '</div>';
						echo '<p style="color: #64748b; font-size: 13px; margin: 0 0 0 28px; line-height: 1.5;">' . esc_html( $data['desc'] ) . '</p>';
						echo '</div>';
					}
					?>
				</div>
			</div>
			<?php
			return;
		}
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$link_id_filter = isset( $_GET['link_id'] ) ? absint( $_GET['link_id'] ) : 0;
		$where_clause   = $link_id_filter > 0 ? $wpdb->prepare( ' WHERE link_id = %d', $link_id_filter ) : '';
		$and_where      = $link_id_filter > 0 ? $wpdb->prepare( ' AND link_id = %d', $link_id_filter ) : '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total_groups = (int) $wpdb->get_var( "SELECT COUNT(id) FROM {$wpdb->prefix}nexura_groups" );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total_clicks = (int) $wpdb->get_var( "SELECT COUNT(id) FROM {$wpdb->prefix}nexura_clicks" . $where_clause );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$unique_clicks = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT ip_address, link_id) FROM {$wpdb->prefix}nexura_clicks" . $where_clause );
		// Chart Data. Clicks are stored in UTC and grouped by day in the site timezone.
		$utc_offset = (int) wp_timezone()->getOffset( new DateTime( 'now', new DateTimeZone( 'UTC' ) ) );
		$first_day  = gmdate( 'Y-m-d 00:00:00', time() + $utc_offset - 29 * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$daily_clicks = $wpdb->get_results( $wpdb->prepare( "SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) AS day, COUNT(id) AS total, COUNT(DISTINCT ip_address, link_id) AS uniques FROM {$wpdb->prefix}nexura_clicks WHERE created_at >= DATE_SUB(%s, INTERVAL %d SECOND)", $utc_offset, $first_day, $utc_offset ) . $and_where . ' GROUP BY day', OBJECT_K );
		$chart_labels = array();
		$chart_total  = array();
		$chart_unique = array();
		for ( $i = 29; $i >= 0; $i-- ) {
			$timestamp      = time() + $utc_offset - $i * DAY_IN_SECONDS;
			$day            = gmdate( 'Y-m-d', $timestamp );
			$chart_labels[] = gmdate( 'M d', $timestamp );
			$chart_total[]  = isset( $daily_clicks[ $day ] ) ? (int) $daily_clicks[ $day ]->total : 0;
			$chart_unique[] = isset( $daily_clicks[ $day ] ) ? (int) $daily_clicks[ $day ]->uniques : 0;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$top_locations = $wpdb->get_results( "SELECT IF(country='', 'Unknown', country) as name, COUNT(id) as count FROM {$wpdb->prefix}nexura_clicks" . $where_clause . ' GROUP BY name ORDER BY count DESC LIMIT 5' );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$top_referrers = $wpdb->get_results( "SELECT IF(referrer='', 'Direct', referrer) as name, COUNT(id) as count FROM {$wpdb->prefix}nexura_clicks" . $where_clause . ' GROUP BY name ORDER BY count DESC LIMIT 5' );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$top_devices = $wpdb->get_results( "SELECT IF(device='', 'Unknown', device) as name, COUNT(id) as count FROM {$wpdb->prefix}nexura_clicks" . $where_clause . ' GROUP BY name ORDER BY count DESC LIMIT 5' );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$top_browsers = $wpdb->get_results( "SELECT IF(browser='', 'Unknown', browser) as name, COUNT(id) as count FROM {$wpdb->prefix}nexura_clicks" . $where_clause . ' GROUP BY name ORDER BY count DESC LIMIT 5' );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$top_platforms = $wpdb->get_results( "SELECT IF(platform='', 'Unknown', platform) as name, COUNT(id) as count FROM {$wpdb->prefix}nexura_clicks" . $where_clause . ' GROUP BY name ORDER BY count DESC LIMIT 5' );
		$recent_clicks_where = $link_id_filter > 0 ? $wpdb->prepare( ' WHERE c.link_id = %d', $link_id_filter ) : '';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$recent_clicks = $wpdb->get_results( "SELECT c.*, l.slug as link_slug, l.title as link_title, l.custom_domain as link_domain FROM {$wpdb->prefix}nexura_clicks c LEFT JOIN {$wpdb->prefix}nexura_links l ON c.link_id = l.id" . $recent_clicks_where . ' ORDER BY c.id DESC LIMIT 1000' );
		?>
		<?php
		$link_info = null;
		if ( $link_id_filter > 0 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$link_info = $wpdb->get_row( $wpdb->prepare( "SELECT title, slug FROM {$wpdb->prefix}nexura_links WHERE id = %d", $link_id_filter ) );
		}
		if ( $link_info ) :
			?>
			<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; background: #fff; padding: 15px 20px; border-radius: 8px; border: 1px solid #e2e8f0; border-left: 4px solid #5b5cff;">
				<div>
					<h2 style="margin: 0; font-size: 16px; color: #1e293b;">
						<?php
						/* translators: %s: Link title or slug */
						printf( esc_html__( 'Analytics for Link: %s', 'nexura-short-links' ), '<strong>' . esc_html( ! empty( $link_info->title ) ? $link_info->title : rawurldecode( $link_info->slug ) ) . '</strong>' );
						?>
					</h2>
					<div style="font-family: monospace; color: #64748b; font-size: 13px; margin-top: 4px;">/<?php
 echo esc_html( rawurldecode( $link_info->slug ) ); ?></div>
				</div>
				<a href="?page=nexura-short-links&tab=analytics" class="nexura-btn" style="background: transparent; border: 1px solid #cbd5e1; color: #475569;">
					<span class="dashicons dashicons-arrow-left-alt" style="margin-right: 5px; line-height: 1.5;"></span> <?php
 esc_html_e( 'View All Links', 'nexura-short-links' ); ?>
				</a>
			</div>
		<?php
 endif; ?>
		<div class="nsl-grid-4">
			<div class="nsl-dash-card" style="display: flex; align-items: center;">
				<div class="nsl-dash-card-icon"><span class="dashicons dashicons-admin-links"></span></div>
				<div><div style="font-size: 12px; color: #64748b;"><?php
 esc_html_e( 'Total Links', 'nexura-short-links' ); ?></div><div style="font-size: 24px; font-weight: bold; color: #1e293b;"><?php
 echo esc_html( number_format_i18n( $total_links ) ); ?></div></div>
			</div>
			<div class="nsl-dash-card" style="display: flex; align-items: center;">
				<div class="nsl-dash-card-icon"><span class="dashicons dashicons-category"></span></div>
				<div><div style="font-size: 12px; color: #64748b;"><?php
 esc_html_e( 'Total Groups', 'nexura-short-links' ); ?></div><div style="font-size: 24px; font-weight: bold; color: #1e293b;"><?php
 echo esc_html( number_format_i18n( $total_groups ) ); ?></div></div>
			</div>
			<div class="nsl-dash-card" style="display: flex; align-items: center;">
				<div class="nsl-dash-card-icon"><span class="dashicons dashicons-chart-area"></span></div>
				<div><div style="font-size: 12px; color: #64748b;"><?php
 esc_html_e( 'Total Clicks', 'nexura-short-links' ); ?></div><div style="font-size: 24px; font-weight: bold; color: #1e293b;"><?php
 echo esc_html( number_format_i18n( $total_clicks ) ); ?></div></div>
			</div>
			<div class="nsl-dash-card" style="display: flex; align-items: center;">
				<div class="nsl-dash-card-icon"><span class="dashicons dashicons-chart-line"></span></div>
				<div><div style="font-size: 12px; color: #64748b;"><?php
 esc_html_e( 'Unique Clicks', 'nexura-short-links' ); ?></div><div style="font-size: 24px; font-weight: bold; color: #1e293b;"><?php
 echo esc_html( number_format_i18n( $unique_clicks ) ); ?></div></div>
			</div>
		</div>
		<div class="nsl-dash-card" style="margin-bottom: 20px;">
			<h3 class="nsl-dash-title"><?php
 esc_html_e( 'Total vs Unique Clicks', 'nexura-short-links' ); ?></h3>
			<div style="position: relative; height: 300px; width: 100%;">
				<canvas id="nslClicksChart"></canvas>
			</div>
		</div>
		<div class="nsl-grid-2">
			<div class="nsl-dash-card">
				<h3 class="nsl-dash-title"><?php
 esc_html_e( 'Top Locations', 'nexura-short-links' ); ?></h3>
				<?php
				if ( empty( $top_locations ) ) :
					?>
					<div class="nsl-empty">No data</div><?php
 else : ?>
					<ul class="nsl-dash-list">
															<?php
 foreach ( $top_locations as $loc ) : ?>
							<li><span><?php
 echo esc_html( ! empty( $loc->name ) ? $loc->name : 'Unknown' ); ?></span><span style="font-weight:600;"><?php
 echo esc_html( $loc->count ); ?></span></li>
						<?php
 endforeach; ?>
					</ul>
				<?php
 endif; ?>
			</div>
			<div class="nsl-dash-card">
				<h3 class="nsl-dash-title"><?php
 esc_html_e( 'Referrers', 'nexura-short-links' ); ?></h3>
				<?php
				if ( empty( $top_referrers ) ) :
					?>
					<div class="nsl-empty">No data</div><?php
 else : ?>
					<ul class="nsl-dash-list">
															<?php
 foreach ( $top_referrers as $ref ) : ?>
							<li><span style="word-break: break-all;"><?php
 echo esc_html( ! empty( $ref->name ) ? $ref->name : 'Direct' ); ?></span><span style="font-weight:600;"><?php
 echo esc_html( $ref->count ); ?></span></li>
						<?php
 endforeach; ?>
					</ul>
				<?php
 endif; ?>
			</div>
		</div>
		<div class="nsl-grid-3">
			<div class="nsl-dash-card">
				<h3 class="nsl-dash-title"><?php
 esc_html_e( 'Top Devices', 'nexura-short-links' ); ?></h3>
				<?php
				if ( empty( $top_devices ) ) :
					?>
					<div class="nsl-empty">No data</div><?php
 else : ?>
					<ul class="nsl-dash-list">
															<?php
 foreach ( $top_devices as $item ) : ?>
							<li><span><?php
 echo esc_html( ! empty( $item->name ) ? $item->name : 'Unknown' ); ?></span><span style="font-weight:600;"><?php
 echo esc_html( $item->count ); ?></span></li>
						<?php
 endforeach; ?>
					</ul>
				<?php
 endif; ?>
			</div>
			<div class="nsl-dash-card">
				<h3 class="nsl-dash-title"><?php
 esc_html_e( 'Top Browsers', 'nexura-short-links' ); ?></h3>
				<?php
				if ( empty( $top_browsers ) ) :
					?>
					<div class="nsl-empty">No data</div><?php
 else : ?>
					<ul class="nsl-dash-list">
															<?php
 foreach ( $top_browsers as $item ) : ?>
							<li><span><?php
 echo esc_html( ! empty( $item->name ) ? $item->name : 'Unknown' ); ?></span><span style="font-weight:600;"><?php
 echo esc_html( $item->count ); ?></span></li>
						<?php
 endforeach; ?>
					</ul>
				<?php
 endif; ?>
			</div>
			<div class="nsl-dash-card">
				<h3 class="nsl-dash-title"><?php
 esc_html_e( 'Top Platforms', 'nexura-short-links' ); ?></h3>
				<?php
				if ( empty( $top_platforms ) ) :
					?>
					<div class="nsl-empty">No data</div><?php
 else : ?>
					<ul class="nsl-dash-list">
															<?php
 foreach ( $top_platforms as $item ) : ?>
							<li><span><?php
 echo esc_html( ! empty( $item->name ) ? $item->name : 'Unknown' ); ?></span><span style="font-weight:600;"><?php
 echo esc_html( $item->count ); ?></span></li>
						<?php
 endforeach; ?>
					</ul>
				<?php
 endif; ?>
			</div>
		</div>
		<div class="nsl-dash-card">
			<h3 class="nsl-dash-title" style="margin-bottom: 20px;"><?php
 esc_html_e( 'Clicks Details', 'nexura-short-links' ); ?></h3>
			<div style="overflow-x: auto;">
			<table id="nsl-clicks-details-table" class="nsl-table" style="width: 100%; border-collapse: collapse;">
				<thead>
					<tr>
						<th>IP</th>
						<th>URI</th>
						<th>Link</th>
						<th>Host</th>
						<th>Referrer</th>
						<th>Clicked On</th>
						<th>Info</th>
					</tr>
				</thead>
				<tbody>
					<?php
					if ( ! empty( $recent_clicks ) ) :
						foreach ( $recent_clicks as $click ) :
							$device_icon = 'dashicons-desktop';
							if ( strtolower( $click->device ) === 'mobile' || strtolower( $click->device ) === 'smartphone' ) {
								$device_icon = 'dashicons-smartphone';
							} elseif ( strtolower( $click->device ) === 'tablet' ) {
								$device_icon = 'dashicons-tablet';
							}
							// Convert a two-letter country code to its flag emoji.
							$flag = '';
							if ( preg_match( '/^[A-Z]{2}$/', strtoupper( $click->country ) ) ) {
								foreach ( str_split( strtoupper( $click->country ) ) as $letter ) {
									$flag .= html_entity_decode( '&#' . ( 127397 + ord( $letter ) ) . ';', ENT_QUOTES, 'UTF-8' );
								}
							}
							$browser = ! empty( $click->browser ) ? $click->browser : 'Unknown';
							?>
							<tr>
								<td>
									<div style="display:flex; align-items:center; gap:8px;">
										<?php
 if ( $flag ) : ?>
											<span style="font-size: 16px;"><?php
 echo esc_html( $flag ); ?></span>
										<?php
 endif; ?>
										<span style="font-family: monospace; color: #475569;"><?php
 echo esc_html( $click->ip_address ); ?></span>
									</div>
								</td>
								<td style="word-break: break-all; font-family: monospace; font-size: 12px; color: #334155; font-weight: 600;">
									<?php
 echo esc_html( ! empty( $click->uri ) ? rawurldecode( $click->uri ) : '-' ); ?>
								</td>
								<td>
									<a href="<?php
 echo esc_url( Nexura_Short_Links_Helpers::get_short_url( (string) $click->link_slug, (string) $click->link_domain ) ); ?>" target="_blank" style="text-decoration:none; color: #5b5cff; font-weight: 500;">
										<?php
 echo esc_html( ! empty( $click->link_title ) ? $click->link_title : rawurldecode( (string) $click->link_slug ) ); ?>
									</a>
								</td>
								<td style="color: #64748b;"><?php
 echo esc_html( ! empty( $click->host ) ? $click->host : '-' ); ?></td>
								<td style="color: #64748b; word-break: break-all;"><?php
 echo esc_html( ! empty( $click->referrer ) ? $click->referrer : 'Direct' ); ?></td>
								<td style="color: #64748b;" data-order="<?php echo esc_attr( strtotime( $click->created_at ) ); ?>"><?php
 echo esc_html( wp_date( 'M d, Y h:i a', strtotime( $click->created_at ) ) ); ?></td>
								<td>
									<div style="display:flex; align-items:center; gap: 8px;">
										<span class="dashicons <?php
 echo esc_attr( $device_icon ); ?>" style="color: #475569; font-size: 18px; width: 18px; height: 18px;" title="<?php
 echo esc_attr( $click->device ); ?>"></span>
										<span style="font-size: 14px;" title="<?php
 echo esc_attr( $click->browser ); ?>">
											<?php
											if ( stripos( $browser, 'chrome' ) !== false ) {
												echo '🌐';
											} elseif ( stripos( $browser, 'firefox' ) !== false ) {
												echo '🦊';
											} elseif ( stripos( $browser, 'safari' ) !== false ) {
												echo '🧭';
											} elseif ( stripos( $browser, 'edge' ) !== false ) {
												echo '🌊';
											} else {
												echo '🌐';
											}
											?>
										</span>
									</div>
								</td>
							</tr>
						<?php
 endforeach; ?>
					<?php
 endif; ?>
				</tbody>
			</table>
			</div>
		</div>
		<?php
		$chart_script = "
		function renderNslChart() {
			if ( 'undefined' === typeof Chart ) {
				setTimeout(renderNslChart, 100);
				return;
			}
			var ctx = document.getElementById('nslClicksChart').getContext('2d');
			new Chart(ctx, {
				type: 'line',
				data: {
					labels: " . wp_json_encode( $chart_labels ) . ",
					datasets: [{
						label: 'Total Clicks',
						data: " . wp_json_encode( $chart_total ) . ",
						borderColor: '#5b5cff',
						backgroundColor: 'rgba(91, 92, 255, 0.1)',
						borderWidth: 2,
						fill: true,
						tension: 0.4
					}, {
						label: 'Unique Clicks',
						data: " . wp_json_encode( $chart_unique ) . ",
						borderColor: '#10b981',
						backgroundColor: 'transparent',
						borderWidth: 2,
						borderDash: [5, 5],
						fill: false,
						tension: 0.4
					}]
				},
				options: {
					responsive: true,
					maintainAspectRatio: false,
					interaction: { mode: 'index', intersect: false },
					plugins: { legend: { position: 'bottom' } },
					scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } }
				}
			});
		}
		document.addEventListener('DOMContentLoaded', renderNslChart);
		";
		wp_add_inline_script( 'nexura-short-links-chart-js', $chart_script );
	}
	/**
	 * Render the full page Edit Link form.
	 */
	private function render_edit_link_page( $link_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$link = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}nexura_links WHERE id = %d", $link_id ) );
		if ( ! $link ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Link not found.', 'nexura-short-links' ) . '</p></div>';
			return;
		}
		?>
		<div class="wrap nexura-short-links-wrap nexura-add-link-page">
			<div style="display: flex; align-items: center; gap: 5px; margin-bottom: 20px; color: #64748b;">
				<a href="?page=nexura-short-links" style="text-decoration: none; color: #3b82f6; font-weight: 500;"><?php
 esc_html_e( 'Links', 'nexura-short-links' ); ?></a>
				<span>&gt;</span>
				<span><?php
 esc_html_e( 'Edit Link', 'nexura-short-links' ); ?></span>
			</div>
			<div style="background: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); border: 1px solid #e2e8f0; max-width: 1000px;">
				<form method="post">
					<?php
 wp_nonce_field( 'nexura_edit_link_nonce' ); ?>
					<input type="hidden" name="nexura_action" value="edit_link">
					<input type="hidden" name="link_id" value="<?php
 echo esc_attr( $link->id ); ?>">
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Title', 'nexura-short-links' ); ?></label>
						<input type="text" name="title" value="<?php
 echo esc_attr( $link->title ); ?>" class="nsl-input">
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Target URL', 'nexura-short-links' ); ?> <span style="color:red">*</span></label>
						<input type="url" name="target_url" value="<?php
 echo esc_url( $link->target_url ); ?>" required class="nsl-input">
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Short URL', 'nexura-short-links' ); ?></label>
						<div style="display: flex; align-items: center;">
							<span style="background: #f8fafc; border: 1px solid #cbd5e1; border-right: none; padding: 10px 15px; border-radius: 6px 0 0 6px; color: #64748b;"><?php
 echo esc_url( home_url( '/' ) ); ?></span>
							<input type="text" name="slug" value="<?php
 echo esc_attr( rawurldecode( $link->slug ) ); ?>" style="border-radius: 0 6px 6px 0; flex: 1; max-width: 300px;" class="nsl-input">
						</div>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Redirection', 'nexura-short-links' ); ?></label>
						<select name="type" class="nsl-input" style="max-width: 200px;">
							<option value="307" <?php
 selected( $link->type, '307' ); ?>>307 (Temporary)</option>
							<option value="301" <?php
 selected( $link->type, '301' ); ?>>301 (Permanent)</option>
							<option value="302" <?php
 selected( $link->type, '302' ); ?>>302 (Temporary)</option>
							<option value="cloak" <?php
 selected( $link->type, 'cloak' ); ?>>Cloak (Iframe)</option>
							<option value="meta" <?php
 selected( $link->type, 'meta' ); ?>>Meta-Refresh</option>
						</select>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Groups', 'nexura-short-links' ); ?></label>
						<?php
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$groups = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}nexura_groups ORDER BY name ASC" );
						if ( empty( $groups ) ) :
							?>
							<div style="color: #64748b; font-size: 13px;">
								<span class="dashicons dashicons-info" style="font-size: 16px; width: 16px; height: 16px; color: #3b82f6;"></span>
								No Group found. <a href="?page=nexura-short-links-groups" style="color: #3b82f6; text-decoration: none;">Create a new Group</a>.
							</div>
						<?php
 else : ?>
							<select name="group_id" class="nsl-input" style="max-width: 200px;">
								<option value="0"><?php
 esc_html_e( 'Select a Group', 'nexura-short-links' ); ?></option>
								<?php
 foreach ( $groups as $group ) : ?>
									<option value="<?php
 echo esc_attr( $group->id ); ?>" <?php
 selected( $link->group_id, $group->id ); ?>><?php
 echo esc_html( $group->name ); ?></option>
								<?php
 endforeach; ?>
							</select>
						<?php
 endif; ?>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'No Follow', 'nexura-short-links' ); ?></label>
						<label class="nsl-switch">
							<input type="checkbox" name="is_nofollow" value="1" <?php
 checked( $link->is_nofollow, 1 ); ?>>
							<span class="nsl-slider round"></span>
						</label>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Sponsored', 'nexura-short-links' ); ?></label>
						<label class="nsl-switch">
							<input type="checkbox" name="is_sponsored" value="1" <?php
 checked( $link->is_sponsored, 1 ); ?>>
							<span class="nsl-slider round"></span>
						</label>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Parameter Forwarding', 'nexura-short-links' ); ?></label>
						<label class="nsl-switch">
							<input type="checkbox" name="forward_params" value="1" <?php
 checked( $link->forward_params, 1 ); ?>>
							<span class="nsl-slider round"></span>
						</label>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Tracking', 'nexura-short-links' ); ?></label>
						<label class="nsl-switch">
							<input type="checkbox" name="is_tracking" value="1" <?php
 checked( $link->is_tracking, 1 ); ?>>
							<span class="nsl-slider round"></span>
						</label>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Dynamic Redirection (Traffic Routing)', 'nexura-short-links' ); ?></label>
						<div>
							<div style="color: #64748b; font-size: 13px; margin-bottom: 10px;">
								<span class="dashicons dashicons-info" style="font-size: 16px; width: 16px; height: 16px; color: #3b82f6;"></span>
								Want to redirect to different URLs based on geo location or device? Add rules below.
							</div>
							<div id="nsl-routing-rules-edit" style="margin-bottom: 10px;">
								<?php
								if ( ! empty( $link->routing_rules ) ) {
									$rules = json_decode( $link->routing_rules, true );
									if ( is_array( $rules ) ) {
										foreach ( $rules as $rule ) {
											?>
											<div style="display: flex; gap: 10px; margin-bottom: 10px; align-items: center;">
												<select name="routing_type[]" class="nsl-input" style="width: 120px;">
													<option value="country" <?php
 selected( 'country', $rule['type'] ); ?>>Country</option>
													<option value="device" <?php
 selected( 'device', $rule['type'] ); ?>>Device</option>
												</select>
												<input type="text" name="routing_value[]" value="<?php
 echo esc_attr( $rule['value'] ); ?>" class="nsl-input" style="width: 150px;" required>
												<input type="url" name="routing_url[]" value="<?php
 echo esc_url( $rule['url'] ); ?>" class="nsl-input" style="flex: 1;" required>
												<button type="button" class="nexura-btn" style="color: red; border: 1px solid red; background: transparent;" onclick="this.parentElement.remove()">X</button>
											</div>
											<?php
										}
									}
								}
								?>
							</div>
							<button type="button" class="nexura-btn" style="border: 1px solid #cbd5e1; background: #f8fafc;" onclick="addRoutingRuleEdit()">+ Add Rule</button>
						</div>
					</div>
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'UTM Parameters', 'nexura-short-links' ); ?></label>
						<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; max-width: 600px;">
							<input type="text" name="utm_source" value="<?php
 echo esc_attr( isset( $link->utm_source ) ? $link->utm_source : '' ); ?>" placeholder="utm_source" class="nsl-input">
							<input type="text" name="utm_medium" value="<?php
 echo esc_attr( isset( $link->utm_medium ) ? $link->utm_medium : '' ); ?>" placeholder="utm_medium" class="nsl-input">
							<input type="text" name="utm_campaign" value="<?php
 echo esc_attr( isset( $link->utm_campaign ) ? $link->utm_campaign : '' ); ?>" placeholder="utm_campaign" class="nsl-input">
							<input type="text" name="utm_term" value="<?php
 echo esc_attr( isset( $link->utm_term ) ? $link->utm_term : '' ); ?>" placeholder="utm_term" class="nsl-input">
							<input type="text" name="utm_content" value="<?php
 echo esc_attr( isset( $link->utm_content ) ? $link->utm_content : '' ); ?>" placeholder="utm_content" class="nsl-input">
						</div>
					</div>
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Custom Domain', 'nexura-short-links' ); ?></label>
						<input type="text" name="custom_domain" value="<?php
 echo esc_attr( isset( $link->custom_domain ) ? $link->custom_domain : '' ); ?>" class="nsl-input" style="max-width: 300px;" autocomplete="off" data-lpignore="true" data-1p-ignore="true" placeholder="<?php
 esc_attr_e( 'Leave empty for default', 'nexura-short-links' ); ?>">
					</div>
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Expiration Date', 'nexura-short-links' ); ?></label>
						<input type="datetime-local" name="expire_at" value="<?php
 echo esc_attr( $link->expire_at ? mysql2date( 'Y-m-d\TH:i', $link->expire_at, false ) : '' ); ?>" class="nsl-input" style="max-width: 240px;">
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Password Protection', 'nexura-short-links' ); ?></label>
						<div>
							<label class="nsl-switch">
								<input type="checkbox" id="nsl-enable-password-edit" onchange="document.getElementById('nsl-password-wrapper-edit').style.display = this.checked ? 'block' : 'none'; if(!this.checked) document.getElementById('nsl-password-input-edit').value='';" <?php
 checked( ! empty( $link->password ), true ); ?>>
								<span class="nsl-slider round"></span>
							</label>
							<div id="nsl-password-wrapper-edit" style="display: <?php
 echo ! empty( $link->password ) ? 'block' : 'none'; ?>; margin-top: 10px;">
								<input type="password" id="nsl-password-input-edit" name="password" value="<?php
 echo esc_attr( $link->password ); ?>" class="nsl-input" style="max-width: 300px;" autocomplete="new-password" placeholder="<?php
 esc_attr_e( 'Enter your password', 'nexura-short-links' ); ?>">
							</div>
						</div>
					</div>
					
					<div class="nexura-form-row">
						<label><?php
 esc_html_e( 'Notes', 'nexura-short-links' ); ?></label>
						<textarea name="notes" class="nsl-input" rows="3" style="width: 100%; max-width: 600px;"><?php
 echo esc_textarea( $link->notes ); ?></textarea>
					</div>
					
					<div style="margin-top: 30px; display: flex; gap: 10px;">
						<button type="submit" class="nexura-btn nexura-btn-primary" style="background: #5b5cff; border-color: #5b5cff;"><?php
 esc_html_e( 'Update Link', 'nexura-short-links' ); ?></button>
						<button type="button" class="nexura-btn" style="border: 1px solid #10b981; color: #10b981; background: transparent;" onclick="nslOpenQrModal('<?php echo esc_js( Nexura_Short_Links_Helpers::get_short_url( $link->slug, $link->custom_domain ) ); ?>', '<?php echo esc_js( $link->title ? $link->title : rawurldecode( $link->slug ) ); ?>', '<?php echo esc_js( $link->slug ); ?>')"><?php
 esc_html_e( 'QR Code', 'nexura-short-links' ); ?></button>
						<a href="?page=nexura-short-links" class="nexura-btn" style="border: 1px solid #5b5cff; color: #5b5cff; background: transparent;"><?php
 esc_html_e( 'Cancel', 'nexura-short-links' ); ?></a>
					</div>
				</form>
			</div>
		</div>
		<?php
		$this->render_qr_modal();
	}
	/**
	 * Render Dashboard Page
	 */
	public function render_dashboard_page() {
		// Temporary alias to links page or real dashboard
		echo '<div class="wrap nexura-short-links-wrap" style="margin-top: 20px;">';
		$this->render_analytics_tab();
		echo '</div>';
	}
	/**
	 * Render Groups Page
	 */
	public function render_groups_page() {
		require_once plugin_dir_path( __FILE__ ) . 'class-groups-list-table.php';
		$list_table = new Nexura_Short_Links_Groups_List_Table();
		$list_table->prepare_items();
		?>
		<div class="wrap nexura-short-links-wrap">
			<h1 style="margin-bottom: 20px; font-weight: 700; font-size: 24px; color: #1e293b;"><?php
 esc_html_e( 'Groups', 'nexura-short-links' ); ?></h1>
			
			<?php
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
 if ( isset( $_GET['success'] ) && '1' === $_GET['success'] ) : ?>
				<div style="background: #eaf6ec; border-left: 4px solid #10b981; padding: 15px 20px; margin-bottom: 20px; border-radius: 4px;">
					<span style="color: #065f46; font-size: 14px;"><?php
 esc_html_e( 'Group added successfully!', 'nexura-short-links' ); ?></span>
				</div>
			<?php
 endif; ?>
			<?php
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
 if ( isset( $_GET['deleted'] ) && '1' === $_GET['deleted'] ) : ?>
				<div style="background: #fef2f2; border-left: 4px solid #ef4444; padding: 15px 20px; margin-bottom: 20px; border-radius: 4px;">
					<span style="color: #991b1b; font-size: 14px;"><?php
 esc_html_e( 'Group deleted successfully.', 'nexura-short-links' ); ?></span>
				</div>
			<?php
 endif; ?>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['updated'] ) && '1' === $_GET['updated'] ) :
				?>
				<div style="background: #eaf6ec; border-left: 4px solid #10b981; padding: 15px 20px; margin-bottom: 20px; border-radius: 4px;">
					<span style="color: #065f46; font-size: 14px;"><?php esc_html_e( 'Group updated successfully!', 'nexura-short-links' ); ?></span>
				</div>
			<?php
 endif; ?>
			<div style="display: flex; gap: 20px; align-items: flex-start;">
				<!-- List Table -->
				<div style="flex: 1; background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid #e2e8f0;">
					<form method="post">
						<?php
						$list_table->search_box( __( 'Search Groups', 'nexura-short-links' ), 'search_groups' );
						$list_table->display();
						?>
					</form>
				</div>
				
				<!-- Group Form (Add/Edit) -->
				<?php
				$is_edit    = false;
				$edit_group = null;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				if ( isset( $_GET['action'] ) && 'edit' === $_GET['action'] && isset( $_GET['group'] ) ) {
					global $wpdb;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
					$group_id   = absint( $_GET['group'] );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$edit_group = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}nexura_groups WHERE id = %d", $group_id ) );
					$is_edit    = ! empty( $edit_group );
				}
				?>
				<div style="width: 300px; background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid #e2e8f0;">
					<h3 style="margin-top: 0; margin-bottom: 15px; color: #1e293b;"><?php echo esc_html( $is_edit ? __( 'Edit Group', 'nexura-short-links' ) : __( 'Add New Group', 'nexura-short-links' ) ); ?></h3>
					<form method="post">
						<?php
						if ( $is_edit ) {
							wp_nonce_field( 'nexura_edit_group_nonce' );
							echo '<input type="hidden" name="nexura_action" value="edit_group">';
							echo '<input type="hidden" name="group_id" value="' . esc_attr( $edit_group->id ) . '">';
						} else {
							wp_nonce_field( 'nexura_add_group_nonce' );
							echo '<input type="hidden" name="nexura_action" value="add_group">';
						}
						?>
						
						<div class="nexura-form-group" style="margin-bottom: 15px;">
							<label style="display: block; margin-bottom: 5px; font-weight: 500; font-size: 14px;"><?php esc_html_e( 'Name', 'nexura-short-links' ); ?></label>
							<input type="text" name="name" required class="nsl-input" style="width: 100%; box-sizing: border-box;" value="<?php echo $is_edit ? esc_attr( $edit_group->name ) : ''; ?>">
						</div>
						
						<div class="nexura-form-group" style="margin-bottom: 15px;">
							<label style="display: block; margin-bottom: 5px; font-weight: 500; font-size: 14px;"><?php esc_html_e( 'Description', 'nexura-short-links' ); ?></label>
							<textarea name="description" class="nsl-input" rows="3" style="width: 100%; box-sizing: border-box;"><?php echo $is_edit ? esc_html( $edit_group->description ) : ''; ?></textarea>
						</div>
						
						<div style="display: flex; gap: 10px;">
							<button type="submit" class="nexura-btn nexura-btn-primary" style="flex: 1; background: #5b5cff; border-color: #5b5cff;"><?php echo esc_html( $is_edit ? __( 'Update', 'nexura-short-links' ) : __( 'Add Group', 'nexura-short-links' ) ); ?></button>
							<?php if ( $is_edit ) : ?>
								<a href="?page=nexura-short-links-groups" class="nexura-btn" style="text-align: center; text-decoration: none; color: #64748b; border: 1px solid #cbd5e1; background: #f8fafc; padding: 6px 14px; border-radius: 4px;"><?php esc_html_e( 'Cancel', 'nexura-short-links' ); ?></a>
							<?php endif; ?>
						</div>
					</form>
				</div>
			</div>
		</div>
		<?php
	}
	/**
	 * Render Tools Page
	 */
	public function render_tools_page() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'export';
		?>
		<div class="wrap nexura-short-links-wrap">
			<h1 style="margin-bottom: 20px; font-weight: 700; font-size: 24px; color: #1e293b;"><?php
 esc_html_e( 'Tools', 'nexura-short-links' ); ?></h1>
			
			<h2 class="nav-tab-wrapper" style="margin-bottom: 20px; border-bottom: 1px solid #cbd5e1;">
				<a href="?page=nexura-short-links-tools&tab=export" class="nav-tab <?php
 echo 'export' === $tab ? 'nav-tab-active' : ''; ?>" style="font-weight: 500;"><?php
 esc_html_e( 'Export CSV', 'nexura-short-links' ); ?></a>
			</h2>
			
			<div style="background: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; max-width: 800px;">
				
				<?php
 if ( 'export' === $tab ) : ?>
					<h3 style="color: #1e293b; margin-top: 0; font-size: 18px; font-weight: 600;"><?php
 esc_html_e( 'Export Links to CSV', 'nexura-short-links' ); ?></h3>
					<p style="color: #64748b; font-size: 14px; margin-bottom: 20px;">
						<?php
 esc_html_e( 'Download a backup of all your short links in CSV format.', 'nexura-short-links' ); ?>
					</p>
					
					<a href="<?php
 echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=nexura-short-links-tools&action=export_csv' ), 'nexura_export_csv' ) ); ?>" class="nexura-btn nexura-btn-primary" style="background: #10b981; border-color: #10b981; padding: 8px 24px; font-size: 14px; text-decoration: none; display: inline-block;">
						<span class="dashicons dashicons-download" style="line-height: 1.5; margin-right: 5px;"></span>
						<?php
 esc_html_e( 'Download CSV', 'nexura-short-links' ); ?>
					</a>
				<?php
 endif; ?>
			</div>
		</div>
		<?php
	}
	/**
	 * Render Import Page
	 */
	public function render_import_page() {
		?>
		<div class="wrap nexura-short-links-wrap">
			<h1 style="margin-bottom: 20px; font-weight: 700; font-size: 24px; color: #1e293b;"><?php
 esc_html_e( 'Import Links', 'nexura-short-links' ); ?></h1>
			
			<div style="background: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; max-width: 800px;">
				
				<?php
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
 if ( isset( $_GET['import_success'] ) ) : ?>
					<div style="background: #eaf6ec; border-left: 4px solid #10b981; padding: 15px 20px; margin-bottom: 20px; border-radius: 4px;">
						<span style="color: #065f46; font-size: 14px;">
							<?php
							// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
							$import_success = absint( $_GET['import_success'] );
							/* translators: %d: Number of links */
							printf( esc_html__( 'Successfully imported %d links!', 'nexura-short-links' ), esc_html( $import_success ) );
							?>
						</span>
					</div>
				<?php
 endif; ?>
				
				<?php
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
 if ( isset( $_GET['import_error'] ) ) : ?>
					<div style="background: #fef2f2; border-left: 4px solid #ef4444; padding: 15px 20px; margin-bottom: 20px; border-radius: 4px;">
						<span style="color: #991b1b; font-size: 14px;"><?php
 esc_html_e( 'Failed to import CSV file. Please try again.', 'nexura-short-links' ); ?></span>
					</div>
				<?php
 endif; ?>
				<div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
					<h2 style="font-size: 18px; margin: 0; color: #1e293b;"><?php esc_html_e( 'Import Links from CSV', 'nexura-short-links' ); ?></h2>
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=nexura-short-links-import&action=sample_csv' ), 'nexura_sample_csv' ) ); ?>" style="font-size: 13px; color: #10b981; font-weight: 600; text-decoration: none;">&#11123; <?php esc_html_e( 'Download Sample CSV', 'nexura-short-links' ); ?></a>
				</div>
				<p style="color: #64748b; font-size: 14px; margin-bottom: 16px;">
					<?php esc_html_e( 'Upload a CSV file to bulk-import short links. Row 1 must be the header row. Columns must appear in this exact order:', 'nexura-short-links' ); ?>
				</p>
				<div style="overflow-x:auto; margin-bottom: 20px;">
					<table style="width:100%; font-size: 12px; border-collapse: collapse; background: #f8fafc; border-radius: 6px; overflow: hidden;">
						<thead>
							<tr style="background: #1e293b; color: #fff;">
								<th style="padding: 8px 10px; text-align: left;">#</th>
								<th style="padding: 8px 10px; text-align: left;"><?php esc_html_e( 'Column', 'nexura-short-links' ); ?></th>
								<th style="padding: 8px 10px; text-align: left;"><?php esc_html_e( 'Required', 'nexura-short-links' ); ?></th>
								<th style="padding: 8px 10px; text-align: left;"><?php esc_html_e( 'Example', 'nexura-short-links' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php
							$nexura_csv_cols = array(
								array( 'ID', __( 'No (leave blank)', 'nexura-short-links' ), '(auto)' ),
								array( 'Slug', __( 'No (auto-generated)', 'nexura-short-links' ), 'my-link' ),
								array( 'Target URL', __( 'Yes', 'nexura-short-links' ), 'https://example.com' ),
								array( 'Title', __( 'No', 'nexura-short-links' ), 'My Promo Link' ),
								array( 'Type', __( 'No (default: 307)', 'nexura-short-links' ), '301 / 302 / 307 / cloak / meta' ),
								array( 'Group ID', __( 'No (default: 0)', 'nexura-short-links' ), '0' ),
								array( 'Status', __( 'No (default: active)', 'nexura-short-links' ), 'active / inactive' ),
								array( 'Is Nofollow', __( 'No (default: 0)', 'nexura-short-links' ), '0 or 1' ),
								array( 'Is Sponsored', __( 'No (default: 0)', 'nexura-short-links' ), '0 or 1' ),
								array( 'Forward Params', __( 'No (default: 0)', 'nexura-short-links' ), '0 or 1' ),
								array( 'Is Tracking', __( 'No (default: 0)', 'nexura-short-links' ), '0 or 1' ),
								array( 'Expire At', __( 'No', 'nexura-short-links' ), '2027-12-31 23:59:00' ),
								array( 'Password', __( 'No', 'nexura-short-links' ), 'secret123' ),
								array( 'Notes', __( 'No', 'nexura-short-links' ), 'Campaign A' ),
								array( 'Created At', __( 'No (default: now)', 'nexura-short-links' ), '2026-01-15 10:00:00' ),
								array( 'UTM Source', __( 'No', 'nexura-short-links' ), 'facebook' ),
								array( 'UTM Medium', __( 'No', 'nexura-short-links' ), 'social' ),
								array( 'UTM Campaign', __( 'No', 'nexura-short-links' ), 'summer_sale' ),
								array( 'UTM Term', __( 'No', 'nexura-short-links' ), 'shoes' ),
								array( 'UTM Content', __( 'No', 'nexura-short-links' ), 'logolink' ),
								array( 'Custom Domain', __( 'No', 'nexura-short-links' ), 'go.example.com' ),
								array( 'Routing Rules', __( 'No (JSON, as exported)', 'nexura-short-links' ), '[{"type":"country","value":"BD","url":"https://example.com/bd"}]' ),
							);
							foreach ( $nexura_csv_cols as $i => $col ) :
								$nexura_col_bg = ( $i % 2 === 0 ) ? '#f8fafc' : '#fff';
								?>
								<tr style="background: <?php echo esc_attr( $nexura_col_bg ); ?>;">
									<td style="padding: 7px 10px; color: #94a3b8; font-weight: 600;"><?php echo esc_html( $i ); ?></td>
									<td style="padding: 7px 10px; font-weight: 600; color: #1e293b;"><?php echo esc_html( $col[0] ); ?></td>
									<td style="padding: 7px 10px; color: #64748b;"><?php echo esc_html( $col[1] ); ?></td>
									<td style="padding: 7px 10px; color: #475569; font-family: monospace;"><?php echo esc_html( $col[2] ); ?></td>
								</tr>
								<?php
							endforeach;
							?>
						</tbody>
					</table>
				</div>

				<form method="post" enctype="multipart/form-data">
					<?php wp_nonce_field( 'nexura_import_csv' ); ?>
					<input type="hidden" name="nexura_action" value="import_csv">
					<div style="border: 2px dashed #cbd5e1; padding: 30px; border-radius: 8px; text-align: center; margin-bottom: 20px; background: #f8fafc;">
						<input type="file" name="csv_file" id="nexura_csv_file" accept=".csv" required style="margin-bottom: 15px;">
						<p style="font-size: 12px; color: #94a3b8; margin: 0;"><?php
							/* translators: %s: Maximum upload size, e.g. 2 MB */
							printf( esc_html__( 'Maximum file size: %s. Only .csv files are accepted.', 'nexura-short-links' ), esc_html( size_format( wp_max_upload_size() ) ) );
							?></p>
					</div>
					<button type="submit" class="nexura-btn nexura-btn-primary" style="background: #5b5cff; border-color: #5b5cff;"><?php esc_html_e( 'Import CSV', 'nexura-short-links' ); ?></button>
				</form>
			</div>
		</div>
		<?php
	}
	/**
	 * Detect Nexura Security plugin status (supports both free and pro folder slugs).
	 *
	 * @return array{active: bool, installed: bool, plugin_file: string}
	 */
	private function get_nexura_security_status() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$candidates  = array(
			'nexura-security/nexura-security.php',
			'nexura-security-pro/nexura-security.php',
		);
		$plugin_file = $candidates[0];
		$installed   = false;
		$active      = defined( 'NEXURA_SECURITY_VERSION' ) || class_exists( 'Nexura_Security' ) || class_exists( 'Nexura_Security_Pro' );

		foreach ( $candidates as $candidate ) {
			if ( is_plugin_active( $candidate ) ) {
				$active      = true;
				$installed   = true;
				$plugin_file = $candidate;
				break;
			}
			if ( ! $installed && file_exists( WP_PLUGIN_DIR . '/' . $candidate ) ) {
				$installed   = true;
				$plugin_file = $candidate;
			}
		}

		return array(
			'active'      => $active,
			'installed'   => $installed,
			'plugin_file' => $plugin_file,
		);
	}
	/**
	 * Render Resources Page
	 */
	public function render_resources_page() {
		$ns_status    = $this->get_nexura_security_status();
		$is_ns_active = $ns_status['active'];
		$nexura_site_domain = wp_parse_url( site_url(), PHP_URL_HOST );
		$nexura_wa_message  = rawurlencode( 'Hello, I need support for my site: ' . $nexura_site_domain );
		$nexura_wa_url      = 'https://wa.me/8801732593040?text=' . $nexura_wa_message;
		?>
		<div class="wrap nexura-short-links-wrap">
			<h1 style="margin-bottom: 6px; font-weight: 700; font-size: 24px; color: #1e293b;"><?php esc_html_e( 'Resources & Help', 'nexura-short-links' ); ?></h1>
			<p style="color: #64748b; font-size: 14px; margin-bottom: 24px;"><?php esc_html_e( 'Everything you need to get the most out of Nexura Short Links.', 'nexura-short-links' ); ?></p>

			<!-- Quick Nav Cards -->
			<div style="display: grid; grid-template-columns: repeat(auto-fill,minmax(160px,1fr)); gap: 12px; margin-bottom: 28px;">
				<?php
				$nexura_quick_links = array(
					array( 'dashicons-admin-links', '#guide-creating', __( 'Creating Links', 'nexura-short-links' ), '#3b82f6' ),
					array( 'dashicons-chart-bar', '#guide-analytics', __( 'Analytics', 'nexura-short-links' ), '#8b5cf6' ),
					array( 'dashicons-admin-site', '#guide-routing', __( 'Traffic Routing', 'nexura-short-links' ), '#f59e0b' ),
					array( 'dashicons-hidden', '#guide-cloaking', __( 'Cloaking', 'nexura-short-links' ), '#10b981' ),
					array( 'dashicons-megaphone', '#guide-pixels', __( 'Retargeting', 'nexura-short-links' ), '#ef4444' ),
					array( 'dashicons-lock', '#guide-password', __( 'Password & Expiry', 'nexura-short-links' ), '#6366f1' ),
					array( 'dashicons-tag', '#guide-utm', __( 'UTM Builder', 'nexura-short-links' ), '#0ea5e9' ),
					array( 'dashicons-camera', '#guide-qr', __( 'QR Codes', 'nexura-short-links' ), '#14b8a6' ),
					array( 'dashicons-download', '#guide-csv', __( 'CSV Import/Export', 'nexura-short-links' ), '#84cc16' ),
					array( 'dashicons-email-alt', '#guide-digest', __( 'Email Digest', 'nexura-short-links' ), '#f97316' ),
				);
				foreach ( $nexura_quick_links as $ql ) :
				?>
				<a href="<?php echo esc_attr( $ql[1] ); ?>" style="background:#fff;border:1px solid #e2e8f0;border-top:3px solid <?php echo esc_attr( $ql[3] ); ?>;border-radius:10px;padding:14px 12px;text-decoration:none;display:flex;flex-direction:column;align-items:center;gap:8px;text-align:center;transition:box-shadow .15s;" onmouseover="this.style.boxShadow='0 4px 14px rgba(0,0,0,0.1)'" onmouseout="this.style.boxShadow='none'">
					<span class="dashicons <?php echo esc_attr( $ql[0] ); ?>" style="color:<?php echo esc_attr( $ql[3] ); ?>;font-size:22px;width:22px;height:22px;"></span>
					<span style="font-size:12px;font-weight:600;color:#334155;"><?php echo esc_html( $ql[2] ); ?></span>
				</a>
				<?php endforeach; ?>
			</div>

			<div style="display: flex; gap: 24px; align-items: flex-start;">

				<!-- Main Guide Column -->
				<div style="flex: 2; min-width: 0;">

					<!-- User Guide Card -->
					<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 2px 8px rgba(0,0,0,0.04);overflow:hidden;margin-bottom:24px;">
						<div style="background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);padding:20px 28px;display:flex;align-items:center;gap:12px;">
							<span class="dashicons dashicons-book" style="color:#94a3b8;font-size:20px;"></span>
							<h2 style="margin:0;color:#fff;font-size:18px;font-weight:700;"><?php esc_html_e( 'Complete User Guide', 'nexura-short-links' ); ?></h2>
						</div>
						<div style="padding: 28px;">

							<!-- 1. Creating Links -->
							<div id="guide-creating" style="padding-bottom:22px;margin-bottom:22px;border-bottom:1px solid #f1f5f9;">
								<h3 style="color:#3b82f6;font-size:16px;font-weight:700;margin:0 0 10px;display:flex;align-items:center;gap:8px;">
									<span class="dashicons dashicons-admin-links"></span>
									<?php esc_html_e( '1. Getting Started — Creating Short Links', 'nexura-short-links' ); ?>
								</h3>
								<p style="color:#475569;font-size:14px;line-height:1.7;margin:0 0 10px;">
									<?php esc_html_e( 'Go to Short Links → Links and click "Add New". Enter your destination URL. You can set a custom slug (e.g. /go/promo) or let the plugin generate a random one. Choose your redirect type:', 'nexura-short-links' ); ?>
								</p>
								<ul style="color:#475569;font-size:13px;line-height:1.8;margin:0;padding-left:20px;">
									<li><strong>301</strong> — <?php esc_html_e( 'Permanent redirect (best for SEO, link juice passes through)', 'nexura-short-links' ); ?></li>
									<li><strong>302/307</strong> — <?php esc_html_e( 'Temporary redirect (good for A/B testing or time-limited campaigns)', 'nexura-short-links' ); ?></li>
									<li><strong><?php esc_html_e( 'Cloak', 'nexura-short-links' ); ?></strong> — <?php esc_html_e( 'Loads destination in a full-screen iframe. Your URL stays in the address bar.', 'nexura-short-links' ); ?></li>
									<li><strong><?php esc_html_e( 'Meta-Refresh', 'nexura-short-links' ); ?></strong> — <?php esc_html_e( 'Shows an intermediate HTML page that instantly redirects. Required for retargeting pixels.', 'nexura-short-links' ); ?></li>
								</ul>
							</div>

							<!-- 2. Analytics -->
							<div id="guide-analytics" style="padding-bottom:22px;margin-bottom:22px;border-bottom:1px solid #f1f5f9;">
								<h3 style="color:#8b5cf6;font-size:16px;font-weight:700;margin:0 0 10px;display:flex;align-items:center;gap:8px;">
									<span class="dashicons dashicons-chart-bar"></span>
									<?php esc_html_e( '2. Click Analytics & Reporting', 'nexura-short-links' ); ?>
								</h3>
								<p style="color:#475569;font-size:14px;line-height:1.7;margin:0 0 10px;">
									<?php esc_html_e( 'Enable "Tracking" on a link to record every click. View detailed reports from the Dashboard or by clicking "Statistics" on any link row. Reports include:', 'nexura-short-links' ); ?>
								</p>
								<ul style="color:#475569;font-size:13px;line-height:1.8;margin:0;padding-left:20px;">
									<li><?php esc_html_e( 'Total vs. Unique clicks (by IP)', 'nexura-short-links' ); ?></li>
									<li><?php esc_html_e( 'Browser, OS, and Device breakdown (Desktop / Mobile / Tablet)', 'nexura-short-links' ); ?></li>
									<li><?php esc_html_e( 'Top referrers and country of origin', 'nexura-short-links' ); ?></li>
									<li><?php esc_html_e( 'Bots are automatically excluded from analytics', 'nexura-short-links' ); ?></li>
								</ul>
								<p style="color:#64748b;font-size:13px;margin:10px 0 0;background:#f8fafc;padding:10px 14px;border-radius:6px;border-left:3px solid #8b5cf6;">
									&#128161; <?php esc_html_e( 'To anonymise click data for GDPR compliance, go to Settings → General → Anonymise Clicks Data.', 'nexura-short-links' ); ?>
								</p>
							</div>

							<!-- 3. Traffic Routing -->
							<div id="guide-routing" style="padding-bottom:22px;margin-bottom:22px;border-bottom:1px solid #f1f5f9;">
								<h3 style="color:#f59e0b;font-size:16px;font-weight:700;margin:0 0 10px;display:flex;align-items:center;gap:8px;">
									<span class="dashicons dashicons-admin-site"></span>
									<?php esc_html_e( '3. Traffic Routing (Country & Device)', 'nexura-short-links' ); ?>
								</h3>
								<p style="color:#475569;font-size:14px;line-height:1.7;margin:0 0 10px;">
									<?php esc_html_e( 'Send visitors to different URLs based on their country or device. In the link editor, add routing rules under "Traffic Routing". Examples:', 'nexura-short-links' ); ?>
								</p>
								<ul style="color:#475569;font-size:13px;line-height:1.8;margin:0;padding-left:20px;">
									<li><?php esc_html_e( 'Country: BD → send to your Bengali landing page', 'nexura-short-links' ); ?></li>
									<li><?php esc_html_e( 'Device: Mobile → send to your App Store / Play Store link', 'nexura-short-links' ); ?></li>
								</ul>
								<p style="color:#64748b;font-size:13px;margin:10px 0 0;background:#fffbeb;padding:10px 14px;border-radius:6px;border-left:3px solid #f59e0b;">
									&#9881; <?php esc_html_e( 'Country detection uses ip-api.com with a 24-hour cache per IP. Cloudflare users get instant detection via the CF-IPCountry header (zero API calls).', 'nexura-short-links' ); ?>
								</p>
							</div>

							<!-- 4. Cloaking -->
							<div id="guide-cloaking" style="padding-bottom:22px;margin-bottom:22px;border-bottom:1px solid #f1f5f9;">
								<h3 style="color:#10b981;font-size:16px;font-weight:700;margin:0 0 10px;display:flex;align-items:center;gap:8px;">
									<span class="dashicons dashicons-hidden"></span>
									<?php esc_html_e( '4. Cloaking & Meta-Refresh', 'nexura-short-links' ); ?>
								</h3>
								<p style="color:#475569;font-size:14px;line-height:1.7;margin:0;">
									<strong><?php esc_html_e( 'Cloak:', 'nexura-short-links' ); ?></strong> <?php esc_html_e( 'Loads destination inside a full-screen iframe. Your short URL stays visible in the browser address bar — great for affiliate links.', 'nexura-short-links' ); ?>
									<br><strong><?php esc_html_e( 'Meta-Refresh:', 'nexura-short-links' ); ?></strong> <?php esc_html_e( 'Shows an intermediate HTML page that fires tracking pixels before sending the visitor onwards. Required if you use Retargeting.', 'nexura-short-links' ); ?>
								</p>
							</div>

							<!-- 5. Retargeting -->
							<div id="guide-pixels" style="padding-bottom:22px;margin-bottom:22px;border-bottom:1px solid #f1f5f9;">
								<h3 style="color:#ef4444;font-size:16px;font-weight:700;margin:0 0 10px;display:flex;align-items:center;gap:8px;">
									<span class="dashicons dashicons-megaphone"></span>
									<?php esc_html_e( '5. Retargeting Pixels (Facebook & Google Analytics)', 'nexura-short-links' ); ?>
								</h3>
								<ol style="color:#475569;font-size:13px;line-height:1.8;margin:0;padding-left:20px;">
									<li><?php esc_html_e( 'Go to Settings → Display and enter your Facebook Pixel ID or Google Analytics Measurement ID (G-XXXXXXXXXX).', 'nexura-short-links' ); ?></li>
									<li><?php esc_html_e( 'When creating a link, choose "Cloak" or "Meta-Refresh" as the redirect type. Standard 301/302/307 redirects cannot fire pixels.', 'nexura-short-links' ); ?></li>
									<li><?php esc_html_e( 'Every time a visitor hits your cloaked link, the pixel fires before they reach the destination — adding them to your retargeting audience.', 'nexura-short-links' ); ?></li>
								</ol>
							</div>

							<!-- 6. Password & Expiry -->
							<div id="guide-password" style="padding-bottom:22px;margin-bottom:22px;border-bottom:1px solid #f1f5f9;">
								<h3 style="color:#6366f1;font-size:16px;font-weight:700;margin:0 0 10px;display:flex;align-items:center;gap:8px;">
									<span class="dashicons dashicons-lock"></span>
									<?php esc_html_e( '6. Password Protection & Expiring Links', 'nexura-short-links' ); ?>
								</h3>
								<p style="color:#475569;font-size:14px;line-height:1.7;margin:0;">
									<strong><?php esc_html_e( 'Password:', 'nexura-short-links' ); ?></strong> <?php esc_html_e( 'Enter a password in the link editor. Visitors must enter the correct password before being redirected.', 'nexura-short-links' ); ?>
									<br><strong><?php esc_html_e( 'Expiry:', 'nexura-short-links' ); ?></strong> <?php esc_html_e( 'Set an expiry date and time. Once expired, the link returns a 410 Gone message automatically. Ideal for flash sales and limited-time offers.', 'nexura-short-links' ); ?>
								</p>
							</div>

							<!-- 7. UTM Builder -->
							<div id="guide-utm" style="padding-bottom:22px;margin-bottom:22px;border-bottom:1px solid #f1f5f9;">
								<h3 style="color:#0ea5e9;font-size:16px;font-weight:700;margin:0 0 10px;display:flex;align-items:center;gap:8px;">
									<span class="dashicons dashicons-tag"></span>
									<?php esc_html_e( '7. UTM Parameter Builder', 'nexura-short-links' ); ?>
								</h3>
								<p style="color:#475569;font-size:14px;line-height:1.7;margin:0 0 10px;">
									<?php esc_html_e( 'Add UTM parameters directly from the link editor — no manual URL editing required. Supported parameters:', 'nexura-short-links' ); ?>
								</p>
								<div style="display:flex;flex-wrap:wrap;gap:8px;">
									<?php foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $utm ) : ?>
									<code style="background:#f1f5f9;padding:3px 10px;border-radius:4px;font-size:12px;color:#0ea5e9;"><?php echo esc_html( $utm ); ?></code>
									<?php endforeach; ?>
								</div>
							</div>

							<!-- 8. QR Codes -->
							<div id="guide-qr" style="padding-bottom:22px;margin-bottom:22px;border-bottom:1px solid #f1f5f9;">
								<h3 style="color:#14b8a6;font-size:16px;font-weight:700;margin:0 0 10px;display:flex;align-items:center;gap:8px;">
									<span class="dashicons dashicons-camera"></span>
									<?php esc_html_e( '8. QR Code Generator', 'nexura-short-links' ); ?>
								</h3>
								<p style="color:#475569;font-size:14px;line-height:1.7;margin:0;">
									<?php esc_html_e( 'Every short link has a QR Code automatically generated. Click the QR icon on any link row in the list to view and download the high-resolution PNG. Perfect for print materials, business cards, and posters.', 'nexura-short-links' ); ?>
								</p>
							</div>

							<!-- 9. CSV Import & Export -->
							<div id="guide-csv" style="padding-bottom:22px;margin-bottom:22px;border-bottom:1px solid #f1f5f9;">
								<h3 style="color:#84cc16;font-size:16px;font-weight:700;margin:0 0 10px;display:flex;align-items:center;gap:8px;">
									<span class="dashicons dashicons-download"></span>
									<?php esc_html_e( '9. CSV Import & Export', 'nexura-short-links' ); ?>
								</h3>
								<p style="color:#475569;font-size:14px;line-height:1.7;margin:0 0 8px;">
									<strong><?php esc_html_e( 'Export:', 'nexura-short-links' ); ?></strong> <?php esc_html_e( 'Go to Short Links → Tools → Export CSV to download all your links as a backup file.', 'nexura-short-links' ); ?>
								</p>
								<p style="color:#475569;font-size:14px;line-height:1.7;margin:0 0 8px;">
									<strong><?php esc_html_e( 'Import:', 'nexura-short-links' ); ?></strong> <?php esc_html_e( 'Go to Short Links → Import. Download the Sample CSV template to see the required column order, fill it in, then upload.', 'nexura-short-links' ); ?>
								</p>
								<p style="color:#64748b;font-size:13px;margin:0;background:#f0fdf4;padding:10px 14px;border-radius:6px;border-left:3px solid #84cc16;">
									&#128161; <?php esc_html_e( 'Column order: ID, Slug, Target URL, Title, Type, Group ID, Status, Is Nofollow, Is Sponsored, Forward Params, Is Tracking, Expire At, Password, Notes. Exported files also contain Created At, the UTM fields, Custom Domain and Routing Rules, and can be imported as they are.', 'nexura-short-links' ); ?>
								</p>
							</div>

							<!-- 10. Email Digest -->
							<div id="guide-digest">
								<h3 style="color:#f97316;font-size:16px;font-weight:700;margin:0 0 10px;display:flex;align-items:center;gap:8px;">
									<span class="dashicons dashicons-email-alt"></span>
									<?php esc_html_e( '10. Email Digest', 'nexura-short-links' ); ?>
								</h3>
								<p style="color:#475569;font-size:14px;line-height:1.7;margin:0 0 8px;">
									<?php esc_html_e( 'Receive an automated email summary of your link analytics on a daily, weekly, or monthly schedule.', 'nexura-short-links' ); ?>
								</p>
								<ol style="color:#475569;font-size:13px;line-height:1.8;margin:0;padding-left:20px;">
									<li><?php esc_html_e( 'Go to Settings → Reports.', 'nexura-short-links' ); ?></li>
									<li><?php esc_html_e( 'Enable "Email Digest" and choose a frequency (Daily / Weekly / Monthly).', 'nexura-short-links' ); ?></li>
									<li><?php esc_html_e( 'Optionally set a send time and a list of recipient emails. If left blank, the site admin email is used.', 'nexura-short-links' ); ?></li>
									<li><?php esc_html_e( 'Save Changes. The digest will be sent automatically via WordPress Cron.', 'nexura-short-links' ); ?></li>
								</ol>
								<p style="color:#64748b;font-size:13px;margin:10px 0 0;background:#fff7ed;padding:10px 14px;border-radius:6px;border-left:3px solid #f97316;">
									&#128231; <?php esc_html_e( 'The digest email includes: Total Clicks, Unique Clicks, Top 5 Links, Top 5 Referrers, and Device breakdown.', 'nexura-short-links' ); ?>
								</p>
							</div>

						</div>
					</div>

					<!-- FAQ Card -->
					<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 2px 8px rgba(0,0,0,0.04);overflow:hidden;">
						<div style="background:linear-gradient(135deg,#5b5cff 0%,#7c3aed 100%);padding:20px 28px;display:flex;align-items:center;gap:12px;">
							<span class="dashicons dashicons-editor-help" style="color:rgba(255,255,255,0.8);font-size:20px;"></span>
							<h2 style="margin:0;color:#fff;font-size:18px;font-weight:700;"><?php esc_html_e( 'Frequently Asked Questions', 'nexura-short-links' ); ?></h2>
						</div>
						<div style="padding:24px 28px;display:flex;flex-direction:column;gap:14px;">
							<?php
							$nexura_faqs = array(
								array(
									__( 'Is Nexura Short Links really 100% free?', 'nexura-short-links' ),
									__( 'Yes. There is no Pro version, no feature lock, and no upsells. All features including Traffic Routing, Retargeting, Custom Domains, QR Codes, and CSV Import/Export are completely free and open-source.', 'nexura-short-links' ),
								),
								array(
									__( 'Does it slow down my website?', 'nexura-short-links' ),
									__( 'No. The redirect engine fires at priority 1 on template_redirect. It uses optimized indexed custom DB tables and has negligible impact on page load times.', 'nexura-short-links' ),
								),
								array(
									__( 'Why is the country showing "Unknown" for some clicks?', 'nexura-short-links' ),
									__( 'Country detection uses ip-api.com with a 24-hour transient cache per IP. Private/local IPs (like 127.0.0.1 on localhost) always return "Unknown". Cloudflare users get instant detection via the CF-IPCountry header.', 'nexura-short-links' ),
								),
								array(
									__( 'How do I use retargeting pixels?', 'nexura-short-links' ),
									__( 'Go to Settings → Display, enter your Facebook Pixel ID or Google Analytics Measurement ID. Then when creating a link, choose "Cloak" or "Meta-Refresh". Standard 301/302/307 redirects cannot fire pixels.', 'nexura-short-links' ),
								),
								array(
									__( 'How do I make my Email Digest actually send?', 'nexura-short-links' ),
									__( 'Email Digest uses WordPress Cron. Make sure WP-Cron is not disabled in wp-config.php. The digest only sends if at least 1 click was recorded during the period.', 'nexura-short-links' ),
								),
								array(
									__( 'Can I block bot traffic from my analytics?', 'nexura-short-links' ),
									__( 'Yes. Bot detection runs on every redirect. Known bots are redirected normally but their clicks are never logged.', 'nexura-short-links' ),
								),
							);
							foreach ( $nexura_faqs as $fi => $faq ) :
							?>
							<details style="border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;" <?php echo 0 === $fi ? 'open' : ''; ?>>
								<summary style="padding:14px 18px;cursor:pointer;font-size:14px;font-weight:600;color:#1e293b;background:#f8fafc;list-style:none;display:flex;align-items:center;justify-content:space-between;">
									<?php echo esc_html( $faq[0] ); ?>
									<span style="color:#94a3b8;font-size:18px;">&#8964;</span>
								</summary>
								<div style="padding:14px 18px;font-size:13px;color:#475569;line-height:1.7;background:#fff;"><?php echo esc_html( $faq[1] ); ?></div>
							</details>
							<?php endforeach; ?>
						</div>
					</div>

				</div>

				<!-- Sidebar -->
				<div style="flex:0 0 280px;display:flex;flex-direction:column;gap:20px;position:sticky;top:32px;">

					<!-- Plugin Info -->
					<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.04);">
						<div style="background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);padding:16px 20px;display:flex;align-items:center;gap:10px;">
							<img src="<?php echo esc_url( NEXURA_SHORT_LINKS_URL . 'assets/img/icon.png' ); ?>" alt="Nexura" style="width:24px;height:24px;object-fit:contain;">
							<span style="font-weight:700;color:#f1f5f9;font-size:14px;"><?php esc_html_e( 'Nexura Short Links', 'nexura-short-links' ); ?></span>
						</div>
						<div style="padding:16px 20px;font-size:13px;color:#475569;">
							<div style="display:flex;justify-content:space-between;margin-bottom:8px;">
								<span style="color:#94a3b8;"><?php esc_html_e( 'Version', 'nexura-short-links' ); ?></span>
								<strong style="color:#1e293b;"><?php echo esc_html( NEXURA_SHORT_LINKS_VERSION ); ?></strong>
							</div>
							<div style="display:flex;justify-content:space-between;margin-bottom:16px;">
								<span style="color:#94a3b8;"><?php esc_html_e( 'License', 'nexura-short-links' ); ?></span>
								<strong style="color:#10b981;">GPLv2+</strong>
							</div>
							<a href="https://wordpress.org/support/plugin/nexura-short-links/" target="_blank" style="display:block;background:#f1f5f9;color:#334155;text-decoration:none;text-align:center;padding:9px;border-radius:7px;font-size:13px;font-weight:600;margin-bottom:8px;"><?php esc_html_e( 'WordPress.org Support', 'nexura-short-links' ); ?></a>
							<a href="https://wordpress.org/plugins/nexura-short-links/#reviews" target="_blank" style="display:block;background:#fffbeb;color:#92400e;text-decoration:none;text-align:center;padding:9px;border-radius:7px;font-size:13px;font-weight:600;"><?php esc_html_e( 'Rate the Plugin', 'nexura-short-links' ); ?></a>
						</div>
					</div>

					<!-- Nexura Security Card -->
					<?php if ( $is_ns_active ) : ?>
					<div style="background:#fff;border:1px solid #a7f3d0;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.04);">
						<div style="background:linear-gradient(135deg,#ecfdf5 0%,#d1fae5 100%);padding:16px 20px;border-bottom:1px solid #a7f3d0;display:flex;align-items:center;gap:10px;">
							<img src="<?php echo esc_url( NEXURA_SHORT_LINKS_URL . 'assets/img/icon.png' ); ?>" alt="Nexura" style="width:24px;height:24px;object-fit:contain;">
							<span style="font-weight:700;color:#065f46;font-size:14px;"><?php esc_html_e( 'Website Protected!', 'nexura-short-links' ); ?></span>
						</div>
						<div style="padding:20px;text-align:center;">
							<p style="color:#374151;font-size:13px;line-height:1.6;margin:0 0 16px;"><?php esc_html_e( 'Nexura Security is actively running. Your site is protected against malware and brute-force attacks.', 'nexura-short-links' ); ?></p>
							<div style="background:linear-gradient(90deg,#059669 0%,#10b981 100%);color:#fff;border-radius:8px;padding:10px 16px;font-size:13px;font-weight:600;display:flex;align-items:center;justify-content:center;gap:8px;">
								<span style="width:8px;height:8px;background:#a7f3d0;border-radius:50%;animation:nexura-pulse-dot 1.5s infinite;"></span>
								<?php esc_html_e( 'Monitoring Active', 'nexura-short-links' ); ?>
							</div>
						</div>
					</div>
					<?php else :
						$plugin_path  = $ns_status['plugin_file'];
						$is_installed = $ns_status['installed'];
						$btn_text     = $is_installed ? __( 'Activate Nexura Security', 'nexura-short-links' ) : __( 'Install Nexura Security — Free', 'nexura-short-links' );
						$btn_link     = $is_installed ? wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $plugin_path ) ), 'activate-plugin_' . $plugin_path ) : wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=nexura-security' ), 'install-plugin_nexura-security' );
					?>
					<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.04);">
						<div style="background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);padding:16px 20px;display:flex;align-items:center;gap:10px;border-bottom:1px solid #334155;">
							<img src="<?php echo esc_url( NEXURA_SHORT_LINKS_URL . 'assets/img/icon.png' ); ?>" alt="Nexura" style="width:24px;height:24px;object-fit:contain;opacity:0.7;">
							<span style="font-weight:700;color:#f1f5f9;font-size:14px;"><?php esc_html_e( 'Site Not Protected', 'nexura-short-links' ); ?></span>
						</div>
						<div style="padding:20px;text-align:center;">
							<p style="color:#64748b;font-size:13px;line-height:1.6;margin:0 0 16px;"><?php esc_html_e( 'Protect your site against malware and brute-force attacks with Nexura Security - 100% free.', 'nexura-short-links' ); ?></p>
							<ul style="text-align:left;font-size:12px;color:#475569;padding-left:16px;margin:0 0 16px;">
								<li style="margin-bottom:4px;"><?php esc_html_e( 'Web Application Firewall (WAF)', 'nexura-short-links' ); ?></li>
								<li style="margin-bottom:4px;"><?php esc_html_e( 'Real-time Malware Scanning', 'nexura-short-links' ); ?></li>
								<li><?php esc_html_e( 'Login Protection & 2FA', 'nexura-short-links' ); ?></li>
							</ul>
							<a href="<?php echo esc_url( $btn_link ); ?>" style="display:block;background:linear-gradient(90deg,#5b5cff 0%,#7c3aed 100%);color:#fff;border-radius:8px;padding:11px 16px;font-size:13px;font-weight:600;text-decoration:none;text-align:center;"><?php echo esc_html( $btn_text ); ?></a>
							<p style="margin:10px 0 0;font-size:11px;color:#94a3b8;"><?php esc_html_e( '100% Free - No credit card needed', 'nexura-short-links' ); ?></p>
						</div>
					</div>
					<?php endif; ?>

					<!-- Support & Donate -->
					<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.04);">
						<div style="background:linear-gradient(135deg,#1e293b 0%,#334155 100%);padding:16px 20px;">
							<h3 style="margin:0;color:#fff;font-size:15px;font-weight:700;"><?php esc_html_e( 'Support & Donate', 'nexura-short-links' ); ?></h3>
						</div>
						<div style="padding:20px;display:flex;flex-direction:column;gap:12px;">
							<div style="background:linear-gradient(135deg,#e2136e 0%,#b80d56 100%);color:white;padding:14px;border-radius:8px;text-align:center;">
								<div style="font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;"><?php esc_html_e( 'Donate via bKash', 'nexura-short-links' ); ?></div>
								<div style="font-size:18px;font-weight:700;letter-spacing:2px;">01732593040</div>
							</div>
							<a href="<?php echo esc_url( $nexura_wa_url ); ?>" target="_blank" style="display:flex;align-items:center;justify-content:center;gap:10px;background:linear-gradient(135deg,#10b981 0%,#059669 100%);color:white;text-decoration:none;padding:13px;border-radius:8px;font-size:14px;font-weight:600;" onmouseover="this.style.opacity='0.9'" onmouseout="this.style.opacity='1'">
								<svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
								<?php esc_html_e( 'WhatsApp Support', 'nexura-short-links' ); ?>
							</a>
						</div>
					</div>

				</div>

			</div>
		</div>
		<?php
	}
	/**
	 * Return a posted value when it is one of the allowed choices, otherwise the first choice.
	 * The nonce is verified in render_settings_page().
	 *
	 * @param string   $key     Field name.
	 * @param string[] $choices Allowed values, default first.
	 * @return string
	 */
	private function get_posted_choice( $key, $choices ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		return in_array( $value, $choices, true ) ? $value : $choices[0];
	}
	/**
	 * Render Settings Page
	 */
	public function render_settings_page() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'general';
		// Handle save
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		if ( current_user_can( 'manage_options' ) && isset( $_POST['nexura_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nexura_settings_nonce'] ) ), 'nexura_save_settings' ) ) {
			$options = get_option( 'nexura_settings', array() );
			if ( 'general' === $tab ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['anonymise_clicks']      = $this->get_posted_choice( 'anonymise_clicks', array( 'do_not_anonymise', 'anonymise_ip', 'anonymise_all' ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['remove_data_uninstall'] = isset( $_POST['remove_data_uninstall'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['minimum_role']          = $this->get_posted_choice( 'minimum_role', array( 'manage_options', 'edit_pages', 'publish_posts', 'edit_posts' ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['blocked_ips']           = isset( $_POST['blocked_ips'] ) ? sanitize_textarea_field( wp_unslash( $_POST['blocked_ips'] ) ) : '';
			}
			if ( 'links' === $tab ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['default_type']         = Nexura_Short_Links_Helpers::sanitize_type( isset( $_POST['default_type'] ) ? sanitize_text_field( wp_unslash( $_POST['default_type'] ) ) : '307' );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['link_prefix']          = isset( $_POST['link_prefix'] ) ? Nexura_Short_Links_Helpers::sanitize_slug( sanitize_text_field( wp_unslash( $_POST['link_prefix'] ) ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['nofollow']             = isset( $_POST['nofollow'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['sponsored']            = isset( $_POST['sponsored'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['parameter_forwarding'] = isset( $_POST['parameter_forwarding'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['tracking']             = isset( $_POST['tracking'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['auto_create_posts']    = isset( $_POST['auto_create_posts'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['auto_create_pages']    = isset( $_POST['auto_create_pages'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['slug_length']          = isset( $_POST['slug_length'] ) ? min( 20, max( 4, absint( $_POST['slug_length'] ) ) ) : 6;
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$options['auto_create_types']    = isset( $_POST['auto_create_types'] ) && is_array( $_POST['auto_create_types'] ) ? array_values( array_filter( array_map( 'sanitize_key', wp_unslash( $_POST['auto_create_types'] ) ), 'post_type_exists' ) ) : array();
			}
			if ( 'display' === $tab ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['display_top_pages']      = isset( $_POST['display_top_pages'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['display_bottom_pages']   = isset( $_POST['display_bottom_pages'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['display_top_posts']      = isset( $_POST['display_top_posts'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['display_bottom_posts']   = isset( $_POST['display_bottom_posts'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['display_top_excerpt']    = isset( $_POST['display_top_excerpt'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['display_bottom_excerpt'] = isset( $_POST['display_bottom_excerpt'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['auto_create_short_link'] = isset( $_POST['auto_create_short_link'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['fb_pixel']               = isset( $_POST['fb_pixel'] ) ? sanitize_text_field( wp_unslash( $_POST['fb_pixel'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['ga_id']                  = isset( $_POST['ga_id'] ) ? sanitize_text_field( wp_unslash( $_POST['ga_id'] ) ) : '';
			}
			if ( 'reports' === $tab ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['get_ips_method']      = $this->get_posted_choice( 'get_ips_method', array( 'remote_addr', 'recommended', 'x_forwarded', 'x_real_ip', 'cloudflare' ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['enable_email_digest'] = isset( $_POST['enable_email_digest'] ) ? 1 : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['digest_frequency']    = $this->get_posted_choice( 'digest_frequency', array( 'daily', 'weekly', 'monthly' ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['digest_time']         = isset( $_POST['digest_time'] ) ? sanitize_text_field( wp_unslash( $_POST['digest_time'] ) ) : '14:00';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				$options['digest_recipients']   = isset( $_POST['digest_recipients'] ) ? sanitize_textarea_field( wp_unslash( $_POST['digest_recipients'] ) ) : '';
			}
			update_option( 'nexura_settings', $options );
			echo '<div style="background: #eaf6ec; border-left: 4px solid #10b981; padding: 15px 20px; margin: 20px 0; border-radius: 4px;"><span style="color: #065f46; font-size: 14px;">' . esc_html__( 'Settings saved successfully.', 'nexura-short-links' ) . '</span></div>';
		}
		$options  = get_option( 'nexura_settings', array() );
		$defaults = array(
			'anonymise_clicks'       => 'do_not_anonymise',
			'remove_data_uninstall'  => 0,
			'minimum_role'           => 'manage_options',
			'blocked_ips'            => '',
			'default_type'           => '307',
			'link_prefix'            => '',
			'nofollow'               => 0,
			'sponsored'              => 0,
			'parameter_forwarding'   => 0,
			'tracking'               => 1,
			'auto_create_posts'      => 0,
			'auto_create_pages'      => 0,
			'auto_create_types'      => array(),
			'slug_length'            => 6,
			'display_top_pages'      => 0,
			'display_bottom_pages'   => 0,
			'display_top_posts'      => 0,
			'display_bottom_posts'   => 0,
			'display_top_excerpt'    => 0,
			'display_bottom_excerpt' => 0,
			'auto_create_short_link' => 0,
			'fb_pixel'               => '',
			'ga_id'                  => '',
			'get_ips_method'         => 'remote_addr',
			'enable_email_digest'    => 0,
			'digest_frequency'       => 'daily',
			'digest_time'            => '14:00',
			'digest_recipients'      => '',
		);
		$options  = wp_parse_args( $options, $defaults );
		?>
		<div class="wrap nexura-short-links-wrap">
			<h1 style="margin-bottom: 20px; font-weight: 700; font-size: 24px; color: #1e293b;"><?php
 esc_html_e( 'Settings', 'nexura-short-links' ); ?></h1>
			
			<h2 class="nav-tab-wrapper" style="margin-bottom: 0; border-bottom: 1px solid #cbd5e1;">
				<a href="?page=nexura-short-links-settings&tab=general" class="nav-tab <?php
 echo 'general' === $tab ? 'nav-tab-active' : ''; ?>" style="font-weight: 500;"><?php
 esc_html_e( 'General', 'nexura-short-links' ); ?></a>
				<a href="?page=nexura-short-links-settings&tab=links" class="nav-tab <?php
 echo 'links' === $tab ? 'nav-tab-active' : ''; ?>" style="font-weight: 500;"><?php
 esc_html_e( 'Links', 'nexura-short-links' ); ?></a>
				<a href="?page=nexura-short-links-settings&tab=display" class="nav-tab <?php
 echo 'display' === $tab ? 'nav-tab-active' : ''; ?>" style="font-weight: 500;"><?php
 esc_html_e( 'Display', 'nexura-short-links' ); ?></a>
				<a href="?page=nexura-short-links-settings&tab=reports" class="nav-tab <?php
 echo 'reports' === $tab ? 'nav-tab-active' : ''; ?>" style="font-weight: 500;"><?php
 esc_html_e( 'Reports', 'nexura-short-links' ); ?></a>
				<a href="?page=nexura-short-links-settings&tab=support" class="nav-tab <?php
 echo 'support' === $tab ? 'nav-tab-active' : ''; ?>" style="font-weight: 500;"><?php
 esc_html_e( 'Support', 'nexura-short-links' ); ?></a>
			</h2>
			
			<div style="display: flex; gap: 24px; align-items: flex-start; max-width: 1280px;">

			<div class="nsl-settings-panel" style="flex: 1; min-width: 0;">
				<form method="post" style="padding: 20px 30px;">
					<?php
 wp_nonce_field( 'nexura_save_settings', 'nexura_settings_nonce' ); ?>
					
					<?php
 if ( 'general' === $tab ) : ?>
						<h3 class="nsl-section-title">Settings</h3>
						<table class="form-table">
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Anonymise Clicks Data', 'nexura-short-links' ); ?></label></th>
								<td>
									<div class="nsl-radio-group">
										<label><input type="radio" name="anonymise_clicks" value="do_not_anonymise" <?php
 checked( $options['anonymise_clicks'], 'do_not_anonymise' ); ?>> Do Not Anonymise</label>
										<label><input type="radio" name="anonymise_clicks" value="anonymise_ip" <?php
 checked( $options['anonymise_clicks'], 'anonymise_ip' ); ?>> Anonymise Only IP Address</label>
										<label><input type="radio" name="anonymise_clicks" value="anonymise_all" <?php
 checked( $options['anonymise_clicks'], 'anonymise_all' ); ?>> Anonymise All Clicks Data</label>
									</div>
									<p class="description">Anonymise all clicks data will anonymise all personal clicks data like IP address, User-Agents, Referrers, Country, OS, Device and more.</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Remove Data on Uninstall', 'nexura-short-links' ); ?></label></th>
								<td>
									<label><input type="checkbox" name="remove_data_uninstall" value="1" <?php
 checked( $options['remove_data_uninstall'], 1 ); ?>> Check this box if you would like to remove all data when plugin is deleted.</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Minimum Role', 'nexura-short-links' ); ?></label></th>
								<td>
									<select name="minimum_role" class="nsl-input">
										<option value="manage_options" <?php
 selected( $options['minimum_role'], 'manage_options' ); ?>>Administrator</option>
										<option value="edit_pages" <?php
 selected( $options['minimum_role'], 'edit_pages' ); ?>>Editor</option>
										<option value="publish_posts" <?php
 selected( $options['minimum_role'], 'publish_posts' ); ?>>Author</option>
										<option value="edit_posts" <?php
 selected( $options['minimum_role'], 'edit_posts' ); ?>>Contributor</option>
									</select>
									<p class="description">Select the minimum role required to access the Nexura Short Links dashboard.</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Blocked IPs (Blacklist)', 'nexura-short-links' ); ?></label></th>
								<td>
									<textarea name="blocked_ips" class="nsl-input" rows="4" style="width: 100%; max-width: 500px;"><?php
 echo esc_textarea( $options['blocked_ips'] ); ?></textarea>
									<p class="description">Enter IP addresses to block from accessing your short links (one per line or comma separated). Clicks from these IPs will be ignored.</p>
								</td>
							</tr>
						</table>
					<?php
 endif; ?>
					<?php
 if ( 'links' === $tab ) : ?>
						<h3 class="nsl-section-title">Default Link Options</h3>
						<table class="form-table">
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Redirection', 'nexura-short-links' ); ?></label></th>
								<td>
									<select name="default_type" class="nsl-input">
										<option value="301" <?php
 selected( $options['default_type'], '301' ); ?>>301 (Permanent)</option>
										<option value="302" <?php
 selected( $options['default_type'], '302' ); ?>>302 (Found)</option>
										<option value="307" <?php
 selected( $options['default_type'], '307' ); ?>>307 (Temporary)</option>
										<option value="cloak" <?php selected( $options['default_type'], 'cloak' ); ?>>Cloak (Iframe)</option>
										<option value="meta" <?php selected( $options['default_type'], 'meta' ); ?>>Meta-Refresh</option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Link Prefix', 'nexura-short-links' ); ?></label></th>
								<td>
									<input type="text" name="link_prefix" value="<?php
 echo esc_attr( $options['link_prefix'] ); ?>" class="regular-text nsl-input">
									<p class="description">The prefix that comes before your short link's slug.<br>eg. <?php
 echo esc_url( home_url( '/go/short-slug' ) ); ?></p>
									<p class="description"><strong>Note:</strong> The prefix is added to new auto-generated slugs. Custom slugs are used exactly as you type them (e.g. go/promo), and existing links are not changed.</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Default Slug Length', 'nexura-short-links' ); ?></label></th>
								<td>
									<input type="number" name="slug_length" value="<?php
 echo esc_attr( $options['slug_length'] ); ?>" min="4" max="20" class="regular-text nsl-input">
									<p class="description">Length of the random slug generated for new links (minimum 4).</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Nofollow', 'nexura-short-links' ); ?></label></th>
								<td>
									<label class="nsl-switch">
										<input type="checkbox" name="nofollow" value="1" <?php
 checked( $options['nofollow'], 1 ); ?>>
										<span class="nsl-slider round"></span>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Sponsored', 'nexura-short-links' ); ?></label></th>
								<td>
									<label class="nsl-switch">
										<input type="checkbox" name="sponsored" value="1" <?php
 checked( $options['sponsored'], 1 ); ?>>
										<span class="nsl-slider round"></span>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Parameter Forwarding', 'nexura-short-links' ); ?></label></th>
								<td>
									<label class="nsl-switch">
										<input type="checkbox" name="parameter_forwarding" value="1" <?php
 checked( $options['parameter_forwarding'], 1 ); ?>>
										<span class="nsl-slider round"></span>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Tracking', 'nexura-short-links' ); ?></label></th>
								<td>
									<label class="nsl-switch">
										<input type="checkbox" name="tracking" value="1" <?php
 checked( $options['tracking'], 1 ); ?>>
										<span class="nsl-slider round"></span>
									</label>
								</td>
							</tr>
						</table>
						<h3 class="nsl-section-title">Auto Create Links For</h3>
						<table class="form-table">
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Select Custom Post Type(s)', 'nexura-short-links' ); ?></label></th>
								<td>
									<div class="nsl-checkbox-group">
										<label><input type="checkbox" name="auto_create_posts" value="1" <?php
 checked( $options['auto_create_posts'], 1 ); ?>> Posts</label>
										<label><input type="checkbox" name="auto_create_pages" value="1" <?php
 checked( $options['auto_create_pages'], 1 ); ?>> Pages</label>
										<?php
										$nexura_post_types = get_post_types(
											array(
												'public'   => true,
												'_builtin' => false,
											),
											'objects'
										);
										foreach ( $nexura_post_types as $nexura_post_type ) :
											?>
											<label><input type="checkbox" name="auto_create_types[]" value="<?php echo esc_attr( $nexura_post_type->name ); ?>" <?php checked( in_array( $nexura_post_type->name, (array) $options['auto_create_types'], true ) ); ?>> <?php echo esc_html( $nexura_post_type->labels->name ); ?></label>
										<?php endforeach; ?>
									</div>
								</td>
							</tr>
						</table>
					<?php
 endif; ?>
					<?php
 if ( 'display' === $tab ) : ?>
						<h3 class="nsl-section-title">Display Options</h3>
						<table class="form-table">
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Where to display short URL?', 'nexura-short-links' ); ?></label></th>
								<td>
									<div class="nsl-checkbox-group">
										<label><input type="checkbox" name="display_top_pages" value="1" <?php
 checked( $options['display_top_pages'], 1 ); ?>> At the top of <strong>Pages</strong></label>
										<label><input type="checkbox" name="display_bottom_pages" value="1" <?php
 checked( $options['display_bottom_pages'], 1 ); ?>> At the bottom of <strong>Pages</strong></label>
										<label><input type="checkbox" name="display_top_posts" value="1" <?php
 checked( $options['display_top_posts'], 1 ); ?>> At the top of <strong>Posts</strong></label>
										<label><input type="checkbox" name="display_bottom_posts" value="1" <?php
 checked( $options['display_bottom_posts'], 1 ); ?>> At the bottom of <strong>Posts</strong></label>
										<label><input type="checkbox" name="display_top_excerpt" value="1" <?php
 checked( $options['display_top_excerpt'], 1 ); ?>> At the top of <strong>Excerpt</strong></label>
										<label><input type="checkbox" name="display_bottom_excerpt" value="1" <?php
 checked( $options['display_bottom_excerpt'], 1 ); ?>> At the bottom of <strong>Excerpt</strong></label>
									</div>
								</td>
							</tr>
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Auto create short link?', 'nexura-short-links' ); ?></label></th>
								<td>
									<label><input type="checkbox" name="auto_create_short_link" value="1" <?php
 checked( $options['auto_create_short_link'], 1 ); ?>> If checked, it will automatically create short link and display HTML. If unchecked, it won't show above html if short link is not created before.</label>
								</td>
							</tr>
						</table>
						<h3 class="nsl-section-title">Retargeting (Pixels)</h3>
						<table class="form-table">
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Facebook Pixel ID', 'nexura-short-links' ); ?></label></th>
								<td>
									<input type="text" name="fb_pixel" value="<?php
 echo esc_attr( $options['fb_pixel'] ); ?>" class="regular-text nsl-input">
									<p class="description">Enter your Facebook Pixel ID (e.g., 1234567890). It will be fired on Cloaked and Meta-Refresh links.</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Google Analytics ID', 'nexura-short-links' ); ?></label></th>
								<td>
									<input type="text" name="ga_id" value="<?php
 echo esc_attr( $options['ga_id'] ); ?>" class="regular-text nsl-input">
									<p class="description">Enter your Google Analytics Measurement ID (e.g., G-XXXXXXX). It will be fired on Cloaked and Meta-Refresh links.</p>
								</td>
							</tr>
						</table>
					<?php
 endif; ?>
					<?php
 if ( 'reports' === $tab ) : ?>
						<h3 class="nsl-section-title">Reporting Options</h3>
						<table class="form-table">
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'How does Nexura Short Links get IPs?', 'nexura-short-links' ); ?></label></th>
								<td>
									<div class="nsl-radio-group">
										<label><input type="radio" name="get_ips_method" value="recommended" <?php
 checked( $options['get_ips_method'], 'recommended' ); ?>> Let Nexura Short Links use the most secure method to get visitor IP addresses. Prevents spoofing and works with most sites. (Recommended)</label>
										<label><input type="radio" name="get_ips_method" value="remote_addr" <?php
 checked( $options['get_ips_method'], 'remote_addr' ); ?>> Use PHP's built in REMOTE_ADDR and don't use anything else. Very secure if this is compatible with your site.</label>
										<label><input type="radio" name="get_ips_method" value="x_forwarded" <?php
 checked( $options['get_ips_method'], 'x_forwarded' ); ?>> Use the X-Forwarded-For HTTP header. Only use if you have a front-end proxy or spoofing may result.</label>
										<label><input type="radio" name="get_ips_method" value="x_real_ip" <?php
 checked( $options['get_ips_method'], 'x_real_ip' ); ?>> Use the X-Real-IP HTTP header. Only use if you have a front-end proxy or spoofing may result.</label>
										<label><input type="radio" name="get_ips_method" value="cloudflare" <?php
 checked( $options['get_ips_method'], 'cloudflare' ); ?>> Use the Cloudflare "CF-Connecting-IP" HTTP header to get a visitor IP. Only use if you're using Cloudflare.</label>
									</div>
								</td>
							</tr>
						</table>
						<h3 class="nsl-section-title">Email Digest</h3>
						<table class="form-table">
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Enable Email Digest', 'nexura-short-links' ); ?></label></th>
								<td>
									<label class="nsl-switch">
										<input type="checkbox" name="enable_email_digest" value="1" <?php
 checked( $options['enable_email_digest'], 1 ); ?>>
										<span class="nsl-slider round"></span>
									</label>
									<span style="margin-left: 10px; font-size: 14px; color: #64748b;">Automatically send a summary of your link activity via email.</span>
								</td>
							</tr>
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Frequency', 'nexura-short-links' ); ?></label></th>
								<td>
									<div class="nsl-radio-group">
										<label><input type="radio" name="digest_frequency" value="daily" <?php
 checked( $options['digest_frequency'], 'daily' ); ?>> Daily</label>
										<label><input type="radio" name="digest_frequency" value="weekly" <?php
 checked( $options['digest_frequency'], 'weekly' ); ?>> Weekly</label>
										<label><input type="radio" name="digest_frequency" value="monthly" <?php
 checked( $options['digest_frequency'], 'monthly' ); ?>> Monthly</label>
									</div>
								</td>
							</tr>
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Send Time', 'nexura-short-links' ); ?></label></th>
								<td>
									<input type="time" name="digest_time" value="<?php
 echo esc_attr( $options['digest_time'] ); ?>" class="nsl-input">
									<p class="description">Time of day to send the digest (site timezone).</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label><?php
 esc_html_e( 'Recipients', 'nexura-short-links' ); ?></label></th>
								<td>
									<textarea name="digest_recipients" class="nsl-input" rows="4" style="width: 100%; max-width: 500px;"><?php
 echo esc_textarea( $options['digest_recipients'] ); ?></textarea>
									<p class="description">Enter one email address per line. If left blank, the email digest will be sent to the admin email.</p>
								</td>
							</tr>
						</table>
						<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 15px; margin-top: 20px; display: flex; gap: 40px; color: #334155; flex-wrap: wrap;">
						<?php
						$nexura_digest_enabled   = ! empty( $options['enable_email_digest'] );
						$nexura_digest_last_sent = get_option( 'nexura_digest_last_sent', '' );
						$nexura_digest_next      = wp_next_scheduled( 'nexura_email_digest_cron' );
						$nexura_tz_obj           = wp_timezone();
						$nexura_tz_name          = $nexura_tz_obj->getName();
						?>
						<div>
							<div style="font-size: 11px; text-transform: uppercase; color: #94a3b8; font-weight: bold;"><?php esc_html_e( 'Status', 'nexura-short-links' ); ?></div>
							<?php if ( $nexura_digest_enabled && $nexura_digest_next ) : ?>
								<div style="color: #10b981;">&#10003; <?php esc_html_e( 'Active', 'nexura-short-links' ); ?></div>
							<?php elseif ( $nexura_digest_enabled ) : ?>
								<div style="color: #f59e0b;">&#9888; <?php esc_html_e( 'Pending', 'nexura-short-links' ); ?></div>
							<?php else : ?>
								<div style="color: #94a3b8;"><?php esc_html_e( 'Inactive', 'nexura-short-links' ); ?></div>
							<?php endif; ?>
						</div>
						<div>
							<div style="font-size: 11px; text-transform: uppercase; color: #94a3b8; font-weight: bold;"><?php esc_html_e( 'Frequency', 'nexura-short-links' ); ?></div>
							<div><?php echo esc_html( ucfirst( $options['digest_frequency'] ) ); ?></div>
						</div>
						<div>
							<div style="font-size: 11px; text-transform: uppercase; color: #94a3b8; font-weight: bold;"><?php esc_html_e( 'Last Sent', 'nexura-short-links' ); ?></div>
							<div><?php echo $nexura_digest_last_sent ? esc_html( mysql2date( 'd M Y H:i', $nexura_digest_last_sent ) ) : esc_html__( 'Never', 'nexura-short-links' ); ?></div>
						</div>
						<div>
							<div style="font-size: 11px; text-transform: uppercase; color: #94a3b8; font-weight: bold;"><?php esc_html_e( 'Next Send', 'nexura-short-links' ); ?></div>
							<div><?php echo $nexura_digest_next ? esc_html( wp_date( 'd M Y H:i', $nexura_digest_next ) ) : '&mdash;'; ?></div>
						</div>
						<div>
							<div style="font-size: 11px; text-transform: uppercase; color: #94a3b8; font-weight: bold;"><?php esc_html_e( 'Timezone', 'nexura-short-links' ); ?></div>
							<div><?php echo esc_html( $nexura_tz_name ); ?></div>
						</div>
					</div>
					<?php
 endif; ?>
					<?php
					if ( 'support' === $tab ) :
						$nexura_site_domain = wp_parse_url( site_url(), PHP_URL_HOST );
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
						$nexura_wa_message = rawurlencode( 'Hello, I need support for my site: ' . $nexura_site_domain );
						$nexura_wa_url     = 'https://wa.me/8801732593040?text=' . $nexura_wa_message;
					?>
					<div style="max-width: 900px; margin: 20px auto;">
						<!-- Header Section -->
						<div style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); padding: 50px 40px; border-radius: 16px; text-align: center; color: white; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1); margin-bottom: 30px;">
							<h2 style="font-size: 32px; margin-top: 0; color: #fff; margin-bottom: 15px; font-weight: 700;"><?php esc_html_e( 'Features & Usage Guide', 'nexura-short-links' ); ?></h2>
							<p style="color: #94a3b8; font-size: 17px; line-height: 1.6; max-width: 650px; margin: 0 auto;"><?php esc_html_e( 'Nexura Short Links gives you complete control over URL shortening, redirects, QR codes, and link analytics. Create short links, track clicks, manage groups, and analyse your audience with ease.', 'nexura-short-links' ); ?></p>
						</div>

						<!-- Grid Section -->
						<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 25px; margin-bottom: 40px;">
							<!-- Card 1 -->
							<div style="background: #fff; padding: 35px; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); transition: transform 0.3s ease, box-shadow 0.3s ease;" onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 10px 20px -5px rgba(0, 0, 0, 0.1)';" onmouseout="this.style.transform='none'; this.style.boxShadow='0 4px 6px -1px rgba(0, 0, 0, 0.05)';">
								<div style="background: #eff6ff; width: 56px; height: 56px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 28px; margin-bottom: 25px; color: #3b82f6;">🔗</div>
								<h3 style="color: #0f172a; font-size: 22px; margin-top: 0; margin-bottom: 8px;"><?php esc_html_e( 'Short Links', 'nexura-short-links' ); ?></h3>
								<h4 style="color: #3b82f6; font-size: 13px; font-weight: 600; margin-top: 0; margin-bottom: 15px; text-transform: uppercase; letter-spacing: 1px;"><?php esc_html_e( 'Create & manage short URLs', 'nexura-short-links' ); ?></h4>
								<p style="color: #64748b; font-size: 15px; line-height: 1.7; margin-bottom: 0;"><?php echo wp_kses_post( __( 'Go to the <strong>Links</strong> menu to create short URLs with custom slugs, set 301/302/307 redirects, add expiry dates, passwords, and nofollow/sponsored attributes.', 'nexura-short-links' ) ); ?></p>
							</div>

							<!-- Card 2 -->
							<div style="background: #fff; padding: 35px; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); transition: transform 0.3s ease, box-shadow 0.3s ease;" onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 10px 20px -5px rgba(0, 0, 0, 0.1)';" onmouseout="this.style.transform='none'; this.style.boxShadow='0 4px 6px -1px rgba(0, 0, 0, 0.05)';">
								<div style="background: #fdf4ff; width: 56px; height: 56px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 28px; margin-bottom: 25px; color: #d946ef;">📊</div>
								<h3 style="color: #0f172a; font-size: 22px; margin-top: 0; margin-bottom: 8px;"><?php esc_html_e( 'Link Analytics', 'nexura-short-links' ); ?></h3>
								<h4 style="color: #d946ef; font-size: 13px; font-weight: 600; margin-top: 0; margin-bottom: 15px; text-transform: uppercase; letter-spacing: 1px;"><?php esc_html_e( 'Track every click in detail', 'nexura-short-links' ); ?></h4>
								<p style="color: #64748b; font-size: 15px; line-height: 1.7; margin-bottom: 0;"><?php echo wp_kses_post( __( 'Visit the <strong>Dashboard</strong> to view detailed click analytics - country, device, browser, OS, and referrer - all displayed in beautiful, interactive charts.', 'nexura-short-links' ) ); ?></p>
							</div>

							<!-- Card 3 -->
							<div style="background: #fff; padding: 35px; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); transition: transform 0.3s ease, box-shadow 0.3s ease;" onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 10px 20px -5px rgba(0, 0, 0, 0.1)';" onmouseout="this.style.transform='none'; this.style.boxShadow='0 4px 6px -1px rgba(0, 0, 0, 0.05)';">
								<div style="background: #f0fdf4; width: 56px; height: 56px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 28px; margin-bottom: 25px; color: #22c55e;">📱</div>
								<h3 style="color: #0f172a; font-size: 22px; margin-top: 0; margin-bottom: 8px;"><?php esc_html_e( 'QR Codes', 'nexura-short-links' ); ?></h3>
								<h4 style="color: #22c55e; font-size: 13px; font-weight: 600; margin-top: 0; margin-bottom: 15px; text-transform: uppercase; letter-spacing: 1px;"><?php esc_html_e( 'Instant QR for every link', 'nexura-short-links' ); ?></h4>
								<p style="color: #64748b; font-size: 15px; line-height: 1.7; margin-bottom: 0;"><?php esc_html_e( 'Every short link automatically gets a downloadable QR code. Open any link and click the QR button to download a high-quality PNG ready for print or digital use.', 'nexura-short-links' ); ?></p>
							</div>

							<!-- Card 4 -->
							<div style="background: #fff; padding: 35px; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); transition: transform 0.3s ease, box-shadow 0.3s ease;" onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 10px 20px -5px rgba(0, 0, 0, 0.1)';" onmouseout="this.style.transform='none'; this.style.boxShadow='0 4px 6px -1px rgba(0, 0, 0, 0.05)';">
								<div style="background: #fef2f2; width: 56px; height: 56px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 28px; margin-bottom: 25px; color: #ef4444;">🛡️</div>
								<h3 style="color: #0f172a; font-size: 22px; margin-top: 0; margin-bottom: 8px;"><?php esc_html_e( 'Safe & Secure', 'nexura-short-links' ); ?></h3>
								<h4 style="color: #ef4444; font-size: 13px; font-weight: 600; margin-top: 0; margin-bottom: 15px; text-transform: uppercase; letter-spacing: 1px;"><?php esc_html_e( 'Protect from exploits', 'nexura-short-links' ); ?></h4>
								<p style="color: #64748b; font-size: 15px; line-height: 1.7; margin-bottom: 0;"><?php echo wp_kses_post( __( 'Nexura Short Links is built securely with nonce verification, role-based access control, IP blacklisting, and proper data sanitisation on every input. Combine with <strong>Nexura Security</strong> for total protection.', 'nexura-short-links' ) ); ?></p>
							</div>
						</div>

						<!-- Support Section -->
						<div style="max-width: 800px; margin: 40px auto; text-align: center; background: #fff; padding: 50px 40px; border-radius: 12px; border: 1px solid #ccd0d4; box-shadow: 0 4px 6px rgba(0,0,0,0.02);">
							<h2 style="font-size: 26px; margin-top: 0; margin-bottom: 15px; color: #1d2327;"><?php esc_html_e( 'Support the Development', 'nexura-short-links' ); ?></h2>
							<p style="color: #50575e; font-size: 16px; max-width: 650px; margin: 0 auto 40px auto; line-height: 1.6;">
								<?php esc_html_e( 'Nexura Short Links is a free, open-source plugin dedicated to giving you complete control over your WordPress links. If this plugin has saved you time, please consider supporting the author!', 'nexura-short-links' ); ?>
							</p>
							<div style="display: flex; justify-content: center; gap: 20px; flex-wrap: wrap;">
								<!-- bKash Donate -->
								<div style="display: inline-flex; flex-direction: column; justify-content: center; background: linear-gradient(135deg, #e2136e 0%, #b80d56 100%); color: white; padding: 15px 35px; border-radius: 8px; box-shadow: 0 4px 10px rgba(226, 19, 110, 0.2);">
									<div style="font-size: 14px; font-weight: 600; margin-bottom: 2px; text-transform: uppercase; letter-spacing: 0.5px;"><?php esc_html_e( '☕ Donate via bKash', 'nexura-short-links' ); ?></div>
									<div style="font-size: 22px; font-weight: 700; letter-spacing: 2px;">01732593040</div>
								</div>
								<!-- WhatsApp -->
								<a href="<?php echo esc_url( $nexura_wa_url ); ?>" target="_blank" rel="noopener noreferrer" style="display: inline-flex; align-items: center; gap: 10px; background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; text-decoration: none; padding: 15px 35px; border-radius: 8px; font-size: 18px; font-weight: 600; box-shadow: 0 4px 10px rgba(16, 185, 129, 0.2); transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform='none'">
									<svg width="24" height="24" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
									<?php esc_html_e( 'WhatsApp Support', 'nexura-short-links' ); ?>
								</a>
							</div>
						</div>
					</div>
					<?php
					endif; ?>
					
					<?php if ( 'support' !== $tab ) : ?>
					<p class="submit" style="margin-top: 30px;">
						<button type="submit" class="nexura-btn nexura-btn-primary" style="background: #5b5cff; border-color: #5b5cff; padding: 8px 24px; font-size: 14px;">
							<?php
 esc_html_e( 'Save Changes', 'nexura-short-links' ); ?>
						</button>
					</p>
					<?php endif; ?>
				</form>
			</div>

			<!-- Nexura Security Sidebar Card -->
			<div style="flex: 0 0 280px; position: sticky; top: 32px;">
				<?php
				$ns_status            = $this->get_nexura_security_status();
				$nexura_sec_active    = $ns_status['active'];
				$nexura_sec_installed = $ns_status['installed'];
				$nexura_sec_file      = $ns_status['plugin_file'];
				$nexura_sec_install   = wp_nonce_url(
					self_admin_url( 'update.php?action=install-plugin&plugin=nexura-security' ),
					'install-plugin_nexura-security'
				);
				$nexura_sec_activate  = wp_nonce_url(
					self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $nexura_sec_file ) ),
					'activate-plugin_' . $nexura_sec_file
				);
				if ( $nexura_sec_active ) : ?>
				<!-- Active State -->
				<div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.06);">
					<div style="background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%); padding: 18px 20px 14px; border-bottom: 1px solid #a7f3d0; display: flex; align-items: center; gap: 10px;">
						<img src="<?php echo esc_url( NEXURA_SHORT_LINKS_URL . 'assets/img/icon.png' ); ?>" alt="Nexura" style="width: 26px; height: 26px; object-fit: contain;">
						<span style="font-weight: 700; color: #065f46; font-size: 14px;"><?php esc_html_e( 'Website Protected!', 'nexura-short-links' ); ?></span>
					</div>
					<div style="padding: 24px 20px; text-align: center;">
						<div style="width: 80px; height: 80px; background: #ecfdf5; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
							<img src="<?php echo esc_url( NEXURA_SHORT_LINKS_URL . 'assets/img/icon.png' ); ?>" alt="Nexura Security" style="width: 48px; height: 48px; object-fit: contain;">
						</div>
						<h3 style="margin: 0 0 8px; color: #065f46; font-size: 17px; font-weight: 700;"><?php esc_html_e( 'Congratulations!', 'nexura-short-links' ); ?></h3>
						<p style="color: #374151; font-size: 13px; line-height: 1.6; margin: 0 0 20px;"><?php esc_html_e( 'Nexura Security is actively running. Your website is protected against malware and brute-force attacks.', 'nexura-short-links' ); ?></p>
						<div style="background: linear-gradient(90deg, #059669 0%, #10b981 100%); color: #fff; border-radius: 8px; padding: 11px 16px; font-size: 13px; font-weight: 600; display: flex; align-items: center; justify-content: center; gap: 8px;">
							<span style="width: 8px; height: 8px; background: #a7f3d0; border-radius: 50%; animation: nexura-pulse-dot 1.5s infinite;"></span>
							<?php esc_html_e( 'Monitoring Active', 'nexura-short-links' ); ?>
						</div>
					</div>
				</div>
				<?php else : ?>
				<!-- Inactive / Not Installed State -->
				<div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.06);">
					<div style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); padding: 18px 20px 14px; border-bottom: 1px solid #334155; display: flex; align-items: center; gap: 10px;">
						<img src="<?php echo esc_url( NEXURA_SHORT_LINKS_URL . 'assets/img/icon.png' ); ?>" alt="Nexura" style="width: 26px; height: 26px; object-fit: contain; opacity: 0.7;">
						<span style="font-weight: 700; color: #f1f5f9; font-size: 14px;"><?php esc_html_e( 'Site Not Protected', 'nexura-short-links' ); ?></span>
					</div>
					<div style="padding: 24px 20px; text-align: center;">
						<div style="width: 80px; height: 80px; background: #fef2f2; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
							<img src="<?php echo esc_url( NEXURA_SHORT_LINKS_URL . 'assets/img/icon.png' ); ?>" alt="Nexura Security" style="width: 48px; height: 48px; object-fit: contain; opacity: 0.5; filter: grayscale(1);">
						</div>
						<h3 style="margin: 0 0 8px; color: #1e293b; font-size: 17px; font-weight: 700;"><?php esc_html_e( 'Protect Your Site', 'nexura-short-links' ); ?></h3>
						<p style="color: #64748b; font-size: 13px; line-height: 1.6; margin: 0 0 20px;"><?php esc_html_e( 'Your site is not protected. Install Nexura Security for free to guard against malware, brute-force attacks, and intrusions.', 'nexura-short-links' ); ?></p>
						<?php if ( $nexura_sec_installed ) : ?>
						<a href="<?php echo esc_url( $nexura_sec_activate ); ?>" style="display: block; background: linear-gradient(90deg, #5b5cff 0%, #7c3aed 100%); color: #fff; border-radius: 8px; padding: 11px 16px; font-size: 13px; font-weight: 600; text-decoration: none; text-align: center;">
							&#9654; <?php esc_html_e( 'Activate Nexura Security', 'nexura-short-links' ); ?>
						</a>
						<?php else : ?>
						<a href="<?php echo esc_url( $nexura_sec_install ); ?>" style="display: block; background: linear-gradient(90deg, #5b5cff 0%, #7c3aed 100%); color: #fff; border-radius: 8px; padding: 11px 16px; font-size: 13px; font-weight: 600; text-decoration: none; text-align: center;">
							&#8681; <?php esc_html_e( 'Install Nexura Security — Free', 'nexura-short-links' ); ?>
						</a>
						<?php endif; ?>
						<p style="margin: 12px 0 0; font-size: 11px; color: #94a3b8;"><?php esc_html_e( '100% Free · No credit card needed', 'nexura-short-links' ); ?></p>
					</div>
				</div>
				<?php endif; ?>
			</div>
			<!-- /Nexura Security Sidebar -->

			</div><!-- /flex wrapper -->
		</div>
		<?php
	}
}
new Nexura_Short_Links_Admin_Menu();

