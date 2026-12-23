<?php
/**
 * Image alt text screen: images in the media library, their alt text, decorative marks and settings.
 *
 * @package Seoward
 * @var array $args { view: Seoward_Admin::alt_view(), list: Seoward_Alt::query(), counts: Seoward_Alt::counts(), settings: Seoward_Alt::settings() }.
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- view-scoped variables.

$view     = $args['view'];
$list     = $args['list'];
$counts   = $args['counts'];
$settings = $args['settings'];
$base     = Seoward_Admin::url( Seoward_Admin::ALT_SLUG );
$keep     = array_filter(
	array(
		'filter' => 'missing' !== $view['filter'] ? $view['filter'] : '',
		's'      => rawurlencode( $view['search'] ),
	)
);
$filters  = array(
	'missing'    => __( 'No alt text', 'seoward' ),
	'decorative' => __( 'Decorative', 'seoward' ),
	'all'        => __( 'All images', 'seoward' ),
);
?>
<div class="wrap seoward-wrap seoward-wrap-wide">
	<h1 class="screen-reader-text"><?php esc_html_e( 'Image alt text', 'seoward' ); ?></h1>
	<?php seoward_masthead( 'alt' ); ?>
	<?php seoward_saved_notice(); ?>
	<?php seoward_standby_notice(); ?>
	<?php
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only counts.
	if ( isset( $_GET['saved'] ) ) {
		$saved = (int) $_GET['saved'];
		/* translators: %d: number of images saved. */
		seoward_notice( 'success', $saved ? sprintf( _n( '%d image saved.', '%d images saved.', $saved, 'seoward' ), $saved ) : __( 'Nothing had changed, so nothing was saved.', 'seoward' ) );
	}
	if ( ! empty( $_GET['failed'] ) ) {
		/* translators: %d: number of images. */
		seoward_notice( 'error', sprintf( _n( '%d image could not be saved (it was deleted, or you may not edit it).', '%d images could not be saved (they were deleted, or you may not edit them).', (int) $_GET['failed'], 'seoward' ), (int) $_GET['failed'] ) );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	?>

	<div class="seoward-page-head">
		<div>
			<h2><?php esc_html_e( 'Image alt text', 'seoward' ); ?></h2>
			<p class="seoward-page-sub"><?php esc_html_e( 'Alt text tells screen reader users and search engines what a picture shows. Describe what matters about it on the page, in a short sentence. Mark images that are only decoration as decorative, so screen readers skip them.', 'seoward' ); ?></p>
		</div>
	</div>

	<?php
	$agent_rows = array();
	foreach ( $list['items'] as $row ) {
		$agent_rows[ $row['id'] ] = array(
			'filename'   => $row['filename'],
			'image_url'  => $row['image_url'],
			'alt'        => $row['alt'],
			'decorative' => $row['decorative'],
			'suggestion' => $row['suggestion'],
			'used_on'    => $row['used_on'] ? $row['used_on']['url'] : '',
		);
	}
	Seoward_Admin::agent_notes(
		'alt',
		array(
			__( 'A list of images in the media library with their alt text. The alt text saved here is the media library\'s own, so every page that uses the image gets it.', 'seoward' ),
			__( 'Write alt text only after looking at the image itself (image_url in the JSON data, which may be AVIF; the "Edit in media library" link shows it too). Describe what it shows that matters on the page it is used on, in one short sentence, usually under 125 characters. Do not start with "image of" or "photo of", do not stuff keywords and do not guess names, places or facts the image or page does not show.', 'seoward' ),
			__( 'Tick "Decorative" only for images that carry no information (backgrounds, dividers, ornaments). Decorative images print an empty alt so screen readers skip them; their alt text is cleared.', 'seoward' ),
			__( '"Use suggestion" fills the field from the file name. It only appears when the file name is written in words; check it still describes the picture.', 'seoward' ),
			__( 'The filter links and search box at the top change the list and save nothing. Changes in the list are only saved by the "Save changes" button at the bottom; save before moving to another page of the list.', 'seoward' ),
			__( 'The options at the bottom of the screen have their own "Save options" button.', 'seoward' ),
		),
		array(
			'screen'   => 'alt',
			'save'     => __( 'Save changes', 'seoward' ),
			'filter'   => $view['filter'],
			'counts'   => $counts,
			'fields'   => array(
				'alt'        => 'items[{id}][alt]',
				'decorative' => 'items[{id}][decorative]',
			),
			'rows'     => $agent_rows,
			'settings' => array(
				'name'  => 'seoward[alt][fill|fallback|on_upload]',
				'value' => $settings,
			),
		)
	);
	?>

	<p class="seoward-bulk-summary">
		<?php
		foreach ( $filters as $key => $label ) {
			$url = add_query_arg( array_filter( array( 'filter' => 'missing' !== $key ? $key : '' ) ), $base );
			printf(
				'<a class="seoward-chip%1$s%2$s" href="%3$s"%4$s>%5$s <strong>%6$s</strong></a> ',
				'missing' === $key && $counts['missing'] ? ' has-count' : '',
				$key === $view['filter'] ? ' is-active' : '',
				esc_url( $url ),
				$key === $view['filter'] ? ' aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $counts[ $key ] ) )
			);
		}
		?>
	</p>

	<form class="seoward-card seoward-bulk-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="<?php echo esc_attr( Seoward_Admin::ALT_SLUG ); ?>">
		<input type="hidden" name="filter" value="<?php echo esc_attr( $view['filter'] ); ?>">
		<div class="seoward-field">
			<label for="seoward-alt-search"><?php esc_html_e( 'Search images', 'seoward' ); ?></label>
			<input type="search" id="seoward-alt-search" name="s" value="<?php echo esc_attr( $view['search'] ); ?>" data-seoward-field="alt.search">
		</div>
		<button type="submit" class="seoward-btn seoward-btn-secondary"><?php esc_html_e( 'Search', 'seoward' ); ?></button>
	</form>

	<?php if ( ! $list['items'] ) : ?>
		<div class="seoward-card seoward-section">
			<p>
				<?php
				if ( 'missing' === $view['filter'] && '' === $view['search'] ) {
					esc_html_e( 'Every image in the media library has alt text or is marked decorative.', 'seoward' );
				} else {
					esc_html_e( 'No images match.', 'seoward' );
				}
				?>
			</p>
		</div>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-seoward-alt>
			<input type="hidden" name="action" value="seoward_alt_save">
			<?php wp_nonce_field( 'seoward_alt_save' ); ?>
			<?php foreach ( array( 'filter' => $view['filter'], 's' => $view['search'], 'paged' => (string) $list['page'] ) as $arg => $value ) : ?>
				<input type="hidden" name="back[<?php echo esc_attr( $arg ); ?>]" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>

			<table class="widefat striped seoward-bulk-table seoward-alt-table">
				<thead>
					<tr>
						<th scope="col" class="seoward-alt-thumb"><span class="screen-reader-text"><?php esc_html_e( 'Preview', 'seoward' ); ?></span></th>
						<th scope="col" class="seoward-bulk-page"><?php esc_html_e( 'Image', 'seoward' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Alt text', 'seoward' ); ?></th>
						<th scope="col" class="seoward-alt-decorative"><?php esc_html_e( 'Decorative', 'seoward' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $list['items'] as $row ) : ?>
						<?php
						$id      = (int) $row['id'];
						$field   = 'seoward-alt-' . $id;
						$preview = '' !== $row['title'] ? $row['title'] : $row['filename'];
						?>
						<tr data-seoward-alt-row>
							<td class="seoward-alt-thumb">
								<a href="<?php echo esc_url( $row['image_url'] ); ?>" target="_blank" rel="noopener">
									<?php // The row's own text names the image; the preview is for sighted editors. ?>
									<img src="<?php echo esc_url( $row['thumb_url'] ); ?>" alt="" loading="lazy" width="72" height="72">
									<span class="screen-reader-text">
										<?php
										/* translators: %s: image title or file name. */
										echo esc_html( sprintf( __( 'Open %s full size (opens in a new tab)', 'seoward' ), $preview ) );
										?>
									</span>
								</a>
							</td>
							<td class="seoward-bulk-page">
								<strong><?php echo esc_html( $row['filename'] ); ?></strong>
								<span class="seoward-muted">
									<?php
									echo esc_html( $row['title'] );
									if ( $row['width'] ) {
										echo ' &middot; ' . esc_html( $row['width'] . '×' . $row['height'] );
									}
									?>
								</span>
								<?php if ( '' !== $row['caption'] ) : ?>
									<span class="seoward-muted"><?php echo esc_html( wp_trim_words( $row['caption'], 20 ) ); ?></span>
								<?php endif; ?>
								<span class="seoward-bulk-links">
									<?php if ( $row['used_on'] ) : ?>
										<a class="seoward-bulk-view" href="<?php echo esc_url( $row['used_on']['url'] ); ?>" target="_blank" rel="noopener">
											<?php
											/* translators: %s: page title. */
											echo esc_html( sprintf( __( 'Uploaded to: %s', 'seoward' ), $row['used_on']['title'] ) );
											?>
											<span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'seoward' ); ?></span>
										</a>
									<?php endif; ?>
									<?php if ( '' !== $row['edit_url'] ) : ?>
										<a class="seoward-bulk-view" href="<?php echo esc_url( $row['edit_url'] ); ?>"><?php esc_html_e( 'Edit in media library', 'seoward' ); ?></a>
									<?php endif; ?>
								</span>
							</td>
							<td class="seoward-bulk-field">
								<label class="screen-reader-text" for="<?php echo esc_attr( $field ); ?>">
									<?php
									/* translators: %s: image file name. */
									echo esc_html( sprintf( __( 'Alt text for %s', 'seoward' ), $row['filename'] ) );
									?>
								</label>
								<input type="hidden" name="orig[<?php echo esc_attr( $id ); ?>][alt]" value="<?php echo esc_attr( $row['alt'] ); ?>">
								<input type="hidden" name="orig[<?php echo esc_attr( $id ); ?>][decorative]" value="<?php echo $row['decorative'] ? '1' : ''; ?>">
								<input type="text" class="widefat" id="<?php echo esc_attr( $field ); ?>" name="items[<?php echo esc_attr( $id ); ?>][alt]" value="<?php echo esc_attr( $row['alt'] ); ?>" maxlength="250" aria-describedby="<?php echo esc_attr( $field . '-count' ); ?>" data-seoward-alt-input data-seoward-field="<?php echo esc_attr( 'alt.' . $id . '.alt' ); ?>"<?php disabled( $row['decorative'] ); ?>>
								<p class="seoward-bulk-prints">
									<span class="seoward-bulk-count<?php echo '' === $row['alt'] ? ' is-zero' : ( mb_strlen( $row['alt'] ) > Seoward_Alt_Rules::MAX ? ' is-over' : '' ); ?>" id="<?php echo esc_attr( $field . '-count' ); ?>" data-over-label="<?php esc_attr_e( 'too long', 'seoward' ); ?>" data-seoward-count><?php echo esc_html( (string) mb_strlen( $row['alt'] ) ); ?></span><span class="screen-reader-text"> <?php esc_html_e( 'characters, under 125 is best', 'seoward' ); ?></span>
									<?php if ( '' === $row['alt'] && '' !== $row['suggestion'] && ! $row['decorative'] ) : ?>
										<button type="button" class="button-link" data-seoward-suggest="<?php echo esc_attr( $row['suggestion'] ); ?>" data-seoward-field="<?php echo esc_attr( 'alt.' . $id . '.suggest' ); ?>">
											<?php
											/* translators: %s: suggested alt text. */
											echo esc_html( sprintf( __( 'Use suggestion: "%s"', 'seoward' ), $row['suggestion'] ) );
											?>
										</button>
									<?php endif; ?>
									<span data-seoward-decorative-note<?php echo $row['decorative'] ? '' : ' hidden'; ?>><?php esc_html_e( 'Decorative: prints an empty alt so screen readers skip it.', 'seoward' ); ?></span>
									<span class="seoward-bulk-changed" data-seoward-changed hidden><?php esc_html_e( 'Not saved yet', 'seoward' ); ?></span>
								</p>
							</td>
							<td class="seoward-alt-decorative">
								<label class="seoward-check">
									<input type="checkbox" name="items[<?php echo esc_attr( $id ); ?>][decorative]" value="1" <?php checked( $row['decorative'] ); ?> data-seoward-alt-decorative data-seoward-field="<?php echo esc_attr( 'alt.' . $id . '.decorative' ); ?>">
									<span class="screen-reader-text">
										<?php
										/* translators: %s: image file name. */
										echo esc_html( sprintf( __( '%s is decorative', 'seoward' ), $row['filename'] ) );
										?>
									</span>
								</label>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<div class="seoward-bulk-footer">
				<div class="seoward-bulk-pages">
					<?php
					/* translators: 1: page number, 2: number of pages, 3: number of images. */
					echo '<span class="seoward-muted">' . esc_html( sprintf( __( 'Page %1$d of %2$d (%3$s images)', 'seoward' ), $list['page'], max( 1, $list['pages'] ), number_format_i18n( $list['total'] ) ) ) . '</span> ';
					if ( $list['page'] > 1 ) {
						echo '<a class="seoward-btn seoward-btn-secondary" href="' . esc_url( add_query_arg( array( 'paged' => $list['page'] - 1 ) + $keep, $base ) ) . '">' . esc_html__( 'Previous', 'seoward' ) . '</a> ';
					}
					if ( $list['page'] < $list['pages'] ) {
						echo '<a class="seoward-btn seoward-btn-secondary" href="' . esc_url( add_query_arg( array( 'paged' => $list['page'] + 1 ) + $keep, $base ) ) . '">' . esc_html__( 'Next', 'seoward' ) . '</a>';
					}
					?>
				</div>
				<button type="submit" class="seoward-btn seoward-btn-primary" data-seoward-alt-save data-seoward-field="alt.save"><?php esc_html_e( 'Save changes', 'seoward' ); ?></button>
			</div>
			<p class="seoward-hint"><?php esc_html_e( 'Save before moving to another page of the list. Saved alt text goes into the media library, so every page using the image picks it up.', 'seoward' ); ?></p>
		</form>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seoward-settings">
		<input type="hidden" name="action" value="seoward_save_settings">
		<input type="hidden" name="seoward_screen" value="<?php echo esc_attr( Seoward_Admin::ALT_SLUG ); ?>">
		<?php wp_nonce_field( 'seoward_save_settings' ); ?>
		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Automatic alt text', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Applied as pages are shown; nothing in your posts is changed, and alt text someone wrote for a spot is never replaced.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<?php foreach ( array_keys( Seoward_Alt::defaults() ) as $key ) : ?>
					<input type="hidden" name="seoward[alt][<?php echo esc_attr( $key ); ?>]" value="0">
				<?php endforeach; ?>
				<label class="seoward-check">
					<input type="checkbox" name="seoward[alt][fill]" value="1" <?php checked( (int) $settings['fill'], 1 ); ?> data-seoward-field="alt.settings.fill">
					<span>
						<strong><?php esc_html_e( 'Use the media library\'s alt text on every page', 'seoward' ); ?></strong>
						<span class="seoward-hint"><?php esc_html_e( 'The editor copies an image\'s alt text into a post when the image is inserted, so alt text added to the library later never reaches older posts. With this on, images with no alt of their own use the library\'s. Recommended.', 'seoward' ); ?></span>
					</span>
				</label>
				<label class="seoward-check">
					<input type="checkbox" name="seoward[alt][on_upload]" value="1" <?php checked( (int) $settings['on_upload'], 1 ); ?> data-seoward-field="alt.settings.on_upload">
					<span>
						<strong><?php esc_html_e( 'Fill in alt text from the file name on upload', 'seoward' ); ?></strong>
						<span class="seoward-hint"><?php esc_html_e( 'Only for file names written in words, such as red-kayak-on-lake-taupo.jpg. Camera names (IMG_2034), screenshots and one-word names are skipped. Saved to the media library, where you can improve it.', 'seoward' ); ?></span>
					</span>
				</label>
				<label class="seoward-check">
					<input type="checkbox" name="seoward[alt][fallback]" value="1" <?php checked( (int) $settings['fallback'], 1 ); ?> data-seoward-field="alt.settings.fallback">
					<span>
						<strong><?php esc_html_e( 'Use the file name for images that still have no alt text', 'seoward' ); ?></strong>
						<span class="seoward-hint"><?php esc_html_e( 'The same rule, applied as pages are shown, for images already in the library. A file name rarely says what matters about a picture, so writing alt text above is better.', 'seoward' ); ?></span>
					</span>
				</label>
			</div>
		</section>
		<div class="seoward-actions">
			<button type="submit" class="seoward-btn seoward-btn-secondary" data-seoward-field="alt.settings.save"><?php esc_html_e( 'Save options', 'seoward' ); ?></button>
		</div>
	</form>
</div>
