<?php
/**
 * Links List Table
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}
class Nexura_Short_Links_List_Table extends WP_List_Table {
	private $groups_cache = null;
	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'link',
				'plural'   => 'links',
				'ajax'     => false,
			)
		);
	}
	/**
	 * Get table columns.
	 */
	public function get_columns() {
		$columns = array(
			'cb'         => '<input type="checkbox" />',
			'title'      => __( 'Title', 'nexura-short-links' ),
			'clicks'     => __( 'Clicks', 'nexura-short-links' ),
			'type'       => __( 'Redirect Type', 'nexura-short-links' ),
			'groups'     => __( 'Groups', 'nexura-short-links' ),
			'meta_info'  => __( 'Meta Info', 'nexura-short-links' ),
			'created_at' => __( 'Created On', 'nexura-short-links' ),
			'status'     => __( 'Status', 'nexura-short-links' ),
			'slug'       => __( 'Link', 'nexura-short-links' ),
		);
		return $columns;
	}
	/**
	 * Get sortable columns.
	 */
	protected function get_sortable_columns() {
		return array(
			'title'      => array( 'title', false ),
			'created_at' => array( 'created_at', true ),
		);
	}
	/**
	 * Render title column.
	 */
	protected function column_title( $item ) {
		$short_link = Nexura_Short_Links_Helpers::get_short_url( $item['slug'], $item['custom_domain'] );
		$page = 'nexura-short-links';
		$title_raw = ! empty( $item['title'] ) ? $item['title'] : rawurldecode( $item['slug'] );
		$actions = array(
			'edit'        => sprintf( '<a href="?page=%s&action=%s&link=%s">%s</a>', $page, 'edit', $item['id'], __( 'Edit', 'nexura-short-links' ) ),
			'copy'        => sprintf( '<a href="#" onclick="nslCopyLink(\'%s\'); return false;">%s</a>', esc_js( $short_link ), __( 'Copy Short Link', 'nexura-short-links' ) ),
			'qr_code'     => sprintf( '<a href="#" onclick="nslOpenQrModal(\'%s\', \'%s\', \'%s\'); return false;">%s</a>', esc_js( $short_link ), esc_js( $title_raw ), esc_js( $item['slug'] ), __( 'QR Code', 'nexura-short-links' ) ),
			'statistics'  => sprintf( '<a href="?page=%s&tab=analytics&link_id=%s">%s</a>', $page, $item['id'], __( 'Statistics', 'nexura-short-links' ) ),
			'preview'     => sprintf( '<a href="%s" target="_blank">%s</a>', esc_url( $short_link ), __( 'Preview', 'nexura-short-links' ) ),
			'delete'      => sprintf( '<a href="%s" style="color: #b91c1c;" onclick="return confirm(\'Are you sure you want to delete this link?\');">%s</a>', esc_url( wp_nonce_url( '?page=' . $page . '&action=delete&link=' . $item['id'], 'nexura_delete_link_' . $item['id'] ) ), __( 'Delete', 'nexura-short-links' ) ),
			'reset_stats' => sprintf( '<a href="%s" style="color: #4f46e5;" onclick="return confirm(\'Are you sure you want to reset all click statistics for this link?\');">%s</a>', esc_url( wp_nonce_url( '?page=' . $page . '&action=reset_stats&link=' . $item['id'], 'nexura_reset_stats_' . $item['id'] ) ), __( 'Reset Stats', 'nexura-short-links' ) ),
			'open'        => sprintf( '<a href="%s" target="_blank" style="text-decoration: none; padding: 2px 4px; background: #5b5cff; color: #fff; border-radius: 4px; display: inline-flex; align-items: center; justify-content: center;"><span class="dashicons dashicons-external" style="font-size: 12px; width: 12px; height: 12px;"></span></a>', esc_url( $short_link ) ),
		);
		$title = ! empty( $item['title'] ) ? esc_html( $item['title'] ) : __( '(No title)', 'nexura-short-links' );
		$icon = '<span class="dashicons dashicons-admin-site-alt3" style="color:#64748b; margin-right:5px; vertical-align:middle;"></span>';
		return sprintf( '<div style="display:flex; align-items:center;">%1$s <strong style="color:#1e293b;">%2$s</strong></div> %3$s', $icon, $title, $this->row_actions( $actions ) );
	}
	protected function column_slug( $item ) {
		$short_link = Nexura_Short_Links_Helpers::get_short_url( $item['slug'], $item['custom_domain'] );
		$title_raw  = ! empty( $item['title'] ) ? $item['title'] : rawurldecode( $item['slug'] );
		return sprintf(
			'
			<div style="display: flex; align-items: center; gap: 5px;">
				<div style="background: #f1f5f9; border: 1px solid #cbd5e1; padding: 4px 10px; border-radius: 4px; color: #334155; font-family: monospace; word-break: break-all;">%1$s</div>
				<button type="button" onclick="nslCopyLink(\'%2$s\');" title="%3$s" style="background: none; border: none; cursor: pointer; color: #5b5cff;"><span class="dashicons dashicons-admin-page"></span></button>
				<button type="button" onclick="nslOpenQrModal(\'%2$s\', \'%4$s\', \'%5$s\');" title="%6$s" style="background: none; border: none; cursor: pointer; color: #0f766e;"><span class="dashicons dashicons-smartphone"></span></button>
			</div>',
			esc_html( rawurldecode( $short_link ) ),
			esc_js( $short_link ),
			esc_attr__( 'Copy Link', 'nexura-short-links' ),
			esc_js( $title_raw ),
			esc_js( $item['slug'] ),
			esc_attr__( 'QR Code', 'nexura-short-links' )
		);
	}
	/**
	 * Render Status toggle.
	 */
	protected function column_status( $item ) {
		$checked    = 'active' === $item['status'] ? 'checked' : '';
		$toggle_url = esc_url( wp_nonce_url( admin_url( 'admin.php?page=nexura-short-links&action=toggle_status&link=' . $item['id'] ), 'nexura_toggle_status_' . $item['id'] ) );
		return sprintf(
			'
			<label class="nsl-switch">
				<input type="checkbox" %1$s onchange="window.location.href=\'%2$s\'">
				<span class="nsl-slider round" style="background-color: %3$s;"></span>
			</label>',
			$checked,
			$toggle_url,
			$checked ? '#5b5cff' : '#ccc'
		);
	}
	/**
	 * Render Clicks.
	 */
	protected function column_clicks( $item ) {
		return sprintf( '%d / %d', absint( $item['unique_clicks'] ), absint( $item['clicks'] ) );
	}
	/**
	 * Render Meta Info.
	 */
	protected function column_meta_info( $item ) {
		$html = '<div style="display:flex; gap:8px; color:#64748b;">';
		if ( $item['is_tracking'] ) {
			$html .= '<span class="dashicons dashicons-chart-line" title="Tracking Enabled"></span>';
		}
		if ( $item['is_nofollow'] ) {
			$html .= '<span class="dashicons dashicons-hidden" title="No Follow"></span>';
		}
		$html .= '</div>';
		return $html;
	}
	/**
	 * Render default column.
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'type':
				$types = array(
					'301'   => '301 (Permanent)',
					'302'   => '302 (Temporary)',
					'307'   => '307 (Temporary)',
					'cloak' => 'Cloaked Link',
					'meta'  => 'Meta-Refresh',
				);
				return isset( $types[ $item['type'] ] ) ? $types[ $item['type'] ] : esc_html( $item['type'] );
			case 'groups':
				if ( empty( $item['group_id'] ) ) {
					return '-';
				}
				if ( null === $this->groups_cache ) {
					global $wpdb;
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$results = $wpdb->get_results( "SELECT id, name FROM {$wpdb->prefix}nexura_groups" );
					$this->groups_cache = array();
					foreach ( $results as $row ) {
						$this->groups_cache[ $row->id ] = $row->name;
					}
				}
				if ( isset( $this->groups_cache[ $item['group_id'] ] ) ) {
					$group_name = $this->groups_cache[ $item['group_id'] ];
					$url        = sprintf( '?page=nexura-short-links&group_filter=%d', $item['group_id'] );
					return sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $group_name ) );
				}
				return '-';
			case 'created_at':
				return esc_html( mysql2date( 'F j, Y g:i a', $item[ $column_name ] ) );
			default:
				return ''; // Fallback for unknown columns
		}
	}
	/**
	 * Render checkbox column.
	 */
	protected function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="link[]" value="%s" />',
			$item['id']
		);
	}
	/**
	 * Get bulk actions.
	 */
	protected function get_bulk_actions() {
		$actions = array(
			'delete' => __( 'Delete', 'nexura-short-links' ),
		);
		return $actions;
	}
	/**
	 * Prepare items for the table.
	 */
	public function prepare_items() {
		global $wpdb;
		$per_page = 20;
		$columns  = $this->get_columns();
		$hidden   = array();
		$sortable = $this->get_sortable_columns();
		$this->_column_headers = array( $columns, $hidden, $sortable );
		// Fetch items from database
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
		$search_query = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		$where = 'WHERE 1=1';
		if ( ! empty( $search_query ) ) {
			$where .= $wpdb->prepare( ' AND (title LIKE %s OR slug LIKE %s OR target_url LIKE %s)', '%' . $wpdb->esc_like( $search_query ) . '%', '%' . $wpdb->esc_like( $search_query ) . '%', '%' . $wpdb->esc_like( $search_query ) . '%' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$group_filter = isset( $_GET['group_filter'] ) ? $_GET['group_filter'] : '';
		if ( ! empty( $group_filter ) && is_numeric( $group_filter ) ) {
			$where .= $wpdb->prepare( ' AND group_id = %d', absint( $group_filter ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$orderby = isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : 'created_at';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order   = isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'desc';
		$valid_orderby = array( 'title', 'slug', 'clicks', 'created_at' );
		if ( ! in_array( $orderby, $valid_orderby, true ) ) {
			$orderby = 'created_at';
		}
		$order = ( 'asc' === strtolower( $order ) ) ? 'ASC' : 'DESC';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total_items = $wpdb->get_var( "SELECT COUNT(id) FROM {$wpdb->prefix}nexura_links $where" );
		$current_page = $this->get_pagenum();
		$offset       = ( $current_page - 1 ) * $per_page;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$data = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}nexura_links $where ORDER BY $orderby $order LIMIT %d, %d", $offset, $per_page ), ARRAY_A );
		$this->items = $data;
		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total_items / $per_page ),
			)
		);
	}
}
