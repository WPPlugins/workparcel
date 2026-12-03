<?php
namespace Workparcel;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * A small, dismissible request for a WordPress.org review.
 *
 * Shown only on Workparcel admin screens, only to users who can manage settings, and only after the plugin
 * has actually been used (10+ shipments, or 7+ days with at least one shipment). "Maybe later" snoozes it
 * for 14 days; "No thanks" and "Leave a review" both hide it permanently.
 */
class ReviewNotice {
	const OPTION     = 'workparcel_review';
	const REVIEW_URL = 'https://wordpress.org/support/plugin/workparcel/reviews/#new-post';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'record_first_seen' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_render' ) );
		add_action( 'admin_post_workparcel_review_action', array( __CLASS__, 'handle_action' ) );
	}

	private static function state() {
		$state = get_option( self::OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/** Remember when the plugin was first seen so existing sites are not asked the moment they update. */
	public static function record_first_seen() {
		$state = self::state();
		if ( empty( $state['first_seen'] ) ) {
			$state['first_seen'] = time();
			update_option( self::OPTION, $state, false );
		}
	}

	private static function shipment_count() {
		global $wpdb;
		$table = $wpdb->prefix . 'workparcel_shipments';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" );
	}

	private static function should_show() {
		if ( ! current_user_can( 'workparcel_manage_settings' ) ) return false;

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'workparcel' ) ) return false;
		if ( false !== strpos( (string) $screen->id, 'workparcel-invoice' ) ) return false;

		$state = self::state();
		if ( ! empty( $state['done'] ) ) return false;
		if ( ! empty( $state['snooze_until'] ) && time() < (int) $state['snooze_until'] ) return false;

		$age   = time() - (int) ( isset( $state['first_seen'] ) ? $state['first_seen'] : time() );
		$count = self::shipment_count();

		return $count >= 10 || ( $count >= 1 && $age >= 7 * DAY_IN_SECONDS );
	}

	private static function action_url( $type ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'workparcel_review_action',
					'type'   => $type,
				),
				admin_url( 'admin-post.php' )
			),
			'workparcel_review_action'
		);
	}

	public static function maybe_render() {
		if ( ! self::should_show() ) return;
		?>
		<div class="notice notice-info">
			<p>
				<strong><?php esc_html_e( 'Enjoying Workparcel?', 'workparcel' ); ?></strong>
				<?php esc_html_e( 'A quick review on WordPress.org helps other courier and delivery businesses find it. It takes about a minute.', 'workparcel' ); ?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( self::action_url( 'review' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'workparcel' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::action_url( 'later' ) ); ?>"><?php esc_html_e( 'Maybe later', 'workparcel' ); ?></a>
				<a class="button-link" href="<?php echo esc_url( self::action_url( 'done' ) ); ?>"><?php esc_html_e( 'No thanks', 'workparcel' ); ?></a>
			</p>
		</div>
		<?php
	}

	public static function handle_action() {
		if ( ! current_user_can( 'workparcel_manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'workparcel' ) );
		}
		check_admin_referer( 'workparcel_review_action' );

		$type  = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$state = self::state();

		if ( 'later' === $type ) {
			$state['snooze_until'] = time() + 14 * DAY_IN_SECONDS;
		} else {
			$state['done'] = 1;
		}
		update_option( self::OPTION, $state, false );

		if ( 'review' === $type ) {
			// Fixed, hard-coded destination.
			wp_redirect( self::REVIEW_URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit;
		}

		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=workparcel' ) );
		exit;
	}
}
