<?php declare( strict_types = 1 );

namespace Avpvh\FindAndView\Index;

/**
 * The "Woorddelen" option filters on `text CONTAINS …`, but Meilisearch only
 * keeps the first few hundred bytes of a filterable string, so a word part
 * further into a long text is never found. Each document therefore also
 * carries `parts`: the text in short, overlapping pieces, each short enough
 * to be kept whole. The filter checks text OR parts.
 *
 * A piece ends at a word boundary. The next piece starts up to
 * OVERLAP_BYTES before that end, so a search term up to about that length
 * that spans the boundary still lies whole within one piece.
 */
final class WordParts {
	const MAX_BYTES     = 400;
	const OVERLAP_BYTES = 100;

	/** @return list<string> Empty when the whole text fits in one filterable value. */
	public static function of( string $text ): array {
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) ?? $text );
		if ( strlen( $text ) <= self::MAX_BYTES ) {
			return [];
		}

		$words = [];
		foreach ( explode( ' ', $text ) as $word ) {
			while ( strlen( $word ) > self::MAX_BYTES ) {
				$cut     = mb_strcut( $word, 0, self::MAX_BYTES, 'UTF-8' );
				$words[] = $cut;
				$word    = substr( $word, strlen( $cut ) );
			}
			if ( $word !== '' ) {
				$words[] = $word;
			}
		}

		$parts = [];
		$count = count( $words );
		$start = 0;
		while ( true ) {
			$length = strlen( $words[ $start ] );
			$end    = $start + 1;
			while ( $end < $count && $length + 1 + strlen( $words[ $end ] ) <= self::MAX_BYTES ) {
				$length += 1 + strlen( $words[ $end ] );
				$end++;
			}
			$parts[] = implode( ' ', array_slice( $words, $start, $end - $start ) );
			if ( $end >= $count ) {
				return $parts;
			}

			// Step back over the last words of this piece, up to OVERLAP_BYTES.
			$next = $end;
			$tail = 0;
			while ( $next - 1 > $start && $tail + strlen( $words[ $next - 1 ] ) + 1 <= self::OVERLAP_BYTES ) {
				$next--;
				$tail += strlen( $words[ $next ] ) + 1;
			}
			$start = $next;
		}
	}

	/**
	 * Set `parts` from the document's text. Always sets the field, also to an
	 * empty list, so a partial update replaces pieces of an older, longer text.
	 *
	 * @param array<string, mixed> $doc
	 * @return array<string, mixed>
	 */
	public static function add( array $doc ): array {
		if ( is_string( $doc['text'] ?? null ) ) {
			$doc['parts'] = self::of( $doc['text'] );
		}
		return $doc;
	}
}
