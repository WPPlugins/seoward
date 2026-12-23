<?php
/**
 * Redirects: rules, the opt-in 404 log, options and imports.
 *
 * @package Seoward
 * @var array $args { view, list: Seoward_Redirects::query(), counts, import: source => count }.
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- view-scoped variables.

$view     = $args['view'];
$list     = $args['list'];
$counts   = $args['counts'];
$base     = Seoward_Admin::url( Seoward_Admin::REDIRECTS_SLUG );
$is_log   = '404' === $view['tab'];
$log_on   = (bool) Seoward_Settings::get( 'log_404' );
$notice   = get_transient( 'seoward_redirect_notice_' . get_current_user_id() );
$codes    = array(
	301 => __( '301 Moved for good', 'seoward' ),
	302 => __( '302 Moved for now', 'seoward' ),
	307 => __( '307 Moved for now (keeps form data)', 'seoward' ),
	410 => __( '410 Gone (deleted on purpose)', 'seoward' ),
	451 => __( '451 Unavailable for legal reasons', 'seoward' ),
);
$origins  = array(
	'manual' => __( 'Added by hand', 'seoward' ),
	'slug'   => __( 'Address changed', 'seoward' ),
	'import' => __( 'Imported', 'seoward' ),
);
$back     = array_filter(
	array(
		'tab'   => $is_log ? '404' : '',
		's'     => $view['search'],
		'paged' => $list['page'] > 1 ? (string) $list['page'] : '',
	)
);

if ( $notice ) {
	delete_transient( 'seoward_redirect_notice_' . get_current_user_id() );
}

// The form: a rule being edited, a logged 404 being answered, a submission that failed, or a new one.
$form = array(
	'id'      => 0,
	'source'  => '',
	'target'  => '',
	'code'    => 301,
	'regex'   => false,
	'enabled' => true,
	'note'    => '',
);
if ( $view['edit'] && 'redirect' === $view['edit']['kind'] ) {
	$form = array_intersect_key( $view['edit'], $form ) + $form;
} elseif ( $view['from'] && 'miss' === $view['from']['kind'] ) {
	$form['source'] = $view['from']['source'];
} elseif ( $notice && ! empty( $notice['draft'] ) ) {
	$form = array_merge( $form, $notice['draft'] );
	$form['regex']   = ! empty( $notice['draft']['regex'] );
	$form['enabled'] = ! empty( $notice['draft']['enabled'] ) || empty( $notice['draft']['id'] );
	$form['code']    = (int) $form['code'];
}
$editing = (int) $form['id'] > 0;

/**
 * Hidden fields that bring a form back to the same view.
 */
