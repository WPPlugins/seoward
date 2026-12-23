<?php
/**
 * Bulk editor: every page's search title and description in one list.
 *
 * @package Seoward
 * @var array $args { view: Seoward_Admin::bulk_view(), list: Seoward_Items::query( ..., true ), summary: Seoward_Items::summary() }.
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- view-scoped variables.

$view    = $args['view'];
$list    = $args['list'];
$summary = $args['summary'];
$base    = Seoward_Admin::url( Seoward_Admin::BULK_SLUG );
$keep    = array_filter(
	array(
		'type'   => $view['type'],
		'filter' => 'all' === $view['filter'] ? '' : $view['filter'],
		's'      => $view['search'],
		'drafts' => $view['drafts'] ? '1' : '',
	)
);
$filters = array(
	'all'                   => __( 'Everything', 'seoward' ),
	'issues'                => __( 'Needs attention', 'seoward' ),
	'missing_description'   => __( 'No description', 'seoward' ),
	'duplicate_title'       => __( 'Duplicate titles', 'seoward' ),
	'duplicate_description' => __( 'Duplicate descriptions', 'seoward' ),
	'long_title'            => __( 'Long titles', 'seoward' ),
	'long_description'      => __( 'Long descriptions', 'seoward' ),
	'placeholder_text'      => __( 'Placeholder text (lorem ipsum)', 'seoward' ),
	'noindex'               => __( 'Kept out of search results', 'seoward' ),
	'default_title'         => __( 'Title from the template', 'seoward' ),
	'default_description'   => __( 'Description from the template', 'seoward' ),
	'custom'                => __( 'Own title or description', 'seoward' ),
);
$sources = array(
	'item'     => __( 'own text', 'seoward' ),
	'bricks'   => __( 'from Bricks', 'seoward' ),
	'template' => __( 'from the template', 'seoward' ),
	'default'  => __( 'built-in default', 'seoward' ),
	'none'     => '',
);
$types   = array();
foreach ( Seoward_Meta::post_types() as $type ) {
	$object = get_post_type_object( $type );
	if ( $object ) {
		$types[ 'pt:' . $type ] = $object->labels->name;
	}
}
foreach ( Seoward_Meta::taxonomies() as $tax ) {
	$object = get_taxonomy( $tax );
	if ( $object ) {
		$types[ 'tax:' . $tax ] = $object->labels->name;
	}
}

/**
 * The pills under a field.
 *
 * @param array  $flags flags() of a row.
 * @param string $field 'title' or 'description'.
 */
$pills = static function ( array $flags, $field ) {
	$list = $flags['list'];
	if ( 'description' === $field && in_array( 'missing_description', $list, true ) ) {
		echo '<span class="seoward-pill bad">' . esc_html__( 'No description', 'seoward' ) . '</span>';
	}
	if ( in_array( 'duplicate_' . $field, $list, true ) ) {
		$same = $flags[ 'same_' . $field ];
		/* translators: %d: number of other pages. */
		echo '<span class="seoward-pill warn">' . esc_html( sprintf( _n( 'Same as %d other page', 'Same as %d other pages', $same, 'seoward' ), $same ) ) . '</span>';
	}
	if ( in_array( 'long_' . $field, $list, true ) ) {
		echo '<span class="seoward-pill warn">' . esc_html( 'title' === $field ? __( 'Over 60 characters', 'seoward' ) : __( 'Over 160 characters', 'seoward' ) ) . '</span>';
	}
};

