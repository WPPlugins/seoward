<?php
/**
 * Site checks screen.
 *
 * @package Seoward
 * @var array $args { checks: Seoward_Site_Checks::run() }.
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- view-scoped variables.

$checks = $args['checks'];
$issues = wp_list_filter( $checks, array( 'status' => 'issue' ) );
$notes  = wp_list_filter( $checks, array( 'status' => 'notice' ) );
$scan   = get_option( Seoward_Site_Checks::SCAN );
$all    = get_option( Seoward_Inspect::SCAN );
$all    = is_array( $all ) ? $all : null;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which saved results to list.
$only = isset( $_GET['finding'] ) ? sanitize_key( wp_unslash( $_GET['finding'] ) ) : '';

Seoward_Admin::agent_notes(
	'checks',
	array(
		__( 'This screen lists things on the site worth fixing, each with a link to where it is fixed. It changes nothing by itself.', 'seoward' ),
		__( '"Needs fixing" items affect how the site appears in search; "Worth a look" items are smaller. An empty list means nothing was found.', 'seoward' ),
		__( '"Inspect a page" fetches one published page of this site as a visitor without an account gets it and lists what search engines receive (title tags, description, canonical, robots rules, headings, structured data, sharing tags), compared with what SEOWard prints. It changes nothing. Tick "past the page cache" to tell an old cached copy from a real conflict.', 'seoward' ),
		__( '"Check every page" inspects every page search engines may list, a few at a time, while the screen stays open, then adds what it found to this list. Nothing runs in the background.', 'seoward' ),
		__( '"Check for duplicate schema" fetches the home page, the newest page and the newest post as a visitor would and lists structured data printed by the theme or another plugin next to SEOWard\'s. Only remove another plugin\'s schema when the site owner agrees.', 'seoward' ),
	),
	array(
		'screen' => 'checks',
		'checks' => $checks,
	)
);
?>
<div class="wrap seoward-wrap" data-seoward-tools="<?php echo esc_attr( Seoward_Admin::tools_config() ); ?>">
	<h1 class="screen-reader-text"><?php esc_html_e( 'Site checks', 'seoward' ); ?></h1>
	<?php seoward_masthead( 'checks' ); ?>
	<?php seoward_standby_notice(); ?>

	<div class="seoward-page-head">
		<div>
			<h2><?php esc_html_e( 'Site checks', 'seoward' ); ?></h2>
			<p class="seoward-page-sub"><?php esc_html_e( 'What is worth fixing, and where. No score: a check either finds something or it does not.', 'seoward' ); ?></p>
		</div>
	</div>

	<section class="seoward-card seoward-section" id="seoward-inspect">
		<header>
			<h3><?php esc_html_e( 'Inspect a page', 'seoward' ); ?></h3>
			<p><?php esc_html_e( 'See what search engines receive from a page, fetched the way a visitor without an account gets it, and where it differs from what SEOWard prints.', 'seoward' ); ?></p>
		</header>
		<div class="seoward-fields" data-seoward-inspect>
			<div class="seoward-field">
				<label for="seoward-inspect-url"><?php esc_html_e( 'Address on this site', 'seoward' ); ?></label>
				<input type="url" id="seoward-inspect-url" class="seoward-input-wide" data-seoward-field="inspect.url" value="<?php echo esc_attr( home_url( '/' ) ); ?>" aria-describedby="seoward-inspect-hint">
				<p class="seoward-hint" id="seoward-inspect-hint"><?php esc_html_e( 'A published page, post, category or the home page.', 'seoward' ); ?></p>
			</div>
			<label class="seoward-check">
				<input type="checkbox" data-seoward-field="inspect.fresh" data-seoward-inspect-fresh>
				<span><?php esc_html_e( 'Fetch past the page cache', 'seoward' ); ?></span>
			</label>
			<p class="seoward-actions-row">
				<button type="button" class="seoward-btn seoward-btn-primary" data-seoward-field="inspect.run" data-seoward-inspect-run><?php esc_html_e( 'Inspect', 'seoward' ); ?></button>
			</p>
			<div role="status" aria-live="polite" class="seoward-inspect-status" data-seoward-inspect-status></div>
			<div class="seoward-inspect-result" data-seoward-inspect-result hidden></div>
		</div>
	</section>

	<?php
	$groups = array(
		array( __( 'Needs fixing', 'seoward' ), $issues ),
		array( __( 'Worth a look', 'seoward' ), $notes ),
	);
	foreach ( $groups as $group ) :
		if ( ! $group[1] ) {
			continue;
		}
		?>
		<section class="seoward-card seoward-section">
			<header><h3><?php echo esc_html( $group[0] ); ?></h3></header>
			<ul class="seoward-checks">
				<?php foreach ( $group[1] as $check ) : ?>
					<li class="seoward-check-item" data-seoward-field="<?php echo esc_attr( 'check.' . $check['id'] ); ?>">
						<strong><?php echo esc_html( $check['title'] ); ?></strong>
						<?php if ( '' !== $check['detail'] ) : ?>
							<span class="seoward-hint"><?php echo esc_html( $check['detail'] ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $check['fix_url'] ) : ?>
							<a href="<?php echo esc_url( $check['fix_url'] ); ?>"><?php echo esc_html( $check['fix_label'] ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endforeach; ?>

	<?php if ( ! $issues && ! $notes ) : ?>
		<?php seoward_notice( 'success', __( 'Nothing to fix was found.', 'seoward' ) ); ?>
	<?php endif; ?>

	<section class="seoward-card seoward-section" id="seoward-inspect-all">
		<header>
			<h3><?php esc_html_e( 'Check every page', 'seoward' ); ?></h3>
			<p><?php esc_html_e( 'Inspects each page search engines may list, a few at a time, while this screen stays open. Nothing runs in the background, and nothing on your pages changes. What it finds joins the list above.', 'seoward' ); ?></p>
		</header>
		<div class="seoward-fields" data-seoward-inspect-all>
			<?php if ( $all ) : ?>
				<p class="seoward-hint">
					<?php
					if ( ! empty( $all['finished'] ) ) {
						/* translators: 1: pages checked, 2: how long ago. */
						echo esc_html( sprintf( __( '%1$d pages checked %2$s ago.', 'seoward' ), (int) $all['checked'], human_time_diff( (int) $all['finished'] ) ) );
					} else {
						/* translators: 1: pages checked, 2: pages in all. */
						echo esc_html( sprintf( __( 'Stopped after %1$d of %2$d pages. Start again to check them all.', 'seoward' ), (int) $all['checked'], (int) $all['total'] ) );
					}
					?>
				</p>
				<?php if ( '' !== $only ) : ?>
					<?php list( , $only_label ) = Seoward_Inspect::label( $only ); ?>
					<h4><?php echo esc_html( $only_label ); ?></h4>
					<ul class="seoward-checks">
						<?php foreach ( (array) $all['pages'] as $found ) : ?>
							<?php if ( in_array( $only, (array) $found[1], true ) ) : ?>
								<li class="seoward-check-item">
									<a href="<?php echo esc_url( $found[0] ); ?>"><?php echo esc_html( $found[0] ); ?></a>
									<button type="button" class="seoward-btn seoward-btn-secondary" data-seoward-inspect-this="<?php echo esc_attr( $found[0] ); ?>"><?php esc_html_e( 'Inspect', 'seoward' ); ?></button>
								</li>
							<?php endif; ?>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			<?php endif; ?>
			<p class="seoward-actions-row">
				<button type="button" class="seoward-btn" data-seoward-field="inspect.all" data-seoward-inspect-start><?php esc_html_e( 'Check every page', 'seoward' ); ?></button>
				<button type="button" class="seoward-btn seoward-btn-secondary" data-seoward-inspect-stop hidden><?php esc_html_e( 'Stop', 'seoward' ); ?></button>
			</p>
			<div role="status" aria-live="polite" data-seoward-inspect-progress></div>
		</div>
	</section>

	<section class="seoward-card seoward-section" id="seoward-schema-scan">
		<header>
			<h3><?php esc_html_e( 'Duplicate schema', 'seoward' ); ?></h3>
			<p><?php esc_html_e( 'Themes and other plugins sometimes print their own description of the business or page next to SEOWard\'s. This fetches the home page, the newest page and the newest post as a visitor sees them and lists anything printed twice.', 'seoward' ); ?></p>
		</header>
		<div class="seoward-fields">
			<?php if ( is_array( $scan ) && ! empty( $scan['pages'] ) ) : ?>
				<ul class="seoward-checks">
					<?php foreach ( $scan['pages'] as $result ) : ?>
						<li class="seoward-check-item">
							<a href="<?php echo esc_url( $result['url'] ); ?>"><?php echo esc_html( $result['url'] ); ?></a>
							<span class="seoward-hint">
								<?php
								if ( '' !== $result['error'] ) {
									/* translators: %s: error message. */
									echo esc_html( sprintf( __( 'Could not fetch it: %s', 'seoward' ), $result['error'] ) );
								} elseif ( $result['others'] ) {
									$found = array();
									foreach ( $result['others'] as $block ) {
										$found[] = implode( ', ', $block['types'] );
									}
									/* translators: %s: schema types. */
									echo esc_html( sprintf( __( 'Also printed outside SEOWard: %s', 'seoward' ), implode( '; ', $found ) ) );
								} elseif ( ! $result['ours'] ) {
									esc_html_e( 'SEOWard\'s schema was not on the page (a page cache may hold an old copy, or schema is turned off).', 'seoward' );
								} else {
									esc_html_e( 'Only SEOWard\'s schema.', 'seoward' );
								}
								?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php /* translators: %s: how long ago. */ ?>
				<p class="seoward-hint"><?php echo esc_html( sprintf( __( 'Checked %s ago.', 'seoward' ), human_time_diff( (int) $scan['at'] ) ) ); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="seoward_schema_scan">
				<?php wp_nonce_field( 'seoward_schema_scan' ); ?>
				<button type="submit" class="seoward-btn" data-seoward-field="checks.schema_scan"><?php esc_html_e( 'Check for duplicate schema', 'seoward' ); ?></button>
			</form>
		</div>
	</section>
</div>