$keep = static function () use ( $back ) {
	foreach ( $back as $key => $value ) {
		printf( '<input type="hidden" name="back[%s]" value="%s">', esc_attr( $key ), esc_attr( $value ) );
	}
};
?>
<div class="wrap seoward-wrap seoward-wrap-wide">
	<h1 class="screen-reader-text"><?php esc_html_e( 'Redirects', 'seoward' ); ?></h1>
	<?php seoward_masthead( 'redirects' ); ?>
	<?php
	if ( $notice ) {
		seoward_notice( $notice['type'], $notice['message'] );
		if ( ! empty( $notice['import'] ) ) {
			echo '<details class="seoward-card seoward-section"><summary>' . esc_html__( 'Skipped rules', 'seoward' ) . '</summary><ul>';
			foreach ( $notice['import'] as $skip ) {
				echo '<li><code>' . esc_html( $skip['source'] ) . '</code> ' . esc_html( $skip['reason'] ) . '</li>';
			}
			echo '</ul></details>';
		}
	}
	?>

	<div class="seoward-page-head">
		<div>
			<h2><?php esc_html_e( 'Redirects', 'seoward' ); ?></h2>
			<p class="seoward-page-sub"><?php esc_html_e( 'Send visitors and search engines from old addresses to new ones, so links from other sites and old search results keep working.', 'seoward' ); ?></p>
		</div>
	</div>

	<?php
	Seoward_Admin::agent_notes(
		'redirects',
		array(
			__( 'This screen manages redirects: an old address on this site (a path such as /old-page) sends visitors to a new address with a 301 (moved for good), 302 or 307 (moved for now), or answers 410 (gone) or 451 (legal reasons) with the 404 page.', 'seoward' ),
			__( 'Add or change one with the form at the top and its "Save redirect" button. "Old address" is a path on this site; a full address on this site is shortened to its path. "New address" is a full address or a path. Use 301 unless the site owner says the move is temporary.', 'seoward' ),
			__( 'Pattern rules use a regular expression on the path; $1, $2 in the new address take the matched groups. Only use them when the owner asked for a pattern: a loose pattern can redirect pages that should not move.', 'seoward' ),
			__( 'Rules marked "Address changed" were added automatically when a page or term got a new address; they follow the item to wherever it lives now.', 'seoward' ),
			__( 'Deleting is done by ticking rows and pressing "Delete selected". It cannot be undone.', 'seoward' ),
			__( 'The 404 log (a tab, off by default) lists addresses visitors asked for that do not exist, with "Redirect it" links that fill the form. Turning it on stores every 404 address, so only do it when the owner asked.', 'seoward' ),
			__( 'Never redirect a page that exists and that the owner did not ask to move.', 'seoward' ),
		),
		array(
			'screen' => 'redirects',
			'tab'    => $view['tab'],
			'form'   => array(
				'fields' => array(
					'source'  => 'redirect[source]',
					'target'  => 'redirect[target]',
					'code'    => 'redirect[code]',
					'regex'   => 'redirect[regex]',
					'enabled' => 'redirect[enabled]',
					'note'    => 'redirect[note]',
					'id'      => 'redirect[id]',
				),
				'codes'  => array_keys( $codes ),
				'save'   => __( 'Save redirect', 'seoward' ),
				'value'  => $form,
			),
			'counts' => $counts,
			'list'   => $list,
			'options' => array(
				'slug_redirects' => (bool) Seoward_Settings::get( 'slug_redirects' ),
				'log_404'        => $log_on,
			),
		)
	);
	?>

	<nav class="seoward-tabs-nav" aria-label="<?php esc_attr_e( 'Redirects', 'seoward' ); ?>">
		<a href="<?php echo esc_url( $base ); ?>" class="<?php echo $is_log ? '' : 'is-active'; ?>"<?php echo $is_log ? '' : ' aria-current="page"'; ?>>
			<?php esc_html_e( 'Redirects', 'seoward' ); ?> <span class="seoward-count"><?php echo esc_html( number_format_i18n( $counts['redirects'] ) ); ?></span>
		</a>
		<a href="<?php echo esc_url( add_query_arg( 'tab', '404', $base ) ); ?>" class="<?php echo $is_log ? 'is-active' : ''; ?>"<?php echo $is_log ? ' aria-current="page"' : ''; ?>>
			<?php esc_html_e( '404 log', 'seoward' ); ?> <span class="seoward-count"><?php echo esc_html( $log_on || $counts['misses'] ? number_format_i18n( $counts['misses'] ) : __( 'off', 'seoward' ) ); ?></span>
		</a>
	</nav>

	<?php if ( ! $is_log ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seoward-card seoward-section seoward-redirect-form" id="seoward-redirect-form">
			<input type="hidden" name="action" value="seoward_redirect_save">
			<input type="hidden" name="redirect[id]" value="<?php echo esc_attr( (string) (int) $form['id'] ); ?>">
			<?php wp_nonce_field( 'seoward_redirect_save' ); ?>
			<?php $keep(); ?>
			<header>
				<h3><?php echo esc_html( $editing ? __( 'Edit redirect', 'seoward' ) : __( 'Add a redirect', 'seoward' ) ); ?></h3>
			</header>
			<div class="seoward-fields">
				<div class="seoward-redirect-grid">
					<div class="seoward-field">
						<label for="seoward-redirect-source"><?php esc_html_e( 'Old address (required)', 'seoward' ); ?></label>
						<input type="text" id="seoward-redirect-source" name="redirect[source]" data-seoward-field="redirect.source" class="seoward-input-wide" value="<?php echo esc_attr( $form['source'] ); ?>" placeholder="/old-page" required>
					</div>
					<div class="seoward-field">
						<label for="seoward-redirect-code"><?php esc_html_e( 'Type', 'seoward' ); ?></label>
						<select id="seoward-redirect-code" name="redirect[code]" data-seoward-field="redirect.code">
							<?php foreach ( $codes as $code => $label ) : ?>
								<option value="<?php echo esc_attr( (string) $code ); ?>" <?php selected( (int) $form['code'], $code ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="seoward-field seoward-redirect-target">
						<label for="seoward-redirect-target"><?php esc_html_e( 'New address', 'seoward' ); ?></label>
						<input type="text" id="seoward-redirect-target" name="redirect[target]" data-seoward-field="redirect.target" class="seoward-input-wide" value="<?php echo esc_attr( $form['target'] ); ?>" placeholder="/new-page">
					</div>
				</div>
				<label class="seoward-check">
					<input type="checkbox" name="redirect[regex]" value="1" data-seoward-field="redirect.regex" <?php checked( (bool) $form['regex'] ); ?>>
					<span><?php esc_html_e( 'The old address is a pattern (regular expression)', 'seoward' ); ?></span>
				</label>
				<p class="seoward-hint"><?php esc_html_e( 'For example ^/blog/(.*)$ with the new address /news/$1 moves a whole section. Patterns are checked against the path, ignoring upper and lower case.', 'seoward' ); ?></p>
				<div class="seoward-field">
					<label for="seoward-redirect-note"><?php esc_html_e( 'Note (optional)', 'seoward' ); ?></label>
					<input type="text" id="seoward-redirect-note" name="redirect[note]" data-seoward-field="redirect.note" class="seoward-input-wide" value="<?php echo esc_attr( $form['note'] ); ?>">
				</div>
				<?php if ( $editing ) : ?>
					<label class="seoward-check">
						<input type="checkbox" name="redirect[enabled]" value="1" data-seoward-field="redirect.enabled" <?php checked( (bool) $form['enabled'] ); ?>>
						<span><?php esc_html_e( 'This redirect is on', 'seoward' ); ?></span>
					</label>
				<?php else : ?>
					<input type="hidden" name="redirect[enabled]" value="1">
				<?php endif; ?>
			</div>
			<div class="seoward-actions">
				<button type="submit" class="seoward-btn seoward-btn-primary" data-seoward-field="redirect.save"><?php esc_html_e( 'Save redirect', 'seoward' ); ?></button>
				<?php if ( $editing ) : ?>
					<a class="seoward-btn seoward-btn-secondary" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Cancel', 'seoward' ); ?></a>
				<?php endif; ?>
			</div>
		</form>
	<?php endif; ?>

	<form class="seoward-card seoward-bulk-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="<?php echo esc_attr( Seoward_Admin::REDIRECTS_SLUG ); ?>">
		<?php if ( $is_log ) : ?>
			<input type="hidden" name="tab" value="404">
		<?php endif; ?>
		<div class="seoward-field">
			<label for="seoward-redirect-search"><?php esc_html_e( 'Search', 'seoward' ); ?></label>
			<input type="text" id="seoward-redirect-search" name="s" value="<?php echo esc_attr( $view['search'] ); ?>" data-seoward-field="redirect.search">
		</div>
		<button type="submit" class="seoward-btn seoward-btn-secondary"><?php esc_html_e( 'Search', 'seoward' ); ?></button>
	</form>

	<?php if ( $is_log && ! $log_on ) : ?>
		<?php seoward_notice( 'warning', __( 'The 404 log is off. Turn it on under "Options" below to see which missing addresses visitors ask for.', 'seoward' ) ); ?>
	<?php endif; ?>

	<?php if ( ! $list['items'] ) : ?>
		<div class="seoward-card seoward-section">
			<header>
				<h3><?php echo esc_html( '' !== $view['search'] ? __( 'Nothing found', 'seoward' ) : ( $is_log ? __( 'No 404s logged', 'seoward' ) : __( 'No redirects yet', 'seoward' ) ) ); ?></h3>
				<?php if ( ! $is_log && '' === $view['search'] ) : ?>
					<p><?php esc_html_e( 'When a published page or category gets a new address, SEOWard adds a redirect from the old one by itself.', 'seoward' ); ?></p>
				<?php endif; ?>
			</header>
		</div>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="seoward_redirect_delete">
			<?php wp_nonce_field( 'seoward_redirect_delete' ); ?>
			<?php $keep(); ?>
			<table class="widefat striped seoward-redirect-table">
				<thead>
					<tr>
						<td class="check-column"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'seoward' ); ?></span></td>
						<th scope="col"><?php echo esc_html( $is_log ? __( 'Missing address', 'seoward' ) : __( 'Old address', 'seoward' ) ); ?></th>
						<?php if ( ! $is_log ) : ?>
							<th scope="col"><?php esc_html_e( 'Goes to', 'seoward' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Type', 'seoward' ); ?></th>
						<?php endif; ?>
						<th scope="col"><?php esc_html_e( 'Hits', 'seoward' ); ?></th>
						<th scope="col"><?php echo esc_html( $is_log ? __( 'Last seen', 'seoward' ) : __( 'Last used', 'seoward' ) ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'seoward' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $list['items'] as $row ) : ?>
						<tr<?php echo ! $is_log && ! $row['enabled'] ? ' class="is-off"' : ''; ?>>
							<th scope="row" class="check-column">
								<input type="checkbox" name="ids[]" value="<?php echo esc_attr( (string) $row['id'] ); ?>" id="seoward-redirect-<?php echo esc_attr( (string) $row['id'] ); ?>" data-seoward-field="redirect.select.<?php echo esc_attr( (string) $row['id'] ); ?>">
								<label class="screen-reader-text" for="seoward-redirect-<?php echo esc_attr( (string) $row['id'] ); ?>"><?php echo esc_html( $row['source'] ); ?></label>
							</th>
							<td>
								<code><?php echo esc_html( $row['source'] ); ?></code>
								<?php if ( ! $is_log ) : ?>
									<span class="seoward-muted">
										<?php
										echo esc_html( $origins[ $row['origin'] ] ?? '' );
										if ( $row['regex'] ) {
											echo ' &middot; ' . esc_html__( 'pattern', 'seoward' );
										}
										if ( ! $row['enabled'] ) {
											echo ' &middot; ' . esc_html__( 'off', 'seoward' );
										}
										if ( '' !== $row['note'] && $row['note'] !== $origins[ $row['origin'] ] ) {
											echo ' &middot; ' . esc_html( $row['note'] );
										}
										?>
									</span>
								<?php endif; ?>
							</td>
							<?php if ( ! $is_log ) : ?>
								<td>
									<?php if ( '' !== $row['goes_to'] ) : ?>
										<a href="<?php echo esc_url( $row['goes_to'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $row['goes_to'] ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'seoward' ); ?></span></a>
									<?php elseif ( ! empty( $row['problem'] ) ) : ?>
										<span class="seoward-pill bad"><?php echo esc_html( $row['problem'] ); ?></span>
									<?php else : ?>
										<span class="seoward-muted"><?php esc_html_e( 'No new address', 'seoward' ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( (string) $row['code'] ); ?></td>
							<?php endif; ?>
							<td><?php echo esc_html( number_format_i18n( $row['hits'] ) ); ?></td>
							<td><?php echo esc_html( $row['last_hit'] ? sprintf( /* translators: %s: time span such as "3 days". */ __( '%s ago', 'seoward' ), human_time_diff( strtotime( $row['last_hit'] ) ) ) : __( 'Never', 'seoward' ) ); ?></td>
							<td>
								<?php if ( $is_log ) : ?>
									<a href="<?php echo esc_url( add_query_arg( 'from', $row['id'], $base ) . '#seoward-redirect-form' ); ?>"><?php esc_html_e( 'Redirect it', 'seoward' ); ?></a>
								<?php else : ?>
									<a href="<?php echo esc_url( add_query_arg( array( 'edit' => $row['id'] ) + $back, $base ) . '#seoward-redirect-form' ); ?>"><?php esc_html_e( 'Edit', 'seoward' ); ?><span class="screen-reader-text"> <?php echo esc_html( $row['source'] ); ?></span></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<div class="seoward-bulk-footer">
				<div class="seoward-bulk-pages">
					<?php
					/* translators: 1: current page, 2: number of pages, 3: number of rows. */
					echo '<span class="seoward-muted">' . esc_html( sprintf( __( 'Page %1$d of %2$d (%3$s rows)', 'seoward' ), $list['page'], $list['pages'], number_format_i18n( $list['total'] ) ) ) . '</span> ';
					if ( $list['page'] > 1 ) {
						echo '<a class="seoward-btn seoward-btn-secondary" href="' . esc_url( add_query_arg( array( 'paged' => $list['page'] - 1 ) + $back, $base ) ) . '">' . esc_html__( 'Previous', 'seoward' ) . '</a> ';
					}
					if ( $list['page'] < $list['pages'] ) {
						echo '<a class="seoward-btn seoward-btn-secondary" href="' . esc_url( add_query_arg( array( 'paged' => $list['page'] + 1 ) + $back, $base ) ) . '">' . esc_html__( 'Next', 'seoward' ) . '</a>';
					}
					?>
				</div>
				<button type="submit" class="seoward-btn seoward-btn-secondary" data-seoward-field="redirect.delete"><?php esc_html_e( 'Delete selected', 'seoward' ); ?></button>
			</div>
		</form>
	<?php endif; ?>

	<?php if ( $is_log && $counts['misses'] ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seoward-actions">
			<input type="hidden" name="action" value="seoward_redirect_clear_log">
			<?php wp_nonce_field( 'seoward_redirect_clear_log' ); ?>
			<button type="submit" class="seoward-btn seoward-btn-secondary" data-seoward-field="redirect.clear_log"><?php esc_html_e( 'Empty the 404 log', 'seoward' ); ?></button>
		</form>
	<?php endif; ?>

	<?php if ( $args['import'] ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seoward-card seoward-section">
			<input type="hidden" name="action" value="seoward_redirect_import">
			<?php wp_nonce_field( 'seoward_redirect_import' ); ?>
			<header>
				<h3><?php esc_html_e( 'Import redirects', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Copy redirects from another plugin. Its own redirects are left as they are; deactivate it afterwards so only one plugin answers.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Import from', 'seoward' ); ?></legend>
					<?php foreach ( $args['import'] as $source => $count ) : ?>
						<label class="seoward-check">
							<input type="radio" name="source" value="<?php echo esc_attr( $source ); ?>" data-seoward-field="redirect.import.<?php echo esc_attr( $source ); ?>" <?php checked( array_key_first( $args['import'] ), $source ); ?>>
							<span>
								<?php
								/* translators: 1: plugin name, 2: number of redirects. */
								echo esc_html( sprintf( _n( '%1$s (%2$s redirect)', '%1$s (%2$s redirects)', $count, 'seoward' ), Seoward_Redirects::import_sources()[ $source ], number_format_i18n( $count ) ) );
								?>
							</span>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<label class="seoward-check">
					<input type="checkbox" name="overwrite" value="1" data-seoward-field="redirect.import.overwrite">
					<span><?php esc_html_e( 'Replace redirects SEOWard already has for the same address', 'seoward' ); ?></span>
				</label>
			</div>
			<div class="seoward-actions">
				<button type="submit" class="seoward-btn seoward-btn-secondary" data-seoward-field="redirect.import"><?php esc_html_e( 'Import', 'seoward' ); ?></button>
			</div>
		</form>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seoward-card seoward-section">
		<input type="hidden" name="action" value="seoward_redirect_options">
		<?php wp_nonce_field( 'seoward_redirect_options' ); ?>
		<?php $keep(); ?>
		<header>
			<h3><?php esc_html_e( 'Options', 'seoward' ); ?></h3>
		</header>
		<div class="seoward-fields">
			<label class="seoward-check">
				<input type="checkbox" name="seoward[slug_redirects]" value="1" data-seoward-field="slug_redirects" <?php checked( (bool) Seoward_Settings::get( 'slug_redirects' ) ); ?>>
				<span><?php esc_html_e( 'Add a redirect when a published page, post or category gets a new address', 'seoward' ); ?></span>
			</label>
			<p class="seoward-hint"><?php esc_html_e( 'Covers a new slug, a new parent page and a new category in the address, for the item and the pages under it.', 'seoward' ); ?></p>
			<label class="seoward-check">
				<input type="checkbox" name="seoward[log_404]" value="1" data-seoward-field="log_404" <?php checked( $log_on ); ?>>
				<span><?php esc_html_e( 'Log addresses that do not exist (404 log)', 'seoward' ); ?></span>
			</label>
			<p class="seoward-hint">
				<?php
				/* translators: 1: most addresses kept, 2: days. */
				echo esc_html( sprintf( __( 'Writes to the database on every 404, so leave it off unless you are looking for broken links. Keeps up to %1$s addresses and forgets those not seen for %2$d days. Only the address and how often it was asked for are kept, nothing about visitors.', 'seoward' ), number_format_i18n( Seoward_Redirects::LOG_MAX ), Seoward_Redirects::LOG_DAYS ) );
				?>
			</p>
		</div>
		<div class="seoward-actions">
			<button type="submit" class="seoward-btn seoward-btn-secondary" data-seoward-field="redirect.options"><?php esc_html_e( 'Save options', 'seoward' ); ?></button>
		</div>
	</form>
</div>
