<?php declare( strict_types = 1 );

namespace Avpvh\FindAndView\Index;

use Avpvh\FindAndView\Settings;

final class PostIndexer {
	public static function from_post( \WP_Post $post ): ?IndexItem {
		if ( $post->post_status !== 'publish' || ( $post->post_password !== '' && ! Settings::includes_protected_content() ) ) return null;

		// Mark block-level tag boundaries before stripping tags, otherwise
		// adjacent elements with no text between them (e.g. one <p> per PDF
		// line) get glued into a single unsearchable word.
		$marker = "\x01";
		$html   = preg_replace( '/<\/?(?:p|div|br|li|h[1-6]|tr|td|th|blockquote|section|article|ul|ol)\b[^>]*>/i', $marker, strip_shortcodes( $post->post_content ) );
		$stripped = wp_strip_all_tags( $html );

		// A word hyphenated at a line/block break in the source PDF (e.g.
		// "aandeel-" + boundary + "houder") is a soft hyphen, not a real
		// hyphenated word — rejoin it without the hyphen. Only applies across
		// an actual tag boundary, not a plain "word- and word" hyphen typed
		// inline within the same block.
		$stripped = preg_replace( '/(\p{L})-\s*' . $marker . '[\s' . $marker . ']*(\p{Ll})/u', '$1$2', $stripped );

		$own_text = trim( preg_replace( '/\s+/u', ' ', str_replace( $marker, ' ', $stripped ) ) );
		if ( mb_strlen( $own_text ) < 20 ) return null;

		$tags = [];
		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $tax ) {
			$terms = wp_get_object_terms( $post->ID, $tax->name, [ 'fields' => 'names' ] );
			if ( is_array( $terms ) ) {
				$tags = array_merge( $tags, $terms );
			}
		}

		$post_type_obj = get_post_type_object( $post->post_type );
		$collection    = $post_type_obj ? $post_type_obj->labels->name : $post->post_type;

		return new IndexItem(
			id:          (string) $post->ID,
			type:        $post->post_type,
			title:       $post->post_title,
			text:        $own_text,
			collection:  $collection,
			url:         get_permalink( $post ) ?: '',
			thumb_url:   self::thumb_url( $post ),
			file:        null,
			tags:        $tags,
			date:        get_the_date( 'Y-m-d', $post ) ?: null,
			page_number: null,
		);
	}

	/**
	 * The picture for the post's card: its featured image, else the first
	 * image in its content. A WordPress image (class wp-image-<id>) uses the
	 * medium size from the media library; any other image its own src, if
	 * that is an http(s) URL. Empty when there is none.
	 */
	private static function thumb_url( \WP_Post $post ): string {
		$featured = (string) get_the_post_thumbnail_url( $post, 'medium' );
		if ( $featured !== '' ) return $featured;
		if ( preg_match( '/<img\b[^>]*>/i', $post->post_content, $img ) !== 1 ) return '';
		if ( preg_match( '/\bwp-image-(\d+)\b/', $img[0], $id ) === 1 ) {
			$url = wp_get_attachment_image_url( (int) $id[1], 'medium' );
			if ( is_string( $url ) && $url !== '' ) return $url;
		}
		if ( preg_match( '/\ssrc\s*=\s*(["\'])(.*?)\1/i', $img[0], $src ) !== 1 ) return '';
		$url = html_entity_decode( $src[2], ENT_QUOTES | ENT_HTML5 );
		return preg_match( '#^https?://[^\s"<>]+$#i', $url ) === 1 ? $url : '';
	}
}
