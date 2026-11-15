<?php
/**
 * Permissions and shared options of term merges and conversions.
 *
 * Who may merge and convert: htax_user_can_restructure_taxonomy() and the htax_restructure_terms
 * capability, which opens the Merge Terms and Convert Terms pages. On those pages, creating
 * redirect stubs takes manage_term_redirects (htax_user_can_create_stubs()), and a plugin's
 * choices can take a capability of its own (htax_operation_field_allowed()).
 *
 * Plugins that keep data on terms offer choices for it on the Merge Terms and Convert Terms
 * pages (htax_merge_terms_check, htax_convert_terms_check), and get the choices made as
 * $options in the merge and conversion actions, keyed by their section ID. For data that a
 * redirect stub, the target (or new term), or both could keep, these helpers build the same
 * four choices for every plugin, and resolve which one applies:
 *
 *  - stub: leave it on the redirect stubs. Needs stubs; the default with stubs.
 *  - move: move it to the target or new terms. The default without stubs.
 *  - copy: copy it there, and leave it on the stubs. Needs stubs.
 *  - drop: delete it.
 *
 * The section ID 'htax' is HyperTaxonomy's own. Its 'carry' value is the operation-wide
 * preference for this kind of data, for callers that run an operation without the page:
 * htax_carry_choice() uses it when a plugin's own field wasn't answered.
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a user may merge and convert the terms of a taxonomy: it must be enabled in
 * HyperTaxonomy (Term Groups excepted), and the user must be able to create, delete and
 * assign its terms. Editors can by default; each term is checked again when it's changed
 * (htax_user_can_change_terms()).
 *
 * @since 1.0.0
 * @param string $taxonomy Taxonomy slug.
 * @param int    $user_id  User ID. Default: the current user.
 * @return bool
 */
