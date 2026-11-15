<?php
/**
 * Check step for the Merge Terms and Convert Terms pages.
 *
 * Before such a form is submitted, htax-operation-check.js sends it to the page's check
 * (an AJAX action), where other plugins can say what the operation will do to their data
 * and offer choices. With nothing to show, the form is submitted straight away; otherwise
 * a second step shows the notices and choices, with the redirect stub setting, which can
 * still be changed there. The choices are submitted as htax_operation_options[section][field].
 *
 * A section or field can name a capability needed to make its choices ('capability'). Users
 * without it see only what happens by default (htax_lock_operation_field()), and that default
 * is what the operation gets, whatever is submitted (htax_shape_operation_options()). The redirect stub
 * setting takes manage_term_redirects (htax_user_can_create_stubs()).
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue the check step on a page.
 *
 * @since 1.0.0
 * @param string $action      AJAX action of the page's check.
 * @param string $submit_name Name of the form's submit button, which the page's handler checks.
 * @param string $after       Script handle of the page's own form script, whose submit
 *                            checks must run first.
 */
function htax_enqueue_operation_check( string $action, string $submit_name, string $after ): void {
	wp_enqueue_style( 'htax-operation-check', HTAX_PLUGIN_URL . 'admin/css/htax-operation-check.css', array(), HTAX_VERSION );
	wp_enqueue_script( 'htax-operation-check', HTAX_PLUGIN_URL . 'admin/js/htax-operation-check.js', array( 'jquery', 'wp-i18n', $after ), HTAX_VERSION, true );
	wp_set_script_translations( 'htax-operation-check', 'hypertaxonomy', HTAX_PLUGIN_DIR . 'languages' );
	wp_localize_script( 'htax-operation-check', 'htaxOperationCheck', array(
		'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
		'action'     => $action,
		'nonce'      => wp_create_nonce( $action ),
		'submitName' => $submit_name,
	) );
}

/**
 * Print the check step's container, inside the page's form. The page wraps its own fields
 * in #htax-check-step1 and its submit button in #htax-check-step1-submit, and names its
 * redirect stub checkbox's ID htax_create_redirect.
 *
 * @since 1.0.0
 * @param string $stub_label    Label of the redirect stub setting.
 * @param string $confirm_label Label of the button that runs the operation.
 */
function htax_render_operation_check_step( string $stub_label, string $confirm_label ): void {
	?>
	<div id="htax-check-step2" class="htax-check-step2" hidden>
		<h2><?php esc_html_e( 'Before you continue', 'hypertaxonomy' ); ?></h2>
		<p><?php esc_html_e( 'Other plugins keep data connected to these terms. Review how it may be affected.', 'hypertaxonomy' ); ?></p>
		<p>
			<label>
				<input type="checkbox" id="htax-check-stub" <?php disabled( ! htax_user_can_create_stubs() ); ?> />
				<?php echo esc_html( $stub_label ); ?>
			</label>
		</p>
		<div id="htax-check-sections"></div>
		<p class="submit">
			<button type="button" class="button" id="htax-check-back"><?php esc_html_e( 'Back', 'hypertaxonomy' ); ?></button>
			<button type="submit" class="button button-primary" id="htax-check-confirm"><?php echo esc_html( $confirm_label ); ?></button>
		</p>
	</div>
	<?php
}

/**
 * Print why the redirect stub setting is off, for users who may not create stubs
 * (htax_user_can_create_stubs()).
 *
 * @since 1.0.0
 */
function htax_render_stub_permission_note(): void {
	if ( htax_user_can_create_stubs() ) {
		return;
	}
	echo '<p class="description">' . esc_html__( 'Creating redirect stubs needs permission to manage term redirects, which you don\'t have.', 'hypertaxonomy' ) . '</p>';
}

/**
 * Whether the current user may make a check step field's choices: they hold the capability
 * its section names, and the one the field names, if any.
 *
 * @since 1.0.0
 * @param array $section Section.
 * @param array $field   Field.
 * @return bool
 */
function htax_operation_field_allowed( array $section, array $field ): bool {
	foreach ( array( $section['capability'] ?? '', $field['capability'] ?? '' ) as $cap ) {
		if ( '' !== (string) $cap && ! current_user_can( (string) $cap ) ) {
			return false;
		}
	}
	return true;
}

/**
 * The choice that applies without one being made, for a stub setting: the field's default
 * for it if that is possible with the setting, else the first choice that is.
 *
 * @since 1.0.0
 * @param array $field     Field.
 * @param bool  $with_stub Whether redirect stubs are created.
 * @return array|null Choice, or null when none is possible.
 */
