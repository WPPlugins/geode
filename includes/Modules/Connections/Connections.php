<?php
/**
 * Connections module: site verification tags for search engines and tools, and Plausible Analytics (1.2.0,
 * class Plausible: snippet reader, frontend script, section of the page). Later also consent integration.
 * The page has two sections in one form (verification codes, Plausible Analytics); the generic save handler of
 * Admin stores what the handlers of this module leave in the request.
 *
 * @package Geode
 */

namespace Geode\Modules\Connections;

use Geode\Admin\Admin;
use Geode\Core\Installer;
use Geode\Core\Module;
use Geode\Core\Plugin;
use Geode\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class Connections extends Module {

	const ID = 'connections';

	/**
	 * Verification services: setting key => meta tag name.
	 * Order matches Yoast's "Website connections" page.
	 */
	const SERVICES = array(
		'verify_google'    => 'google-site-verification',
		'verify_bing'      => 'msvalidate.01',
		'verify_baidu'     => 'baidu-site-verification',
		'verify_yandex'    => 'yandex-verification',
		'verify_ahrefs'    => 'ahrefs-site-verification',
		'verify_pinterest' => 'p:domain_verify',
	);

	/**
	 * Yoast option key => GEODE setting key, for the import.
	 * Pinterest is in wpseo_social, the rest in wpseo.
	 */
	const YOAST_MAP = array(
		'googleverify'  => 'verify_google',
		'msverify'      => 'verify_bing',
		'baiduverify'   => 'verify_baidu',
		'yandexverify'  => 'verify_yandex',
		'ahrefsverify'  => 'verify_ahrefs',
	);

	const YOAST_SOCIAL_MAP = array(
		'pinterestverify' => 'verify_pinterest',
	);

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return __( 'Connections', 'geode' );
	}

	public function description(): string {
		return __( 'Verification tags for Google, Bing, Baidu, Yandex, Ahrefs and Pinterest (paste the code or the whole meta tag) and Plausible Analytics.', 'geode' );
	}

	public function register(): void {
		add_action( 'geode/import/yoast/settings', array( __CLASS__, 'import_from_yoast' ), 10, 3 );
		if ( is_admin() ) {
			add_action( 'admin_post_geode_save', array( __CLASS__, 'save_verification' ), 1 );
			add_action( 'admin_post_geode_save', array( Plausible::class, 'save' ), 2 );
			return;
		}
		add_action( 'geode/head', array( __CLASS__, 'head' ), 5 );
		Plausible::register_frontend();
	}

	/* ------------------------------------------------------------------
	 * Frontend
	 * ------------------------------------------------------------------ */

	public static function head(): void {
		if ( ! is_front_page() && ! is_home() ) {
			return;
		}
		foreach ( self::SERVICES as $key => $meta_name ) {
			$code = (string) Settings::get( self::ID, $key, '' );
			if ( '' !== $code ) {
				echo '<meta name="' . esc_attr( $meta_name ) . '" content="' . esc_attr( $code ) . '" />' . "\n";
			}
		}
	}

	/* ------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	public function settings_fields(): array {
		$fields = array(
			array(
				'key'         => 'verify_google',
				'label'       => __( 'Google', 'geode' ),
				'type'        => 'text',
				'default'     => '',
				'description' => __( 'Google Search Console verification code.', 'geode' ),
				'placeholder' => __( 'Verification code or meta tag', 'geode' ),
			),
			array(
				'key'         => 'verify_bing',
				'label'       => __( 'Bing', 'geode' ),
				'type'        => 'text',
				'default'     => '',
				'description' => __( 'Bing Webmaster Tools verification code.', 'geode' ),
				'placeholder' => __( 'Verification code or meta tag', 'geode' ),
			),
			array(
				'key'         => 'verify_baidu',
				'label'       => __( 'Baidu', 'geode' ),
				'type'        => 'text',
				'default'     => '',
				'description' => __( 'Baidu Webmaster Tools verification code.', 'geode' ),
				'placeholder' => __( 'Verification code or meta tag', 'geode' ),
			),
			array(
				'key'         => 'verify_yandex',
				'label'       => __( 'Yandex', 'geode' ),
				'type'        => 'text',
				'default'     => '',
				'description' => __( 'Yandex Webmaster verification code.', 'geode' ),
				'placeholder' => __( 'Verification code or meta tag', 'geode' ),
			),
			array(
				'key'         => 'verify_ahrefs',
				'label'       => __( 'Ahrefs', 'geode' ),
				'type'        => 'text',
				'default'     => '',
				'description' => __( 'Ahrefs site verification code.', 'geode' ),
				'placeholder' => __( 'Verification code or meta tag', 'geode' ),
			),
			array(
				'key'         => 'verify_pinterest',
				'label'       => __( 'Pinterest', 'geode' ),
				'type'        => 'text',
				'default'     => '',
				'description' => __( 'Pinterest domain verification code.', 'geode' ),
				'placeholder' => __( 'Verification code or meta tag', 'geode' ),
			),
		);
		return array_merge( $fields, Plausible::settings_fields() );
	}

	/* ------------------------------------------------------------------
	 * Admin page: verification codes and Plausible Analytics in one form
	 * ------------------------------------------------------------------ */

	public function render_admin_page(): bool {
		if ( ! current_user_can( Installer::CAP_MANAGE ) ) {
			return true;
		}
		$fields = array();
		foreach ( $this->settings_fields() as $field ) {
			$fields[ $field['key'] ] = $field;
		}
		// The domain row is shown for the older Plausible script only (assets/admin.js: data-geode-switch, data-geode-show).
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-geode-switch="geode-' . esc_attr( self::ID ) . '-plausible_generation">';
		wp_nonce_field( 'geode_save' );
		echo '<input type="hidden" name="action" value="geode_save" /><input type="hidden" name="geode_page" value="' . esc_attr( self::ID ) . '" />';
		echo '<h2 id="geode-verification">' . esc_html__( 'Verification codes', 'geode' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		Admin::render_field_rows( self::ID, array_intersect_key( $fields, self::SERVICES ) );
		echo '</tbody></table>';
		Plausible::render_section( $fields );
		submit_button();
		echo '</form>';
		return true;
	}

	/* ------------------------------------------------------------------
	 * Admin: custom save handler (before the generic one)
	 * ------------------------------------------------------------------ */

	/**
	 * Intercept the verification fields before the generic handler, sanitize them with
	 * sanitize_code() and remove them from the request so the generic handler skips them.
	 */
	public static function save_verification(): void {
		// Same capability and nonce as the generic handler, checked before anything of the request is read.
		if ( ! current_user_can( Installer::CAP_MANAGE ) ) {
			return;
		}
		check_admin_referer( 'geode_save' );
		if ( ! isset( $_POST['geode_page'] ) || self::ID !== sanitize_key( wp_unslash( $_POST['geode_page'] ) ) ) {
			return;
		}
		if ( ! isset( $_POST['geode_settings'] ) || ! is_array( $_POST['geode_settings'] ) ) {
			return;
		}
		foreach ( array_keys( self::SERVICES ) as $key ) {
			if ( ! isset( $_POST['geode_settings'][ $key ] ) ) {
				continue;
			}
			$code = self::sanitize_code( wp_unslash( $_POST['geode_settings'][ $key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_code() keeps only [A-Za-z0-9_-]; sanitize_text_field() would strip a pasted meta tag.
			\Geode\Core\Store::set_setting( self::ID, $key, $code, 'ui' );
			unset( $_POST['geode_settings'][ $key ] );
		}
	}

	/* ------------------------------------------------------------------
	 * Sanitization: accept the full meta tag or just the code
	 * ------------------------------------------------------------------ */

	/**
	 * Extract the verification code from a pasted meta tag or a bare code string.
	 * Matches Yoast's behaviour: if the input contains content="…", the value is
	 * extracted; otherwise it is used as-is after stripping non-code characters.
	 *
	 * @param string $value Raw input from the settings form or import.
	 * @return string The bare verification code, or empty.
	 */
	public static function sanitize_code( string $value ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '/content=([\'"]?)([^\'" >]+)\1/i', $value, $match ) ) {
			$value = $match[2];
		}
		$value = preg_replace( '/[^A-Za-z0-9_-]/', '', $value );
		return null === $value ? '' : $value;
	}

	/* ------------------------------------------------------------------
	 * Yoast import helper (called from Yoast\Importer via hook)
	 * ------------------------------------------------------------------ */

	/**
	 * Import verification codes from Yoast options.
	 *
	 * Hook callback: no strict parameter types, because get_option() returns false for a
	 * missing option and a fatal TypeError here would break every admin page.
	 *
	 * @param mixed $wpseo_titles Option wpseo_titles (not used for verification).
	 * @param mixed $wpseo        Option wpseo (Google, Bing, Baidu, Yandex, Ahrefs).
	 * @param mixed $wpseo_social Option wpseo_social (Pinterest).
	 */
	public static function import_from_yoast( $wpseo_titles = array(), $wpseo = array(), $wpseo_social = array() ): void {
		if ( ! Plugin::instance()->is_active( self::ID ) ) {
			return;
		}
		$wpseo        = is_array( $wpseo ) ? $wpseo : array();
		$wpseo_social = is_array( $wpseo_social ) ? $wpseo_social : array();
		foreach ( self::YOAST_MAP as $yoast_key => $geode_key ) {
			self::maybe_import( $wpseo, $yoast_key, $geode_key );
		}
		foreach ( self::YOAST_SOCIAL_MAP as $yoast_key => $geode_key ) {
			self::maybe_import( $wpseo_social, $yoast_key, $geode_key );
		}
	}

	private static function maybe_import( array $source, string $source_key, string $geode_key ): void {
		if ( empty( $source[ $source_key ] ) || ! is_string( $source[ $source_key ] ) ) {
			return;
		}
		$existing = (string) Settings::get( self::ID, $geode_key, '' );
		if ( '' !== $existing ) {
			return;
		}
		$code = self::sanitize_code( $source[ $source_key ] );
		if ( '' !== $code ) {
			\Geode\Core\Store::set_setting( self::ID, $geode_key, $code, 'import' );
		}
	}
}
