<?php
/**
 * Database Schema Setup
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Nexura_Short_Links_DB_Schema {
	/**
	 * Install database tables.
	 */
	public static function install() {
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();
		$table_links  = $wpdb->prefix . 'nexura_links';
		$table_clicks = $wpdb->prefix . 'nexura_clicks';
		$table_groups = $wpdb->prefix . 'nexura_groups';
		// SQL for wp_nexura_groups
		$sql_groups = "CREATE TABLE $table_groups (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(255) NOT NULL,
			description text NOT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;";
		// SQL for wp_nexura_links
		$sql_links = "CREATE TABLE $table_links (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			slug varchar(255) NOT NULL,
			target_url text NOT NULL,
			title varchar(255) DEFAULT '' NOT NULL,
			type varchar(50) DEFAULT '301' NOT NULL,
			status varchar(50) DEFAULT 'active' NOT NULL,
			clicks bigint(20) unsigned DEFAULT 0 NOT NULL,
			unique_clicks bigint(20) unsigned DEFAULT 0 NOT NULL,
			is_nofollow tinyint(1) DEFAULT 0 NOT NULL,
			is_sponsored tinyint(1) DEFAULT 0 NOT NULL,
			is_tracking tinyint(1) DEFAULT 1 NOT NULL,
			forward_params tinyint(1) DEFAULT 0 NOT NULL,
			password varchar(255) DEFAULT '' NOT NULL,
			notes text NOT NULL,
			group_id bigint(20) unsigned DEFAULT 0 NOT NULL,
			user_id bigint(20) unsigned DEFAULT 0 NOT NULL,
			expire_at datetime DEFAULT NULL,
			utm_source varchar(255) DEFAULT '' NOT NULL,
			utm_medium varchar(255) DEFAULT '' NOT NULL,
			utm_campaign varchar(255) DEFAULT '' NOT NULL,
			utm_term varchar(255) DEFAULT '' NOT NULL,
			utm_content varchar(255) DEFAULT '' NOT NULL,
			routing_rules longtext,
			custom_domain varchar(255) DEFAULT '' NOT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
			updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug(191)),
			KEY group_id (group_id),
			KEY user_id (user_id),
			KEY status (status)
		) $charset_collate;";
		// SQL for wp_nexura_clicks
		$sql_clicks = "CREATE TABLE $table_clicks (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			link_id bigint(20) unsigned NOT NULL,
			ip_address varchar(100) DEFAULT '' NOT NULL,
			country varchar(100) DEFAULT '' NOT NULL,
			browser varchar(100) DEFAULT '' NOT NULL,
			device varchar(50) DEFAULT '' NOT NULL,
			platform varchar(100) DEFAULT '' NOT NULL,
			host varchar(255) DEFAULT '' NOT NULL,
			uri text NOT NULL,
			referrer text NOT NULL,
			user_agent text NOT NULL,
			is_bot tinyint(1) DEFAULT 0 NOT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
			PRIMARY KEY  (id),
			KEY link_id (link_id),
			KEY created_at (created_at)
		) $charset_collate;";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_groups );
		dbDelta( $sql_links );
		dbDelta( $sql_clicks );
	}
}
