<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages custom tables holding JNE reference data: branches, origins (tariff
 * origin codes) and destinations (tariff destination codes by
 * province/city/district/subdistrict/zip). Data is bundled with the plugin
 * (data/*.csv.gz, sourced from JNE's own branch/origin/destination lists) and
 * auto-imported on activation or whenever the bundled data version changes,
 * so destination/origin/branch fields across the plugin can be looked up
 * instead of typed freely.
 */
class JNE_Shipment_Region_Data {

	// Bump this when data/*.csv.gz files are updated, to trigger re-import.
	const DATA_VERSION = '2026-08-27.1';

	public static function table_branches() {
		global $wpdb;
		return $wpdb->prefix . 'jne_branches';
	}

	public static function table_origins() {
		global $wpdb;
		return $wpdb->prefix . 'jne_origins';
	}

	public static function table_destinations() {
		global $wpdb;
		return $wpdb->prefix . 'jne_destinations';
	}

	public static function create_tables() {
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$branches = self::table_branches();
		$origins  = self::table_origins();
		$dest     = self::table_destinations();

		dbDelta(
			"CREATE TABLE {$branches} (
				code VARCHAR(20) NOT NULL,
				name VARCHAR(150) NOT NULL,
				PRIMARY KEY  (code),
				KEY name (name)
			) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$origins} (
				code VARCHAR(30) NOT NULL,
				name VARCHAR(150) NOT NULL,
				PRIMARY KEY  (code),
				KEY name (name)
			) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$dest} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				country VARCHAR(50) NULL,
				province VARCHAR(100) NULL,
				city VARCHAR(100) NULL,
				district VARCHAR(100) NULL,
				subdistrict VARCHAR(100) NULL,
				zip_code VARCHAR(10) NULL,
				tariff_code VARCHAR(30) NOT NULL,
				PRIMARY KEY  (id),
				KEY tariff_code (tariff_code),
				KEY city (city),
				KEY district (district),
				KEY subdistrict (subdistrict),
				KEY zip_code (zip_code)
			) {$charset_collate};"
		);
	}

	/**
	 * Import bundled CSV.GZ data if not yet imported at the current DATA_VERSION.
	 * Safe to call multiple times (idempotent: truncates before re-import).
	 */
	public static function maybe_import( $force = false ) {
		$imported_version = get_option( 'jne_shipment_region_data_version', '' );

		if ( ! $force && $imported_version === self::DATA_VERSION ) {
			return false;
		}

		self::import_branches();
		self::import_origins();
		self::import_destinations();

		update_option( 'jne_shipment_region_data_version', self::DATA_VERSION );

		JNE_Shipment_Logger::log( 'minimal', 'general', 'Data wilayah JNE (branch/origin/destination) berhasil diimpor/diperbarui.' );

		return true;
	}

	private static function import_branches() {
		self::import_simple_csv(
			JNE_SHIPMENT_PATH . 'data/branch.csv.gz',
			self::table_branches(),
			array( 'code', 'name' )
		);
	}

	private static function import_origins() {
		self::import_simple_csv(
			JNE_SHIPMENT_PATH . 'data/origin.csv.gz',
			self::table_origins(),
			array( 'code', 'name' )
		);
	}

	private static function import_destinations() {
		global $wpdb;
		$table = self::table_destinations();
		$path  = JNE_SHIPMENT_PATH . 'data/destination.csv.gz';

		if ( ! file_exists( $path ) ) {
			return;
		}

		$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore

		$handle = fopen( 'compress.zlib://' . $path, 'r' ); // phpcs:ignore
		if ( ! $handle ) {
			return;
		}

		$header = fgetcsv( $handle ); // skip header row.
		unset( $header );

		$cols       = array( 'country', 'province', 'city', 'district', 'subdistrict', 'zip_code', 'tariff_code' );
		$batch      = array();
		$batch_size = 500;

		while ( false !== ( $row = fgetcsv( $handle ) ) ) { // phpcs:ignore
			if ( count( $row ) < 7 ) {
				continue;
			}
			$batch[] = $row;

			if ( count( $batch ) >= $batch_size ) {
				self::flush_destination_batch( $table, $cols, $batch );
				$batch = array();
			}
		}
		if ( ! empty( $batch ) ) {
			self::flush_destination_batch( $table, $cols, $batch );
		}

		fclose( $handle ); // phpcs:ignore
	}

	private static function flush_destination_batch( $table, $cols, $batch ) {
		global $wpdb;

		$placeholders = array();
		$values       = array();

		foreach ( $batch as $row ) {
			$placeholders[] = '(%s,%s,%s,%s,%s,%s,%s)';
			foreach ( $row as $v ) {
				$values[] = $v;
			}
		}

		$col_list = implode( ',', $cols );
		$sql      = "INSERT INTO {$table} ({$col_list}) VALUES " . implode( ',', $placeholders );

		$wpdb->query( $wpdb->prepare( $sql, $values ) ); // phpcs:ignore
	}

	private static function import_simple_csv( $path, $table, $cols ) {
		global $wpdb;

		if ( ! file_exists( $path ) ) {
			return;
		}

		$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore

		$handle = fopen( 'compress.zlib://' . $path, 'r' ); // phpcs:ignore
		if ( ! $handle ) {
			return;
		}

		fgetcsv( $handle ); // skip header.

		$batch      = array();
		$batch_size = 500;

		while ( false !== ( $row = fgetcsv( $handle ) ) ) { // phpcs:ignore
			if ( count( $row ) < 2 ) {
				continue;
			}
			$batch[] = array( $row[0], $row[1] );

			if ( count( $batch ) >= $batch_size ) {
				self::flush_simple_batch( $table, $cols, $batch );
				$batch = array();
			}
		}
		if ( ! empty( $batch ) ) {
			self::flush_simple_batch( $table, $cols, $batch );
		}

		fclose( $handle ); // phpcs:ignore
	}

	private static function flush_simple_batch( $table, $cols, $batch ) {
		global $wpdb;

		$placeholders = array();
		$values       = array();

		foreach ( $batch as $row ) {
			$placeholders[] = '(%s,%s)';
			$values[]        = $row[0];
			$values[]        = $row[1];
		}

		$col_list = implode( ',', $cols );
		$sql      = "INSERT IGNORE INTO {$table} ({$col_list}) VALUES " . implode( ',', $placeholders );

		$wpdb->query( $wpdb->prepare( $sql, $values ) ); // phpcs:ignore
	}

	/* ------------------------------------------------------------------ */
	/* Search / lookup helpers, used by autocomplete AJAX + validation.    */
	/* ------------------------------------------------------------------ */

	public static function search_branches( $term, $limit = 20 ) {
		global $wpdb;
		$table = self::table_branches();
		$like  = '%' . $wpdb->esc_like( $term ) . '%';

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT code, name FROM {$table} WHERE code LIKE %s OR name LIKE %s ORDER BY name ASC LIMIT %d", // phpcs:ignore
				$like,
				$like,
				$limit
			)
		);

		return array_map(
			function ( $r ) {
				return array(
					'code'  => $r->code,
					'label' => $r->code . ' - ' . $r->name,
				);
			},
			$rows
		);
	}

	public static function search_origins( $term, $limit = 20 ) {
		global $wpdb;
		$table = self::table_origins();
		$like  = '%' . $wpdb->esc_like( $term ) . '%';

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT code, name FROM {$table} WHERE code LIKE %s OR name LIKE %s ORDER BY name ASC LIMIT %d", // phpcs:ignore
				$like,
				$like,
				$limit
			)
		);

		return array_map(
			function ( $r ) {
				return array(
					'code'  => $r->code,
					'label' => $r->code . ' - ' . $r->name,
				);
			},
			$rows
		);
	}

	public static function search_destinations( $term, $limit = 20 ) {
		global $wpdb;
		$table = self::table_destinations();
		$like  = '%' . $wpdb->esc_like( $term ) . '%';

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tariff_code, province, city, district, subdistrict, zip_code
				 FROM {$table}
				 WHERE tariff_code LIKE %s OR city LIKE %s OR district LIKE %s OR subdistrict LIKE %s OR zip_code LIKE %s
				 ORDER BY city ASC LIMIT %d", // phpcs:ignore
				$like,
				$like,
				$like,
				$like,
				$like,
				$limit
			)
		);

		return array_map(
			function ( $r ) {
				$label = sprintf(
					'%s - %s, %s, %s, %s (%s)',
					$r->tariff_code,
					$r->subdistrict,
					$r->district,
					$r->city,
					$r->province,
					$r->zip_code
				);
				return array(
					'code'  => $r->tariff_code,
					'label' => $label,
				);
			},
			$rows
		);
	}

	public static function get_label( $type, $code ) {
		if ( empty( $code ) ) {
			return '';
		}
		global $wpdb;

		switch ( $type ) {
			case 'branch':
				$table = self::table_branches();
				$row   = $wpdb->get_row( $wpdb->prepare( "SELECT code, name FROM {$table} WHERE code = %s", $code ) ); // phpcs:ignore
				return $row ? $row->code . ' - ' . $row->name : $code;

			case 'origin':
				$table = self::table_origins();
				$row   = $wpdb->get_row( $wpdb->prepare( "SELECT code, name FROM {$table} WHERE code = %s", $code ) ); // phpcs:ignore
				return $row ? $row->code . ' - ' . $row->name : $code;

			case 'destination':
				$table = self::table_destinations();
				$row   = $wpdb->get_row( $wpdb->prepare( "SELECT tariff_code, province, city, district, subdistrict, zip_code FROM {$table} WHERE tariff_code = %s LIMIT 1", $code ) ); // phpcs:ignore
				if ( ! $row ) {
					return $code;
				}
				return sprintf( '%s - %s, %s, %s, %s (%s)', $row->tariff_code, $row->subdistrict, $row->district, $row->city, $row->province, $row->zip_code );
		}

		return $code;
	}

	public static function counts() {
		global $wpdb;
		return array(
			'branches'     => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table_branches() ),
			'origins'      => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table_origins() ),
			'destinations' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table_destinations() ),
		);
	}

	/**
	 * Resolve destination tariff_code candidates from a customer/order address
	 * (province, city, postcode). Matching is tiered, from most to least
	 * specific, since JNE data granularity is subdistrict-level while WC
	 * checkout only collects province/city/postcode:
	 *
	 *   1. province + city + zip_code (exact zip)
	 *   2. city + zip_code
	 *   3. zip_code only
	 *   4. province + city (no zip; capped, used as last resort)
	 *
	 * Stops at the first tier that returns results. Returns an array of
	 * candidates (each: tariff_code, label, city, district, subdistrict,
	 * zip_code) plus 'resolved' = true when exactly one distinct tariff_code
	 * was found (safe to auto-apply); otherwise the caller should let the
	 * customer/admin pick from the candidates.
	 */
	public static function resolve_candidates( $province, $city, $postcode, $limit = 50 ) {
		global $wpdb;
		$table = self::table_destinations();

		$province = trim( (string) $province );
		$city     = trim( (string) $city );
		$postcode = trim( (string) $postcode );

		$tiers = array();

		if ( $province && $city && $postcode ) {
			$tiers[] = array(
				'sql'    => "SELECT tariff_code, province, city, district, subdistrict, zip_code FROM {$table}
							 WHERE province LIKE %s AND city LIKE %s AND zip_code = %s LIMIT %d",
				'params' => array( '%' . $wpdb->esc_like( $province ) . '%', '%' . $wpdb->esc_like( $city ) . '%', $postcode, $limit ),
			);
		}
		if ( $city && $postcode ) {
			$tiers[] = array(
				'sql'    => "SELECT tariff_code, province, city, district, subdistrict, zip_code FROM {$table}
							 WHERE city LIKE %s AND zip_code = %s LIMIT %d",
				'params' => array( '%' . $wpdb->esc_like( $city ) . '%', $postcode, $limit ),
			);
		}
		if ( $postcode ) {
			$tiers[] = array(
				'sql'    => "SELECT tariff_code, province, city, district, subdistrict, zip_code FROM {$table}
							 WHERE zip_code = %s LIMIT %d",
				'params' => array( $postcode, $limit ),
			);
		}
		if ( $province && $city ) {
			$tiers[] = array(
				'sql'    => "SELECT tariff_code, province, city, district, subdistrict, zip_code FROM {$table}
							 WHERE province LIKE %s AND city LIKE %s LIMIT %d",
				'params' => array( '%' . $wpdb->esc_like( $province ) . '%', '%' . $wpdb->esc_like( $city ) . '%', $limit ),
			);
		}

		$rows = array();
		foreach ( $tiers as $tier ) {
			$rows = $wpdb->get_results( $wpdb->prepare( $tier['sql'], $tier['params'] ) ); // phpcs:ignore
			if ( ! empty( $rows ) ) {
				break;
			}
		}

		if ( empty( $rows ) ) {
			return array(
				'resolved'   => false,
				'candidates' => array(),
			);
		}

		$distinct_codes = array_unique( wp_list_pluck( $rows, 'tariff_code' ) );

		$candidates = array_map(
			function ( $r ) {
				return array(
					'tariff_code' => $r->tariff_code,
					'city'        => $r->city,
					'district'    => $r->district,
					'subdistrict' => $r->subdistrict,
					'zip_code'    => $r->zip_code,
					'label'       => sprintf( '%s - %s, %s, %s (%s)', $r->tariff_code, $r->subdistrict, $r->district, $r->city, $r->zip_code ),
				);
			},
			$rows
		);

		return array(
			'resolved'    => 1 === count( $distinct_codes ),
			'tariff_code' => 1 === count( $distinct_codes ) ? $distinct_codes[0] : '',
			'candidates'  => $candidates,
		);
	}
}
