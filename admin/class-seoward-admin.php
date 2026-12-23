<?php
/**
 * Admin controller: menu, screens, settings forms, assets.
 *
 * Follows Siteward's controller + views pattern: view() loads
 * admin/views/{name}.php after _helpers.php; forms post to admin-post.php
 * and gate on capability + nonce.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Admin {

	const SLUG          = 'seoward';
	const SCHEMA_SLUG   = 'seoward-schema';
	const SETTINGS_SLUG = 'seoward-settings';
	const IMPORT_SLUG   = 'seoward-import';
	const BULK_SLUG     = 'seoward-bulk';
	const REDIRECTS_SLUG = 'seoward-redirects';
	const SITEMAPS_SLUG  = 'seoward-sitemaps';
	const LLMS_SLUG      = 'seoward-llms';
	const CHECKS_SLUG    = 'seoward-checks';
	const ALT_SLUG       = 'seoward-alt';
	const AGENTS_SLUG    = 'seoward-agents';

	/** Rows per page on the Image alt screen. */
	const ALT_PER_PAGE = 30;

	/** Rows per page on the Redirects screen. */
	const REDIRECTS_PER_PAGE = 50;

	/** Rows per page on the Bulk editor. */
	const BULK_PER_PAGE = 30;

	/** @var Seoward_Admin|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_seoward_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_seoward_import_site', array( $this, 'save_import_site' ) );
		add_action( 'admin_post_seoward_blueprint_export', array( $this, 'blueprint_export' ) );
		add_action( 'admin_post_seoward_schema_scan', array( $this, 'schema_scan' ) );
		add_action( 'admin_post_seoward_schema_templates', array( $this, 'save_schema_templates' ) );
		add_action( 'admin_post_seoward_blueprint_apply', array( $this, 'blueprint_apply' ) );
		add_action( 'admin_post_seoward_blueprint_network', array( $this, 'blueprint_network' ) );
		add_action( 'admin_post_seoward_bulk_save', array( $this, 'save_bulk' ) );
		add_action( 'admin_post_seoward_alt_save', array( $this, 'save_alt' ) );
		add_action( 'admin_post_seoward_indexnow_submit', array( $this, 'indexnow_submit' ) );
		foreach ( array( 'save', 'delete', 'options', 'import', 'clear_log' ) as $task ) {
			add_action( 'admin_post_seoward_redirect_' . $task, array( $this, 'redirect_' . $task ) );
		}
		add_filter( 'plugin_action_links_' . SEOWARD_BASENAME, array( $this, 'action_links' ) );
	}

	public function menu() {
		// A magnifier drawn in the admin menu's own colour.
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M8.5 2a6.5 6.5 0 0 1 5.2 10.4l4 4a1 1 0 0 1-1.4 1.4l-4-4A6.5 6.5 0 1 1 8.5 2zm0 2a4.5 4.5 0 1 0 0 9 4.5 4.5 0 0 0 0-9z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encodes the inline menu icon.

		add_menu_page(
			__( 'SEOWard', 'seoward' ),
			__( 'SEOWard', 'seoward' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_templates' ),
			$icon,
			81
		);
		add_submenu_page( self::SLUG, __( 'Titles and meta', 'seoward' ), __( 'Titles and meta', 'seoward' ), 'manage_options', self::SLUG, array( $this, 'render_templates' ) );
		add_submenu_page( self::SLUG, __( 'Site checks', 'seoward' ), __( 'Site checks', 'seoward' ), 'manage_options', self::CHECKS_SLUG, array( $this, 'render_checks' ) );
		add_submenu_page( self::SLUG, __( 'Bulk editor', 'seoward' ), __( 'Bulk editor', 'seoward' ), 'manage_options', self::BULK_SLUG, array( $this, 'render_bulk' ) );
		add_submenu_page( self::SLUG, __( 'Image alt text', 'seoward' ), __( 'Image alt', 'seoward' ), 'manage_options', self::ALT_SLUG, array( $this, 'render_alt' ) );
		add_submenu_page( self::SLUG, __( 'Redirects', 'seoward' ), __( 'Redirects', 'seoward' ), 'manage_options', self::REDIRECTS_SLUG, array( $this, 'render_redirects' ) );
		add_submenu_page( self::SLUG, __( 'Schema', 'seoward' ), __( 'Schema', 'seoward' ), 'manage_options', self::SCHEMA_SLUG, array( $this, 'render_schema' ) );
		add_submenu_page( self::SLUG, __( 'Sitemaps', 'seoward' ), __( 'Sitemaps', 'seoward' ), 'manage_options', self::SITEMAPS_SLUG, array( $this, 'render_sitemaps' ) );
		add_submenu_page( self::SLUG, __( 'AI agents', 'seoward' ), __( 'AI agents', 'seoward' ), 'manage_options', self::AGENTS_SLUG, array( $this, 'render_agents' ) );
		add_submenu_page( self::SLUG, __( 'llms.txt', 'seoward' ), __( 'llms.txt', 'seoward' ), 'manage_options', self::LLMS_SLUG, array( $this, 'render_llms' ) );
		add_submenu_page( self::SLUG, __( 'Import from another SEO plugin', 'seoward' ), __( 'Import', 'seoward' ), 'manage_options', self::IMPORT_SLUG, array( $this, 'render_import' ) );
		add_submenu_page( self::SLUG, __( 'SEOWard Settings', 'seoward' ), __( 'Settings', 'seoward' ), 'manage_options', self::SETTINGS_SLUG, array( $this, 'render_settings' ) );
	}

	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Settings', 'seoward' ) )
		);
		return $links;
	}

	/**
	 * Admin URL of a Seoward screen.
	 *
	 * @param string $slug Page slug.
	 * @return string
	 */
	public static function url( $slug = self::SLUG ) {
		return admin_url( 'admin.php?page=' . $slug );
	}

	/**
	 * A testing tool's address for a public page.
	 *
	 * @param string $tool 'google' (Rich Results Test) or 'schema' (validator.schema.org).
	 * @param string $url  Page address.
	 * @return string
	 */
	public static function test_url( $tool, $url ) {
		return 'google' === $tool
			? 'https://search.google.com/test/rich-results?url=' . rawurlencode( $url )
			: 'https://validator.schema.org/#url=' . rawurlencode( $url );
	}

	public function render_templates() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->view( 'templates', array( 'keys' => Seoward_Settings::template_keys() ) );
	}

	public function render_schema() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->view( 'schema', array( 'schema' => Seoward_Schema::settings() ) );
	}

	public function render_sitemaps() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->view( 'sitemaps', array( 'sitemaps' => Seoward_Sitemaps::settings() ) );
	}

	/**
	 * What the Image alt screen shows, from its query string.
	 *
	 * @return array { filter, search, paged }.
	 */
	public static function alt_view() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view state.
		$view = array(
			'filter' => isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'missing',
			'search' => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'paged'  => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		);
		// phpcs:enable
		if ( ! in_array( $view['filter'], Seoward_Alt::FILTERS, true ) ) {
			$view['filter'] = 'missing';
		}
		return $view;
	}

	public function render_alt() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$view = self::alt_view();
		$this->view(
			'alt',
			array(
				'view'     => $view,
				'list'     => Seoward_Alt::query(
					array(
						'filter'   => $view['filter'],
						'search'   => $view['search'],
						'page'     => $view['paged'],
						'per_page' => self::ALT_PER_PAGE,
					)
				),
				'counts'   => Seoward_Alt::counts(),
				'settings' => Seoward_Alt::settings(),
			)
		);
	}

	/** Save the Image alt list: only rows whose alt text or decorative mark changed. */
	public function save_alt() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'seoward' ), 403 );
		}
		check_admin_referer( 'seoward_alt_save' );

		// Plain text only (alt text and a tick); Seoward_Alt::set() cleans the alt further.
		$items = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? map_deep( wp_unslash( $_POST['items'] ), 'sanitize_textarea_field' ) : array();
		$orig  = isset( $_POST['orig'] ) && is_array( $_POST['orig'] ) ? map_deep( wp_unslash( $_POST['orig'] ), 'sanitize_textarea_field' ) : array();

		$saved  = 0;
		$failed = 0;
		foreach ( $items as $id => $values ) {
			$id = (int) $id;
			if ( ! $id || ! is_array( $values ) ) {
				continue;
			}
			$alt        = (string) ( $values['alt'] ?? ( $orig[ $id ]['alt'] ?? '' ) ); // A decorative row's field is disabled, so not sent.
			$decorative = ! empty( $values['decorative'] );
			if ( $alt === (string) ( $orig[ $id ]['alt'] ?? '' ) && $decorative === ! empty( $orig[ $id ]['decorative'] ) ) {
				continue;
			}
			if ( ! current_user_can( 'edit_post', $id ) || is_wp_error( Seoward_Alt::set( $id, $alt, $decorative ) ) ) {
				++$failed;
				continue;
			}
			++$saved;
		}
		if ( $saved ) {
			Seoward_Compat::flush_cache(); // An image can be on any page.
		}

		$back = array();
		foreach ( array( 'filter', 's', 'paged' ) as $arg ) {
			if ( ! empty( $_POST['back'][ $arg ] ) && is_string( $_POST['back'][ $arg ] ) ) {
				$back[ $arg ] = rawurlencode( sanitize_text_field( wp_unslash( $_POST['back'][ $arg ] ) ) );
			}
		}
		$back['saved'] = $saved;
		if ( $failed ) {
			$back['failed'] = $failed;
		}
		wp_safe_redirect( add_query_arg( $back, self::url( self::ALT_SLUG ) ) );
		exit;
	}

	public function render_checks() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->view( 'checks', array( 'checks' => Seoward_Site_Checks::run() ) );
	}

	/** Run the duplicate schema scan (fetches a few of the site's own pages). */
	public function schema_scan() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'seoward' ), 403 );
		}
		check_admin_referer( 'seoward_schema_scan' );
		Seoward_Site_Checks::scan();
		wp_safe_redirect( self::url( self::CHECKS_SLUG ) . '#seoward-schema-scan' );
		exit;
	}

	public function render_agents() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->view(
			'agents',
			array(
				'status'    => Seoward_Agents::status(),
				'settings'  => Seoward_Agents::settings(),
				'abilities' => Seoward_Agents::abilities(),
				'log'       => Seoward_Agents::log(),
			)
		);
	}

	public function render_llms() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->view( 'llms', array( 'llms' => Seoward_Llms::settings() ) );
	}

	/**
	 * What the Bulk editor shows, from its query string.
	 *
	 * @return array { type: '' | pt:{type} | tax:{taxonomy}, filter, search, drafts, paged }.
	 */
	public static function bulk_view() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view state.
		$view = array(
			'type'   => isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : '',
			'filter' => isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'all',
			'search' => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'drafts' => ! empty( $_GET['drafts'] ),
			'paged'  => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		);
		// phpcs:enable
		if ( ! in_array( $view['filter'], Seoward_Items::FILTERS, true ) ) {
			$view['filter'] = 'all';
		}
		$kind = strtok( $view['type'], ':' );
		$name = (string) substr( $view['type'], strlen( (string) $kind ) + 1 );
		if ( ! ( 'pt' === $kind && in_array( $name, Seoward_Meta::post_types(), true ) ) && ! ( 'tax' === $kind && in_array( $name, Seoward_Meta::taxonomies(), true ) ) ) {
			$view['type'] = '';
		}
		return $view;
	}

	public function render_bulk() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$view  = self::bulk_view();
		$input = array(
			'filter'   => $view['filter'],
			'search'   => $view['search'],
			'status'   => $view['drafts'] ? 'any' : 'publish',
			'page'     => $view['paged'],
			'per_page' => self::BULK_PER_PAGE,
		);
		$kind = 'post';
		$name = '';
		if ( 0 === strpos( $view['type'], 'tax:' ) ) {
			$kind              = 'term';
			$name              = substr( $view['type'], 4 );
			$input['taxonomy'] = $name;
		} elseif ( 0 === strpos( $view['type'], 'pt:' ) ) {
			$name               = substr( $view['type'], 3 );
			$input['post_type'] = $name;
		}
		$list = Seoward_Items::query( $input, true );
		if ( is_wp_error( $list ) ) {
			$list = array(
				'items'     => array(),
				'total'     => 0,
				'page'      => 1,
				'pages'     => 0,
				'truncated' => false,
			);
		}
		$this->view(
			'bulk',
			array(
				'view'    => $view,
				'list'    => $list,
				'summary' => Seoward_Items::summary( $kind, $name, $view['drafts'] ? 'any' : 'publish' ),
			)
		);
	}

	/**
	 * Save the Bulk editor: only the fields that differ from what the page was
	 * loaded with, each through Seoward_Meta::set() like every other editor.
	 */
	public function save_bulk() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'seoward' ), 403 );
		}
		check_admin_referer( 'seoward_bulk_save' );

		// Plain text only (titles, descriptions, keywords); Seoward_Meta::set() applies each field's own sanitizer too.
		$items = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? map_deep( wp_unslash( $_POST['items'] ), 'sanitize_textarea_field' ) : array();
		$orig  = isset( $_POST['orig'] ) && is_array( $_POST['orig'] ) ? map_deep( wp_unslash( $_POST['orig'] ), 'sanitize_textarea_field' ) : array();

		$saved  = 0;
		$failed = 0;
		$posts  = array();
		$terms  = 0;
		foreach ( $items as $key => $values ) {
			if ( ! is_array( $values ) || ! preg_match( '/^(post|term)-(\d+)$/', (string) $key, $m ) ) {
				continue;
			}
			$changed = array();
			foreach ( array( 'title', 'description', 'keyword' ) as $field ) {
				if ( isset( $values[ $field ] ) && (string) $values[ $field ] !== (string) ( $orig[ $key ][ $field ] ?? '' ) ) {
					$changed[ $field ] = (string) $values[ $field ];
				}
			}
			if ( ! $changed ) {
				continue;
			}
			$target = Seoward_Items::target( array( $m[1] . '_id' => (int) $m[2] ) );
			if ( is_wp_error( $target ) || ! Seoward_Items::can_edit( $target ) ) {
				++$failed;
				continue;
			}
			foreach ( $changed as $field => $value ) {
				Seoward_Meta::set( $m[1], (int) $m[2], $field, $value );
			}
			++$saved;
			if ( 'post' === $m[1] ) {
				$posts[] = (int) $m[2];
			} else {
				++$terms;
			}
		}
		// Visitors must not keep getting the old head from a page cache.
		if ( 1 === count( $posts ) && ! $terms ) {
			Seoward_Compat::flush_cache( $posts[0] );
		} elseif ( $saved ) {
			Seoward_Compat::flush_cache();
		}

		// Back to the same view; add_query_arg() does not encode, so every value is encoded here.
		$back = array();
		foreach ( array( 'type', 'filter', 's', 'drafts', 'paged' ) as $arg ) {
			if ( ! empty( $_POST['back'][ $arg ] ) && is_string( $_POST['back'][ $arg ] ) ) {
				$back[ $arg ] = rawurlencode( sanitize_text_field( wp_unslash( $_POST['back'][ $arg ] ) ) );
			}
		}
		$back['saved'] = $saved;
		if ( $failed ) {
			$back['failed'] = $failed;
		}
		wp_safe_redirect( add_query_arg( $back, self::url( self::BULK_SLUG ) ) );
		exit;
	}

	public function render_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$found  = Seoward_Import::detect();
		$source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which source to show.
		if ( ! isset( $found[ $source ] ) ) {
			// The source with the most data (an active one wins a tie).
			$source = '';
			$best   = -1;
			foreach ( $found as $key => $info ) {
				$score = $info['posts'] + $info['terms'] + ( $info['settings'] ? 1 : 0 ) + ( $info['active'] ? 0.5 : 0 );
				if ( $score > $best && ( $info['posts'] || $info['terms'] || $info['settings'] ) ) {
					$best   = $score;
					$source = $key;
				}
			}
		}
		$this->view(
			'import',
			array(
				'found'  => $found,
				'source' => $source,
				'rows'   => '' === $source ? array() : Seoward_Import::site( $source ),
			)
		);
	}

	/** Save the site settings ticked on the Import screen. */
	public function save_import_site() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'seoward' ), 403 );
		}
		check_admin_referer( 'seoward_import_site' );
		$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$ids    = isset( $_POST['rows'] ) && is_array( $_POST['rows'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['rows'] ) ) : array();
		$done   = isset( Seoward_Import::sources()[ $source ] ) ? Seoward_Import::apply_site( $source, $ids ) : array( 'applied' => array() );
		wp_safe_redirect(
			add_query_arg(
				array(
					'source'   => $source,
					'imported' => count( $done['applied'] ),
				),
				self::url( self::IMPORT_SLUG )
			)
		);
		exit;
	}

	/** Download this site's blueprint (settings that suit any site) as JSON. */
	public function blueprint_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'seoward' ), 403 );
		}
		check_admin_referer( 'seoward_blueprint_export' );
		$host = sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="seoward-blueprint-' . $host . '.json"' );
		echo wp_json_encode( Seoward_Blueprint::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/** Apply an uploaded blueprint. The result is shown once, from a per-user transient. */
	public function blueprint_apply() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'seoward' ), 403 );
		}
		check_admin_referer( 'seoward_blueprint_apply' );
		// Only PHP's own temporary path, error code and size are used (no name or type from the browser).
		$file  = isset( $_FILES['blueprint']['tmp_name'] ) && is_string( $_FILES['blueprint']['tmp_name'] ) ? sanitize_text_field( $_FILES['blueprint']['tmp_name'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- $_FILES is not slashed by WordPress, and unslashing would break Windows paths.
		$error = isset( $_FILES['blueprint']['error'] ) ? absint( $_FILES['blueprint']['error'] ) : UPLOAD_ERR_NO_FILE;
		$size  = isset( $_FILES['blueprint']['size'] ) ? absint( $_FILES['blueprint']['size'] ) : 0;
		$ok    = UPLOAD_ERR_OK === $error && $size > 0 && $size <= 512 * KB_IN_BYTES;
		// A blueprint is a small JSON file read once from PHP's upload folder; nothing is stored on disk.
		$json = $ok && '' !== $file && is_uploaded_file( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading the uploaded file.
		$data = Seoward_Blueprint::parse( $json );
		if ( is_wp_error( $data ) ) {
			$notice = array( 'error', $data->get_error_message() );
		} else {
			$done   = Seoward_Blueprint::apply( $data, ! empty( $_POST['dry_run'] ) );
			$labels = Seoward_Blueprint::labels();
			$names  = array_map(
				static function ( $key ) use ( $labels ) {
					return $labels[ $key ] ?? $key;
				},
				$done['changed']
			);
			if ( ! $names ) {
				$notice = array( 'success', __( 'This site already matches the blueprint. Nothing changed.', 'seoward' ) );
			} elseif ( $done['dry_run'] ) {
				/* translators: %s: list of settings. */
				$notice = array( 'warning', sprintf( __( 'Check only, nothing saved. Applying it would change: %s.', 'seoward' ), implode( ', ', $names ) ) );
			} else {
				/* translators: %s: list of settings. */
				$notice = array( 'success', sprintf( __( 'Blueprint applied. Changed: %s.', 'seoward' ), implode( ', ', $names ) ) );
			}
		}
		set_transient( 'seoward_blueprint_' . get_current_user_id(), $notice, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( self::IMPORT_SLUG ) . '#seoward-blueprint' );
		exit;
	}

	/** Multisite: make this site's blueprint the start for new sites, or stop doing so. */
	public function blueprint_network() {
		if ( ! is_multisite() || ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'seoward' ), 403 );
		}
		check_admin_referer( 'seoward_blueprint_network' );
		$clear = ! empty( $_POST['clear'] );
		Seoward_Blueprint::set_network( $clear ? null : Seoward_Blueprint::export() );
		set_transient(
			'seoward_blueprint_' . get_current_user_id(),
			array( 'success', $clear ? __( 'New sites in the network now start with SEOWard\'s own defaults.', 'seoward' ) : __( 'New sites in the network will start with this site\'s blueprint.', 'seoward' ) ),
			5 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect( self::url( self::IMPORT_SLUG ) . '#seoward-blueprint' );
		exit;
	}

	public function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->view( 'settings', array( 'settings' => Seoward_Settings::all() ) );
	}

	/* ---------------------------------------------------------------------
	 * Redirects
	 * ------------------------------------------------------------------ */

	public function render_redirects() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only list arguments.
		$view = array(
			'tab'    => isset( $_GET['tab'] ) && '404' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ? '404' : 'redirects',
			'search' => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'paged'  => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
			'edit'   => isset( $_GET['edit'] ) ? Seoward_Redirects::get( absint( $_GET['edit'] ) ) : null,
			'from'   => isset( $_GET['from'] ) ? Seoward_Redirects::get( absint( $_GET['from'] ) ) : null,
		);
		// phpcs:enable
		$this->view(
			'redirects',
			array(
				'view'   => $view,
				'list'   => Seoward_Redirects::query(
					array(
						'kind'     => '404' === $view['tab'] ? 'miss' : 'redirect',
						'search'   => $view['search'],
						'page'     => $view['paged'],
						'per_page' => self::REDIRECTS_PER_PAGE,
					)
				),
				'counts' => Seoward_Redirects::counts(),
				'import' => array_filter( Seoward_Redirects::import_counts() ),
			)
		);
	}

	/**
	 * Redirects screen: where to go back to after a form. The message waits in a
	 * per-user transient (never in the address, where a link could fake one).
	 *
	 * @param array $args   Query args to add (tab, edit...).
	 * @param array $notice { type: success|error, message, draft?: submitted rule, import?: result }.
	 */
	private function redirects_back( array $args = array(), array $notice = array() ) {
		if ( $notice ) {
			set_transient( 'seoward_redirect_notice_' . get_current_user_id(), $notice, 5 * MINUTE_IN_SECONDS );
		}
		$back = isset( $_POST['back'] ) && is_array( $_POST['back'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['back'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by every caller.
		$back = array_intersect_key( $back, array_flip( array( 'tab', 's', 'paged' ) ) );
		wp_safe_redirect( add_query_arg( array_map( 'rawurlencode', array_filter( $args + $back ) ), self::url( self::REDIRECTS_SLUG ) ) );
		exit;
	}

	private function redirects_gate( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'seoward' ), 403 );
		}
		check_admin_referer( $action );
	}

	public function redirect_save() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- redirects_gate() checks the nonce.
		$this->redirects_gate( 'seoward_redirect_save' );
		$regex  = isset( $_POST['redirect']['regex'] ) && rest_sanitize_boolean( sanitize_text_field( wp_unslash( $_POST['redirect']['regex'] ) ) );
		$target = isset( $_POST['redirect']['target'] ) && is_string( $_POST['redirect']['target'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['redirect']['target'] ) ) ) : '';
		if ( isset( $_POST['redirect']['target'] ) && is_string( $_POST['redirect']['target'] ) && ! preg_match( '/^(post|term):\d+$/', $target ) ) {
			$target = trim( esc_url_raw( wp_unslash( $_POST['redirect']['target'] ) ) ); // Keeps %20 and $1 (sanitize_text_field() would drop %xx).
		}
		$source = '';
		if ( isset( $_POST['redirect']['source'] ) && is_string( $_POST['redirect']['source'] ) ) {
			$source = $regex
				? Seoward_Redirect_Rules::clean_pattern( wp_unslash( $_POST['redirect']['source'] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a regex: control characters removed here, markup refused by plain_pattern() in clean(); a text sanitizer would break (?<= lookbehinds.
				: esc_url_raw( Seoward_Redirects::as_path( wp_unslash( $_POST['redirect']['source'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw() sanitizes; as_path() only adds the leading slash first, so "old-page" is not read as a host.
		}
		$raw = Seoward_Redirects::sanitize_input(
			array(
				'id'      => isset( $_POST['redirect']['id'] ) ? absint( wp_unslash( $_POST['redirect']['id'] ) ) : 0,
				'source'  => $source,
				'target'  => $target,
				'code'    => isset( $_POST['redirect']['code'] ) ? absint( wp_unslash( $_POST['redirect']['code'] ) ) : 301,
				'regex'   => $regex,
				'enabled' => isset( $_POST['redirect']['enabled'] ) && rest_sanitize_boolean( sanitize_text_field( wp_unslash( $_POST['redirect']['enabled'] ) ) ),
				'note'    => isset( $_POST['redirect']['note'] ) && is_string( $_POST['redirect']['note'] ) ? sanitize_text_field( wp_unslash( $_POST['redirect']['note'] ) ) : '',
			)
		);
		$saved  = Seoward_Redirects::save( $raw );
		if ( is_wp_error( $saved ) ) {
			// Keep what was typed so it can be fixed.
			$this->redirects_back(
				array(),
				array(
					'type'    => 'error',
					'message' => $saved->get_error_message(),
					'draft'   => array_map( 'sanitize_text_field', array_map( 'strval', $raw ) ),
				)
			);
		}
		$this->redirects_back(
			array( 'tab' => 'redirects' ),
			array(
				'type'    => 'success',
				'message' => __( 'Redirect saved.', 'seoward' ),
			)
		);
	}

	public function redirect_delete() {
		$this->redirects_gate( 'seoward_redirect_delete' );
		$ids  = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', wp_unslash( $_POST['ids'] ) ) : array();
		$done = Seoward_Redirects::delete( $ids );
		$this->redirects_back(
			array(),
			array(
				'type'    => 'success',
				/* translators: %d: number of rows deleted. */
				'message' => sprintf( _n( '%d deleted.', '%d deleted.', $done, 'seoward' ), $done ),
			)
		);
	}

	public function redirect_options() {
		$this->redirects_gate( 'seoward_redirect_options' );
		$raw = array(
			'slug_redirects' => ! empty( $_POST['seoward']['slug_redirects'] ),
			'log_404'        => ! empty( $_POST['seoward']['log_404'] ),
		);
		Seoward_Settings::save(
			Seoward_Settings::sanitize(
				array(
					'slug_redirects' => ! empty( $raw['slug_redirects'] ),
					'log_404'        => ! empty( $raw['log_404'] ),
				)
			)
		);
		if ( empty( $raw['log_404'] ) ) {
			wp_clear_scheduled_hook( 'seoward_prune_404' );
		}
		$this->redirects_back(
			array(),
			array(
				'type'    => 'success',
				'message' => __( 'Settings saved.', 'seoward' ),
			)
		);
	}

	public function redirect_import() {
		$this->redirects_gate( 'seoward_redirect_import' );
		$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		if ( ! isset( Seoward_Redirects::import_sources()[ $source ] ) ) {
			$this->redirects_back(
				array(),
				array(
					'type'    => 'error',
					'message' => __( 'Choose a plugin to import from.', 'seoward' ),
				)
			);
		}
		$done = Seoward_Redirects::import( $source, false, ! empty( $_POST['overwrite'] ) );
		$this->redirects_back(
			array( 'tab' => 'redirects' ),
			array(
				'type'    => 'success',
				/* translators: 1: number added, 2: number replaced, 3: number kept, 4: number skipped, 5: plugin name. */
				'message' => sprintf( __( 'From %5$s: %1$d added, %2$d replaced, %3$d already in SEOWard and kept, %4$d skipped.', 'seoward' ), $done['added'], $done['replaced'], $done['kept'], count( $done['skipped'] ), Seoward_Redirects::import_sources()[ $source ] ),
				'import'  => $done['skipped'],
			)
		);
	}

	public function redirect_clear_log() {
		$this->redirects_gate( 'seoward_redirect_clear_log' );
		Seoward_Redirects::clear_log();
		$this->redirects_back(
			array( 'tab' => '404' ),
			array(
				'type'    => 'success',
				'message' => __( 'The 404 log is empty.', 'seoward' ),
			)
		);
	}

	/** Settings: send every indexable page to IndexNow once (at launch). */
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	public function indexnow_submit() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'seoward' ), 403 );
		}
		check_admin_referer( 'seoward_indexnow_submit' );
		Seoward_Crawl::submit( Seoward_Crawl::all_urls() ); // The result is logged and shown on the screen.
		wp_safe_redirect( self::url( self::SETTINGS_SLUG ) );
		exit;
	}

	/**
	 * Schema template rows from the form, each field sanitized: the id as a key, the
	 * title as a line of text, the rules as text, and the JSON-LD through
	 * Seoward_Schema_Types::clean_custom(), which parses it, makes keys plain text,
	 * passes values through wp_kses() with only the tags Google reads in rich result
	 * text, removes control characters and re-encodes it ('' when it is not valid). sanitize_textarea_field() is not used on the JSON because it
	 * strips the %20s from its addresses.
	 *
	 * @param array $rows Unslashed rows.
	 * @return array[] { id, title, rules, json, delete, sent }
	 */
	private static function template_rows( array $rows ) {
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$json  = isset( $row['json'] ) && is_string( $row['json'] ) ? $row['json'] : '';
			$out[] = array(
				'id'     => isset( $row['id'] ) && is_string( $row['id'] ) ? sanitize_key( $row['id'] ) : '',
				'title'  => isset( $row['title'] ) && is_string( $row['title'] ) ? sanitize_text_field( $row['title'] ) : '',
				'rules'  => isset( $row['rules'] ) && is_string( $row['rules'] ) ? sanitize_textarea_field( $row['rules'] ) : '',
				'json'   => Seoward_Schema_Types::clean_custom( $json ),
				'delete' => ! empty( $row['delete'] ),
				'sent'   => '' !== trim( $json ),
			);
		}
		return $out;
	}

	/**
	 * One-per-line text whose parts ("Sales | phone | email | https://...") may be
	 * addresses: each address through esc_url_raw(), which keeps its %xx, every
	 * other part through sanitize_text_field().
	 *
	 * @param string $text Unslashed text.
	 * @return string
	 */
	private static function lines_keeping_urls( $text ) {
		$lines = array();
		foreach ( preg_split( '/[\r\n]+/', (string) $text ) as $line ) {
			$parts = array();
			foreach ( explode( '|', $line ) as $part ) {
				$part    = trim( $part );
				$parts[] = preg_match( '#^https?://#i', $part ) ? esc_url_raw( $part ) : sanitize_text_field( $part );
			}
			$lines[] = implode( ' | ', $parts );
		}
		return implode( "\n", $lines );
	}

	/** Save the Schema screen's templates form: each row kept, changed or deleted; a new one added. */
	public function save_schema_templates() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'seoward' ), 403 );
		}
		check_admin_referer( 'seoward_schema_templates' );

		$have = array();
		foreach ( Seoward_Schema_Templates::all() as $template ) {
			$have[ $template['id'] ] = $template;
		}
		$rows = isset( $_POST['tpl'] ) && is_array( $_POST['tpl'] ) ? self::template_rows( wp_unslash( $_POST['tpl'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- template_rows() sanitizes every field (see there).
		$list = array();
		$bad  = 0;
		foreach ( $rows as $row ) {
			if ( $row['delete'] || ( ! $row['sent'] && '' === $row['id'] ) ) {
				continue; // Deleted, or the empty "add" row.
			}
			if ( '' === $row['json'] ) {
				++$bad;
				if ( isset( $have[ $row['id'] ] ) ) {
					$list[] = $have[ $row['id'] ];
				}
				continue;
			}
			unset( $row['delete'], $row['sent'] );
			$list[] = $row;
		}
		Seoward_Schema_Templates::save( $list );
		wp_safe_redirect(
			add_query_arg(
				array(
					'updated' => '1',
					'tpl_bad' => $bad ? $bad : false,
				),
				self::url( self::SCHEMA_SLUG )
			) . '#seoward-schema-templates'
		);
		exit;
	}

	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'seoward' ), 403 );
		}
		check_admin_referer( 'seoward_save_settings' );

		$raw = isset( $_POST['seoward'] ) && is_array( $_POST['seoward'] ) ? map_deep( wp_unslash( $_POST['seoward'] ), 'sanitize_textarea_field' ) : array();
		if ( isset( $_POST['seoward']['llms']['extra'] ) && is_string( $_POST['seoward']['llms']['extra'] ) ) {
			// Markdown links keep their %20s: sanitize_textarea_field() would strip them. Seoward_Llms::sanitize_extra() cleans it.
			$raw['llms']['extra'] = Seoward_Llms::sanitize_extra( wp_unslash( $_POST['seoward']['llms']['extra'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by Seoward_Llms::sanitize_extra().
		}
		// Addresses keep their %xx (sanitize_textarea_field() above removes them): esc_url_raw() instead.
		foreach ( array( array( 'schema', 'logo' ), array( 'schema', 'parent_url' ), array( 'schema', 'returns_url' ), array( 'social', 'default_image' ) ) as $path ) {
			if ( isset( $_POST['seoward'][ $path[0] ][ $path[1] ] ) && is_string( $_POST['seoward'][ $path[0] ][ $path[1] ] ) && ! ctype_digit( trim( $raw[ $path[0] ][ $path[1] ] ?? '' ) ) ) {
				$raw[ $path[0] ][ $path[1] ] = trim( esc_url_raw( wp_unslash( $_POST['seoward'][ $path[0] ][ $path[1] ] ) ) );
			}
		}
		foreach ( array( 'same_as', 'contacts' ) as $key ) {
			if ( isset( $_POST['seoward']['schema'][ $key ] ) && is_string( $_POST['seoward']['schema'][ $key ] ) ) {
				$raw['schema'][ $key ] = self::lines_keeping_urls( wp_unslash( $_POST['seoward']['schema'][ $key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every part goes through esc_url_raw() or sanitize_text_field() there.
			}
		}
		if ( isset( $_POST['seoward']['verification'] ) && is_array( $_POST['seoward']['verification'] ) ) {
			// The whole meta tag may be pasted; sanitize_textarea_field() would strip it. Seoward_Head::sanitize_verification() keeps only the code.
			$raw['verification'] = Seoward_Head::sanitize_verification( wp_unslash( $_POST['seoward']['verification'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by Seoward_Head::sanitize_verification(): only the code's characters are kept.
		}
		$clean = Seoward_Settings::sanitize( $raw );
		Seoward_Settings::save( $clean );

		$screen = isset( $_POST['seoward_screen'] ) ? sanitize_key( wp_unslash( $_POST['seoward_screen'] ) ) : '';
		$back   = in_array( $screen, array( self::SETTINGS_SLUG, self::SCHEMA_SLUG, self::SITEMAPS_SLUG, self::LLMS_SLUG, self::ALT_SLUG ), true ) ? $screen : self::SLUG;
		wp_safe_redirect( add_query_arg( 'updated', '1', self::url( $back ) ) );
		exit;
	}

	public function assets( $hook ) {
		// Our screens, plus the classic editor box and the term screen.
		if ( false === strpos( (string) $hook, self::SLUG ) && ! in_array( $hook, array( 'post.php', 'post-new.php', 'term.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'seoward-admin', SEOWARD_URL . 'admin/assets/admin.css', array(), SEOWARD_ASSET_VERSION );
		if ( false !== strpos( (string) $hook, self::IMPORT_SLUG ) ) {
			wp_enqueue_script( 'seoward-import', SEOWARD_URL . 'admin/assets/import.js', array(), SEOWARD_ASSET_VERSION, true );
		}
		if ( false !== strpos( (string) $hook, self::ALT_SLUG ) ) {
			wp_enqueue_script( 'seoward-alt', SEOWARD_URL . 'admin/assets/alt.js', array(), SEOWARD_ASSET_VERSION, true );
		}
		if ( false !== strpos( (string) $hook, self::AGENTS_SLUG ) || false !== strpos( (string) $hook, self::CHECKS_SLUG ) ) {
			wp_enqueue_script( 'seoward-tools', SEOWARD_URL . 'admin/assets/tools.js', array( 'wp-api-fetch', 'wp-a11y' ), SEOWARD_ASSET_VERSION, true );
		}
		if ( false !== strpos( (string) $hook, self::BULK_SLUG ) ) {
			wp_enqueue_script( 'seoward-bulk', SEOWARD_URL . 'admin/assets/bulk.js', array(), SEOWARD_ASSET_VERSION, true );
		}
	}

	/**
	 * Settings and words for admin/assets/tools.js, as a data attribute value.
	 *
	 * @return string JSON.
	 */
	public static function tools_config() {
		return (string) wp_json_encode(
			array(
				'text' => array(
					'copied'      => __( 'Copied.', 'seoward' ),
					'working'     => __( 'Fetching the page as a visitor gets it...', 'seoward' ),
					'failed'      => __( 'The page could not be inspected.', 'seoward' ),
					/* translators: 1: address, 2: number of findings. */
					'summary'     => __( '%1$s: %2$d things found.', 'seoward' ),
					/* translators: %s: address. */
					'summaryNone' => __( '%s: nothing to fix was found.', 'seoward' ),
					'issues'      => __( 'Needs fixing', 'seoward' ),
					'notices'     => __( 'Worth a look', 'seoward' ),
					'nothing'     => __( 'Nothing to fix was found on this page.', 'seoward' ),
					'received'    => __( 'What search engines receive', 'seoward' ),
					'status'      => __( 'Status', 'seoward' ),
					/* translators: %d: number of redirects. */
					'after'       => __( '(after %d redirects)', 'seoward' ),
					'title'       => __( 'Title', 'seoward' ),
					'description' => __( 'Description', 'seoward' ),
					'canonical'   => __( 'Canonical', 'seoward' ),
					'robots'      => __( 'Robots rules', 'seoward' ),
					'h1'          => __( 'Main heading (H1)', 'seoward' ),
					'images'      => __( 'Images', 'seoward' ),
					/* translators: 1: images, 2: images without alt text. */
					'imagesCount' => __( '%1$d, %2$d without alt text', 'seoward' ),
					'schema'      => __( 'Structured data', 'seoward' ),
					'broken'      => __( 'does not parse', 'seoward' ),
					'language'    => __( 'Language', 'seoward' ),
					'links'       => __( 'Links', 'seoward' ),
					/* translators: 1: links within the site, 2: links to other sites. */
					'linksCount'  => __( '%1$d on this site, %2$d to other sites', 'seoward' ),
					'time'        => __( 'Answered in', 'seoward' ),
					'none'        => __( 'none', 'seoward' ),
					/* translators: 1: pages checked, 2: pages in all. */
					'progress'    => __( '%1$d of %2$d pages checked...', 'seoward' ),
					'allDone'     => __( 'Every page checked. Reloading the list...', 'seoward' ),
					'stopped'     => __( 'Stopped. What was checked so far is kept.', 'seoward' ),
				),
			)
		);
	}

	/**
	 * Notes for anyone working a screen without seeing it: screen reader users,
	 * and AI agents driving the browser for a site owner who has no MCP or SSH
	 * access. Visually hidden, but in the page text and the accessibility tree.
	 * They describe how the screen works and when a setting is risky; they never
	 * tell an agent to do anything the user did not ask for. The JSON copy is
	 * for agents that read the DOM. Never put nonces or other secrets in either.
	 *
	 * @param string $context Short name, unique on the page (e.g. `templates`).
	 * @param array  $notes   Plain-text sentences.
	 * @param array  $data    Field names, allowed values and current values.
	 */
	public static function agent_notes( $context, array $notes, array $data = array() ) {
		?>
		<div class="screen-reader-text seoward-agent-notes" data-seoward-agent-notes="<?php echo esc_attr( $context ); ?>">
			<h2><?php esc_html_e( 'How this screen works', 'seoward' ); ?></h2>
			<ul>
				<?php foreach ( $notes as $note ) : ?>
					<li><?php echo esc_html( $note ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
		if ( $data ) {
			// JSON with < > & hex-escaped, in a script tag browsers never run.
			wp_print_inline_script_tag(
				(string) wp_json_encode( array( 'seoward' => SEOWARD_VERSION ) + $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ),
				array(
					'type' => 'application/json',
					'id'   => 'seoward-agent-' . sanitize_key( $context ),
				)
			);
		}
	}

	/**
	 * Render admin/views/{name}.php with $args in scope.
	 *
	 * @param string $name View name.
	 * @param array  $args Variables for the view.
	 */
	private function view( $name, array $args = array() ) {
		require_once SEOWARD_DIR . 'admin/views/_helpers.php';
		require SEOWARD_DIR . 'admin/views/' . $name . '.php';
	}
}
