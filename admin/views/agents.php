<?php
/**
 * AI agents screen: status, how to connect an agent, what agents may do, and what they changed.
 *
 * @package Seoward
 * @var array $args { status, settings, abilities, log }.
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- view-scoped variables.

$status    = $args['status'];
$settings  = $args['settings'];
$abilities = $args['abilities'];
$log       = $args['log'];
$user      = wp_get_current_user();
$endpoint  = '' !== $status['mcp_endpoint'] ? $status['mcp_endpoint'] : rest_url( 'mcp/' . Seoward_Agents::MCP_SERVER );
$profile   = admin_url( 'profile.php#application-passwords-section' );
$install   = admin_url( 'plugin-install.php?s=mcp-adapter&tab=search&type=term' );

$desktop = wp_json_encode(
	array(
		'mcpServers' => array(
			'wordpress' => array(
				'command' => 'npx',
				'args'    => array( '-y', '@automattic/mcp-wordpress-remote@latest' ),
				'env'     => array(
					'WP_API_URL'      => $endpoint,
					'WP_API_USERNAME' => $user->user_login,
					'WP_API_PASSWORD' => __( 'your application password', 'seoward' ),
				),
			),
		),
	),
	JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
);
$code = sprintf( 'claude mcp add --transport http wordpress \'%s\' --header "Authorization: Basic $(printf \'%%s\' \'%s:%s\' | base64)"', $endpoint, $user->user_login, __( 'your application password', 'seoward' ) );
$cli  = sprintf( 'wp mcp-adapter serve --server=%s --user=\'%s\'', Seoward_Agents::MCP_SERVER, $user->user_login );

$access_labels = array(
	'all'  => array( __( 'Read and change', 'seoward' ), __( 'Agents may use every ability ticked below, with the permissions of the person they work for.', 'seoward' ) ),
	'read' => array( __( 'Read only', 'seoward' ), __( 'Agents can look but change nothing: only the abilities that read are offered.', 'seoward' ) ),
	'off'  => array( __( 'Off', 'seoward' ), __( 'No SEOWard abilities are offered to any agent.', 'seoward' ) ),
);

Seoward_Admin::agent_notes(
	'agents',
	array(
		__( 'This screen shows whether AI agents can reach SEOWard through the WordPress Abilities API and an MCP adapter, how to connect one, which abilities they may use, and the changes agents made.', 'seoward' ),
		__( 'Connecting needs the MCP Adapter plugin and an application password made by the person the agent works for. Never create application passwords, users or connections unless the site owner asked for exactly that.', 'seoward' ),
		__( 'The access setting and the ability ticks are the site owner\'s decision. Do not change them on the owner\'s behalf; agents cannot change them through abilities either.', 'seoward' ),
		__( '"Recent agent changes" lists every change made through an ability: when, by whom, with which application password, and what was named. Page changes can be put back from each page\'s history.', 'seoward' ),
	),
	array(
		'screen'    => 'agents',
		'status'    => $status,
		'access'    => array(
			'name'    => 'seoward_agents[access]',
			'value'   => $settings['access'],
			'options' => Seoward_Agents::ACCESS,
		),
		'abilities' => $abilities,
	)
);
?>
<div class="wrap seoward-wrap" data-seoward-tools="<?php echo esc_attr( Seoward_Admin::tools_config() ); ?>">
	<h1 class="screen-reader-text"><?php esc_html_e( 'AI agents', 'seoward' ); ?></h1>
	<?php seoward_masthead( 'agents' ); ?>
	<?php seoward_saved_notice(); ?>

	<div class="seoward-page-head">
		<div>
			<h2><?php esc_html_e( 'AI agents', 'seoward' ); ?></h2>
			<p class="seoward-page-sub"><?php esc_html_e( 'Let an AI assistant such as Claude or Cursor read and fix your SEO through WordPress\'s own Abilities API. It works with the permissions of the person who connects it, every change is logged, and page changes can be put back.', 'seoward' ); ?></p>
		</div>
	</div>

	<section class="seoward-card seoward-section">
		<header>
			<h3><?php esc_html_e( 'On this site', 'seoward' ); ?></h3>
			<p><?php esc_html_e( 'What an agent needs, and whether it is here.', 'seoward' ); ?></p>
		</header>
		<div class="seoward-fields">
			<ul class="seoward-facts">
				<li>
					<strong><?php esc_html_e( 'Abilities API', 'seoward' ); ?></strong>
					<span><?php echo esc_html( $status['abilities_api'] ? __( 'Built into this version of WordPress.', 'seoward' ) : __( 'Needs WordPress 6.9 or later. Update WordPress to use AI agents.', 'seoward' ) ); ?></span>
				</li>
				<li>
					<strong><?php esc_html_e( 'SEOWard abilities', 'seoward' ); ?></strong>
					<span>
						<?php
						/* translators: 1: abilities offered, 2: all abilities, 3: abilities that only read. */
						echo esc_html( sprintf( __( '%1$d of %2$d offered to agents; %3$d of those only read.', 'seoward' ), $status['offered'], $status['abilities'], $status['offered_read_only'] ) );
						?>
					</span>
				</li>
				<li>
					<strong><?php esc_html_e( 'MCP adapter', 'seoward' ); ?></strong>
					<span>
						<?php if ( $status['mcp_adapter'] ) : ?>
							<?php esc_html_e( 'Serving abilities at', 'seoward' ); ?> <code><?php echo esc_html( $status['mcp_endpoint'] ); ?></code>
						<?php else : ?>
							<?php esc_html_e( 'Not found. AI apps talk to WordPress through the free MCP Adapter plugin from the WordPress project.', 'seoward' ); ?>
							<?php if ( current_user_can( 'install_plugins' ) ) : ?>
								<a href="<?php echo esc_url( $install ); ?>"><?php esc_html_e( 'Find the MCP Adapter plugin', 'seoward' ); ?></a>
							<?php endif; ?>
						<?php endif; ?>
					</span>
				</li>
				<li>
					<strong><?php esc_html_e( 'Application passwords', 'seoward' ); ?></strong>
					<span>
						<?php if ( $status['application_passwords'] ) : ?>
							<?php esc_html_e( 'Available. An agent signs in with one, made on the profile of the person it works for.', 'seoward' ); ?>
							<a href="<?php echo esc_url( $profile ); ?>"><?php esc_html_e( 'Your application passwords', 'seoward' ); ?></a>
						<?php else : ?>
							<?php esc_html_e( 'Not available. WordPress only offers them on sites served over HTTPS (or local sites), and a security plugin may have turned them off.', 'seoward' ); ?>
						<?php endif; ?>
					</span>
				</li>
			</ul>
		</div>
	</section>

	<section class="seoward-card seoward-section">
		<header>
			<h3><?php esc_html_e( 'Connect an agent', 'seoward' ); ?></h3>
			<p><?php esc_html_e( 'The agent can do what the person who made the application password can do, and nothing more. For an agent that should never change settings, make it a user with the Editor role, or choose "Read only" below.', 'seoward' ); ?></p>
		</header>
		<div class="seoward-fields">
			<ol class="seoward-steps">
				<li><?php esc_html_e( 'Install and activate the MCP Adapter plugin.', 'seoward' ); ?></li>
				<li><?php esc_html_e( 'Make an application password on your profile, named after the app (for example "Claude"), and keep it at hand: WordPress shows it once.', 'seoward' ); ?></li>
				<li><?php esc_html_e( 'Add one of these to the AI app, with the application password in place of the placeholder, then restart the app.', 'seoward' ); ?></li>
			</ol>
			<div class="seoward-field">
				<label for="seoward-connect-desktop"><?php esc_html_e( 'Claude Desktop, Cursor, VS Code and other apps with an MCP settings file', 'seoward' ); ?></label>
				<textarea id="seoward-connect-desktop" class="seoward-input-wide seoward-mono" rows="13" readonly><?php echo esc_textarea( (string) $desktop ); ?></textarea>
				<p class="seoward-hint">
					<button type="button" class="seoward-btn seoward-btn-secondary" data-seoward-copy="seoward-connect-desktop"><?php esc_html_e( 'Copy', 'seoward' ); ?></button>
					<?php esc_html_e( 'Needs Node.js on the computer running the app. Claude Desktop: Settings, Developer, Edit Config. Cursor: the mcp.json file.', 'seoward' ); ?>
				</p>
			</div>
			<div class="seoward-field">
				<label for="seoward-connect-code"><?php esc_html_e( 'Claude Code (connects directly, no Node.js needed)', 'seoward' ); ?></label>
				<textarea id="seoward-connect-code" class="seoward-input-wide seoward-mono" rows="3" readonly><?php echo esc_textarea( $code ); ?></textarea>
				<p class="seoward-hint"><button type="button" class="seoward-btn seoward-btn-secondary" data-seoward-copy="seoward-connect-code"><?php esc_html_e( 'Copy', 'seoward' ); ?></button></p>
			</div>
			<div class="seoward-field">
				<label for="seoward-connect-cli"><?php esc_html_e( 'On the server itself, with WP-CLI (for developers)', 'seoward' ); ?></label>
				<input type="text" id="seoward-connect-cli" class="seoward-input-wide seoward-mono" readonly value="<?php echo esc_attr( $cli ); ?>">
				<p class="seoward-hint"><button type="button" class="seoward-btn seoward-btn-secondary" data-seoward-copy="seoward-connect-cli"><?php esc_html_e( 'Copy', 'seoward' ); ?></button></p>
			</div>
			<p class="seoward-hint"><?php esc_html_e( 'ChatGPT and the Claude website add connectors through an account sign-in that the MCP Adapter does not offer yet, so they cannot connect this way today.', 'seoward' ); ?></p>
			<p class="seoward-hint" role="status" data-seoward-copy-status></p>
		</div>
	</section>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="seoward_agents_save">
		<?php wp_nonce_field( 'seoward_agents_save' ); ?>
		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'What agents may do', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Abilities that are off are not offered at all, so no agent or MCP app can see or use them. Agents can never change this setting. It covers SEOWard\'s abilities only: an application password still allows whatever its user may do elsewhere in WordPress, so give an agent its own user with the role it needs.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<fieldset class="seoward-group">
					<legend><?php esc_html_e( 'Access', 'seoward' ); ?></legend>
					<?php foreach ( $access_labels as $value => $label ) : ?>
						<label class="seoward-check">
							<input type="radio" name="seoward_agents[access]" data-seoward-field="agents.access" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings['access'], $value ); ?>>
							<span><?php echo esc_html( $label[0] ); ?> <span class="seoward-hint"><?php echo esc_html( $label[1] ); ?></span></span>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<fieldset class="seoward-group">
					<legend><?php esc_html_e( 'Abilities', 'seoward' ); ?></legend>
					<?php foreach ( $abilities as $name => $ability ) : ?>
						<input type="hidden" name="seoward_agents[shown][]" value="<?php echo esc_attr( $name ); ?>">
						<label class="seoward-check">
							<input type="checkbox" name="seoward_agents[on][]" data-seoward-field="<?php echo esc_attr( 'agents.on.' . $name ); ?>" value="<?php echo esc_attr( $name ); ?>" <?php checked( ! in_array( $name, $settings['off'], true ) ); ?>>
							<span>
								<?php echo esc_html( $ability['label'] ); ?>
								<span class="seoward-hint"><code>seoward/<?php echo esc_html( $name ); ?></code> <?php echo esc_html( $ability['readonly'] ? __( 'reads', 'seoward' ) : __( 'changes the site', 'seoward' ) ); ?></span>
							</span>
						</label>
					<?php endforeach; ?>
				</fieldset>
			</div>
		</section>
		<div class="seoward-actions">
			<button type="submit" class="seoward-btn seoward-btn-primary" data-seoward-field="save"><?php esc_html_e( 'Save changes', 'seoward' ); ?></button>
		</div>
	</form>

	<section class="seoward-card seoward-section" id="seoward-agent-log">
		<header>
			<h3><?php esc_html_e( 'Recent agent changes', 'seoward' ); ?></h3>
			<p><?php esc_html_e( 'Every change made through an ability, newest first (the last 100). To put a page back, open it and use its history under Advanced.', 'seoward' ); ?></p>
		</header>
		<div class="seoward-fields">
			<?php if ( ! $log ) : ?>
				<p><?php esc_html_e( 'No agent has changed anything yet.', 'seoward' ); ?></p>
			<?php else : ?>
				<table class="widefat striped seoward-log-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'When', 'seoward' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Who', 'seoward' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Ability', 'seoward' ); ?></th>
							<th scope="col"><?php esc_html_e( 'What', 'seoward' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $log as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $entry['at'] ) ); ?></td>
								<td>
									<?php echo esc_html( '' !== $entry['who'] ? $entry['who'] : __( 'Unknown', 'seoward' ) ); ?>
									<?php if ( '' !== $entry['app'] ) : ?>
										<span class="seoward-hint">
											<?php
											/* translators: %s: application password name. */
											echo esc_html( sprintf( __( 'through "%s"', 'seoward' ), $entry['app'] ) );
											?>
										</span>
									<?php endif; ?>
								</td>
								<td><code>seoward/<?php echo esc_html( $entry['ability'] ); ?></code></td>
								<td>
									<?php echo esc_html( $entry['what'] ); ?>
									<?php if ( $entry['dry'] ) : ?>
										<span class="seoward-pill"><?php esc_html_e( 'Dry run, nothing changed', 'seoward' ); ?></span>
									<?php endif; ?>
									<?php if ( '' !== $entry['error'] ) : ?>
										<span class="seoward-pill warn">
											<?php
											/* translators: %s: error message. */
											echo esc_html( sprintf( __( 'Refused: %s', 'seoward' ), $entry['error'] ) );
											?>
										</span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seoward-actions-row">
					<input type="hidden" name="action" value="seoward_agents_clear_log">
					<?php wp_nonce_field( 'seoward_agents_clear_log' ); ?>
					<button type="submit" class="seoward-btn seoward-btn-secondary"><?php esc_html_e( 'Clear this list', 'seoward' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
	</section>

	<section class="seoward-card seoward-section">
		<header>
			<h3><?php esc_html_e( 'More for AI', 'seoward' ); ?></h3>
		</header>
		<div class="seoward-fields">
			<p><a href="<?php echo esc_url( Seoward_Admin::url( Seoward_Admin::SETTINGS_SLUG ) . '#seoward-ai-crawlers' ); ?>"><?php esc_html_e( 'AI crawlers', 'seoward' ); ?></a>: <?php esc_html_e( 'block AI training, AI search or assistants fetching pages, each on its own.', 'seoward' ); ?></p>
			<p><a href="<?php echo esc_url( Seoward_Admin::url( Seoward_Admin::LLMS_SLUG ) ); ?>"><?php esc_html_e( 'llms.txt', 'seoward' ); ?></a>: <?php esc_html_e( 'a plain summary of the site for AI assistants.', 'seoward' ); ?></p>
		</div>
	</section>
</div>
