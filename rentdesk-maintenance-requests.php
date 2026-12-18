<?php
/**
 * Plugin Name:       RentDesk Maintenance Requests
 * Description:       Resident maintenance request form with automatic urgency flags, email alerts and a simple work queue for property managers.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            4eok Labs
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rentdesk-maintenance-requests
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RDMR_VERSION', '1.0.0' );
define( 'RDMR_OPT', 'rdmr_settings' );

function rdmr_defaults() {
	return array(
		'notify_email'    => get_option( 'admin_email' ),
		'emergency_note'  => 'For fire, gas smell or flooding call 911 or your emergency line first.',
		'emergency_words' => 'gas smell, smell gas, carbon monoxide, co alarm, fire, smoke, sparks, sparking, flooding, flood, burst pipe, sewage, no heat, electrical burning, ceiling collapse, locked out',
		'high_words'      => 'leak, leaking, no hot water, no water, toilet clogged, only toilet, ac not working, no ac, no air conditioning, broken lock, door will not lock, window broken, refrigerator not cooling, fridge not cooling, mold, pest, rodent, bed bugs',
	);
}

function rdmr_settings() {
	return wp_parse_args( (array) get_option( RDMR_OPT, array() ), rdmr_defaults() );
}

function rdmr_categories() {
	return array(
		'plumbing'   => __( 'Plumbing', 'rentdesk-maintenance-requests' ),
		'electrical' => __( 'Electrical', 'rentdesk-maintenance-requests' ),
		'hvac'       => __( 'Heating / cooling', 'rentdesk-maintenance-requests' ),
		'appliance'  => __( 'Appliance', 'rentdesk-maintenance-requests' ),
		'doors'      => __( 'Doors, locks, windows', 'rentdesk-maintenance-requests' ),
		'pest'       => __( 'Pests', 'rentdesk-maintenance-requests' ),
		'other'      => __( 'Other', 'rentdesk-maintenance-requests' ),
	);
}

function rdmr_statuses() {
	return array(
		'new'         => __( 'New', 'rentdesk-maintenance-requests' ),
		'scheduled'   => __( 'Scheduled', 'rentdesk-maintenance-requests' ),
		'in_progress' => __( 'In progress', 'rentdesk-maintenance-requests' ),
		'done'        => __( 'Done', 'rentdesk-maintenance-requests' ),
	);
}

function rdmr_words( $csv ) {
	return array_filter( array_map( 'trim', explode( ',', strtolower( (string) $csv ) ) ) );
}

function rdmr_urgency( $text, $category ) {
	$s    = rdmr_settings();
	$text = strtolower( $text );
	foreach ( rdmr_words( $s['emergency_words'] ) as $w ) {
		if ( '' !== $w && false !== strpos( $text, $w ) ) {
			return array( 'emergency', $w );
		}
	}
	foreach ( rdmr_words( $s['high_words'] ) as $w ) {
		if ( '' !== $w && false !== strpos( $text, $w ) ) {
			return array( 'high', $w );
		}
	}
	if ( in_array( $category, array( 'hvac', 'electrical' ), true ) ) {
		return array( 'high', $category );
	}
	return array( 'normal', '' );
}

add_action( 'init', 'rdmr_register' );
function rdmr_register() {
	register_post_type(
		'rdmr_request',
		array(
			'labels'          => array(
				'name'          => __( 'Maintenance requests', 'rentdesk-maintenance-requests' ),
				'singular_name' => __( 'Maintenance request', 'rentdesk-maintenance-requests' ),
				'menu_name'     => __( 'Maintenance', 'rentdesk-maintenance-requests' ),
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => true,
			'menu_icon'       => 'dashicons-hammer',
			'supports'        => array( 'title', 'editor' ),
			'capability_type' => 'post',
			'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
			'map_meta_cap'    => true,
		)
	);
	add_shortcode( 'rentdesk_maintenance_form', 'rdmr_form_shortcode' );
}

function rdmr_form_shortcode() {
	$s   = rdmr_settings();
	$out = '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only reference number shown after our own redirect; nothing is saved.
	$ref = isset( $_GET['rdmr_ref'] ) ? absint( wp_unslash( $_GET['rdmr_ref'] ) ) : 0;
	if ( $ref ) {
		/* translators: %d: maintenance request reference number. */
		$msg  = __( 'Request received. Reference #%d. We will contact you soon.', 'rentdesk-maintenance-requests' );
		$out .= '<p class="rdmr-ok">' . esc_html( sprintf( $msg, $ref ) ) . '</p>';
	}
	$out .= '<form class="rdmr-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	$out .= '<input type="hidden" name="action" value="rdmr_submit">';
	$out .= '<input type="hidden" name="rdmr_back" value="' . esc_url( get_permalink() ) . '">';
	$out .= wp_nonce_field( 'rdmr_submit', 'rdmr_nonce', true, false );
	$out .= '<p class="rdmr-note">' . esc_html( $s['emergency_note'] ) . '</p>';
	$fields = array(
		'rdmr_name'  => array( __( 'Your name', 'rentdesk-maintenance-requests' ), 'text', true ),
		'rdmr_unit'  => array( __( 'Property / unit', 'rentdesk-maintenance-requests' ), 'text', true ),
		'rdmr_email' => array( __( 'Email', 'rentdesk-maintenance-requests' ), 'email', true ),
		'rdmr_phone' => array( __( 'Phone (optional)', 'rentdesk-maintenance-requests' ), 'tel', false ),
	);
	foreach ( $fields as $k => $f ) {
		$out .= '<p><label>' . esc_html( $f[0] ) . '<br><input type="' . esc_attr( $f[1] ) . '" name="' . esc_attr( $k ) . '"' . ( $f[2] ? ' required' : '' ) . '></label></p>';
	}
	$out .= '<p><label>' . esc_html__( 'Category', 'rentdesk-maintenance-requests' ) . '<br><select name="rdmr_cat">';
	foreach ( rdmr_categories() as $k => $v ) {
		$out .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $v ) . '</option>';
	}
	$out .= '</select></label></p>';
	$out .= '<p><label>' . esc_html__( 'What is wrong? Where, since when?', 'rentdesk-maintenance-requests' ) . '<br><textarea name="rdmr_desc" rows="5" required></textarea></label></p>';
	$out .= '<p><label><input type="checkbox" name="rdmr_entry" value="1"> ' . esc_html__( 'Maintenance may enter if I am not home', 'rentdesk-maintenance-requests' ) . '</label></p>';
	$out .= '<p><label><input type="checkbox" name="rdmr_pets" value="1"> ' . esc_html__( 'There are pets in the unit', 'rentdesk-maintenance-requests' ) . '</label></p>';
	$out .= '<p style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="rdmr_hp" tabindex="-1" autocomplete="off"></p>';
	$out .= '<p><button type="submit">' . esc_html__( 'Send request', 'rentdesk-maintenance-requests' ) . '</button></p></form>';
	return $out;
}