function htax_user_can_restructure_taxonomy( string $taxonomy, int $user_id = 0 ): bool {
	$user_id = $user_id ? $user_id : get_current_user_id();
	$tax     = get_taxonomy( $taxonomy );
	if ( ! $tax || HTAX_GROUP_TAXONOMY === $taxonomy || ! htax_is_taxonomy_enabled( $taxonomy ) ) {
		return false;
	}
	foreach ( array( 'edit_terms', 'delete_terms', 'assign_terms' ) as $cap ) {
		if ( ! user_can( $user_id, $tax->cap->$cap ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Whether the current user may create redirect stubs in merges and conversions started on
 * the Merge Terms and Convert Terms pages. Stubs are redirects, so this takes
 * manage_term_redirects, as setting a redirect on the term edit screen does. Without it,
 * the pages run operations without stubs.
 *
 * @since 1.0.0
 * @return bool
 */
function htax_user_can_create_stubs(): bool {
	return current_user_can( 'manage_term_redirects' );
}

/**
 * The taxonomies the current user may merge and convert terms in, offered on the Merge
 * Terms and Convert Terms pages.
 *
 * @since 1.0.0
 * @return string[] Taxonomy slugs.
 */
function htax_restructurable_taxonomies(): array {
	return array_values( array_filter(
		htax_get_enabled_taxonomies(),
		static fn( $taxonomy ) => htax_user_can_restructure_taxonomy( (string) $taxonomy )
	) );
}

/**
 * Whether the current user may merge or convert the given terms: delete each of them
 * ($delete_ids, the terms that go away or move) and edit each of $edit_ids (a merge's target).
 * WordPress refuses to delete a taxonomy's default term, such as Uncategorized.
 *
 * @since 1.0.0
 * @param int[] $delete_ids Terms that are deleted or moved.
 * @param int[] $edit_ids   Terms that are changed.
 * @return bool
 */
function htax_user_can_change_terms( array $delete_ids, array $edit_ids = array() ): bool {
	foreach ( $delete_ids as $id ) {
		if ( ! current_user_can( 'delete_term', (int) $id ) ) {
			return false;
		}
	}
	foreach ( $edit_ids as $id ) {
		if ( ! current_user_can( 'edit_term', (int) $id ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Map the htax_restructure_terms capability, which opens the Merge Terms and Convert Terms
 * pages: granted when the user may restructure at least one taxonomy.
 *
 * @since 1.0.0
 * @param string[] $caps    Primitive capabilities required.
 * @param string   $cap     Capability being checked.
 * @param int      $user_id User ID.
 * @return string[]
 */
function htax_map_restructure_terms_cap( $caps, $cap, $user_id ) {
	if ( 'htax_restructure_terms' !== $cap ) {
		return $caps;
	}
	foreach ( htax_get_enabled_taxonomies() as $taxonomy ) {
		if ( htax_user_can_restructure_taxonomy( (string) $taxonomy, (int) $user_id ) ) {
			return array( 'exist' );
		}
	}
	return array( 'do_not_allow' );
}
add_filter( 'map_meta_cap', 'htax_map_restructure_terms_cap', 10, 3 );

/**
 * The values of the shared choice for data a stub, the target or both could keep.
 *
 * @since 1.0.0
 * @return string[]
 */
function htax_carry_values(): array {
	return array( 'stub', 'move', 'copy', 'drop' );
}

/**
 * A check step field offering the shared choice, for a plugin's htax_merge_terms_check or
 * htax_convert_terms_check section.
 *
 * @since 1.0.0
 *
 * @param array $args {
 *     Field definition.
 *
 *     @type string   $name         Field name: the key of the choice in $options[ section ].
 *     @type string   $label        Field label: what the data is.
 *     @type string   $target_name  Merge target's name, or '' for a conversion's new terms.
 *     @type bool     $movable      Whether the target or new terms can take the data. Without,
 *                                  only 'stub' and 'drop' are offered. Default true.
 *     @type string[] $descriptions Descriptions of the choices, by value (optional).
 *     @type string   $capability   Capability needed to make the choice (optional): see
 *                                  htax_operation_field_allowed().
 * }
 * @return array Field.
 */
function htax_carry_field( array $args ): array {
	$target_name  = (string) ( $args['target_name'] ?? '' );
	$movable      = (bool) ( $args['movable'] ?? true );
	$descriptions = (array) ( $args['descriptions'] ?? array() );

	$choices = array(
		'stub' => array( __( 'Leave them on the redirect stubs', 'hypertaxonomy' ), 'required' ),
	);
	if ( $movable ) {
		$choices['move'] = array(
			'' !== $target_name
				/* translators: %s: target term name */
				? sprintf( __( 'Move them to %s', 'hypertaxonomy' ), $target_name )
				: __( 'Move them to the new terms', 'hypertaxonomy' ),
			'',
		);
		$choices['copy'] = array(
			'' !== $target_name
				/* translators: %s: target term name */
				? sprintf( __( 'Copy them to %s, and leave them on the redirect stubs', 'hypertaxonomy' ), $target_name )
				: __( 'Copy them to the new terms, and leave them on the redirect stubs', 'hypertaxonomy' ),
			'required',
		);
	}
	$choices['drop'] = array( __( 'Delete them', 'hypertaxonomy' ), '' );

	$list = array();
	foreach ( $choices as $value => $choice ) {
		$list[] = array(
			'value'       => $value,
			'label'       => $choice[0],
			'description' => (string) ( $descriptions[ $value ] ?? '' ),
			'stub'        => $choice[1],
		);
	}

	return array(
		'name'            => (string) $args['name'],
		'label'           => (string) $args['label'],
		'choices'         => $list,
		'default'         => 'stub',
		'default_no_stub' => $movable ? 'move' : 'drop',
		'capability'      => (string) ( $args['capability'] ?? '' ),
	);
}

/**
 * The shared choice that applies to a term's data in a merge or conversion: the plugin's own
 * field, else the operation-wide preference ($options['htax']['carry']), else the default
 * ('stub' with a stub, 'move' without). It is then fitted to what is possible: without a stub,
 * 'stub' and 'copy' become 'move'; when the target or new term can't take the data, 'move' and
 * 'copy' become 'stub', or 'drop' without a stub.
 *
 * Call it per term: in a merge, a source whose stub couldn't be created has none.
 *
 * @since 1.0.0
 *
 * @param array  $options  The operation's options, as the merge and conversion actions get them.
 * @param string $section  The plugin's section ID.
 * @param string $field    The field's name.
 * @param bool   $has_stub Whether the term has a redirect stub.
 * @param bool   $movable  Whether the target or new term can take the data.
 * @return string 'stub', 'move', 'copy' or 'drop'.
 */
function htax_carry_choice( array $options, string $section, string $field, bool $has_stub, bool $movable = true ): string {
	$values = htax_carry_values();
	$choice = (string) ( $options[ $section ][ $field ] ?? '' );
	if ( ! in_array( $choice, $values, true ) ) {
		$choice = (string) ( $options['htax']['carry'] ?? '' );
	}
	if ( ! in_array( $choice, $values, true ) ) {
		$choice = $has_stub ? 'stub' : 'move';
	}
	if ( ! $has_stub && in_array( $choice, array( 'stub', 'copy' ), true ) ) {
		$choice = 'move';
	}
	if ( ! $movable && in_array( $choice, array( 'move', 'copy' ), true ) ) {
		$choice = $has_stub ? 'stub' : 'drop';
	}
	return $choice;
}
