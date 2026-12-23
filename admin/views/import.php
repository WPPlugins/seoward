<?php
/**
 * Import from another SEO plugin.
 *
 * @package Seoward
 * @var array $args { found: Seoward_Import::detect(), source: chosen source key or '', rows: Seoward_Import::site() }.
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- view-scoped variables.

$found   = $args['found'];
$source  = $args['source'];
$rows    = $args['rows'];
$name    = '' === $source ? '' : $found[ $source ]['name'];
$info    = '' === $source ? null : $found[ $source ];
$groups  = array(
	'general'   => __( 'General', 'seoward' ),
	'templates' => __( 'Templates (Titles and meta)', 'seoward' ),
	'schema'    => __( 'Who runs the site (Schema)', 'seoward' ),
	'social'    => __( 'Social sharing', 'seoward' ),
);
$labels  = array(
	'title'             => __( 'Title', 'seoward' ),
	'description'       => __( 'Description', 'seoward' ),
	'robots'            => __( 'Search engines (noindex)', 'seoward' ),
	'nofollow'          => __( 'Nofollow', 'seoward' ),
	'nosnippet'         => __( 'No snippet', 'seoward' ),
	'canonical'         => __( 'Canonical URL', 'seoward' ),
	'share_title'       => __( 'Share title', 'seoward' ),
	'share_description' => __( 'Share description', 'seoward' ),
	'share_image'       => __( 'Share image', 'seoward' ),
	'keyword'           => __( 'Focus keyword', 'seoward' ),
	'robots_extra'      => __( 'Extra robots rules', 'seoward' ),
	'breadcrumb_title'  => __( 'Breadcrumb title', 'seoward' ),
	'primary_term'      => __( 'Main category', 'seoward' ),
	'schema'            => __( 'Schema', 'seoward' ),
);
$config  = array(
	'url'     => rest_url( 'seoward/v1/import/step' ),
	'nonce'   => wp_create_nonce( 'wp_rest' ),
	'source'  => $source,
	'stages'  => Seoward_Import::STAGES,
	'totals'  => $info ? array(
		'posts' => $info['posts'],
		'terms' => $info['terms'],
	) : array(),
	'fields'  => $labels,
	'skipped' => Seoward_Import::skipped_labels(),
	'text'    => array(
		'posts'      => __( 'Posts and pages', 'seoward' ),
		'terms'      => __( 'Categories and tags', 'seoward' ),
		/* translators: 1: posts or terms, 2: done so far, 3: total. */
		'progress'   => __( '%1$s: %2$d of %3$d', 'seoward' ),
		/* translators: 1: items read, 2: items that would change. */
		'summaryDry' => __( '%1$d items read, %2$d would change. Nothing was saved.', 'seoward' ),
		/* translators: 1: items read, 2: items changed. */
		'summary'    => __( '%1$d items read, %2$d changed.', 'seoward' ),
		/* translators: 1: field, 2: how many would be written, 3: how many already set in Seoward. */
		'fieldDry'   => __( '%1$s: %2$d would be imported, %3$d already set in SEOWard (kept)', 'seoward' ),
		/* translators: 1: field, 2: how many written, 3: how many already set in Seoward. */
		'field'      => __( '%1$s: %2$d imported, %3$d already set in SEOWard (kept)', 'seoward' ),
		/* translators: 1: variable, 2: number of items. */
		'unknown'    => __( '%1$s has no SEOWard token, so it was left out of the text on %2$d items. Check those titles and descriptions.', 'seoward' ),
		/* translators: 1: feature, 2: number of items. */
		'skip'       => __( 'Not imported: %1$s (%2$d items).', 'seoward' ),
		'examples'   => __( 'Examples', 'seoward' ),
		'empty'      => '(' . __( 'empty', 'seoward' ) . ')',
		/* translators: %s: error message. */
		'failed'     => __( 'The import stopped (%s). What was already imported is kept; run it again to carry on.', 'seoward' ),
		'overwrite'  => __( 'Replace values already set in SEOWard with the imported ones? This cannot be undone from here.', 'seoward' ),
		'cleared'    => __( 'Page caches cleared:', 'seoward' ),
		'schemaHead' => __( 'Schema from Rank Math\'s schema builder', 'seoward' ),
		/* translators: 1: schema blocks, 2: pages. */
		'schemaSum'  => __( '%1$d schema blocks on %2$d pages.', 'seoward' ),
		/* translators: %d: number of schema blocks. */
		'schemaType'    => __( '%d became the page\'s schema type, with their own values kept on it', 'seoward' ),
		/* translators: %d: number of schema blocks. */
		'schemaMerged'  => __( '%d merged into what SEOWard already prints (the page, the organisation or the website)', 'seoward' ),
		/* translators: %d: number of schema blocks. */
		'schemaCustom'  => __( '%d kept as custom JSON-LD on the page', 'seoward' ),
		/* translators: %d: number of schema blocks. */
		'schemaDropped' => __( '%d left out because SEOWard prints the same thing itself (breadcrumbs, a copy of the organisation)', 'seoward' ),
		/* translators: %d: number of schema blocks. */
		'schemaSkipped' => __( '%d could not be carried over (no type, or the page\'s schema is too large). Check these pages before switching.', 'seoward' ),
		'schemaNone'    => __( 'Every block is accounted for: none skipped.', 'seoward' ),
		/* translators: 1: pages written, 2: pages kept. */
		'schemaPages'   => __( 'Pages: %1$d imported, %2$d already have their own schema in SEOWard (kept).', 'seoward' ),
		/* translators: 1: pages that would be written, 2: pages kept. */
		'schemaPagesDry' => __( 'Pages: %1$d would be imported, %2$d already have their own schema in SEOWard (kept).', 'seoward' ),
		/* translators: %d: number of schema blocks. */
		'drift'      => __( '%d schema blocks give another page\'s address (the page was copied with its schema), so they are wrong on the site today:', 'seoward' ),
		'driftFixed' => __( 'They now use the page\'s own address.', 'seoward' ),
		'driftHint'  => __( 'Tick "Use each page\'s own address in its schema" to correct them.', 'seoward' ),
		/* translators: 1: templates found, 2: imported, 3: left behind. */
		'templates'  => __( 'Schema templates: %1$d found, %2$d imported with their conditions (see Schema, Schema templates), %3$d left behind.', 'seoward' ),
		/* translators: 1: templates found, 2: would be imported, 3: left behind. */
		'templatesDry' => __( 'Schema templates: %1$d found, %2$d would be imported with their conditions, %3$d left behind.', 'seoward' ),
	),
);
$any_data = false;
foreach ( $found as $item ) {
	$any_data = $any_data || $item['posts'] || $item['terms'] || $item['settings'];
}
?>
<div class="wrap seoward-wrap">
	<h1 class="screen-reader-text"><?php esc_html_e( 'Import from another SEO plugin', 'seoward' ); ?></h1>
	<?php seoward_masthead( 'import' ); ?>
	<?php
	if ( isset( $_GET['imported'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only count.
		/* translators: %d: number of settings saved. */
		seoward_notice( 'success', sprintf( _n( '%d site setting saved.', '%d site settings saved.', (int) $_GET['imported'], 'seoward' ), (int) $_GET['imported'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
	?>

	<div class="seoward-page-head">
		<div>
			<h2><?php esc_html_e( 'Import from another SEO plugin', 'seoward' ); ?></h2>
			<p class="seoward-page-sub"><?php esc_html_e( 'Copies titles, descriptions and other SEO settings from Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework or Slim SEO. Nothing in the other plugin is changed, so you can check first, run it again, or switch back.', 'seoward' ); ?></p>
		</div>
	</div>

	<?php
	Seoward_Admin::agent_notes(
		'import',
		array(
			__( 'This screen copies SEO data from another SEO plugin into SEOWard. It only reads the other plugin\'s data and never changes or deletes it.', 'seoward' ),
			__( 'Choose the plugin with the links under "Found on this site". Each shows how many posts and terms carry its data.', 'seoward' ),
			__( 'Step 1, posts and terms: "Check first" counts what would be imported and saves nothing. "Import now" saves. Values already set in SEOWard are kept unless "Replace values already set in SEOWard" is ticked; only tick it when the site owner asked. Keep the page open while it runs.', 'seoward' ),
			__( 'Step 2, site settings: a table lists every site setting where the other plugin differs from SEOWard, with both values. Nothing is ticked at first. Tick the rows to take and press "Save the ticked settings". Search engine rows change whether a whole kind of page appears in search results: only take them when the site owner agrees.', 'seoward' ),
			__( 'Rank Math: its schema builder is imported too. Each schema block becomes the page\'s schema type, is merged into what SEOWard prints, is kept as custom JSON-LD on the page, or is left out as a duplicate; the report counts each and must show none skipped before switching. Schema templates with display conditions arrive under Schema, Schema templates. "Use each page\'s own address in its schema" corrects schema copied from another page: only tick it when the site owner agrees. A page\'s imported schema can be put back from its change history.', 'seoward' ),
			__( 'Variables the other plugin uses that SEOWard has no token for are left out of the imported text and listed, so those titles can be checked.', 'seoward' ),
			__( 'SEOWard prints nothing while the other plugin is active. After importing, the site owner deactivates the other plugin to switch over.', 'seoward' ),
			__( 'At the bottom, "Copy settings between SEOWard sites": download this site\'s blueprint (a JSON file of settings that suit any site), or upload one from another SEOWard site. "Check only" is ticked at first and lists what would change; untick it to save. Only apply a blueprint the site owner chose.', 'seoward' ),
		),
		array(
			'screen'  => 'import',
			'sources' => $found,
			'source'  => $source,
			'rest'    => array(
				'step' => rest_url( 'seoward/v1/import/step' ),
				'args' => array( 'source', 'stage (posts|terms)', 'offset', 'dry_run', 'overwrite', 'fix_urls (Rank Math schema)' ),
			),
			'rows'    => wp_list_pluck( $rows, 'id' ),
			'cli'     => 'wp seoward import <yoast|rankmath|aioseo|seopress|tsf|slimseo> [--dry-run] [--overwrite] [--site=list|all|<ids>] [--skip-items]; Rank Math: [--schema] (every block listed and compared with what Rank Math prints) [--no-schema] [--fix-urls] [--format=json]',
		)
	);
	?>

	<?php if ( ! $any_data ) : ?>
		<div class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Nothing to import', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'There is no data from Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework or Slim SEO on this site. Their data stays in the database after they are deactivated, so it would be found here even then.', 'seoward' ); ?></p>
			</header>
		</div>
	<?php else : ?>
		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Found on this site', 'seoward' ); ?></h3>
			</header>
			<div class="seoward-import-sources">
				<?php foreach ( $found as $key => $item ) : ?>
					<?php
					if ( ! $item['posts'] && ! $item['terms'] && ! $item['settings'] ) {
						continue;
					}
					?>
					<a class="seoward-import-source<?php echo $key === $source ? ' is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'source', $key, Seoward_Admin::url( Seoward_Admin::IMPORT_SLUG ) ) ); ?>"<?php echo $key === $source ? ' aria-current="true"' : ''; ?>>
						<strong><?php echo esc_html( $item['name'] ); ?></strong>
						<?php if ( $item['active'] ) : ?>
							<span class="seoward-pill warn"><?php esc_html_e( 'Active', 'seoward' ); ?></span>
						<?php endif; ?>
						<span class="seoward-muted">
							<?php
							/* translators: 1: number of posts and pages, 2: number of terms. */
							echo esc_html( sprintf( __( '%1$s posts and pages, %2$s categories and tags', 'seoward' ), number_format_i18n( $item['posts'] ), number_format_i18n( $item['terms'] ) ) );
							?>
						</span>
					</a>
				<?php endforeach; ?>
			</div>
			<?php if ( $info && $info['active'] ) : ?>
				<p class="seoward-hint">
					<?php
					/* translators: %s: plugin name. */
					echo esc_html( sprintf( __( '%s is still active, so SEOWard prints nothing yet. Import first, then deactivate it to switch over. Its data stays, so you can switch back.', 'seoward' ), $name ) );
					?>
				</p>
			<?php endif; ?>
		</section>

		<?php if ( '' !== $source ) : ?>
			<section class="seoward-card seoward-section" data-seoward-import="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
				<header>
					<h3>
						<?php
						/* translators: %s: plugin name. */
						echo esc_html( sprintf( __( 'Step 1: posts, pages and categories from %s', 'seoward' ), $name ) );
						?>
					</h3>
					<p><?php esc_html_e( 'Titles, descriptions, robots settings, canonical URLs, share titles, descriptions and images, focus keywords, breadcrumb titles, main categories, and the schema type where SEOWard has it.', 'seoward' ); ?></p>
					<?php if ( 'rankmath' === $source ) : ?>
						<p><?php esc_html_e( 'Rank Math\'s schema builder comes too: every schema on a page, and schema templates with their display conditions. The result below accounts for every block.', 'seoward' ); ?></p>
					<?php endif; ?>
				</header>
				<div class="seoward-fields">
					<?php if ( $info['posts'] || $info['terms'] ) : ?>
						<label class="seoward-check">
							<input type="checkbox" data-seoward-import-opt="overwrite" data-seoward-field="import.overwrite">
							<span><?php esc_html_e( 'Replace values already set in SEOWard (otherwise they are kept)', 'seoward' ); ?></span>
						</label>
						<?php if ( 'rankmath' === $source ) : ?>
							<label class="seoward-check">
								<input type="checkbox" data-seoward-import-opt="fix_urls" data-seoward-field="import.fix_urls" aria-describedby="seoward-import-fix-hint">
								<span><?php esc_html_e( 'Use each page\'s own address in its schema', 'seoward' ); ?></span>
							</label>
							<p class="seoward-hint" id="seoward-import-fix-hint"><?php esc_html_e( 'A page copied from another keeps the other page\'s address in its schema. "Check first" lists these. Ticked, the import corrects them; unticked, they come across as they are.', 'seoward' ); ?></p>
						<?php endif; ?>
						<p class="seoward-actions-row">
							<button type="button" class="seoward-btn seoward-btn-secondary" data-seoward-import-run="dry" data-seoward-field="import.check"><?php esc_html_e( 'Check first (changes nothing)', 'seoward' ); ?></button>
							<button type="button" class="seoward-btn seoward-btn-primary" data-seoward-import-run="real" data-seoward-field="import.run"><?php esc_html_e( 'Import now', 'seoward' ); ?></button>
						</p>
						<p class="seoward-hint"><?php esc_html_e( 'Keep this page open while it runs: it works through 50 items at a time.', 'seoward' ); ?></p>
						<p class="seoward-import-status" role="status" data-seoward-import-status></p>
						<div class="seoward-import-log" data-seoward-import-log></div>
					<?php else : ?>
						<p><?php esc_html_e( 'No posts, pages or categories carry its data.', 'seoward' ); ?></p>
					<?php endif; ?>
				</div>
			</section>

			<section class="seoward-card seoward-section seoward-section-stack">
				<header>
					<h3><?php esc_html_e( 'Step 2: site settings', 'seoward' ); ?></h3>
					<p>
						<?php
						/* translators: %s: plugin name. */
						echo esc_html( sprintf( __( 'Where %s is set up differently from SEOWard. Nothing is ticked: tick what you want to take, the rest stays as it is.', 'seoward' ), $name ) );
						?>
					</p>
				</header>
				<?php if ( ! $rows ) : ?>
					<div class="seoward-fields"><p><?php esc_html_e( 'No differences: the site settings already match.', 'seoward' ); ?></p></div>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="seoward_import_site">
						<input type="hidden" name="source" value="<?php echo esc_attr( $source ); ?>">
						<?php wp_nonce_field( 'seoward_import_site' ); ?>
						<table class="widefat striped seoward-import-table">
							<thead>
								<tr>
									<td class="check-column"><input type="checkbox" data-seoward-import-all aria-label="<?php esc_attr_e( 'Tick every row', 'seoward' ); ?>"></td>
									<th scope="col"><?php esc_html_e( 'Setting', 'seoward' ); ?></th>
									<th scope="col"><?php esc_html_e( 'SEOWard now', 'seoward' ); ?></th>
									<th scope="col">
										<?php
										/* translators: %s: plugin name. */
										echo esc_html( sprintf( __( 'From %s', 'seoward' ), $name ) );
										?>
									</th>
								</tr>
							</thead>
							<?php foreach ( $groups as $group => $group_label ) : ?>
								<?php
								$in_group = wp_list_filter( $rows, array( 'group' => $group ) );
								if ( ! $in_group ) {
									continue;
								}
								?>
								<tbody>
									<tr class="seoward-import-group"><th colspan="4" scope="colgroup"><?php echo esc_html( $group_label ); ?></th></tr>
									<?php foreach ( $in_group as $row ) : ?>
										<?php
										$blocked = 'separator' === $row['id'] && '' !== $row['note'];
										$id      = 'seoward-row-' . sanitize_html_class( str_replace( '.', '-', $row['id'] ) );
										?>
										<tr>
											<th scope="row" class="check-column">
												<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="rows[]" value="<?php echo esc_attr( $row['id'] ); ?>" data-seoward-field="<?php echo esc_attr( 'import.' . $row['id'] ); ?>"<?php disabled( $blocked ); ?>>
											</th>
											<td><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $row['label'] ); ?></label></td>
											<td><code><?php echo esc_html( '' === (string) $row['current'] ? $config['text']['empty'] : $row['current'] ); ?></code></td>
											<td>
												<code><?php echo esc_html( '' === (string) $row['proposed'] ? $config['text']['empty'] : $row['proposed'] ); ?></code>
												<?php if ( '' !== $row['note'] ) : ?>
													<p class="seoward-hint"><?php echo esc_html( $row['note'] ); ?></p>
												<?php endif; ?>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							<?php endforeach; ?>
						</table>
						<div class="seoward-actions">
							<button type="submit" class="seoward-btn seoward-btn-primary" data-seoward-field="import.save_site"><?php esc_html_e( 'Save the ticked settings', 'seoward' ); ?></button>
						</div>
					</form>
				<?php endif; ?>
			</section>
		<?php endif; ?>
	<?php endif; ?>
	<section class="seoward-card seoward-section" id="seoward-blueprint">
		<header>
			<h3><?php esc_html_e( 'Copy settings between SEOWard sites', 'seoward' ); ?></h3>
			<p><?php esc_html_e( 'A blueprint is one small file with the settings that suit any site: templates, separator, sitemaps, AI crawler and robots.txt rules, image alt and sharing options, and who can change SEO. Who runs the site, verification codes, the default share image and IndexNow stay with each site. Page titles and descriptions are never in it.', 'seoward' ); ?></p>
		</header>
		<div class="seoward-fields">
			<?php
			$seoward_bp_notice = get_transient( 'seoward_blueprint_' . get_current_user_id() );
			if ( is_array( $seoward_bp_notice ) ) {
				delete_transient( 'seoward_blueprint_' . get_current_user_id() );
				seoward_notice( $seoward_bp_notice[0], $seoward_bp_notice[1] );
			}
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="seoward_blueprint_export">
				<?php wp_nonce_field( 'seoward_blueprint_export' ); ?>
				<button type="submit" class="seoward-btn" data-seoward-field="blueprint.export"><?php esc_html_e( 'Download this site\'s blueprint', 'seoward' ); ?></button>
			</form>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="seoward_blueprint_apply">
				<?php wp_nonce_field( 'seoward_blueprint_apply' ); ?>
				<div class="seoward-field">
					<label for="seoward-blueprint-file"><?php esc_html_e( 'Blueprint file from another site', 'seoward' ); ?></label>
					<input type="file" id="seoward-blueprint-file" name="blueprint" accept=".json,application/json" data-seoward-field="blueprint.file" required>
				</div>
				<label class="seoward-check">
					<input type="checkbox" name="dry_run" value="1" data-seoward-field="blueprint.dry_run" checked>
					<span><?php esc_html_e( 'Check only: list what would change without saving', 'seoward' ); ?></span>
				</label>
				<div class="seoward-actions">
					<button type="submit" class="seoward-btn seoward-btn-primary" data-seoward-field="blueprint.apply"><?php esc_html_e( 'Use this blueprint', 'seoward' ); ?></button>
				</div>
			</form>
			<?php if ( is_multisite() && current_user_can( 'manage_network_options' ) ) : ?>
				<?php $seoward_network_bp = Seoward_Blueprint::network(); ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="seoward_blueprint_network">
					<?php wp_nonce_field( 'seoward_blueprint_network' ); ?>
					<p class="seoward-hint">
						<?php
						echo esc_html(
							$seoward_network_bp
								/* translators: %s: site the blueprint came from. */
								? sprintf( __( 'New sites in this network start from the blueprint of %s.', 'seoward' ), (string) ( $seoward_network_bp['from'] ?? '' ) )
								: __( 'Network: new sites start with SEOWard\'s own defaults.', 'seoward' )
						);
						?>
					</p>
					<button type="submit" class="seoward-btn" data-seoward-field="blueprint.network"><?php esc_html_e( 'Start new sites in the network with this site\'s blueprint', 'seoward' ); ?></button>
					<?php if ( $seoward_network_bp ) : ?>
						<button type="submit" name="clear" value="1" class="seoward-btn" data-seoward-field="blueprint.network_clear"><?php esc_html_e( 'Stop', 'seoward' ); ?></button>
					<?php endif; ?>
				</form>
			<?php endif; ?>
			<p class="seoward-hint"><?php esc_html_e( 'Also from the command line: wp seoward blueprint export > file.json, and wp seoward blueprint apply file.json.', 'seoward' ); ?></p>
		</div>
	</section>

	<p class="seoward-hint"><?php esc_html_e( 'SEOWard is not affiliated with Yoast, Rank Math, All in One SEO, SEOPress, The SEO Framework or Slim SEO. Also from the command line: wp seoward import.', 'seoward' ); ?></p>
</div>