add_action( 'admin_post_nopriv_rdmr_submit', 'rdmr_submit' );
add_action( 'admin_post_rdmr_submit', 'rdmr_submit' );
function rdmr_submit() {
	if ( ! isset( $_POST['rdmr_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rdmr_nonce'] ) ), 'rdmr_submit' ) ) {
		wp_die( esc_html__( 'Form expired. Please go back and try again.', 'rentdesk-maintenance-requests' ) );
	}
	$back = isset( $_POST['rdmr_back'] ) ? esc_url_raw( wp_unslash( $_POST['rdmr_back'] ) ) : home_url( '/' );
	if ( ! empty( $_POST['rdmr_hp'] ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	$name  = isset( $_POST['rdmr_name'] ) ? sanitize_text_field( wp_unslash( $_POST['rdmr_name'] ) ) : '';
	$unit  = isset( $_POST['rdmr_unit'] ) ? sanitize_text_field( wp_unslash( $_POST['rdmr_unit'] ) ) : '';
	$email = isset( $_POST['rdmr_email'] ) ? sanitize_email( wp_unslash( $_POST['rdmr_email'] ) ) : '';
	$phone = isset( $_POST['rdmr_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['rdmr_phone'] ) ) : '';
	$cat   = isset( $_POST['rdmr_cat'] ) ? sanitize_key( wp_unslash( $_POST['rdmr_cat'] ) ) : 'other';
	$desc  = isset( $_POST['rdmr_desc'] ) ? sanitize_textarea_field( wp_unslash( $_POST['rdmr_desc'] ) ) : '';
	if ( '' === $unit || '' === $desc || ! is_email( $email ) ) {
		wp_die( esc_html__( 'Please fill in unit, email and description.', 'rentdesk-maintenance-requests' ) );
	}
	if ( ! array_key_exists( $cat, rdmr_categories() ) ) {
		$cat = 'other';
	}
	list( $urg, $why ) = rdmr_urgency( $desc, $cat );
	$id = wp_insert_post(
		array(
			'post_type'    => 'rdmr_request',
			'post_status'  => 'publish',
			'post_title'   => $unit . ' - ' . rdmr_categories()[ $cat ],
			'post_content' => $desc,
		)
	);
	if ( ! $id || is_wp_error( $id ) ) {
		wp_die( esc_html__( 'Could not save the request.', 'rentdesk-maintenance-requests' ) );
	}
	$meta = array(
		'name'    => $name,
		'unit'    => $unit,
		'email'   => $email,
		'phone'   => $phone,
		'cat'     => $cat,
		'urgency' => $urg,
		'reason'  => $why,
		'entry'   => empty( $_POST['rdmr_entry'] ) ? 0 : 1,
		'pets'    => empty( $_POST['rdmr_pets'] ) ? 0 : 1,
		'status'  => 'new',
	);
	foreach ( $meta as $k => $v ) {
		update_post_meta( $id, '_rdmr_' . $k, $v );
	}
	$s       = rdmr_settings();
	$subject = sprintf( '[%s] %s #%d %s', strtoupper( $urg ), __( 'Maintenance request', 'rentdesk-maintenance-requests' ), $id, $unit );
	$body    = "Unit: $unit\nResident: $name <$email> $phone\nCategory: $cat\nUrgency: $urg" . ( $why ? " (matched: $why)" : '' ) . "\nEntry allowed: " . ( $meta['entry'] ? 'yes' : 'no' ) . "\nPets: " . ( $meta['pets'] ? 'yes' : 'no' ) . "\n\n$desc\n\n" . admin_url( 'post.php?post=' . $id . '&action=edit' );
	if ( is_email( $s['notify_email'] ) ) {
		wp_mail( $s['notify_email'], $subject, $body );
	}
	/* translators: %d: maintenance request ID. */
	$resident_subject = __( 'We received your maintenance request #%d', 'rentdesk-maintenance-requests' );
	/* translators: 1: unit name or number, 2: emergency instructions set by the manager. */
	$resident_body = __( "Thanks. Your request for %1\$s was received.\n\n%2\$s", 'rentdesk-maintenance-requests' );
	wp_mail( $email, sprintf( $resident_subject, $id ), sprintf( $resident_body, $unit, $s['emergency_note'] ) );
	wp_safe_redirect( add_query_arg( 'rdmr_ref', $id, $back ) );
	exit;
}

add_filter( 'manage_rdmr_request_posts_columns', 'rdmr_columns' );
function rdmr_columns( $c ) {
	return array(
		'cb'           => isset( $c['cb'] ) ? $c['cb'] : '',
		'title'        => __( 'Request', 'rentdesk-maintenance-requests' ),
		'rdmr_urgency' => __( 'Urgency', 'rentdesk-maintenance-requests' ),
		'rdmr_status'  => __( 'Status', 'rentdesk-maintenance-requests' ),
		'rdmr_res'     => __( 'Resident', 'rentdesk-maintenance-requests' ),
		'date'         => __( 'Received', 'rentdesk-maintenance-requests' ),
	);
}

add_action( 'manage_rdmr_request_posts_custom_column', 'rdmr_column', 10, 2 );
function rdmr_column( $col, $id ) {
	if ( 'rdmr_urgency' === $col ) {
		$u      = get_post_meta( $id, '_rdmr_urgency', true );
		$colors = array( 'emergency' => '#b32d2e', 'high' => '#dba617', 'normal' => '#2271b1' );
		$c      = isset( $colors[ $u ] ) ? $colors[ $u ] : '#646970';
		echo '<strong style="color:' . esc_attr( $c ) . '">' . esc_html( ucfirst( (string) $u ) ) . '</strong>';
		$r = get_post_meta( $id, '_rdmr_reason', true );
		if ( $r ) {
			echo '<br><small>' . esc_html( $r ) . '</small>';
		}
	} elseif ( 'rdmr_status' === $col ) {
		$st = rdmr_statuses();
		$v  = get_post_meta( $id, '_rdmr_status', true );
		echo esc_html( isset( $st[ $v ] ) ? $st[ $v ] : $v );
	} elseif ( 'rdmr_res' === $col ) {
		echo esc_html( get_post_meta( $id, '_rdmr_name', true ) ) . '<br><small>' . esc_html( get_post_meta( $id, '_rdmr_email', true ) ) . '</small>';
	}
}

add_action( 'add_meta_boxes', 'rdmr_boxes' );
function rdmr_boxes() {
	add_meta_box( 'rdmr_box', __( 'Request details', 'rentdesk-maintenance-requests' ), 'rdmr_box', 'rdmr_request', 'side' );
}

function rdmr_box( $post ) {
	wp_nonce_field( 'rdmr_status', 'rdmr_status_nonce' );
	foreach ( array( 'unit', 'name', 'email', 'phone', 'cat', 'urgency' ) as $k ) {
		echo '<p><strong>' . esc_html( ucfirst( $k ) ) . ':</strong> ' . esc_html( get_post_meta( $post->ID, '_rdmr_' . $k, true ) ) . '</p>';
	}
	echo '<p><strong>Entry allowed:</strong> ' . ( get_post_meta( $post->ID, '_rdmr_entry', true ) ? 'yes' : 'no' ) . ' &nbsp; <strong>Pets:</strong> ' . ( get_post_meta( $post->ID, '_rdmr_pets', true ) ? 'yes' : 'no' ) . '</p>';
	$cur = get_post_meta( $post->ID, '_rdmr_status', true );
	echo '<p><label>' . esc_html__( 'Status', 'rentdesk-maintenance-requests' ) . ' <select name="rdmr_status">';
	foreach ( rdmr_statuses() as $k => $v ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $cur, $k, false ) . '>' . esc_html( $v ) . '</option>';
	}
	echo '</select></label></p>';
}

add_action( 'save_post_rdmr_request', 'rdmr_save_status' );
function rdmr_save_status( $id ) {
	if ( ! isset( $_POST['rdmr_status_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rdmr_status_nonce'] ) ), 'rdmr_status' ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $id ) || ! isset( $_POST['rdmr_status'] ) ) {
		return;
	}
	$v = sanitize_key( wp_unslash( $_POST['rdmr_status'] ) );
	if ( array_key_exists( $v, rdmr_statuses() ) ) {
		update_post_meta( $id, '_rdmr_status', $v );
	}
}