function htax_operation_default_choice( array $field, bool $with_stub ): ?array {
	$wanted   = (string) ( $with_stub ? ( $field['default'] ?? '' ) : ( $field['default_no_stub'] ?? '' ) );
	$possible = array_values( array_filter(
		(array) ( $field['choices'] ?? array() ),
		static fn( $choice ) => is_array( $choice ) && ( $with_stub ? 'none' : 'required' ) !== ( $choice['stub'] ?? '' )
	) );
	foreach ( $possible as $choice ) {
		if ( (string) ( $choice['value'] ?? '' ) === $wanted ) {
			return $choice;
		}
	}
	return $possible[0] ?? null;
}

/**
 * A field cut down to what happens by default, for users who may not make its choices: the
 * default choice for each stub setting the user can pick, so the field shows the outcome as
 * the setting changes.
 *
 * @since 1.0.0
 * @param array $field Field.
 * @return array Field.
 */
function htax_lock_operation_field( array $field ): array {
	$without = htax_operation_default_choice( $field, false );
	$with    = htax_user_can_create_stubs() ? htax_operation_default_choice( $field, true ) : null;
	$choices = array();
	if ( $with && $without && $with['value'] === $without['value'] ) {
		$choices[] = array_merge( $with, array( 'stub' => '' ) );
	} else {
		if ( $with ) {
			$choices[] = array_merge( $with, array( 'stub' => 'required' ) );
		}
		if ( $without ) {
			$choices[] = array_merge( $without, array( 'stub' => htax_user_can_create_stubs() ? 'none' : '' ) );
		}
	}
	$field['choices'] = $choices;
	return $field;
}

/**
 * Shape the choices submitted from the check step: keyed by section ID, then field name.
 * Only fields of the sections the check returns now are kept, each with one of its choices.
 * For a field whose choice the current user may not make (htax_operation_field_allowed()),
 * that is the default the check step showed them, whatever was submitted. Fields left out
 * get the plugin's default.
 *
 * @since 1.0.0
 * @param mixed $raw             Submitted value, already sanitized with sanitize_key().
 * @param mixed $sections        The check's sections for the operation, as its filter returns them.
 * @param bool  $create_redirect Whether redirect stubs are created.
 * @return array<string, array<string, string>>
 */
function htax_shape_operation_options( $raw, $sections, bool $create_redirect ): array {
	$raw     = is_array( $raw ) ? $raw : array();
	$options = array();
	foreach ( (array) $sections as $section ) {
		if ( ! is_array( $section ) ) {
			continue;
		}
		$id = sanitize_key( (string) ( $section['id'] ?? '' ) );
		foreach ( (array) ( $section['fields'] ?? array() ) as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$name = sanitize_key( (string) ( $field['name'] ?? '' ) );
			if ( ! htax_operation_field_allowed( $section, $field ) ) {
				$default = htax_operation_default_choice( $field, $create_redirect );
				if ( $default ) {
					$options[ $id ][ $name ] = sanitize_key( (string) $default['value'] );
				}
				continue;
			}
			$value = $raw[ $id ][ $name ] ?? null;
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$values = array_map( 'strval', wp_list_pluck( array_filter( (array) ( $field['choices'] ?? array() ), 'is_array' ), 'value' ) );
			if ( in_array( (string) $value, $values, true ) ) {
				$options[ $id ][ $name ] = (string) $value;
			}
		}
	}
	return $options;
}

/**
 * Send a check's sections, as returned by its filter, keeping only well-formed ones. Fields
 * whose choices the current user may not make are cut down to what happens by default,
 * with a notice in their section saying so.
 *
 * @since 1.0.0
 * @param mixed $sections Filter result.
 */
function htax_send_operation_check( $sections ): void {
	$sent = array();
	foreach ( array_filter( (array) $sections, 'is_array' ) as $section ) {
		$locked = false;
		foreach ( (array) ( $section['fields'] ?? array() ) as $key => $field ) {
			if ( is_array( $field ) && ! htax_operation_field_allowed( $section, $field ) ) {
				$section['fields'][ $key ] = htax_lock_operation_field( $field );
				$locked                    = true;
			}
		}
		if ( $locked ) {
			$section['notices']   = (array) ( $section['notices'] ?? array() );
			$section['notices'][] = array(
				'type' => 'info',
				'text' => __( 'You don\'t have permission to change some of these choices, so they show what happens by default.', 'hypertaxonomy' ),
			);
		}
		$sent[] = $section;
	}
	wp_send_json_success( array( 'sections' => $sent ) );
}

/**
 * Print the messages plugins return for a finished operation (plain text).
 *
 * @since 1.0.0
 * @param mixed $messages Filter result.
 */
function htax_render_operation_messages( $messages ): void {
	foreach ( (array) $messages as $message ) {
		echo '<p>' . esc_html( (string) $message ) . '</p>';
	}
}
