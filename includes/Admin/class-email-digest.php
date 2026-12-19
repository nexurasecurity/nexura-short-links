<?php
/**
 * Email Digest Class
 * Schedules and sends a periodic click-summary email to administrators.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Nexura_Short_Links_Email_Digest {
	/**
	 * Cron hook name.
	 */
	const CRON_HOOK = 'nexura_email_digest_cron';
	/**
	 * Constructor — wire up all hooks.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'schedule_cron' ) );
		add_action( self::CRON_HOOK, array( $this, 'send_digest' ) );
		// Re-schedule whenever settings are saved.
		add_action( 'update_option_nexura_settings', array( $this, 'reschedule_on_save' ), 10, 2 );
		// Register custom cron intervals.
		add_filter( 'cron_schedules', array( $this, 'add_cron_intervals' ) );
	}
	/**
	 * Register weekly/monthly cron intervals if not present.
	 * Labels are not translated because this filter can run before `init`.
	 *
	 * @param array $schedules Existing WP cron schedules.
	 * @return array
	 */
	public function add_cron_intervals( $schedules ) {
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => 'Once Weekly',
			);
		}
		if ( ! isset( $schedules['monthly'] ) ) {
			$schedules['monthly'] = array(
				'interval' => 30 * DAY_IN_SECONDS,
				'display'  => 'Once Monthly',
			);
		}
		return $schedules;
	}
	/**
	 * Schedule the cron event based on current settings.
	 * Called on every `init` — only acts when the scheduled event is missing.
	 */
	public function schedule_cron() {
		$options = get_option( 'nexura_settings', array() );
		if ( empty( $options['enable_email_digest'] ) ) {
			$this->clear_cron();
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			$this->register_cron( $options );
		}
	}
	/**
	 * Re-schedule (or cancel) whenever the nexura_settings option is updated.
	 *
	 * @param mixed $old_value Previous option value.
	 * @param mixed $new_value New option value.
	 */
	public function reschedule_on_save( $old_value, $new_value ) {
		$this->clear_cron();
		if ( ! empty( $new_value['enable_email_digest'] ) ) {
			$this->register_cron( $new_value );
		}
	}
	/**
	 * Register a new cron event with the correct recurrence and first-run time.
	 *
	 * @param array $options Plugin settings array.
	 */
	private function register_cron( $options ) {
		$recurrence = isset( $options['digest_frequency'] ) ? $options['digest_frequency'] : 'daily';
		$valid       = array( 'daily', 'weekly', 'monthly' );
		if ( ! in_array( $recurrence, $valid, true ) ) {
			$recurrence = 'daily';
		}
		// Calculate the first-run timestamp based on digest_time setting.
		$first_run = $this->calculate_first_run( $options );
		wp_schedule_event( $first_run, $recurrence, self::CRON_HOOK );
	}
	/**
	 * Calculate the Unix timestamp for the first run of the cron.
	 * Uses the site timezone and the user-configured time-of-day.
	 *
	 * @param array $options Plugin settings array.
	 * @return int Unix timestamp.
	 */
	private function calculate_first_run( $options ) {
		$time_str = isset( $options['digest_time'] ) ? $options['digest_time'] : '14:00';
		// Validate HH:MM format.
		if ( ! preg_match( '/^\d{2}:\d{2}$/', $time_str ) ) {
			$time_str = '14:00';
		}
		list( $hour, $minute ) = array_map( 'intval', explode( ':', $time_str ) );
		$timezone = wp_timezone();
		$now      = new DateTime( 'now', $timezone );
		$run      = new DateTime( 'now', $timezone );
		$run->setTime( $hour, $minute, 0 );
		// If the configured time has already passed today, schedule for tomorrow.
		if ( $run <= $now ) {
			$run->modify( '+1 day' );
		}
		return $run->getTimestamp();
	}
	/**
	 * Remove any scheduled cron event.
	 */
	private function clear_cron() {
		if ( wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}
	/**
	 * Build and send the digest email. Called by the cron hook.
	 */
	public function send_digest() {
		$options = get_option( 'nexura_settings', array() );
		if ( empty( $options['enable_email_digest'] ) ) {
			return;
		}
		$frequency = isset( $options['digest_frequency'] ) ? $options['digest_frequency'] : 'daily';
		// Determine the lookback period.
		$interval_map = array(
			'daily'   => '-1 day',
			'weekly'  => '-7 days',
			'monthly' => '-30 days',
		);
		$lookback = isset( $interval_map[ $frequency ] ) ? $interval_map[ $frequency ] : '-1 day';
		$stats    = $this->get_stats( $lookback );
		if ( empty( $stats['total_clicks'] ) ) {
			// Nothing to report — skip sending.
			return;
		}
		// Build recipient list.
		$recipients_raw = isset( $options['digest_recipients'] ) ? trim( $options['digest_recipients'] ) : '';
		if ( empty( $recipients_raw ) ) {
			$recipients = array( get_option( 'admin_email' ) );
		} else {
			$recipients = array_filter( array_map( 'sanitize_email', preg_split( '/[\r\n,]+/', $recipients_raw ) ) );
		}
		if ( empty( $recipients ) ) {
			return;
		}
		$period_label = array(
			'daily'   => __( 'Last 24 Hours', 'nexura-short-links' ),
			'weekly'  => __( 'Last 7 Days', 'nexura-short-links' ),
			'monthly' => __( 'Last 30 Days', 'nexura-short-links' ),
		);
		$label   = isset( $period_label[ $frequency ] ) ? $period_label[ $frequency ] : __( 'Recent', 'nexura-short-links' );
		$subject = sprintf(
			/* translators: 1: site name, 2: period label */
			__( '[%1$s] Link Analytics Digest — %2$s', 'nexura-short-links' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			$label
		);
		$body    = $this->build_email_body( $stats, $label );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		foreach ( $recipients as $to ) {
			wp_mail( $to, $subject, $body, $headers );
		}
		// Store last-sent timestamp.
		update_option( 'nexura_digest_last_sent', current_time( 'mysql' ) );
	}
	/**
	 * Query the database for click statistics over the given lookback period.
	 *
	 * @param string $lookback A strtotime-compatible relative string e.g. '-1 day'.
	 * @return array
	 */
	private function get_stats( $lookback ) {
		global $wpdb;
		// Clicks are stored in UTC.
		$since = gmdate( 'Y-m-d H:i:s', strtotime( $lookback ) );
		// Total clicks.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total_clicks = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}nexura_clicks WHERE created_at >= %s",
				$since
			)
		);
		// Unique clicks (distinct IPs, excluding anonymous).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$unique_clicks = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT ip_address, link_id) FROM {$wpdb->prefix}nexura_clicks WHERE created_at >= %s AND ip_address != 'Anonymous'",
				$since
			)
		);
		// Top 5 links.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$top_links = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.slug, l.custom_domain, l.title, l.target_url, COUNT(c.id) AS click_count
				FROM {$wpdb->prefix}nexura_clicks c
				INNER JOIN {$wpdb->prefix}nexura_links l ON c.link_id = l.id
				WHERE c.created_at >= %s
				GROUP BY c.link_id
				ORDER BY click_count DESC
				LIMIT 5",
				$since
			)
		);
		// Top 5 referrers.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$top_referrers = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT referrer, COUNT(*) AS cnt
				FROM {$wpdb->prefix}nexura_clicks
				WHERE created_at >= %s AND referrer != '' AND referrer != 'Anonymous'
				GROUP BY referrer
				ORDER BY cnt DESC
				LIMIT 5",
				$since
			)
		);
		// Top devices.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$devices = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT device, COUNT(*) AS cnt
				FROM {$wpdb->prefix}nexura_clicks
				WHERE created_at >= %s
				GROUP BY device
				ORDER BY cnt DESC",
				$since
			)
		);
		return compact( 'total_clicks', 'unique_clicks', 'top_links', 'top_referrers', 'devices' );
	}
	/**
	 * Build the HTML email body.
	 *
	 * @param array  $stats Associative array of statistics.
	 * @param string $label Human-readable period label.
	 * @return string HTML string.
	 */
	private function build_email_body( $stats, $label ) {
		$site_name = get_bloginfo( 'name' );
		$site_url  = home_url();
		$admin_url = admin_url( 'admin.php?page=nexura-short-links-dashboard' );
		ob_start();
		?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo esc_html( $site_name ); ?> — Link Analytics Digest</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:40px 0;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;">
	<!-- Header -->
	<tr>
		<td style="background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);border-radius:14px 14px 0 0;padding:36px 40px;text-align:center;">
			<h1 style="margin:0;color:#fff;font-size:22px;font-weight:700;"><?php echo esc_html( $site_name ); ?></h1>
			<p style="margin:8px 0 0;color:#94a3b8;font-size:14px;"><?php esc_html_e( 'Link Analytics Digest', 'nexura-short-links' ); ?> &mdash; <?php echo esc_html( $label ); ?></p>
		</td>
	</tr>
	<!-- Stats Row -->
	<tr>
		<td style="background:#fff;padding:32px 40px;">
			<table width="100%" cellpadding="0" cellspacing="0">
				<tr>
					<td style="width:50%;padding:0 10px 0 0;">
						<div style="background:#eff6ff;border-radius:12px;padding:24px;text-align:center;">
							<div style="font-size:36px;font-weight:800;color:#3b82f6;"><?php echo (int) $stats['total_clicks']; ?></div>
							<div style="font-size:13px;color:#64748b;margin-top:4px;font-weight:500;"><?php esc_html_e( 'Total Clicks', 'nexura-short-links' ); ?></div>
						</div>
					</td>
					<td style="width:50%;padding:0 0 0 10px;">
						<div style="background:#f0fdf4;border-radius:12px;padding:24px;text-align:center;">
							<div style="font-size:36px;font-weight:800;color:#22c55e;"><?php echo (int) $stats['unique_clicks']; ?></div>
							<div style="font-size:13px;color:#64748b;margin-top:4px;font-weight:500;"><?php esc_html_e( 'Unique Clicks', 'nexura-short-links' ); ?></div>
						</div>
					</td>
				</tr>
			</table>

			<!-- Top Links -->
			<?php if ( ! empty( $stats['top_links'] ) ) : ?>
			<h3 style="font-size:15px;color:#1e293b;margin:30px 0 14px;border-bottom:1px solid #e2e8f0;padding-bottom:10px;"><?php esc_html_e( 'Top Links', 'nexura-short-links' ); ?></h3>
			<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
				<tr style="background:#f8fafc;">
					<th style="text-align:left;padding:8px 10px;font-size:12px;color:#94a3b8;font-weight:600;border-bottom:1px solid #e2e8f0;"><?php esc_html_e( 'Link', 'nexura-short-links' ); ?></th>
					<th style="text-align:right;padding:8px 10px;font-size:12px;color:#94a3b8;font-weight:600;border-bottom:1px solid #e2e8f0;"><?php esc_html_e( 'Clicks', 'nexura-short-links' ); ?></th>
				</tr>
				<?php foreach ( $stats['top_links'] as $link ) : ?>
				<tr>
					<td style="padding:10px;border-bottom:1px solid #f1f5f9;font-size:13px;color:#334155;">
						<strong><?php echo esc_html( $link->title ? $link->title : rawurldecode( $link->slug ) ); ?></strong><br>
						<span style="color:#94a3b8;font-size:11px;"><?php echo esc_html( rawurldecode( Nexura_Short_Links_Helpers::get_short_url( $link->slug, $link->custom_domain ) ) ); ?></span>
					</td>
					<td style="padding:10px;border-bottom:1px solid #f1f5f9;font-size:14px;font-weight:700;color:#3b82f6;text-align:right;"><?php echo (int) $link->click_count; ?></td>
				</tr>
				<?php endforeach; ?>
			</table>
			<?php endif; ?>

			<!-- Top Referrers -->
			<?php if ( ! empty( $stats['top_referrers'] ) ) : ?>
			<h3 style="font-size:15px;color:#1e293b;margin:30px 0 14px;border-bottom:1px solid #e2e8f0;padding-bottom:10px;"><?php esc_html_e( 'Top Referrers', 'nexura-short-links' ); ?></h3>
			<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
				<?php foreach ( $stats['top_referrers'] as $ref ) : ?>
				<tr>
					<td style="padding:8px 10px;border-bottom:1px solid #f1f5f9;font-size:13px;color:#334155;"><?php echo esc_html( $ref->referrer ? $ref->referrer : __( 'Direct', 'nexura-short-links' ) ); ?></td>
					<td style="padding:8px 10px;border-bottom:1px solid #f1f5f9;font-size:13px;font-weight:600;color:#64748b;text-align:right;"><?php echo (int) $ref->cnt; ?></td>
				</tr>
				<?php endforeach; ?>
			</table>
			<?php endif; ?>

			<!-- Devices -->
			<?php if ( ! empty( $stats['devices'] ) ) : ?>
			<h3 style="font-size:15px;color:#1e293b;margin:30px 0 14px;border-bottom:1px solid #e2e8f0;padding-bottom:10px;"><?php esc_html_e( 'Devices', 'nexura-short-links' ); ?></h3>
			<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
				<?php foreach ( $stats['devices'] as $d ) : ?>
				<tr>
					<td style="padding:8px 10px;border-bottom:1px solid #f1f5f9;font-size:13px;color:#334155;"><?php echo esc_html( $d->device ); ?></td>
					<td style="padding:8px 10px;border-bottom:1px solid #f1f5f9;font-size:13px;font-weight:600;color:#64748b;text-align:right;"><?php echo (int) $d->cnt; ?></td>
				</tr>
				<?php endforeach; ?>
			</table>
			<?php endif; ?>

			<!-- CTA -->
			<div style="text-align:center;margin-top:36px;">
				<a href="<?php echo esc_url( $admin_url ); ?>" style="display:inline-block;background:linear-gradient(90deg,#5b5cff 0%,#7c3aed 100%);color:#fff;text-decoration:none;padding:13px 32px;border-radius:8px;font-size:14px;font-weight:600;"><?php esc_html_e( 'View Full Dashboard', 'nexura-short-links' ); ?></a>
			</div>
		</td>
	</tr>
	<!-- Footer -->
	<tr>
		<td style="background:#f8fafc;border-radius:0 0 14px 14px;padding:20px 40px;text-align:center;border-top:1px solid #e2e8f0;">
			<p style="margin:0;font-size:12px;color:#94a3b8;">
				<?php
				printf(
					/* translators: 1: site name, 2: site URL */
					esc_html__( 'Sent by Nexura Short Links on %1$s (%2$s)', 'nexura-short-links' ),
					esc_html( $site_name ),
					'<a href="' . esc_url( $site_url ) . '" style="color:#94a3b8;">' . esc_html( $site_url ) . '</a>'
				);
				?>
				<br>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=nexura-short-links-settings&tab=reports' ) ); ?>" style="color:#94a3b8;font-size:11px;"><?php esc_html_e( 'Manage digest settings', 'nexura-short-links' ); ?></a>
			</p>
		</td>
	</tr>
</table>
</td></tr>
</table>
</body>
</html>
		<?php
		return ob_get_clean();
	}
}
new Nexura_Short_Links_Email_Digest();
