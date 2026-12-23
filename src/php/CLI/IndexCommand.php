<?php declare( strict_types = 1 );

namespace Avpvh\FindAndView\CLI;

use Avpvh\FindAndView\Index\MeilisearchClient;
use Avpvh\FindAndView\Index\PdfIndexer;
use Avpvh\FindAndView\Index\PostIndexer;
use Avpvh\FindAndView\Index\Years;
use Avpvh\FindAndView\Queue\SyncQueue;
use Avpvh\FindAndView\Settings;

final class IndexCommand {
	/**
	 * The page/post filter tree (search.ts) filters by exact url, and the
	 * "Woorddelen" option by text CONTAINS … OR parts CONTAINS … (see
	 * WordParts), so these must be filterable: Meilisearch rejects a query
	 * that filters on anything else. The year filter and "Nieuwste eerst"
	 * use year (see Years) and date.
	 */
	const CONTENT_SETTINGS = [
		'filterableAttributes' => [ 'url', 'type', 'date', 'text', 'parts', 'year' ],
		'sortableAttributes'   => [ 'date', 'year' ],
	];

	/**
	 * The media index: collection tree, page order, type, tags, word parts
	 * and year. An external indexer that writes scan pages to this index
	 * should add the same fields, and add to the list rather than replace it.
	 */
	const MEDIA_FILTERABLE = [ 'collection', 'page_number', 'type', 'text', 'parts', 'tags', 'year' ];
	const MEDIA_SETTINGS   = [
		'filterableAttributes' => self::MEDIA_FILTERABLE,
		'sortableAttributes'   => [ 'year', 'date' ],
	];

	/**
	 * Apply the settings to the content index, and to the media index when
	 * it exists (this must not create one on a site without media).
	 */
	public static function ensure_index_settings(): void {
		$client = new MeilisearchClient( Settings::server_url(), Settings::admin_key() );
		$client->ensure_settings( Settings::content_index(), self::CONTENT_SETTINGS );
		$client->sort_first( Settings::content_index() );
		if ( $client->index_exists( Settings::media_index() ) ) {
			$client->ensure_settings( Settings::media_index(), self::MEDIA_SETTINGS );
			$client->sort_first( Settings::media_index() );
		}
	}

	/**
	 * Give documents that lack a year one where it can be found (see
	 * Years): those written before the plugin had the field, and those of
	 * another indexer. A year a document already has is kept, except on a
	 * page, whose year now comes from its title, and on a spreadsheet part,
	 * whose row range was once taken for a year.
	 *
	 * @return int The number of documents updated.
	 */
	public static function fill_years( MeilisearchClient $client, string $index ): int {
		$updates = [];
		foreach ( $client->fetch_all_documents( $index, [ 'id', 'type', 'date', 'year', 'collection', 'title' ] ) as $doc ) {
			$old    = $doc['year'] ?? null;
			$redone = in_array( $doc['type'] ?? null, [ 'page', 'spreadsheet' ], true );
			if ( is_int( $old ) && ! $redone ) {
				continue;
			}
			unset( $doc['year'] );
			$year = Years::of( $doc );
			if ( $year !== $old ) {
				$updates[] = [ 'id' => $doc['id'], 'year' => $year ];
			}
		}
		foreach ( array_chunk( $updates, 1000 ) as $chunk ) {
			$client->update_raw( $index, ...$chunk );
		}
		return count( $updates );
	}

	/** Fill in years in the content index, and in the media index when it exists. */
	public static function fill_all_years(): void {
		$client = new MeilisearchClient( Settings::server_url(), Settings::admin_key() );
		self::fill_years( $client, Settings::content_index() );
		if ( $client->index_exists( Settings::media_index() ) ) {
			self::fill_years( $client, Settings::media_index() );
		}
	}

	/** Caches search_features(). */
	const FEATURES_TRANSIENT = 'fav_search_features';

	/**
	 * What the search page may use: word parts (`parts` filterable) and the
	 * year filter and order (`year` filterable, `year` and `date`
	 * sortable), in the content index and in the media index if there is
	 * one. Another indexer can replace these lists, and Meilisearch rejects
	 * a query on a field that is not in them, so every search would fail.
	 * Then the search page does without, and the settings job puts the
	 * fields back. The answer is cached for a short while.
	 *
	 * @return array{wordParts: bool, years: bool}
	 */
	public static function search_features(): array {
		$none = [ 'wordParts' => false, 'years' => false ];
		if ( get_option( SyncQueue::SETTINGS_VERSION_OPTION ) !== AVPVH_FAV_VERSION ) {
			return $none;
		}
		$cached = get_transient( self::FEATURES_TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		try {
			$client   = new MeilisearchClient( Settings::server_url(), Settings::admin_key() );
			$features = self::features_of( $client->settings_of( Settings::content_index() ) );
			$media    = $client->settings_of( Settings::media_index() );
			if ( $media !== null ) {
				$of_media = self::features_of( $media );
				$features = [
					'wordParts' => $features['wordParts'] && $of_media['wordParts'],
					'years'     => $features['years'] && $of_media['years'],
				];
			}
			if ( in_array( false, $features, true ) ) {
				SyncQueue::schedule_index_settings();
			}
		} catch ( \Throwable ) {
			$features = $none;
		}
		set_transient( self::FEATURES_TRANSIENT, $features, in_array( false, $features, true ) ? 60 : 600 );
		return $features;
	}

	/**
	 * @param ?array<string, mixed> $settings
	 * @return array{wordParts: bool, years: bool}
	 */
	private static function features_of( ?array $settings ): array {
		$filterable = (array) ( $settings['filterableAttributes'] ?? [] );
		$sortable   = (array) ( $settings['sortableAttributes'] ?? [] );
		return [
			'wordParts' => in_array( 'parts', $filterable, true ),
			'years'     => in_array( 'year', $filterable, true ) && in_array( 'year', $sortable, true ) && in_array( 'date', $sortable, true ),
		];
	}

	public static function register(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) return;
		\WP_CLI::add_command( 'fav index', [ self::class, 'run' ] );
		\WP_CLI::add_command( 'fav reindex', [ self::class, 'reindex' ] );
	}

