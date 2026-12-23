<?php
/**
 * Settings screen.
 *
 * @package Seoward
 * @var array $args { settings: current settings }.
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- view-scoped variables.

$settings = $args['settings'];
$other    = Seoward_Compat::other_seo_plugin();
?>
<div class="wrap seoward-wrap">
	<h1 class="screen-reader-text"><?php esc_html_e( 'SEOWard Settings', 'seoward' ); ?></h1>
	<?php seoward_masthead( 'settings' ); ?>
	<?php seoward_saved_notice(); ?>
	<?php seoward_standby_notice(); ?>

	<?php if ( ! Seoward_Head::theme_prints_title() ) : ?>
		<?php seoward_notice( 'warning', __( 'Your theme writes its own title tag instead of letting WordPress do it, so SEOWard cannot set page titles. Descriptions, robots and canonicals still work. Ask the theme author to add support for "title-tag".', 'seoward' ) ); ?>
	<?php endif; ?>

	<div class="seoward-page-head">
		<div>
			<h2><?php esc_html_e( 'Settings', 'seoward' ); ?></h2>
			<p class="seoward-page-sub"><?php esc_html_e( 'Everything here is free and always will be. No upgrades, no locked options.', 'seoward' ); ?></p>
		</div>
	</div>

	<?php
	Seoward_Admin::agent_notes(
		'settings',
		array(
			__( 'Settings for the whole plugin: the title separator, what happens while another SEO plugin is active, and what happens to the data when the plugin is deleted. Page titles and descriptions are set under SEOWard > Titles and meta, not here.', 'seoward' ),
			__( 'The separator is a row of radio buttons. The chosen one replaces {sep} in every title.', 'seoward' ),
			__( 'Social sharing controls the Open Graph and X card tags shown when a page is shared. They reuse each page\'s search title and description; the default share image is used when a page has no featured image.', 'seoward' ),
			__( 'Share cards: when ticked, SEOWard cuts a 1200x630 JPEG from each page\'s share or featured image when the page is saved, and shares that instead.', 'seoward' ),
			__( 'robots.txt rules are added to the end of WordPress\'s own robots.txt. A wrong rule can hide the whole site from search engines: only add rules the site owner asked for.', 'seoward' ),
			__( 'AI crawlers: each box blocks one kind of AI crawler in robots.txt. Blocking "AI search" stops the site being cited in ChatGPT search, Perplexity and similar answers. Only tick these when the site owner asked.', 'seoward' ),
			__( 'Site verification takes the code (or whole meta tag) from Google Search Console, Bing Webmaster Tools and the others; it is printed on the home page only.', 'seoward' ),
			__( 'Who can change SEO limits the SEOWard fields to editors or administrators; others still edit their pages. Only change it when the site owner asked.', 'seoward' ),
			__( 'IndexNow sends page addresses to an outside service (api.indexnow.org). Only turn it on when the site owner agreed. The "Submit every page now" button below the form sends every indexable page once, for example at launch.', 'seoward' ),
			__( 'The option to print SEOWard tags while another SEO plugin is active gives pages two titles and two descriptions unless that plugin\'s output is turned off. Leave it unticked unless the site owner asks for it.', 'seoward' ),
			__( 'The option to delete all SEOWard data takes effect when the plugin is deleted, and the titles and descriptions cannot be recovered afterwards. Only tick it when the site owner has asked for their SEO data to be removed.', 'seoward' ),
			__( 'Nothing is saved until the "Save changes" button at the bottom is pressed. The screen then reloads with a "Settings saved." message.', 'seoward' ),
		),
		array(
			'screen'           => 'settings',
			'save'             => __( 'Save changes', 'seoward' ),
			'other_seo_plugin' => $other,
			'fields'           => array(
				'separator'           => array(
					'name'    => 'seoward[separator]',
					'options' => Seoward_Settings::SEPARATORS,
					'value'   => $settings['separator'],
				),
				'social'              => array(
					'name'  => 'seoward[social][enabled|default_image|cards]',
					'value' => Seoward_Social::settings(),
				),
				'robots_txt'          => array(
					'name'  => 'seoward[robots_txt]',
					'value' => (string) $settings['robots_txt'],
				),
				'ai_crawlers'         => array(
					'name'  => 'seoward[ai_crawlers][training|search|user|signal]',
					'value' => Seoward_Crawl::ai_settings(),
				),
				'verification'        => array(
					'name'  => 'seoward[verification][' . implode( '|', array_keys( Seoward_Head::verification_services() ) ) . ']',
					'value' => Seoward_Head::verification_settings(),
				),
				'seo_access'          => array(
					'name'    => 'seoward[seo_access]',
					'options' => Seoward_Meta::ACCESS,
					'value'   => (string) $settings['seo_access'],
				),
				'indexnow'            => array(
					'name'  => 'seoward[indexnow]',
					'value' => (int) $settings['indexnow'],
				),
				'force_output'        => array(
					'name'  => 'seoward[force_output]',
					'value' => (int) $settings['force_output'],
				),
				'delete_on_uninstall' => array(
					'name'  => 'seoward[delete_on_uninstall]',
					'value' => (int) $settings['delete_on_uninstall'],
				),
			),
		)
	);
	?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seoward-settings">
		<input type="hidden" name="action" value="seoward_save_settings">
		<input type="hidden" name="seoward_screen" value="<?php echo esc_attr( Seoward_Admin::SETTINGS_SLUG ); ?>">
		<?php wp_nonce_field( 'seoward_save_settings' ); ?>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Title separator', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'What {sep} prints between parts of a title, as in "About us | Your Site".', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<fieldset class="seoward-segment">
					<legend class="screen-reader-text"><?php esc_html_e( 'Separator', 'seoward' ); ?></legend>
					<?php
					$seoward_sep_names = array(
						'|' => __( 'vertical bar', 'seoward' ),
						'–' => __( 'dash', 'seoward' ),
						'-' => __( 'hyphen', 'seoward' ),
						'·' => __( 'middle dot', 'seoward' ),
						'•' => __( 'bullet', 'seoward' ),
						'/' => __( 'slash', 'seoward' ),
						'»' => __( 'right angle quote', 'seoward' ),
					);
					?>
					<?php foreach ( Seoward_Settings::SEPARATORS as $sep ) : ?>
						<label>
							<input type="radio" data-seoward-field="separator" name="seoward[separator]" value="<?php echo esc_attr( $sep ); ?>" <?php checked( $settings['separator'], $sep ); ?>>
							<span><span aria-hidden="true"><?php echo esc_html( $sep ); ?></span><span class="screen-reader-text"><?php echo esc_html( $seoward_sep_names[ $sep ] ?? $sep ); ?></span></span>
						</label>
					<?php endforeach; ?>
				</fieldset>
			</div>
		</section>

		<?php $social = Seoward_Social::settings(); ?>
		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Social sharing', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'The title, description and picture Facebook, LinkedIn, X and messaging apps show when someone shares a page (Open Graph and X card tags). They follow each page\'s search title and description.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<input type="hidden" name="seoward[social][enabled]" value="0">
				<label class="seoward-check">
					<input type="checkbox" data-seoward-field="social.enabled" name="seoward[social][enabled]" value="1" <?php checked( (int) $social['enabled'], 1 ); ?>>
					<span><?php esc_html_e( 'Print social sharing tags (and turn off the theme\'s own, such as Bricks\')', 'seoward' ); ?></span>
				</label>
				<div class="seoward-field">
					<label for="seoward-social-image"><?php esc_html_e( 'Default share image URL', 'seoward' ); ?></label>
					<input type="url" id="seoward-social-image" data-seoward-field="social.default_image" name="seoward[social][default_image]" class="seoward-input-wide" value="<?php echo esc_attr( $social['default_image'] ); ?>" placeholder="https://">
					<p class="seoward-hint"><?php esc_html_e( 'Used when a page has no featured image. A JPEG or PNG of 1200 by 630 pixels works everywhere; Facebook cannot show AVIF.', 'seoward' ); ?></p>
				</div>
				<input type="hidden" name="seoward[social][cards]" value="0">
				<label class="seoward-check">
					<input type="checkbox" data-seoward-field="social.cards" name="seoward[social][cards]" value="1" <?php checked( (int) $social['cards'], 1 ); ?>>
					<span><?php esc_html_e( 'Make 1200 by 630 JPEG share cards from media library images', 'seoward' ); ?></span>
				</label>
				<p class="seoward-hint"><?php esc_html_e( 'Cut from the middle of the share or featured image when a page is saved, so every network shows a full-size picture, even from AVIF or WebP uploads. Images that already fit, and images under 600 pixels wide, are left as they are. Existing pages get theirs on their next save, or all at once with "wp seoward cards".', 'seoward' ); ?></p>
			</div>
		</section>

		<?php $ai = Seoward_Crawl::ai_settings(); ?>
		<section class="seoward-card seoward-section" id="seoward-ai-crawlers">
			<header>
				<h3><?php esc_html_e( 'AI crawlers', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Choose which AI companies may read the site, by what they do with it. Nothing is blocked until you tick a box. Search engines such as Google and Bing are never affected.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<fieldset class="seoward-group">
				<legend class="screen-reader-text"><?php esc_html_e( 'AI crawlers to block', 'seoward' ); ?></legend>
				<?php foreach ( Seoward_Crawl::ai_groups() as $group_key => $group ) : ?>
					<input type="hidden" name="seoward[ai_crawlers][<?php echo esc_attr( $group_key ); ?>]" value="0">
					<label class="seoward-check">
						<input type="checkbox" data-seoward-field="<?php echo esc_attr( 'ai_crawlers.' . $group_key ); ?>" name="seoward[ai_crawlers][<?php echo esc_attr( $group_key ); ?>]" value="1" <?php checked( (int) $ai[ $group_key ], 1 ); ?>>
						<span><?php echo esc_html( $group['label'] ); ?></span>
					</label>
					<p class="seoward-hint">
						<?php echo esc_html( $group['help'] ); ?>
						<br>
						<?php
						$names = array();
						foreach ( $group['bots'] as $bot => $company ) {
							$names[] = $bot . ' (' . $company . ')';
						}
						echo esc_html( implode( ', ', $names ) );
						?>
					</p>
				<?php endforeach; ?>
				<input type="hidden" name="seoward[ai_crawlers][signal]" value="0">
				<label class="seoward-check">
					<input type="checkbox" data-seoward-field="ai_crawlers.signal" name="seoward[ai_crawlers][signal]" value="1" <?php checked( (int) $ai['signal'], 1 ); ?>>
					<span><?php esc_html_e( 'Ask every crawler not to use the site for AI training', 'seoward' ); ?></span>
				</label>
				</fieldset>
				<p class="seoward-hint"><?php esc_html_e( 'Adds the shared AI training opt-out (User-agent: __usage_ai-training), which Google, Microsoft, Anthropic and OpenAI have said they will honour, plus the IETF "Content-Usage" and Cloudflare "Content-Signal" lines. Search is not affected. A request, not a lock: crawlers that ignore robots.txt ignore this too.', 'seoward' ); ?></p>
				<p class="seoward-hint"><?php esc_html_e( 'Google\'s AI Overviews and AI Mode are not controlled here: they come from Google\'s ordinary search crawler. Google Search Console has a setting for them (Settings, Search generative AI).', 'seoward' ); ?></p>
				<?php if ( '0' === (string) get_option( 'blog_public' ) ) : ?>
					<p class="seoward-hint"><?php esc_html_e( 'Search engines are discouraged on this site, so WordPress already asks every crawler to stay away and these lines are left out until launch.', 'seoward' ); ?></p>
				<?php endif; ?>
			</div>
		</section>

		<?php $verify = Seoward_Head::verification_settings(); ?>
		<section class="seoward-card seoward-section" id="seoward-verification">
			<header>
				<h3><?php esc_html_e( 'Site verification', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Prove to a search engine\'s webmaster tools that the site is yours. Paste the code they give you, or the whole meta tag. Printed on the home page only.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<?php foreach ( Seoward_Head::verification_services() as $service => $info ) : ?>
					<div class="seoward-field">
						<label for="seoward-verify-<?php echo esc_attr( $service ); ?>"><?php echo esc_html( $info['label'] ); ?></label>
						<input type="text" id="seoward-verify-<?php echo esc_attr( $service ); ?>" data-seoward-field="<?php echo esc_attr( 'verification.' . $service ); ?>" name="seoward[verification][<?php echo esc_attr( $service ); ?>]" class="seoward-input-wide seoward-mono" value="<?php echo esc_attr( $verify[ $service ] ); ?>">
					</div>
				<?php endforeach; ?>
				<p class="seoward-hint"><?php esc_html_e( 'Google Search Console can also verify through your domain\'s DNS, which keeps working if the site changes plugins or themes.', 'seoward' ); ?></p>
			</div>
		</section>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'robots.txt', 'seoward' ); ?></h3>
				<p>
					<?php
					printf(
						/* translators: %s: link to the site's robots.txt. */
						esc_html__( 'Your own rules, added to the end of WordPress\'s %s after the AI crawler rules above, such as blocking a folder. WordPress already lists the sitemap there.', 'seoward' ),
						'<a href="' . esc_url( home_url( '/robots.txt' ) ) . '" target="_blank" rel="noopener">robots.txt<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'seoward' ) . '</span></a>'
					);
					?>
				</p>
			</header>
			<div class="seoward-fields">
				<?php if ( Seoward_Crawl::physical_robots() ) : ?>
					<?php seoward_notice( 'warning', __( 'This site has a real robots.txt file in its root folder. Web servers send that file instead, so these rules do not appear until it is removed.', 'seoward' ) ); ?>
				<?php endif; ?>
				<div class="seoward-field">
					<label for="seoward-robots-txt"><?php esc_html_e( 'Extra rules', 'seoward' ); ?></label>
					<textarea id="seoward-robots-txt" data-seoward-field="robots_txt" name="seoward[robots_txt]" rows="6" class="seoward-input-wide seoward-mono" placeholder="User-agent: GPTBot&#10;Disallow: /"><?php echo esc_textarea( (string) $settings['robots_txt'] ); ?></textarea>
					<p class="seoward-hint"><?php esc_html_e( 'One rule per line. A wrong "Disallow: /" under "User-agent: *" hides the whole site from search engines. While search engines are discouraged (staging), these lines are left out.', 'seoward' ); ?></p>
				</div>
			</div>
		</section>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'IndexNow', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Tell Bing, Yandex, Seznam and Naver straight away when a page is published or updated. Google does not take part: submit the sitemap once in Google Search Console instead.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<input type="hidden" name="seoward[indexnow]" value="0">
				<label class="seoward-check">
					<input type="checkbox" data-seoward-field="indexnow" name="seoward[indexnow]" value="1" <?php checked( (int) $settings['indexnow'], 1 ); ?>>
					<span><?php esc_html_e( 'Submit published and updated pages to IndexNow', 'seoward' ); ?></span>
				</label>
				<p class="seoward-hint"><?php esc_html_e( 'Sends the page addresses (nothing else) to api.indexnow.org, which shares them with the search engines above. Pages kept out of search results are never sent, and nothing is sent while search engines are discouraged.', 'seoward' ); ?></p>
				<?php if ( '' !== Seoward_Crawl::key() && $settings['indexnow'] ) : ?>
					<p class="seoward-hint">
						<?php esc_html_e( 'Key file:', 'seoward' ); ?>
						<a href="<?php echo esc_url( home_url( '/' . Seoward_Crawl::key() . '.txt' ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( home_url( '/' . Seoward_Crawl::key() . '.txt' ) ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'seoward' ); ?></span></a>
					</p>
					<?php
					$last = get_option( Seoward_Crawl::LOG );
					if ( is_array( $last ) && ! empty( $last['at'] ) ) {
						/* translators: 1: number of pages, 2: how long ago. */
						$line = sprintf( __( 'Last full submission: %1$s pages, %2$s ago.', 'seoward' ), number_format_i18n( (int) $last['count'] ), human_time_diff( (int) $last['at'] ) );
						seoward_notice( '' === $last['error'] ? 'success' : 'error', '' === $last['error'] ? $line : $line . ' ' . $last['error'] );
					}
					?>
				<?php endif; ?>
			</div>
		</section>

		<section class="seoward-card seoward-section" id="seoward-access">
			<header>
				<h3><?php esc_html_e( 'Who can change SEO', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Who sees and saves the SEOWard fields in the page editor, Quick Edit and category screens. Useful when clients edit their own pages but should leave titles and search settings alone.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<?php
				$seoward_access = array(
					'authors' => __( 'Anyone who can edit the page', 'seoward' ),
					'editors' => __( 'Editors and administrators', 'seoward' ),
					'admins'  => __( 'Administrators only', 'seoward' ),
				);
				?>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Who can change SEO', 'seoward' ); ?></legend>
					<?php foreach ( $seoward_access as $value => $label ) : ?>
						<label class="seoward-check">
							<input type="radio" data-seoward-field="seo_access" name="seoward[seo_access]" value="<?php echo esc_attr( $value ); ?>" <?php checked( (string) $settings['seo_access'], $value ); ?>>
							<span><?php echo esc_html( $label ); ?></span>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<p class="seoward-hint"><?php esc_html_e( 'Everyone else still edits the page itself; the SEO fields are hidden from them and their saves leave SEO values alone. AI assistants working as that user follow the same rule.', 'seoward' ); ?></p>
			</div>
		</section>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Other SEO plugins', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Two SEO plugins printing titles and descriptions give search engines mixed signals, so SEOWard stands by while another one is active.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<p class="seoward-status-line">
					<?php if ( '' === $other ) : ?>
						<span class="seoward-pill up"><?php esc_html_e( 'None detected', 'seoward' ); ?></span>
						<?php esc_html_e( 'SEOWard is in charge of titles and meta.', 'seoward' ); ?>
					<?php else : ?>
						<span class="seoward-pill warn"><?php echo esc_html( $other ); ?></span>
						<?php esc_html_e( 'is active.', 'seoward' ); ?>
					<?php endif; ?>
				</p>
				<input type="hidden" name="seoward[force_output]" value="0">
				<label class="seoward-check">
					<input type="checkbox" data-seoward-field="force_output" name="seoward[force_output]" value="1" <?php checked( (int) $settings['force_output'], 1 ); ?>>
					<span><?php esc_html_e( 'Print SEOWard\'s tags even while another SEO plugin is active', 'seoward' ); ?></span>
				</label>
				<p class="seoward-hint"><?php esc_html_e( 'Only for a short changeover, with the other plugin\'s output turned off. SEOWard is not affiliated with any other SEO plugin.', 'seoward' ); ?></p>
			</div>
		</section>

		<?php $seoward_log = Seoward_History::settings_log(); ?>
		<?php if ( $seoward_log ) : ?>
			<section class="seoward-card seoward-section" id="seoward-recent-changes">
				<header>
					<h3><?php esc_html_e( 'Recent changes', 'seoward' ); ?></h3>
					<p><?php esc_html_e( 'The last SEOWard settings saves, so a change never goes unexplained. Each page keeps its own recent changes too (page editor, Advanced tab).', 'seoward' ); ?></p>
				</header>
				<ul class="seoward-checks">
					<?php foreach ( array_slice( $seoward_log, 0, 10 ) as $seoward_entry ) : ?>
						<li class="seoward-check-item">
							<strong>
								<?php
								/* translators: 1: how long ago, 2: person. */
								echo esc_html( sprintf( __( '%1$s ago by %2$s', 'seoward' ), human_time_diff( $seoward_entry['at'] ), '' !== $seoward_entry['who'] ? $seoward_entry['who'] : __( 'the system', 'seoward' ) ) );
								?>
							</strong>
							<span class="seoward-hint"><?php echo esc_html( implode( ', ', $seoward_entry['changed'] ) . ' (' . $seoward_entry['via'] . ')' ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Your data', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Deactivating never deletes anything. Deleting the plugin keeps your titles and descriptions unless you tick this.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<input type="hidden" name="seoward[delete_on_uninstall]" value="0">
				<label class="seoward-check">
					<input type="checkbox" data-seoward-field="delete_on_uninstall" name="seoward[delete_on_uninstall]" value="1" <?php checked( (int) $settings['delete_on_uninstall'], 1 ); ?>>
					<span><?php esc_html_e( 'Delete all SEOWard settings, titles and descriptions when the plugin is deleted', 'seoward' ); ?></span>
				</label>
			</div>
		</section>

		<div class="seoward-actions">
			<button type="submit" class="seoward-btn seoward-btn-primary" data-seoward-field="save"><?php esc_html_e( 'Save changes', 'seoward' ); ?></button>
		</div>
	</form>

	<?php if ( Seoward_Crawl::active() ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seoward-card seoward-section">
			<input type="hidden" name="action" value="seoward_indexnow_submit">
			<?php wp_nonce_field( 'seoward_indexnow_submit' ); ?>
			<header>
				<h3><?php esc_html_e( 'Launching?', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Submit every page search engines may show to IndexNow in one go. Once is enough; after that, changes are sent as they are saved.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-actions">
				<button type="submit" class="seoward-btn seoward-btn-secondary" data-seoward-field="indexnow_submit"><?php esc_html_e( 'Submit every page now', 'seoward' ); ?></button>
			</div>
		</form>
	<?php endif; ?>
</div>
