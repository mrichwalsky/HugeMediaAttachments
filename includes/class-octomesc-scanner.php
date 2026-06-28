<?php

declare(strict_types=1);

namespace GasMark8\OctoSizeMediaScanner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OctoMescScanner {
	private const TRANSIENT_KEY = 'octomesc_scan_results_v1';
	private const LOCK_KEY = 'octomesc_scan_lock_v1';
	private const DEFAULT_CACHE_TTL = 300;
	private const LOCK_TTL = 120;

	/**
	 * @return array{scanned_at:int, rows:array<int, array<string, mixed>>, stale:bool}
	 */
	public static function get_results(bool $force_refresh = false): array {
		if ( ! $force_refresh ) {
			$cached = self::get_cached_payload();
			if ( null !== $cached ) {
				$cached['stale'] = false;
				return $cached;
			}
		}

		if ( self::is_locked() ) {
			$fallback = self::get_cached_payload();
			if ( null !== $fallback ) {
				$fallback['stale'] = true;
				return $fallback;
			}
		}

		if ( ! self::acquire_lock() ) {
			$fallback = self::get_cached_payload();
			if ( null !== $fallback ) {
				$fallback['stale'] = true;
				return $fallback;
			}
		}

		try {
			$payload = array(
				'scanned_at' => time(),
				'rows' => self::scan_attachments(),
				'stale' => false,
			);
			set_transient( self::TRANSIENT_KEY, $payload, self::get_cache_ttl() );

			return $payload;
		} finally {
			delete_transient( self::LOCK_KEY );
		}
	}

	public static function clear_cache(): void {
		delete_transient( self::TRANSIENT_KEY );
		delete_transient( self::LOCK_KEY );
	}

	private static function get_cache_ttl(): int {
		$settings = OctoMescPlugin::get_settings();
		if ( ! empty( $settings['nightly_enabled'] ) ) {
			return DAY_IN_SECONDS;
		}

		return self::DEFAULT_CACHE_TTL;
	}

	/**
	 * @return array{scanned_at:int, rows:array<int, array<string, mixed>>, stale:bool}|null
	 */
	private static function get_cached_payload(): ?array {
		$cached = get_transient( self::TRANSIENT_KEY );
		if ( ! is_array( $cached ) || ! isset( $cached['scanned_at'], $cached['rows'] ) || ! is_array( $cached['rows'] ) ) {
			return null;
		}

		return array(
			'scanned_at' => (int) $cached['scanned_at'],
			'rows' => $cached['rows'],
			'stale' => false,
		);
	}

	private static function is_locked(): bool {
		return false !== get_transient( self::LOCK_KEY );
	}

	private static function acquire_lock(): bool {
		return set_transient( self::LOCK_KEY, 1, self::LOCK_TTL );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private static function scan_attachments(): array {
		$results = array();
		$paged = 1;
		$per_page = 200;

		do {
			$query = new \WP_Query(
				array(
					'post_type' => 'attachment',
					'post_status' => 'inherit',
					'posts_per_page' => $per_page,
					'paged' => $paged,
					'orderby' => 'ID',
					'order' => 'ASC',
					'fields' => 'ids',
					'no_found_rows' => true,
				)
			);

			if ( empty( $query->posts ) ) {
				break;
			}

			foreach ( $query->posts as $attachment_id ) {
				if ( ! is_int( $attachment_id ) ) {
					continue;
				}

				$file_path = get_attached_file( $attachment_id );
				if ( ! is_string( $file_path ) || '' === $file_path ) {
					continue;
				}

				$normalized_path = wp_normalize_path( $file_path );
				if ( ! self::is_path_allowed( $normalized_path ) ) {
					continue;
				}

				if ( ! is_readable( $normalized_path ) || ! is_file( $normalized_path ) ) {
					continue;
				}

				$size_bytes = @filesize( $normalized_path );
				if ( false === $size_bytes || $size_bytes < 0 ) {
					continue;
				}

				$results[] = array(
					'id' => $attachment_id,
					'title' => (string) get_the_title( $attachment_id ),
					'mime_type' => (string) get_post_mime_type( $attachment_id ),
					'path' => self::format_display_path( $normalized_path ),
					'size_bytes' => (int) $size_bytes,
					'size_human' => size_format( (int) $size_bytes, 2 ),
					'edit_link' => (string) get_edit_post_link( $attachment_id, '' ),
					'view_link' => (string) wp_get_attachment_url( $attachment_id ),
				);
			}

			wp_reset_postdata();
			$paged++;
		} while ( count( $query->posts ) === $per_page );

		usort(
			$results,
			static fn( array $a, array $b ): int => (int) $b['size_bytes'] <=> (int) $a['size_bytes']
		);

		return $results;
	}

	private static function is_path_allowed(string $path): bool {
		$uploads = wp_get_upload_dir();
		$base_dir = isset( $uploads['basedir'] ) ? wp_normalize_path( (string) $uploads['basedir'] ) : '';

		if ( '' === $base_dir ) {
			return false;
		}

		return str_starts_with( $path, $base_dir . '/' ) || $path === $base_dir;
	}

	private static function format_display_path(string $path): string {
		$uploads = wp_get_upload_dir();
		$base_dir = isset( $uploads['basedir'] ) ? wp_normalize_path( (string) $uploads['basedir'] ) : '';

		if ( '' !== $base_dir && str_starts_with( $path, $base_dir ) ) {
			$relative = ltrim( substr( $path, strlen( $base_dir ) ), '/' );
			return 'uploads/' . $relative;
		}

		return $path;
	}
}