	/**
	 * Core reindex logic, shared between the WP-CLI command and the admin
	 * "Reindex WordPress content" REST endpoint. Always uses PostIndexer, so
	 * every entry point produces documents with the same id scheme, content
	 * filtering, and collection field.
	 *
	 * @param ?list<string> $post_types Defaults to the configured post types.
	 */
	public static function reindex_posts( ?array $post_types = null ): int {
		$s      = Settings::get();
		$client = new MeilisearchClient( Settings::server_url(), Settings::admin_key() );
		$types  = $post_types ?? $s['post_types'];

		$posts = get_posts( [
			'post_type'      => $types,
			'post_status'    => 'publish',
			'has_password'   => Settings::includes_protected_content() ? null : false,
			'posts_per_page' => -1,
		] );

		$index = Settings::content_index();

		$client->ensure_settings( $index, self::CONTENT_SETTINGS );

		$batch = [];
		$current_ids = [];
		foreach ( $posts as $post ) {
			$item = PostIndexer::from_post( $post );
			if ( $item ) { $batch[] = $item; $current_ids[ $item->id ] = true; }

			foreach ( PdfIndexer::attachments_of( $post ) as $attachment ) {
				$pdf_item = PdfIndexer::from_attachment( $attachment, $post );
				if ( $pdf_item ) { $batch[] = $pdf_item; $current_ids[ $pdf_item->id ] = true; }
			}

			if ( count( $batch ) >= 100 ) {
				$client->upsert( $index, ...$batch );
				$batch = [];
			}
		}
		if ( $batch ) $client->upsert( $index, ...$batch );

		// Remove previously indexed protected/unpublished posts and their PDFs.
		$stale = [];
		foreach ( $client->fetch_all_documents( $index, [ 'id', 'type' ] ) as $doc ) {
			if ( in_array( $doc['type'] ?? '', $types, true ) && ! isset( $current_ids[ $doc['id'] ] ) ) $stale[] = (string) $doc['id'];
		}
		foreach ( array_chunk( $stale, 1000 ) as $ids ) {
			$client->delete( $index, ...$ids );
		}

		return count( $posts );
	}

	/**
	 * Remove password-protected posts and their PDFs from the content index.
	 * Runs when member content is no longer included in search, so the index
	 * follows the setting without a full reindex. A no-op while it is included.
	 *
	 * @return int The number of documents removed.
	 */
	public static function purge_protected(): int {
		if ( Settings::includes_protected_content() ) {
			return 0;
		}
		$protected = get_posts( [
			'post_type'      => array_values( get_post_types() ),
			'post_status'    => 'any',
			'has_password'   => true,
			'posts_per_page' => -1,
			'fields'         => 'ids',
		] );
		if ( ! $protected ) {
			return 0;
		}
		$protected = array_flip( array_map( 'intval', $protected ) );

		$client = new MeilisearchClient( Settings::server_url(), Settings::admin_key() );
		$index  = Settings::content_index();
		$stale  = [];
		foreach ( $client->fetch_all_documents( $index, [ 'id' ] ) as $doc ) {
			$id = (string) ( $doc['id'] ?? '' );
			if ( preg_match( '/^(pdf_)?(\d+)$/D', $id, $m ) !== 1 ) {
				continue;
			}
			$post_id = (int) $m[2];
			// A PDF is protected by its own password or by its parent's.
			$parent = $m[1] === '' ? 0 : (int) wp_get_post_parent_id( $post_id );
			if ( isset( $protected[ $post_id ] ) || isset( $protected[ $parent ] ) ) {
				$stale[] = $id;
			}
		}
		foreach ( array_chunk( $stale, 1000 ) as $ids ) {
			$client->delete( $index, ...$ids );
		}
		return count( $stale );
	}

	public static function run( array $args, array $assoc ): void {
		$s     = Settings::get();
		$types = $assoc['post-type'] ?? implode( ',', $s['post_types'] );
		$types = array_map( 'trim', explode( ',', $types ) );

		$count = self::reindex_posts( $types );
		\WP_CLI::success( sprintf( 'Indexed %d posts into %s.', $count, Settings::content_index() ) );
	}

	public static function reindex( array $args, array $assoc ): void {
		$s      = Settings::get();
		$client = new MeilisearchClient( Settings::server_url(), Settings::admin_key() );
		$index  = Settings::content_index();
		$client->delete_all( $index );
		\WP_CLI::log( 'Cleared index ' . $index );
		self::run( $args, $assoc );
	}
}
