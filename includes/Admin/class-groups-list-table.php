<?php
/**
 * Groups List Table
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}
class Nexura_Short_Links_Groups_List_Table extends WP_List_Table {
	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'group',
				'plural'   => 'groups',
				'ajax'     => false,
			)
		);
	}
	/**
	 * Get columns.
	 */
	public function get_columns() {
		return array(
			'name'        => esc_html__( 'Name', 'nexura-short-links' ),
			'description' => esc_html__( 'Description', 'nexura-short-links' ),
			'count'       => esc_html__( 'Links Count', 'nexura-short-links' ),
			'created_at'  => esc_html__( 'Date', 'nexura-short-links' ),
		);
	}
	/**
	 * Get sortable columns.
	 */
	protected function get_sortable_columns() {
		return array(
			'name'       => array( 'name', false ),
			'created_at' => array( 'created_at', false ),
		);
	}
	/**
	 * Prepare items.
	 */
	public function prepare_items() {
		global $wpdb;
		$per_page = 20;
		$columns  = $this->get_columns();
		$hidden   = array();
		$sortable = $this->get_sortable_columns();
		$this->_column_headers = array( $columns, $hidden, $sortable );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$orderby = isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : 'id';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order   = isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'DESC';

		$valid_orderby = array( 'id', 'name', 'created_at' );
		if ( ! in_array( $orderby, $valid_orderby, true ) ) {
			$orderby = 'id';
		}
		$order = ( 'asc' === strtolower( $order ) ) ? 'ASC' : 'DESC';

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		$where = '1=1';
		if ( ! empty( $search ) ) {
			$where .= $wpdb->prepare( ' AND name LIKE %s', '%' . $wpdb->esc_like( $search ) . '%' );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total_items = $wpdb->get_var( "SELECT COUNT(id) FROM {$wpdb->prefix}nexura_groups WHERE $where" );
		$paged  = $this->get_pagenum();
		$offset = ( $paged - 1 ) * $per_page;
		// Query groups and join with links to get counts
		$query = "
			SELECT g.*, COUNT(l.id) as link_count
			FROM {$wpdb->prefix}nexura_groups g
			LEFT JOIN {$wpdb->prefix}nexura_links l ON g.id = l.group_id
			WHERE $where
			GROUP BY g.id
			ORDER BY g.$orderby $order
			LIMIT %d, %d
		";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->items = $wpdb->get_results( $wpdb->prepare( $query, $offset, $per_page ), ARRAY_A );
		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total_items / $per_page ),
			)
		);
	}
	/**
	 * Default column render.
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'name':
				return '<strong>' . esc_html( $item['name'] ) . '</strong>';
			case 'description':
				return esc_html( $item['description'] );
			case 'count':
				return esc_html( $item['link_count'] );
			case 'created_at':
				return esc_html( mysql2date( get_option( 'date_format' ), $item['created_at'] ) );
			default:
				return '';
		}
	}
	/**
	 * Render Name column with row actions.
	 */
	protected function column_name( $item ) {
		$edit_url   = esc_url( admin_url( 'admin.php?page=nexura-short-links-groups&action=edit&group=' . $item['id'] ) );
		$delete_url = esc_url( wp_nonce_url( admin_url( 'admin.php?page=nexura-short-links-groups&action=delete&group=' . $item['id'] ), 'nexura_delete_group_' . $item['id'] ) );
		$actions = array(
			'edit'   => sprintf( '<a href="%s">%s</a>', $edit_url, esc_html__( 'Edit', 'nexura-short-links' ) ),
			'delete' => sprintf( '<a href="%s" style="color:#ef4444;" onclick="return confirm(\'Are you sure?\');">%s</a>', $delete_url, esc_html__( 'Delete', 'nexura-short-links' ) ),
		);
		return sprintf(
			'<strong>%1$s</strong> %2$s',
			esc_html( $item['name'] ),
			$this->row_actions( $actions )
		);
	}
}
