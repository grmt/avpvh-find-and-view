<?php declare( strict_types = 1 );

namespace Avpvh\FindAndView\Index;

final class MeilisearchClient {
	private \Meilisearch\Client $client;

	public function __construct( string $url, string $api_key ) {
		if ( $api_key === '' ) throw new \RuntimeException( 'Site-scoped Meilisearch admin key not configured' );
		$this->client = new \Meilisearch\Client( $url, $api_key );
	}

	public function upsert( string $index, IndexItem ...$items ): void {
		$this->validate_index( $index );
		$docs = array_map( fn( $i ) => $i->to_document(), $items );
		$this->client->index( $index )->addDocuments( $docs );
	}

	/** For indices with a document shape that doesn't fit IndexItem (e.g. derived/aggregate indices). */
	public function upsert_raw( string $index, array ...$docs ): void {
		$this->validate_index( $index );
		$this->client->index( $index )->addDocuments( $docs );
	}

	/**
	 * Fetches every document in an index via offset pagination, using the
	 * /documents listing endpoint (not /search, which is relevance-ranked
	 * and capped) — for bulk export/scanning of a whole index.
	 *
	 * @param list<string> $fields
	 * @return iterable<array<string, mixed>>
	 */
	public function fetch_all_documents( string $index, array $fields, int $page_size = 1000 ): iterable {
		$this->validate_index( $index );
		$offset = 0;
		do {
			$query = ( new \Meilisearch\Contracts\DocumentsQuery() )
				->setOffset( $offset )
				->setLimit( $page_size )
				->setFields( $fields );
			$results = $this->client->index( $index )->getDocuments( $query )->getResults();
			foreach ( $results as $doc ) yield $doc;
			$offset += $page_size;
		} while ( count( $results ) === $page_size );
	}

	public function delete( string $index, string ...$ids ): void {
		$this->validate_index( $index );
		$this->client->index( $index )->deleteDocuments( $ids );
	}

	public function delete_all( string $index ): void {
		$this->validate_index( $index );
		$this->client->index( $index )->deleteAllDocuments();
	}

	/**
	 * Make sure the index has these settings. A list setting (filterable or
	 * sortable attributes) only gains the missing entries: an index can be
	 * shared with another indexer that filters on fields of its own, and
	 * Meilisearch replaces a list as a whole. Nothing is sent when nothing
	 * is missing, since a changed list makes Meilisearch reindex the facets.
	 */
	public function ensure_settings( string $index, array $settings ): void {
		$this->validate_index( $index );
		$handle  = $this->client->index( $index );
		$current = $this->index_exists( $index ) ? $handle->getSettings() : [];
		$update  = [];
		foreach ( $settings as $name => $value ) {
			if ( is_array( $value ) && array_is_list( $value ) ) {
				$merged = self::with_entries( (array) ( $current[ $name ] ?? [] ), $value );
				if ( $merged !== ( $current[ $name ] ?? [] ) ) {
					$update[ $name ] = $merged;
				}
			} elseif ( ( $current[ $name ] ?? null ) !== $value ) {
				$update[ $name ] = $value;
			}
		}
		if ( $update !== [] ) {
			$handle->updateSettings( $update );
		}
	}

	/**
	 * The current list with the wanted entries appended that it lacks.
	 *
	 * @param list<mixed>  $current
	 * @param list<string> $wanted
	 * @return list<mixed>
	 */
	public static function with_entries( array $current, array $wanted ): array {
		$current = array_values( $current );
		foreach ( $wanted as $entry ) {
			if ( ! in_array( $entry, $current, true ) ) {
				$current[] = $entry;
			}
		}
		return $current;
	}

	public function index_exists( string $index ): bool {
		$this->validate_index( $index );
		try {
			$this->client->getIndex( $index );
			return true;
		} catch ( \Meilisearch\Exceptions\ApiException $e ) {
			if ( $e->httpStatus === 404 ) {
				return false;
			}
			throw $e;
		}
	}

	/**
	 * The index's settings; null when there is no such index.
	 *
	 * @return ?array<string, mixed>
	 */
	public function settings_of( string $index ): ?array {
		if ( ! $this->index_exists( $index ) ) {
			return null;
		}
		return $this->client->index( $index )->getSettings();
	}

	/**
	 * Put the "sort" ranking rule first, keeping the order of the others.
	 * A search without a sort is ranked as before; with one ("Nieuwste
	 * eerst") the order then comes first, instead of only breaking ties
	 * between equally relevant results.
	 */
	public function sort_first( string $index ): void {
		$this->validate_index( $index );
		$handle = $this->client->index( $index );
		$rules  = $handle->getRankingRules();
		if ( ( $rules[0] ?? null ) === 'sort' ) {
			return;
		}
		$handle->updateRankingRules( array_merge( [ 'sort' ], array_values( array_diff( $rules, [ 'sort' ] ) ) ) );
	}

	/** Update fields of existing documents, leaving their other fields alone. */
	public function update_raw( string $index, array ...$docs ): void {
		$this->validate_index( $index );
		$this->client->index( $index )->updateDocuments( $docs );
	}

	private function validate_index( string $index ): void {
		if ( ! \Avpvh\FindAndView\Settings::valid_index( $index ) ) throw new \InvalidArgumentException( 'Invalid site index' );
	}
}