add_action( 'admin_menu', 'rdmr_menu' );
function rdmr_menu() {
	add_submenu_page( 'edit.php?post_type=rdmr_request', __( 'Settings', 'rentdesk-maintenance-requests' ), __( 'Settings', 'rentdesk-maintenance-requests' ), 'manage_options', 'rdmr-settings', 'rdmr_settings_page' );
	add_submenu_page( 'edit.php?post_type=rdmr_request', __( 'Open queue export', 'rentdesk-maintenance-requests' ), __( 'Open queue export', 'rentdesk-maintenance-requests' ), 'edit_posts', 'rdmr-export', 'rdmr_export_page' );
}

add_action( 'admin_init', 'rdmr_admin_init' );
function rdmr_admin_init() {
	register_setting( 'rdmr', RDMR_OPT, array( 'sanitize_callback' => 'rdmr_sanitize' ) );
}

function rdmr_sanitize( $in ) {
	$in = (array) $in;
	return array(
		'notify_email'    => isset( $in['notify_email'] ) ? sanitize_email( $in['notify_email'] ) : '',
		'emergency_note'  => isset( $in['emergency_note'] ) ? sanitize_text_field( $in['emergency_note'] ) : '',
		'emergency_words' => isset( $in['emergency_words'] ) ? sanitize_textarea_field( $in['emergency_words'] ) : '',
		'high_words'      => isset( $in['high_words'] ) ? sanitize_textarea_field( $in['high_words'] ) : '',
	);
}

