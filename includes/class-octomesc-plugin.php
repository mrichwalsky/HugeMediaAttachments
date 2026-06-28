<?php

declare(strict_types=1);

namespace GasMark8\OctoSizeMediaScanner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OctoMescPlugin {
	private const PAGE_SLUG = 'octosize-media-scanner';
	private const RESCAN_ACTION = 'octomesc_rescan_now';
	private const RESCAN_NONCE = 'octomesc_rescan_nonce';
	private const SETTINGS_ACTION = 'octomesc_save_settings';
	private const SETTINGS_NONCE = 'octomesc_settings_nonce';
	private const SETTINGS_OPTION = 'octomesc_settings';
	private const CRON_HOOK = 'octomesc_nightly_scan';
	private const PER_PAGE = 50;

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'register_menu' ) );
		add_action( self::CRON_HOOK, array( self::class, 'run_nightly_scan' ) );

		add_action( 'add_attachment', array( self::class, 'clear_cache' ) );
		add_action( 'edit_attachment', array( self::class, 'clear_cache' ) );
		add_action( 'delete_attachment', array( self::class, 'clear_cache' ) );

		self::maybe_sync_cron_schedule();
	}

	public static function deactivate(): void {
		OctoMescScanner::clear_cache();
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public static function clear_cache(): void {
		OctoMescScanner::clear_cache();
	}

	/**
	 * @return array{nightly_enabled:bool, nightly_hour:int}
	 */
	public static function get_settings(): array {
		$defaults = array(
			'nightly_enabled' => false,
			'nightly_hour' => 2,
		);

		$settings = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $settings ) ) {
			return $defaults;
		}

		$nightly_enabled = ! empty( $settings['nightly_enabled'] );
		$nightly_hour = isset( $settings['nightly_hour'] ) ? (int) $settings['nightly_hour'] : $defaults['nightly_hour'];
		$nightly_hour = max( 0, min( 23, $nightly_hour ) );

		return array(
			'nightly_enabled' => $nightly_enabled,
			'nightly_hour' => $nightly_hour,
		);
	}

	public static function register_menu(): void {
		add_media_page(
			esc_html__( 'OctoSize Media Scanner', 'octosize-media-scanner' ),
			esc_html__( 'OctoSize Media Scanner', 'octosize-media-scanner' ),
			'upload_files',
			self::PAGE_SLUG,
			array( self::class, 'render_admin_page' )
		);
	}

	public static function render_admin_page(): void {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'octosize-media-scanner' ) );
		}

		$settings_saved = self::handle_settings_request();
		$force_refresh = self::handle_rescan_request();
		if ( $settings_saved ) {
			$force_refresh = true;
		}

		$payload = OctoMescScanner::get_results( $force_refresh );
		$rows = isset( $payload['rows'] ) && is_array( $payload['rows'] ) ? $payload['rows'] : array();
		$last_scan = isset( $payload['scanned_at'] ) ? (int) $payload['scanned_at'] : 0;
		$is_stale = ! empty( $payload['stale'] );

		$search = self::get_search_term();
		$min_size_mb = self::get_min_size_mb();
		$sort = self::get_sort_column();
		$order = self::get_sort_order();

		$filtered_rows = self::filter_rows( $rows, $search, $min_size_mb );
		$sorted_rows = self::sort_rows( $filtered_rows, $sort, $order );
		$total_rows = count( $sorted_rows );

		$current_page = self::get_current_page();
		$total_pages = max( 1, (int) ceil( $total_rows / self::PER_PAGE ) );
		$current_page = min( $current_page, $total_pages );
		$offset = ( $current_page - 1 ) * self::PER_PAGE;
		$page_rows = array_slice( $sorted_rows, $offset, self::PER_PAGE );
		$settings = self::get_settings();
		$max_filter_mb = self::get_max_filter_size_mb( $rows );
		?>
		<div style="background:#ffe8a3;padding:24px 20px;margin:-10px 0 0 -20px;width:calc(100% + 40px);box-sizing:border-box;">
			<h1 style="margin:4px 0 0;color:#210b2c;font-weight:700;"><?php echo esc_html__( 'OctoSize Media Scanner', 'octosize-media-scanner' ); ?></h1>
		</div>
		<div class="wrap">
			<div style="padding:0 4px;">
			<?php if ( $is_stale ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html__( 'A scan is already running. Showing cached results.', 'octosize-media-scanner' ); ?></p></div>
			<?php endif; ?>

			<div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;">
				<form method="post" action="" style="margin:0;">
					<?php wp_nonce_field( self::RESCAN_ACTION, self::RESCAN_NONCE ); ?>
					<input type="hidden" name="octomesc_action" value="rescan" />
					<?php submit_button( esc_html__( 'Rescan Now', 'octosize-media-scanner' ), 'secondary', 'submit', false ); ?>
				</form>
				<?php if ( $last_scan > 0 ) : ?>
					<p style="margin:0;">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: relative scan time */
								__( 'Last scan: %s ago', 'octosize-media-scanner' ),
								human_time_diff( $last_scan, current_time( 'timestamp' ) )
							)
						);
						?>
					</p>
				<?php endif; ?>
			</div>

			<form method="get" action="" style="margin-bottom:12px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>" />
				<label for="octomesc_search"><?php echo esc_html__( 'Search', 'octosize-media-scanner' ); ?></label>
				<input type="search" id="octomesc_search" name="octomesc_search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php echo esc_attr__( 'Filename, title, or type', 'octosize-media-scanner' ); ?>" />
				<label for="octomesc_min_mb"><?php echo esc_html__( 'Min size', 'octosize-media-scanner' ); ?></label>
				<select id="octomesc_min_mb" name="octomesc_min_mb">
					<?php foreach ( self::get_size_filter_options( $max_filter_mb ) as $option_mb ) : ?>
						<option value="<?php echo esc_attr( (string) $option_mb ); ?>" <?php selected( $min_size_mb, $option_mb ); ?>>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: minimum file size in megabytes */
									__( '%d MB+', 'octosize-media-scanner' ),
									$option_mb
								)
							);
							?>
						</option>
					<?php endforeach; ?>
				</select>
				<input type="hidden" name="octomesc_sort" value="<?php echo esc_attr( $sort ); ?>" />
				<input type="hidden" name="octomesc_order" value="<?php echo esc_attr( $order ); ?>" />
				<?php submit_button( esc_html__( 'Apply Filters', 'octosize-media-scanner' ), 'secondary', '', false ); ?>
			</form>

			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of matching attachments */
						__( 'Showing %d matching attachments.', 'octosize-media-scanner' ),
						$total_rows
					)
				);
				?>
			</p>

			<?php self::render_pagination( $current_page, $total_pages, $search, $min_size_mb, $sort, $order ); ?>

			<table class="widefat fixed striped">
				<thead>
					<tr>
						<th><?php echo wp_kses_post( self::render_sort_link( __( 'Size', 'octosize-media-scanner' ), 'size_bytes', $sort, $order, $search, $min_size_mb ) ); ?></th>
						<th><?php echo wp_kses_post( self::render_sort_link( __( 'Title', 'octosize-media-scanner' ), 'title', $sort, $order, $search, $min_size_mb ) ); ?></th>
						<th><?php echo wp_kses_post( self::render_sort_link( __( 'Type', 'octosize-media-scanner' ), 'mime_type', $sort, $order, $search, $min_size_mb ) ); ?></th>
						<th><?php echo wp_kses_post( self::render_sort_link( __( 'Path', 'octosize-media-scanner' ), 'path', $sort, $order, $search, $min_size_mb ) ); ?></th>
						<th><?php echo esc_html__( 'Actions', 'octosize-media-scanner' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $page_rows ) ) : ?>
						<tr><td colspan="5"><?php echo esc_html__( 'No attachments found.', 'octosize-media-scanner' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $page_rows as $row ) : ?>
							<tr>
								<td><?php echo esc_html( (string) $row['size_human'] ); ?></td>
								<td><?php echo esc_html( (string) $row['title'] ); ?></td>
								<td><?php echo esc_html( (string) $row['mime_type'] ); ?></td>
								<td><code><?php echo esc_html( (string) $row['path'] ); ?></code></td>
								<td>
									<?php if ( ! empty( $row['edit_link'] ) ) : ?>
										<a href="<?php echo esc_url( (string) $row['edit_link'] ); ?>"><?php echo esc_html__( 'Edit', 'octosize-media-scanner' ); ?></a>
									<?php endif; ?>
									<?php if ( ! empty( $row['view_link'] ) ) : ?>
										 | <a href="<?php echo esc_url( (string) $row['view_link'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'View', 'octosize-media-scanner' ); ?></a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php self::render_pagination( $current_page, $total_pages, $search, $min_size_mb, $sort, $order ); ?>

			<hr />
			<h2><?php echo esc_html__( 'Nightly Scan Settings', 'octosize-media-scanner' ); ?></h2>
			<p><?php echo esc_html__( 'Enable a nightly WP-Cron scan to keep results fresh. Cache lifetime switches to 24 hours when enabled.', 'octosize-media-scanner' ); ?></p>
			<form method="post" action="">
				<?php wp_nonce_field( self::SETTINGS_ACTION, self::SETTINGS_NONCE ); ?>
				<input type="hidden" name="octomesc_action" value="save_settings" />
				<label>
					<input type="checkbox" name="octomesc_nightly_enabled" value="1" <?php checked( ! empty( $settings['nightly_enabled'] ) ); ?> />
					<?php echo esc_html__( 'Enable nightly scan', 'octosize-media-scanner' ); ?>
				</label>
				<p>
					<label for="octomesc_nightly_hour"><?php echo esc_html__( 'Scan hour (site local time)', 'octosize-media-scanner' ); ?></label>
					<select id="octomesc_nightly_hour" name="octomesc_nightly_hour">
						<?php for ( $hour = 0; $hour < 24; $hour++ ) : ?>
							<option value="<?php echo esc_attr( (string) $hour ); ?>" <?php selected( (int) $settings['nightly_hour'], $hour ); ?>>
								<?php echo esc_html( sprintf( '%02d:00', $hour ) ); ?>
							</option>
						<?php endfor; ?>
					</select>
				</p>
				<?php submit_button( esc_html__( 'Save Nightly Settings', 'octosize-media-scanner' ), 'primary', 'submit', false ); ?>
			</form>
			<hr />
			<p>
				<a href="https://gasmark8.com" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Built by Gas Mark 8', 'octosize-media-scanner' ); ?></a>
			</p>
			</div>
		</div>
		<?php
	}

	public static function run_nightly_scan(): void {
		OctoMescScanner::get_results( true );
	}

	private static function handle_rescan_request(): bool {
		$request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $request_method ) {
			return false;
		}
		$action = isset( $_POST['octomesc_action'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['octomesc_action'] ) ) : '';
		if ( 'rescan' !== $action ) {
			return false;
		}
		if ( ! isset( $_POST[ self::RESCAN_NONCE ] ) ) {
			return false;
		}
		$nonce = sanitize_text_field( wp_unslash( (string) $_POST[ self::RESCAN_NONCE ] ) );
		return (bool) wp_verify_nonce( $nonce, self::RESCAN_ACTION );
	}

	private static function handle_settings_request(): bool {
		$request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $request_method ) {
			return false;
		}
		$action = isset( $_POST['octomesc_action'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['octomesc_action'] ) ) : '';
		if ( 'save_settings' !== $action ) {
			return false;
		}
		if ( ! isset( $_POST[ self::SETTINGS_NONCE ] ) ) {
			return false;
		}
		$nonce = sanitize_text_field( wp_unslash( (string) $_POST[ self::SETTINGS_NONCE ] ) );
		if ( ! wp_verify_nonce( $nonce, self::SETTINGS_ACTION ) ) {
			return false;
		}

		$enabled_raw = isset( $_POST['octomesc_nightly_enabled'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['octomesc_nightly_enabled'] ) ) : '';
		$enabled = '1' === $enabled_raw;
		$hour = isset( $_POST['octomesc_nightly_hour'] ) ? absint( wp_unslash( (string) $_POST['octomesc_nightly_hour'] ) ) : 2;
		$hour = max( 0, min( 23, $hour ) );

		update_option(
			self::SETTINGS_OPTION,
			array(
				'nightly_enabled' => $enabled,
				'nightly_hour' => $hour,
			)
		);

		self::maybe_sync_cron_schedule( true );
		OctoMescScanner::clear_cache();
		return true;
	}

	private static function maybe_sync_cron_schedule(bool $force_reschedule = false): void {
		$settings = self::get_settings();
		$scheduled = wp_next_scheduled( self::CRON_HOOK );

		if ( empty( $settings['nightly_enabled'] ) ) {
			if ( false !== $scheduled ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
			return;
		}

		if ( false !== $scheduled && ! $force_reschedule ) {
			return;
		}

		if ( false !== $scheduled && $force_reschedule ) {
			wp_unschedule_event( $scheduled, self::CRON_HOOK );
		}

		$next_run = self::get_next_run_timestamp( (int) $settings['nightly_hour'] );
		wp_schedule_event( $next_run, 'daily', self::CRON_HOOK );
	}

	private static function get_next_run_timestamp(int $hour): int {
		$tz = wp_timezone();
		$now = new \DateTimeImmutable( 'now', $tz );
		$next = $now->setTime( $hour, 0, 0 );
		if ( $next <= $now ) {
			$next = $next->modify( '+1 day' );
		}
		return $next->getTimestamp();
	}

	private static function get_current_page(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter parameter.
		$page = isset( $_GET['octomesc_paged'] ) ? absint( wp_unslash( (string) $_GET['octomesc_paged'] ) ) : 1;
		return max( 1, $page );
	}

	private static function get_search_term(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter parameter.
		$search = isset( $_GET['octomesc_search'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['octomesc_search'] ) ) : '';
		return trim( $search );
	}

	private static function get_min_size_mb(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter parameter.
		$raw = isset( $_GET['octomesc_min_mb'] ) ? absint( wp_unslash( (string) $_GET['octomesc_min_mb'] ) ) : 0;
		return (int) ( floor( $raw / 5 ) * 5 );
	}

	private static function get_sort_column(): string {
		$allowed = array( 'size_bytes', 'title', 'mime_type', 'path' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter parameter.
		$sort = isset( $_GET['octomesc_sort'] ) ? sanitize_key( wp_unslash( (string) $_GET['octomesc_sort'] ) ) : 'size_bytes';
		return in_array( $sort, $allowed, true ) ? $sort : 'size_bytes';
	}

	private static function get_sort_order(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter parameter.
		$order = isset( $_GET['octomesc_order'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_GET['octomesc_order'] ) ) ) : 'DESC';
		return in_array( $order, array( 'ASC', 'DESC' ), true ) ? $order : 'DESC';
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 * @return array<int, array<string, mixed>>
	 */
	private static function filter_rows(array $rows, string $search, int $min_size_mb): array {
		$needle = function_exists( 'mb_strtolower' ) ? mb_strtolower( $search ) : strtolower( $search );
		$min_size_bytes = $min_size_mb * MB_IN_BYTES;

		return array_values(
			array_filter(
				$rows,
				static function (array $row) use ( $needle, $search, $min_size_bytes ): bool {
					if ( (int) ( $row['size_bytes'] ?? 0 ) < $min_size_bytes ) {
						return false;
					}

					if ( '' === $search ) {
						return true;
					}

					$haystack = sprintf(
						'%s %s %s',
						(string) ( $row['title'] ?? '' ),
						(string) ( $row['mime_type'] ?? '' ),
						basename( (string) ( $row['path'] ?? '' ) )
					);
					$haystack = function_exists( 'mb_strtolower' ) ? mb_strtolower( $haystack ) : strtolower( $haystack );
					return false !== strpos( $haystack, $needle );
				}
			)
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 * @return array<int, array<string, mixed>>
	 */
	private static function sort_rows(array $rows, string $sort, string $order): array {
		usort(
			$rows,
			static function (array $a, array $b) use ( $sort, $order ): int {
				if ( 'size_bytes' === $sort ) {
					$cmp = (int) ( $a['size_bytes'] ?? 0 ) <=> (int) ( $b['size_bytes'] ?? 0 );
				} else {
					$left = (string) ( $a[ $sort ] ?? '' );
					$right = (string) ( $b[ $sort ] ?? '' );
					$cmp = strcasecmp( $left, $right );
				}
				return 'ASC' === $order ? $cmp : -$cmp;
			}
		);

		return $rows;
	}

	private static function get_max_filter_size_mb(array $rows): int {
		$max_bytes = 0;
		foreach ( $rows as $row ) {
			$size = (int) ( $row['size_bytes'] ?? 0 );
			if ( $size > $max_bytes ) {
				$max_bytes = $size;
			}
		}
		$max_mb = (int) ceil( $max_bytes / MB_IN_BYTES );
		return max( 5, (int) ( ceil( $max_mb / 5 ) * 5 ) );
	}

	/**
	 * @return array<int, int>
	 */
	private static function get_size_filter_options(int $max_mb): array {
		$options = array( 0 );
		for ( $mb = 5; $mb <= $max_mb; $mb += 5 ) {
			$options[] = $mb;
		}
		return $options;
	}

	private static function render_sort_link(string $label, string $column, string $current_sort, string $current_order, string $search, int $min_size_mb): string {
		$next_order = ( $current_sort === $column && 'ASC' === $current_order ) ? 'DESC' : 'ASC';
		$args = array(
			'page' => self::PAGE_SLUG,
			'octomesc_sort' => $column,
			'octomesc_order' => $next_order,
			'octomesc_search' => $search,
			'octomesc_min_mb' => $min_size_mb,
		);
		$url = add_query_arg( $args, admin_url( 'upload.php' ) );

		$indicator = ' <>';
		if ( $current_sort === $column ) {
			$indicator = 'ASC' === $current_order ? ' ^' : ' v';
		}

		return '<a href="' . esc_url( $url ) . '">' . esc_html( $label . $indicator ) . '</a>';
	}

	private static function render_pagination(int $current_page, int $total_pages, string $search, int $min_size_mb, string $sort, string $order): void {
		if ( $total_pages <= 1 ) {
			return;
		}

		$base_args = array(
			'page' => self::PAGE_SLUG,
			'octomesc_search' => $search,
			'octomesc_min_mb' => $min_size_mb,
			'octomesc_sort' => $sort,
			'octomesc_order' => $order,
		);

		echo '<div class="tablenav"><div class="tablenav-pages">';
		echo esc_html(
			sprintf(
				/* translators: 1: current page, 2: total pages */
				__( 'Page %1$d of %2$d', 'octosize-media-scanner' ),
				$current_page,
				$total_pages
			)
		) . ' ';

		if ( $current_page > 1 ) {
			$prev_url = add_query_arg( array_merge( $base_args, array( 'octomesc_paged' => $current_page - 1 ) ), admin_url( 'upload.php' ) );
			echo '<a class="button" href="' . esc_url( $prev_url ) . '">' . esc_html__( 'Previous', 'octosize-media-scanner' ) . '</a> ';
		}

		if ( $current_page < $total_pages ) {
			$next_url = add_query_arg( array_merge( $base_args, array( 'octomesc_paged' => $current_page + 1 ) ), admin_url( 'upload.php' ) );
			echo '<a class="button" href="' . esc_url( $next_url ) . '">' . esc_html__( 'Next', 'octosize-media-scanner' ) . '</a>';
		}

		echo '</div></div>';
	}
}
