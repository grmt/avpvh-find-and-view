<?php declare( strict_types = 1 );

namespace Avpvh\FindAndView\Index;

/**
 * The `year` field, for the search page's year filter and its "Nieuwste
 * eerst" order. Meilisearch compares only numbers in a range filter, and a
 * document's date (a string, when there is one at all) can't be used there.
 *
 * The year is that of the date; else a year the document already has (set by
 * another indexer); else the first year in the collection path, from the
 * deepest folder up, or in the title. Scans often have no date, but their
 * folder name does carry the year ("verslagen/2015", "nieuwsbrief-1996-04").
 *
 * A page is about the year in its title ("Oudenburg 2008"), not the year it
 * was published, so for a page the title comes first. The row range at the
 * end of a spreadsheet part's title ("(rows 1701-1800)") is not a year.
 */
final class Years {
	const MIN = 1800;

	public static function of( array $doc ): ?int {
		$date       = $doc['date'] ?? null;
		$title      = (string) preg_replace( '/\s*\(rows \d+-\d+\)$/', '', (string) ( $doc['title'] ?? '' ) );
		$candidates = [
			( $doc['type'] ?? null ) === 'page' ? self::in_text( $title ) : null,
			is_string( $date ) && preg_match( '/^(\d{4})-/', $date, $m ) === 1 ? (int) $m[1] : null,
			is_int( $doc['year'] ?? null ) ? $doc['year'] : null,
		];
		$places   = array_reverse( explode( '/', (string) ( $doc['collection'] ?? '' ) ) );
		$places[] = $title;
		foreach ( $places as $place ) {
			$candidates[] = self::in_text( $place );
		}
		foreach ( $candidates as $year ) {
			if ( $year !== null && self::plausible( $year ) ) {
				return $year;
			}
		}
		return null;
	}

	/** Set `year` from the document; null when it has none. */
	public static function add( array $doc ): array {
		$doc['year'] = self::of( $doc );
		return $doc;
	}

	/** The first year in a text that is not part of a longer number. */
	private static function in_text( string $text ): ?int {
		preg_match_all( '/(?<!\d)(?:18|19|20)\d\d(?!\d)/', $text, $matches );
		foreach ( $matches[0] as $match ) {
			if ( self::plausible( (int) $match ) ) {
				return (int) $match;
			}
		}
		return null;
	}

	private static function plausible( int $year ): bool {
		return $year >= self::MIN && $year <= (int) gmdate( 'Y' ) + 1;
	}
}