function rdmr_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s = rdmr_settings();
	echo '<div class="wrap"><h1>' . esc_html__( 'Maintenance request settings', 'rentdesk-maintenance-requests' ) . '</h1>';
	echo '<p>' . esc_html__( 'Put the shortcode [rentdesk_maintenance_form] on any page to show the resident form.', 'rentdesk-maintenance-requests' ) . '</p>';
	echo '<form method="post" action="options.php">';
	settings_fields( 'rdmr' );
	echo '<table class="form-table">';
	echo '<tr><th>' . esc_html__( 'Send new requests to', 'rentdesk-maintenance-requests' ) . '</th><td><input type="email" class="regular-text" name="' . esc_attr( RDMR_OPT ) . '[notify_email]" value="' . esc_attr( $s['notify_email'] ) . '"></td></tr>';
	echo '<tr><th>' . esc_html__( 'Emergency note on the form', 'rentdesk-maintenance-requests' ) . '</th><td><input type="text" class="large-text" name="' . esc_attr( RDMR_OPT ) . '[emergency_note]" value="' . esc_attr( $s['emergency_note'] ) . '"></td></tr>';
	echo '<tr><th>' . esc_html__( 'Emergency words (comma separated)', 'rentdesk-maintenance-requests' ) . '</th><td><textarea class="large-text" rows="3" name="' . esc_attr( RDMR_OPT ) . '[emergency_words]">' . esc_textarea( $s['emergency_words'] ) . '</textarea></td></tr>';
	echo '<tr><th>' . esc_html__( 'High priority words', 'rentdesk-maintenance-requests' ) . '</th><td><textarea class="large-text" rows="3" name="' . esc_attr( RDMR_OPT ) . '[high_words]">' . esc_textarea( $s['high_words'] ) . '</textarea></td></tr>';
	echo '</table>';
	submit_button();
	echo '</form></div>';
}