$rows_data = array();
// Google's and schema.org's testers fetch the page themselves: only useful once it is public.
$is_public = '0' !== (string) get_option( 'blog_public' ) && ! Seoward_Launch_Check::staging_host();
?>
<div class="wrap seoward-wrap seoward-wrap-wide">
	<h1 class="screen-reader-text"><?php esc_html_e( 'Bulk editor', 'seoward' ); ?></h1>
	<?php seoward_masthead( 'bulk' ); ?>
	<?php
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only counts.
	if ( isset( $_GET['saved'] ) ) {
		$saved = (int) $_GET['saved'];
		/* translators: %d: number of pages saved. */
		seoward_notice( 'success', $saved ? sprintf( _n( '%d page saved.', '%d pages saved.', $saved, 'seoward' ), $saved ) : __( 'Nothing had changed, so nothing was saved.', 'seoward' ) );
	}
	if ( ! empty( $_GET['failed'] ) ) {
		/* translators: %d: number of pages. */
		seoward_notice( 'error', sprintf( _n( '%d page could not be saved (it was deleted, or you may not edit it).', '%d pages could not be saved (they were deleted, or you may not edit them).', (int) $_GET['failed'], 'seoward' ), (int) $_GET['failed'] ) );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	seoward_standby_notice();
	?>

	<div class="seoward-page-head">
		<div>
			<h2><?php esc_html_e( 'Bulk editor', 'seoward' ); ?></h2>
			<p class="seoward-page-sub"><?php esc_html_e( 'Every page\'s search title and description in one list, with what search results will show. Type over any of them and save; an empty field uses the template.', 'seoward' ); ?></p>
		</div>
	</div>

	<form class="seoward-card seoward-bulk-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="<?php echo esc_attr( Seoward_Admin::BULK_SLUG ); ?>">
		<div class="seoward-field">
			<label for="seoward-bulk-type"><?php esc_html_e( 'Show', 'seoward' ); ?></label>
			<select id="seoward-bulk-type" name="type" data-seoward-field="bulk.type">
				<option value=""><?php esc_html_e( 'All posts and pages', 'seoward' ); ?></option>
				<?php foreach ( $types as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $view['type'], $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="seoward-field">
			<label for="seoward-bulk-filter"><?php esc_html_e( 'Which', 'seoward' ); ?></label>
			<select id="seoward-bulk-filter" name="filter" data-seoward-field="bulk.filter">
				<?php foreach ( $filters as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $view['filter'], $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="seoward-field">
			<label for="seoward-bulk-search"><?php esc_html_e( 'Search', 'seoward' ); ?></label>
			<input type="text" id="seoward-bulk-search" name="s" value="<?php echo esc_attr( $view['search'] ); ?>" data-seoward-field="bulk.search">
		</div>
		<?php if ( 0 !== strpos( $view['type'], 'tax:' ) ) : ?>
			<label class="seoward-check">
				<input type="checkbox" name="drafts" value="1" <?php checked( $view['drafts'] ); ?> data-seoward-field="bulk.drafts">
				<span><?php esc_html_e( 'Include drafts', 'seoward' ); ?></span>
			</label>
		<?php endif; ?>
		<button type="submit" class="seoward-btn seoward-btn-secondary"><?php esc_html_e( 'Filter', 'seoward' ); ?></button>
	</form>

	<p class="seoward-bulk-summary">
		<?php
		$chips = array(
			'issues'                => __( 'Need attention', 'seoward' ),
			'missing_description'   => __( 'No description', 'seoward' ),
			'duplicate_title'       => __( 'Duplicate titles', 'seoward' ),
			'duplicate_description' => __( 'Duplicate descriptions', 'seoward' ),
			'long_title'            => __( 'Long titles', 'seoward' ),
			'long_description'      => __( 'Long descriptions', 'seoward' ),
			'placeholder_text'      => __( 'Lorem ipsum', 'seoward' ),
		);
		/* translators: %s: number of items. */
		echo '<span class="seoward-muted">' . esc_html( sprintf( _n( '%s item:', '%s items:', $summary['items'], 'seoward' ), number_format_i18n( $summary['items'] ) ) ) . '</span> ';
		foreach ( $chips as $flag => $label ) {
			$count = (int) $summary[ $flag ];
			printf(
				'<a class="seoward-chip%1$s%2$s" href="%3$s"%4$s>%5$s <strong>%6$s</strong></a> ',
				$count ? ' has-count' : '',
				$flag === $view['filter'] ? ' is-active' : '',
				esc_url( add_query_arg( array( 'filter' => $flag ) + $keep, $base ) ),
				$flag === $view['filter'] ? ' aria-current="true"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $count ) )
			);
		}
		?>
	</p>
	<?php if ( $summary['truncated'] ) : ?>
		<p class="seoward-hint">
			<?php
			/* translators: %s: number of items. */
			echo esc_html( sprintf( __( 'This site has more than %s posts or terms: the counts and the duplicate checks cover the first ones only.', 'seoward' ), number_format_i18n( Seoward_Items::SCAN_MAX ) ) );
			?>
		</p>
	<?php endif; ?>

	<?php if ( ! $list['items'] ) : ?>
		<div class="seoward-card seoward-section">
			<header>
				<h3><?php echo esc_html( 'all' === $view['filter'] && '' === $view['search'] ? __( 'Nothing to list', 'seoward' ) : __( 'Nothing found', 'seoward' ) ); ?></h3>
				<p><?php echo esc_html( 'issues' === $view['filter'] ? __( 'No problems here: every title and description has a sensible length and none is used twice.', 'seoward' ) : __( 'No pages match this filter.', 'seoward' ) ); ?></p>
			</header>
		</div>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-seoward-bulk>
			<input type="hidden" name="action" value="seoward_bulk_save">
			<?php wp_nonce_field( 'seoward_bulk_save' ); ?>
			<?php foreach ( $keep + array( 'paged' => (string) $list['page'] ) as $arg => $value ) : ?>
				<input type="hidden" name="back[<?php echo esc_attr( $arg ); ?>]" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>

			<table class="widefat striped seoward-bulk-table">
				<thead>
					<tr>
						<th scope="col" class="seoward-bulk-page"><?php esc_html_e( 'Page', 'seoward' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Search title', 'seoward' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Description', 'seoward' ); ?></th>
						<th scope="col" class="seoward-bulk-keyword"><?php esc_html_e( 'Focus keyword', 'seoward' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $list['items'] as $row ) : ?>
						<?php
						$is_term = 'term' === $row['kind'];
						$id      = $is_term ? $row['term_id'] : $row['post_id'];
						$key     = $row['kind'] . '-' . $id;
						$edit    = $is_term ? get_edit_term_link( $id, $row['taxonomy'] ) : get_edit_post_link( $id );
						$object  = $is_term ? get_taxonomy( $row['taxonomy'] ) : get_post_type_object( $row['post_type'] );
						$status  = $is_term ? null : get_post_status_object( $row['status'] );
						$seo     = $row['seo'];

						$rows_data[ $key ] = array(
							'name'     => $row['name'],
							'own'      => $row['own'],
							'template' => $row['template'],
							'prints'   => array(
								'title'       => $seo['title'],
								'description' => $seo['description'],
							),
							'flags'    => $row['flags']['list'],
							'keyword'  => $row['keyword_checks'],
						);
						?>
						<tr data-seoward-bulk-row="<?php echo esc_attr( $key ); ?>">
							<td class="seoward-bulk-page">
								<strong><?php echo $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( '' === $row['name'] ? __( '(no title)', 'seoward' ) : $row['name'] ) . '</a>' : esc_html( $row['name'] ); ?></strong>
								<span class="seoward-muted">
									<?php
									echo esc_html( $object ? $object->labels->singular_name : '' );
									if ( $status && 'publish' !== $row['status'] ) {
										echo ' &middot; ' . esc_html( $status->label );
									}
									?>
								</span>
								<?php if ( $seo['noindex'] ) : ?>
									<span class="seoward-pill"><?php esc_html_e( 'Kept out of search results', 'seoward' ); ?></span>
								<?php endif; ?>
								<?php if ( in_array( 'placeholder_text', $row['flags']['list'], true ) ) : ?>
									<span class="seoward-pill bad"><?php esc_html_e( 'Still has lorem ipsum', 'seoward' ); ?></span>
								<?php endif; ?>
								<?php if ( $row['url'] ) : ?>
									<span class="seoward-bulk-links">
										<a class="seoward-bulk-view" href="<?php echo esc_url( $row['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'seoward' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'seoward' ); ?></span></a>
										<?php if ( $is_public && ! $is_term && 'publish' === $row['status'] ) : ?>
											<a class="seoward-bulk-view" href="<?php echo esc_url( Seoward_Admin::test_url( 'google', $row['url'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Test in Google', 'seoward' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(Rich Results Test, opens in a new tab)', 'seoward' ); ?></span></a>
											<a class="seoward-bulk-view" href="<?php echo esc_url( Seoward_Admin::test_url( 'schema', $row['url'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Validate schema', 'seoward' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(Schema.org validator, opens in a new tab)', 'seoward' ); ?></span></a>
										<?php endif; ?>
									</span>
								<?php endif; ?>
							</td>
							<?php foreach ( array( 'title', 'description' ) as $field ) : ?>
								<?php
								$field_id = 'seoward-bulk-' . $key . '-' . $field;
								$length   = $seo[ $field . '_length' ];
								$max      = 'title' === $field ? Seoward_Items::TITLE_MAX : Seoward_Items::DESCRIPTION_MAX;
								$source   = $seo[ $field . '_source' ];
								$attrs    = array(
									'id'                    => $field_id,
									'name'                  => 'items[' . $key . '][' . $field . ']',
									'placeholder'           => $row['template'][ $field ],
									'data-seoward-field'    => 'bulk.' . $key . '.' . $field,
									'data-seoward-max'      => (int) $max,
									'data-seoward-template' => $row['template'][ $field ],
									'aria-describedby'      => $field_id . '-count',
								);
								?>
								<td class="seoward-bulk-field">
									<label class="screen-reader-text" for="<?php echo esc_attr( $field_id ); ?>">
										<?php
										/* translators: 1: field name, 2: page name. */
										echo esc_html( sprintf( __( '%1$s for %2$s', 'seoward' ), 'title' === $field ? __( 'Search title', 'seoward' ) : __( 'Description', 'seoward' ), $row['name'] ) );
										?>
									</label>
									<?php if ( 'title' === $field ) : ?>
										<input type="text" class="widefat" <?php seoward_attrs( $attrs ); ?> value="<?php echo esc_attr( $row['own'][ $field ] ); ?>">
									<?php else : ?>
										<textarea class="widefat" rows="2" <?php seoward_attrs( $attrs ); ?>><?php echo esc_textarea( $row['own'][ $field ] ); ?></textarea>
									<?php endif; ?>
									<input type="hidden" name="orig[<?php echo esc_attr( $key ); ?>][<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( $row['own'][ $field ] ); ?>">
									<p class="seoward-bulk-prints">
										<span class="seoward-bulk-count<?php echo $length > $max ? ' is-over' : ( 0 === $length ? ' is-zero' : '' ); ?>" id="<?php echo esc_attr( $field_id . '-count' ); ?>" data-over-label="<?php esc_attr_e( 'too long', 'seoward' ); ?>" data-seoward-count="<?php echo esc_attr( (string) $length ); ?>"><?php echo esc_html( (string) $length ); ?></span><span class="screen-reader-text"> <?php /* translators: %d: characters search engines usually show. */ echo esc_html( sprintf( __( 'characters, about %d shown', 'seoward' ), $max ) ); ?></span>
										<?php if ( '' !== $seo[ $field ] ) : ?>
											<span class="seoward-bulk-text" data-seoward-prints>
												<?php
												if ( $seo[ $field ] === $row['own'][ $field ] || ( '' === $row['own'][ $field ] && $seo[ $field ] === $row['template'][ $field ] ) ) {
													// The field (or its placeholder) already shows the text: just say where it comes from.
													echo esc_html( ucfirst( $sources[ $source ] ?? $source ) );
												} else {
													/* translators: 1: what the page prints, 2: where it comes from (own, from the template...). */
													echo esc_html( sprintf( __( 'Shows: %1$s (%2$s)', 'seoward' ), $seo[ $field ], $sources[ $source ] ?? $source ) );
												}
												?>
											</span>
										<?php endif; ?>
										<span class="seoward-bulk-changed" data-seoward-changed hidden><?php esc_html_e( 'Not saved yet', 'seoward' ); ?></span>
									</p>
									<p class="seoward-bulk-flags"><?php $pills( $row['flags'], $field ); ?></p>
								</td>
							<?php endforeach; ?>
							<td class="seoward-bulk-field seoward-bulk-keyword">
								<?php $kw_id = 'seoward-bulk-' . $key . '-keyword'; ?>
								<label class="screen-reader-text" for="<?php echo esc_attr( $kw_id ); ?>">
									<?php
									/* translators: %s: page name. */
									echo esc_html( sprintf( __( 'Focus keyword for %s', 'seoward' ), $row['name'] ) );
									?>
								</label>
								<input type="text" class="widefat" id="<?php echo esc_attr( $kw_id ); ?>" name="items[<?php echo esc_attr( $key ); ?>][keyword]" value="<?php echo esc_attr( $row['own']['keyword'] ); ?>" data-seoward-keyword data-seoward-field="<?php echo esc_attr( 'bulk.' . $key . '.keyword' ); ?>">
								<input type="hidden" name="orig[<?php echo esc_attr( $key ); ?>][keyword]" value="<?php echo esc_attr( $row['own']['keyword'] ); ?>">
								<p class="seoward-bulk-prints">
									<?php if ( $row['keyword_checks'] ) : ?>
										<?php
										$kw     = $row['keyword_checks'];
										$missed = wp_list_pluck(
											array_filter(
												$kw['checks'],
												static function ( $check ) {
													return ! $check['ok'];
												}
											),
											'label'
										);
										?>
										<span class="seoward-pill <?php echo esc_attr( $kw['passed'] === $kw['total'] ? 'up' : '' ); ?>">
											<?php
											/* translators: 1: checks passed, 2: checks in all. */
											echo esc_html( sprintf( __( 'Found in %1$d of %2$d places', 'seoward' ), $kw['passed'], $kw['total'] ) );
											?>
										</span>
										<?php if ( $missed ) : ?>
											<?php /* translators: %s: places the keyword is missing from. */ ?>
											<span class="seoward-hint seoward-kw-missing"><?php echo esc_html( sprintf( __( 'Missing: %s', 'seoward' ), implode( ', ', $missed ) ) ); ?></span>
										<?php endif; ?>
									<?php endif; ?>
									<span class="seoward-bulk-changed" data-seoward-changed hidden><?php esc_html_e( 'Not saved yet', 'seoward' ); ?></span>
								</p>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<div class="seoward-bulk-footer">
				<div class="seoward-bulk-pages">
					<?php
					if ( $list['pages'] > 1 ) {
						/* translators: 1: current page, 2: number of pages, 3: number of items. */
						echo '<span class="seoward-muted">' . esc_html( sprintf( __( 'Page %1$d of %2$d (%3$s items)', 'seoward' ), $list['page'], $list['pages'], number_format_i18n( $list['total'] ) ) ) . '</span> ';
						if ( $list['page'] > 1 ) {
							echo '<a class="seoward-btn seoward-btn-secondary" href="' . esc_url( add_query_arg( array( 'paged' => $list['page'] - 1 ) + $keep, $base ) ) . '">' . esc_html__( 'Previous', 'seoward' ) . '</a> ';
						}
						if ( $list['page'] < $list['pages'] ) {
							echo '<a class="seoward-btn seoward-btn-secondary" href="' . esc_url( add_query_arg( array( 'paged' => $list['page'] + 1 ) + $keep, $base ) ) . '">' . esc_html__( 'Next', 'seoward' ) . '</a>';
						}
					} else {
						/* translators: %s: number of items. */
						echo '<span class="seoward-muted">' . esc_html( sprintf( _n( '%s item', '%s items', $list['total'], 'seoward' ), number_format_i18n( $list['total'] ) ) ) . '</span>';
					}
					?>
				</div>
				<button type="submit" class="seoward-btn seoward-btn-primary" data-seoward-bulk-save data-seoward-field="bulk.save"><?php esc_html_e( 'Save changes', 'seoward' ); ?></button>
			</div>
			<p class="seoward-hint"><?php esc_html_e( 'Save before moving to another page of the list. Tokens such as {title} {sep} {site} work here too; the count shows the length once saved.', 'seoward' ); ?></p>
		</form>
	<?php endif; ?>

	<?php
	Seoward_Admin::agent_notes(
		'bulk',
		array(
			__( 'This screen lists pages, posts or terms with the search title and description each one shows, and edits them in place. It is the same data as each page\'s own Search appearance fields.', 'seoward' ),
			__( 'The Show, Which and Search controls at the top filter the list (they are links and a GET form, nothing is saved by them). "Needs attention" lists pages with no description, a title or description used by another published page, or one longer than search results show.', 'seoward' ),
			__( 'Each row has a Search title field and a Description field holding the page\'s own value. An empty field uses the template, shown as the field placeholder and in the "Shows:" line. Only fields that were changed are saved, by the "Save changes" button at the bottom; changes on other pages of the list are not kept until saved.', 'seoward' ),
			__( 'Write descriptions from the page\'s real content and never invent facts or offers. Titles: about 50 to 60 characters. Descriptions: about 120 to 155.', 'seoward' ),
			__( 'The Focus keyword column holds each page\'s focus keyword (never printed) and says in how many of six places it appears: search title, start of the title, description, a heading, the page address, the opening text. Hover or read the hidden text for which ones are missing. Saved with the same button.', 'seoward' ),
			__( 'Search engine settings (noindex, canonical) are not edited here; they are on each page\'s own Search appearance fields.', 'seoward' ),
			__( '"Still has lorem ipsum" marks pages whose text still holds placeholder copy: tell the site owner, do not write over page content from here.', 'seoward' ),
			__( 'On a live site each published page has "Test in Google" (Google\'s Rich Results Test) and "Validate schema" (validator.schema.org) links. They open outside sites that fetch the public page; they are hidden on staging, which those tools cannot reach usefully.', 'seoward' ),
		),
		array(
			'screen'  => 'bulk',
			'view'    => $view,
			'filters' => array_keys( $filters ),
			'types'   => array_keys( $types ),
			'fields'  => array(
				'title'       => 'items[{kind}-{id}][title]',
				'description' => 'items[{kind}-{id}][description]',
				'keyword'     => 'items[{kind}-{id}][keyword]',
			),
			'page'    => $list['page'],
			'pages'   => $list['pages'],
			'total'   => $list['total'],
			'summary' => $summary,
			'rows'    => $rows_data,
		)
	);
	?>
</div>
