<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles logging: global log table + per-order order notes/meta.
 * Levels (ascending verbosity): error, minimal, debug, verbose
 */
class JNE_Shipment_Logger {

	private static $instance = null;
	const LEVELS = array( 'error' => 0, 'minimal' => 1, 'debug' => 2, 'verbose' => 3 );

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'jne_shipment_purge_old_logs', array( $this, 'purge_old_logs' ) );
		if ( ! wp_next_scheduled( 'jne_shipment_purge_old_logs' ) ) {
			wp_schedule_event( time() + 3600, 'daily', 'jne_shipment_purge_old_logs' );
		}
	}

	public static function configured_level() {
		return get_option( 'jne_shipment_log_level', 'error' );
	}

	private static function should_log( $level ) {
		$configured = self::configured_level();
		if ( 'error' === $level ) {
			return true; // errors always logged.
		}
		$conf_val  = isset( self::LEVELS[ $configured ] ) ? self::LEVELS[ $configured ] : 0;
		$level_val = isset( self::LEVELS[ $level ] ) ? self::LEVELS[ $level ] : 0;
		return $level_val <= $conf_val;
	}

	/**
	 * @param string   $level   error|minimal|debug|verbose
	 * @param string   $source  e.g. tariff|tracking|awb|cron|rest
	 * @param string   $message
	 * @param array    $context
	 * @param int|null $order_id
	 */
	public static function log( $level, $source, $message, $context = array(), $order_id = null ) {
		if ( ! self::should_log( $level ) ) {
			return;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'jne_shipment_logs';

		$wpdb->insert(
			$table,
			array(
				'order_id'   => $order_id ? absint( $order_id ) : null,
				'level'      => sanitize_key( $level ),
				'source'     => sanitize_key( $source ),
				'message'    => wp_strip_all_tags( $message ),
				'context'    => ! empty( $context ) ? wp_json_encode( $context ) : null,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( $order_id ) {
			self::add_order_note( $order_id, $level, $source, $message );
		}
	}

	private static function add_order_note( $order_id, $level, $source, $message ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$prefix = sprintf( '[JNE][%s][%s] ', strtoupper( $level ), strtoupper( $source ) );
		$order->add_order_note( $prefix . $message );
	}

	public static function get_logs( $args = array() ) {
		global $wpdb;
		$table = $wpdb->prefix . 'jne_shipment_logs';

		$defaults = array(
			'order_id' => 0,
			'level'    => '',
			'source'   => '',
			'search'   => '',
			'paged'    => 1,
			'per_page' => 20,
		);
		$args = wp_parse_args( $args, $defaults );

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['order_id'] ) ) {
			$where[]  = 'order_id = %d';
			$params[] = absint( $args['order_id'] );
		}
		if ( ! empty( $args['level'] ) ) {
			$where[]  = 'level = %s';
			$params[] = sanitize_key( $args['level'] );
		}
		if ( ! empty( $args['source'] ) ) {
			$where[]  = 'source = %s';
			$params[] = sanitize_key( $args['source'] );
		}
		if ( ! empty( $args['search'] ) ) {
			$where[]  = 'message LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		}

		$where_sql = implode( ' AND ', $where );
		$per_page  = max( 1, absint( $args['per_page'] ) );
		$offset    = ( max( 1, absint( $args['paged'] ) ) - 1 ) * $per_page;

		$sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		$params[] = $per_page;
		$params[] = $offset;

		$prepared = $wpdb->prepare( $sql, $params ); // phpcs:ignore
		$rows     = $wpdb->get_results( $prepared );

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$count_params = array_slice( $params, 0, count( $params ) - 2 );
		$total = $count_params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $count_params ) ) : $wpdb->get_var( $count_sql ); // phpcs:ignore

		return array(
			'rows'  => $rows,
			'total' => (int) $total,
		);
	}

	public function purge_old_logs() {
		global $wpdb;
		$days = absint( get_option( 'jne_shipment_log_retention_days', 30 ) );
		if ( $days <= 0 ) {
			return;
		}
		$table = $wpdb->prefix . 'jne_shipment_logs';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)", $days ) ); // phpcs:ignore
	}
}