function rdmr_export_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	$q     = get_posts(
		array(
			'post_type'      => 'rdmr_request',
			'posts_per_page' => 200,
			'meta_query'     => array(
				array(
					'key'     => '_rdmr_status',
					'value'   => 'done',
					'compare' => '!=',
				),
			),
		)
	);
	$lines = array();
	foreach ( $q as $p ) {
		$lines[] = sprintf( '#%d | %s | %s | %s | %s', $p->ID, get_post_meta( $p->ID, '_rdmr_unit', true ), get_post_meta( $p->ID, '_rdmr_cat', true ), get_post_meta( $p->ID, '_rdmr_urgency', true ), preg_replace( '/\s+/', ' ', $p->post_content ) );
	}
	echo '<div class="wrap"><h1>' . esc_html__( 'Open queue export', 'rentdesk-maintenance-requests' ) . '</h1>';
	echo '<p>' . esc_html__( 'Open requests as plain text (resident names, emails and phones left out). Copy into a spreadsheet, a vendor email or any triage tool.', 'rentdesk-maintenance-requests' ) . '</p>';
	echo '<textarea class="large-text code" rows="15" readonly>' . esc_textarea( implode( "\n", $lines ) ) . '</textarea>';
	/* translators: %s: URL of the hosted RentDesk service. */
	$hosted = __( 'Optional: the hosted RentDesk service can turn this list into vendor work orders and resident replies (first batch free, nothing is sent from this plugin): <a href="%s" target="_blank" rel="noopener">RentDesk</a>.', 'rentdesk-maintenance-requests' );
	echo '<p>' . wp_kses_post( sprintf( $hosted, esc_url( 'https://4eok.185.8.106.224.sslip.io/h/N120?utm_source=wp-plugin' ) ) ) . '</p></div>';
}
