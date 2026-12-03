<?php
namespace Workparcel;

if ( ! defined( 'ABSPATH' ) ) exit;

class Database {

	/** Bump ONLY when the table schema itself changes, independent of the plugin version. */
	const DB_VERSION = '1.1.1';

	public static function activate() {
		self::install_tables();

		update_option( 'workparcel_db_version', self::DB_VERSION );
		add_option( 'workparcel_settings', array(
			'tracking_page' => '',
			'default_status' => 'pending',
			'tracking_prefix' => 'WP',
			'company_name' => get_bloginfo( 'name' ),
			'tracking_title' => 'Track Your Parcel',
			'tracking_description' => 'Enter your tracking number to see shipment progress.',
			'delete_data' => 0,
		) );

		Capabilities::add();
	}

	/**
	 * Runs early on every request (see Plugin::init) and re-applies dbDelta if the stored schema version is behind,
	 * so REST/AJAX requests never hit a half-upgraded schema right after a plugin update.
	 * dbDelta only ever adds/modifies columns to match the SQL — it never drops data — so this
	 * is safe to run repeatedly and is how existing installs pick up new columns/capabilities
	 * after an update, without needing to deactivate/reactivate the plugin.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'workparcel_db_version' ) === self::DB_VERSION ) return;
		self::install_tables();
		Capabilities::add();
		update_option( 'workparcel_db_version', self::DB_VERSION );
	}

	private static function install_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$shipments = $wpdb->prefix . 'workparcel_shipments';
		$events = $wpdb->prefix . 'workparcel_tracking_events';
		$customers = $wpdb->prefix . 'workparcel_customers';

		$sql1 = "CREATE TABLE $shipments (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			tracking_number varchar(64) NOT NULL,
			reference varchar(100) NOT NULL DEFAULT '',
			title varchar(190) NOT NULL DEFAULT '',
			sender_name varchar(190) NOT NULL DEFAULT '',
			sender_email varchar(190) NOT NULL DEFAULT '',
			sender_phone varchar(50) NOT NULL DEFAULT '',
			sender_address text NOT NULL,
			receiver_name varchar(190) NOT NULL DEFAULT '',
			receiver_email varchar(190) NOT NULL DEFAULT '',
			receiver_phone varchar(50) NOT NULL DEFAULT '',
			receiver_address text NOT NULL,
			origin varchar(190) NOT NULL DEFAULT '',
			destination varchar(190) NOT NULL DEFAULT '',
			description text NOT NULL,
			parcel_type varchar(100) NOT NULL DEFAULT '',
			weight decimal(10,2) NOT NULL DEFAULT 0,
			quantity int(11) unsigned NOT NULL DEFAULT 1,
			shipping_fee decimal(12,2) NOT NULL DEFAULT 0,
			status varchar(40) NOT NULL DEFAULT 'pending',
			estimated_delivery date NULL,
			container_no varchar(190) NOT NULL DEFAULT '',
			driver_name varchar(190) NOT NULL DEFAULT '',
			customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			photo varchar(500) NOT NULL DEFAULT '',
			pod_signature varchar(500) NOT NULL DEFAULT '',
			pod_photo varchar(500) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY tracking_number (tracking_number),
			KEY status (status),
			KEY created_at (created_at),
			KEY customer_id (customer_id)
		) $charset;";

		$sql2 = "CREATE TABLE $events (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			shipment_id bigint(20) unsigned NOT NULL,
			status varchar(40) NOT NULL DEFAULT 'pending',
			location varchar(190) NOT NULL DEFAULT '',
			description text NOT NULL,
			actor varchar(190) NOT NULL DEFAULT '',
			event_date datetime NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY (id),
			KEY shipment_id (shipment_id),
			KEY event_date (event_date)
		) $charset;";

		$sql3 = "CREATE TABLE $customers (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			scan_id varchar(11) NOT NULL,
			name varchar(190) NOT NULL DEFAULT '',
			type varchar(20) NOT NULL DEFAULT 'customer',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(50) NOT NULL DEFAULT '',
			notes text NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY scan_id (scan_id),
			KEY type (type)
		) $charset;";

		dbDelta( $sql1 );
		dbDelta( $sql2 );
		dbDelta( $sql3 );
	}

	public static function deactivate() {}

	public static function uninstall() {
		$settings = get_option( 'workparcel_settings', array() );
		if ( ! empty( $settings['delete_data'] ) ) {
			global $wpdb;
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}workparcel_tracking_events" );
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}workparcel_shipments" );
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}workparcel_customers" );
			delete_option( 'workparcel_settings' );
			delete_option( 'workparcel_db_version' );
			delete_option( 'workparcel_review' );
			Capabilities::remove();
		}
	}
}
