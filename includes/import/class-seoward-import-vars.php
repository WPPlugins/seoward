<?php
/**
 * Translate other SEO plugins' title variables into Seoward tokens:
 * Yoast `%%title%% %%sep%% %%sitename%%`, Rank Math `%title% %sep% %sitename%`
 * and AIOSEO `#post_title #separator_sa #site_title` all become
 * `{title} {sep} {site}`.
 *
 * A variable Seoward has no token for is taken out of the text (it would
 * otherwise print literally) and reported, so the import report can say
 * exactly what to check; nothing disappears silently.
 *
 * Pure PHP with no WordPress calls, so tests/import-test.php runs with plain `php`.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Import_Vars {

	/** Yoast variable => Seoward token. `cf_{key}` is handled in translate(). */
	const YOAST = array(
		'title'                => '{title}',
		'sitename'             => '{site}',
		'sep'                  => '{sep}',
		'sitedesc'             => '{tagline}',
		'excerpt'              => '{excerpt}',
		'excerpt_only'         => '{excerpt}',
		'category'             => '{category}',
		'primary_category'     => '{category}',
		'term_title'           => '{term}',
		'term_description'     => '{term_description}',
		'category_description' => '{term_description}',
		'tag_description'      => '{term_description}',
		'name'                 => '{author}',
		'user_description'     => '{author_bio}',
		'date'                 => '{date}',
		'modified'             => '{modified}',
		'page'                 => '{page}',
		'pagenumber'           => '{page}',
		'pt_single'            => '{post_type}',
		'pt_plural'            => '{post_type}',
		'archive_title'        => '{archive_title}',
		'searchphrase'         => '{search}',
		'currentyear'          => '{year}',
	);

	/** Rank Math variable => Seoward token. `customfield(key)` is handled in translate(). */
	const RANKMATH = array(
		'title'            => '{title}',
		'sitename'         => '{site}',
		'sep'              => '{sep}',
		'sitedesc'         => '{tagline}',
		'excerpt'          => '{excerpt}',
		'excerpt_only'     => '{excerpt}',
		'category'         => '{category}',
		'primary_category' => '{category}',
		'term'             => '{term}',
		'term_description' => '{term_description}',
		'name'             => '{author}',
		'user_description' => '{author_bio}',
		'date'             => '{date}',
		'modified'         => '{modified}',
		'page'             => '{page}',
		'pagenumber'       => '{page}',
		'pt_single'        => '{post_type}',
		'pt_plural'        => '{post_type}',
		'search_query'     => '{search}',
		'currentyear'      => '{year}',
	);

	/** AIOSEO tag => Seoward token. `#custom_field-{key}` is handled in translate(). */
	const AIOSEO = array(
		'post_title'           => '{title}',
		'site_title'           => '{site}',
		'separator_sa'         => '{sep}',
		'tagline'              => '{tagline}',
		'post_excerpt'         => '{excerpt}',
		'post_excerpt_only'    => '{excerpt}',
		'categories'           => '{category}',
		'taxonomy_title'       => '{term}',
		'taxonomy_description' => '{term_description}',
		'author_name'          => '{author}',
		'author_bio'           => '{author_bio}',
		'post_date'            => '{date}',
		'archive_title'        => '{archive_title}',
		'archive_date'         => '{archive_title}',
		'search_term'          => '{search}',
		'page_number'          => '{page}',
		'current_year'         => '{year}',
	);

	/** SEOPress variable => Seoward token. `_cf_{key}` is handled in translate(). */
	const SEOPRESS = array(
		'sep'                   => '{sep}',
		'sitetitle'             => '{site}',
		'sitename'              => '{site}',
		'tagline'               => '{tagline}',
		'sitedesc'              => '{tagline}',
		'title'                 => '{title}',
		'post_title'            => '{title}',
		'post_excerpt'          => '{excerpt}',
		'excerpt'               => '{excerpt}',
		'wc_single_short_desc'  => '{excerpt}',
		'post_date'             => '{date}',
		'date'                  => '{date}',
		'post_modified_date'    => '{modified}',
		'post_author'           => '{author}',
		'author_bio'            => '{author_bio}',
		'post_category'         => '{category}',
		'_category_title'       => '{term}',
		'tag_title'             => '{term}',
		'term_title'            => '{term}',
		'_category_description' => '{term_description}',
		'tag_description'       => '{term_description}',
		'term_description'      => '{term_description}',
		'search_keywords'       => '{search}',
		'current_pagination'    => '{page}',
		'page'                  => '{page}',
		'cpt_plural'            => '{archive_title}',
		'archive_title'         => '{archive_title}',
		'archive_date'          => '{archive_title}',
		'currentyear'           => '{year}',
	);

	/** Slim SEO variable (a dotted path) => Seoward token. `post.custom_field.{key}` is handled in translate(). */
	const SLIMSEO = array(
		'sep'                     => '{sep}',
		'site.title'              => '{site}',
		'site.description'        => '{tagline}',
		'post.title'              => '{title}',
		'post.excerpt'            => '{excerpt}',
		'post.auto_description'   => '{excerpt}',
		'post.date'               => '{date}',
		'post.modified_date'      => '{modified}',
		'post.categories'         => '{category}',
		'term.name'               => '{term}',
		'term.description'        => '{term_description}',
		'term.auto_description'   => '{term_description}',
		'author.display_name'     => '{author}',
		'author.description'      => '{author_bio}',
		'author.auto_description' => '{author_bio}',
		'post_type.labels.plural' => '{archive_title}',
		'post_type.plural'        => '{archive_title}',
		'post_type.labels.singular' => '{post_type}',
		'post_type.singular'        => '{post_type}',
		'page'                    => '{page}',
		'current.year'            => '{year}',
	);

	/**
	 * AIOSEO tags Seoward has no token for. AIOSEO tags are only recognised
	 * by name, because "#1" or "#hashtag" in a title is ordinary text.
	 */
	const AIOSEO_UNSUPPORTED = array( 'post_content', 'post_link', 'post_day', 'post_month', 'post_year', 'permalink', 'parent_title', 'author_first_name', 'author_last_name', 'author_url', 'current_date', 'current_day', 'current_month', 'attachment_caption', 'category_title', 'post_id', 'alt_tag', 'tax_name' );

	/** Marks where an untranslatable variable was taken out. */
	const GAP = "\x1e";

	/**
	 * Replace a source's variables with Seoward tokens.
	 *
	 * @param string $text   Text with the source's variables.
	 * @param string $source yoast, rankmath, aioseo, seopress or slimseo; anything else (literal) only tidies spaces.
	 * @return array{0:string,1:string[]} The translated text and the variables that had no token (as written in the source).
	 */
	public static function translate( $text, $source ) {
		$unknown = array();
		$text    = (string) $text;

		if ( 'yoast' === $source ) {
			$text = preg_replace_callback(
				'/%%([A-Za-z0-9_\-]+)%%/',
				static function ( $m ) use ( &$unknown ) {
					$name = strtolower( $m[1] );
					if ( isset( self::YOAST[ $name ] ) ) {
						return self::YOAST[ $name ];
					}
					if ( 0 === strpos( $name, 'cf_' ) && '' !== substr( $m[1], 3 ) ) {
						return self::field( substr( $m[1], 3 ), $m[0], $unknown );
					}
					$unknown[] = $m[0];
					return self::GAP;
				},
				$text
			);
		} elseif ( 'rankmath' === $source ) {
			$text = preg_replace_callback(
				'/%([A-Za-z_][A-Za-z0-9_]*)(?:\(([^()%]*)\))?%/',
				static function ( $m ) use ( &$unknown ) {
					$name = strtolower( $m[1] );
					if ( 'customfield' === $name && ! empty( $m[2] ) ) {
						return self::field( $m[2], $m[0], $unknown );
					}
					if ( isset( self::RANKMATH[ $name ] ) && empty( $m[2] ) ) {
						return self::RANKMATH[ $name ];
					}
					$unknown[] = $m[0];
					return self::GAP;
				},
				$text
			);
		} elseif ( 'aioseo' === $source ) {
			$text = preg_replace_callback(
				'/#([a-z_]+)(?:-([A-Za-z0-9_\-]+))?/',
				static function ( $m ) use ( &$unknown ) {
					$name = $m[1];
					if ( 'custom_field' === $name && ! empty( $m[2] ) ) {
						return self::field( $m[2], $m[0], $unknown );
					}
					if ( isset( self::AIOSEO[ $name ] ) && empty( $m[2] ) ) {
						return self::AIOSEO[ $name ];
					}
					if ( in_array( $name, self::AIOSEO_UNSUPPORTED, true ) ) {
						$unknown[] = $m[0];
						return self::GAP;
					}
					return $m[0]; // Not an AIOSEO tag: ordinary text such as a hashtag.
				},
				$text
			);
		} elseif ( 'seopress' === $source ) {
			$text = preg_replace_callback(
				'/%%([A-Za-z0-9_\-]+)%%/',
				static function ( $m ) use ( &$unknown ) {
					$name = strtolower( $m[1] );
					if ( isset( self::SEOPRESS[ $name ] ) ) {
						return self::SEOPRESS[ $name ];
					}
					if ( 0 === strpos( $name, '_cf_' ) && '' !== substr( $m[1], 4 ) ) {
						return self::field( substr( $m[1], 4 ), $m[0], $unknown );
					}
					$unknown[] = $m[0];
					return self::GAP;
				},
				$text
			);
		} elseif ( 'slimseo' === $source ) {
			$text = preg_replace_callback(
				'/{{\s*([^}\s]+)\s*}}/',
				static function ( $m ) use ( &$unknown ) {
					$name = $m[1];
					if ( isset( self::SLIMSEO[ $name ] ) ) {
						return self::SLIMSEO[ $name ];
					}
					if ( 0 === strpos( $name, 'post.custom_field.' ) && '' !== substr( $name, 18 ) ) {
						return self::field( substr( $name, 18 ), $m[0], $unknown );
					}
					$unknown[] = $m[0];
					return self::GAP;
				},
				$text
			);
		}

		// Two separators left side by side (SEOPress %%page%% carries its own) become one.
		$text = preg_replace( '/{sep}(\s*{sep})+/', '{sep}', $text );

		// A removed variable takes the space before it when punctuation follows ("for %%focuskw%%." reads "for.").
		$text = preg_replace( '/\s*' . self::GAP . '(?=[.,;:!?])/u', '', $text );
		$text = str_replace( self::GAP, '', $text );
		return array( trim( preg_replace( '/\s+/u', ' ', $text ) ), array_values( array_unique( $unknown ) ) );
	}

	/**
	 * A custom field variable as {field:key}. Seoward never reads protected
	 * (underscore) meta from tokens, so those are reported instead.
	 *
	 * @param string   $key     Meta key.
	 * @param string   $written The variable as written in the source.
	 * @param string[] $unknown Collects untranslatable variables.
	 * @return string
	 */
	private static function field( $key, $written, array &$unknown ) {
		if ( '_' === $key[0] || ! preg_match( '/^[A-Za-z0-9_\-]+$/', $key ) ) {
			$unknown[] = $written;
			return self::GAP;
		}
		return '{field:' . $key . '}';
	}

	/** Yoast's separator setting (`sc-dash`...) as the character it stands for. */
	const YOAST_SEPARATORS = array(
		'sc-dash'   => '-',
		'sc-ndash'  => '–',
		'sc-mdash'  => '—',
		'sc-colon'  => ':',
		'sc-middot' => '·',
		'sc-bull'   => '•',
		'sc-star'   => '*',
		'sc-smstar' => '⋆',
		'sc-pipe'   => '|',
		'sc-tilde'  => '~',
		'sc-laquo'  => '«',
		'sc-raquo'  => '»',
		'sc-lt'     => '<',
		'sc-gt'     => '>',
	);
}
