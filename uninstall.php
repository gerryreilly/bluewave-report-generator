<?php
/**
 * Fired when the plugin is uninstalled via the WordPress Plugins screen.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wpdb;

$prefs = get_option( 'bwrg_uninstall_options', array(
    'delete_samples'       => 1,
    'delete_saved_reports' => 0,
    'drop_tables'          => 0,
) );

$t_types       = $wpdb->prefix . 'bwrg_report_types';
$t_definitions = $wpdb->prefix . 'bwrg_report_definitions';
$t_mappings    = $wpdb->prefix . 'bwrg_report_field_mappings';
$t_parameters  = $wpdb->prefix . 'bwrg_report_parameters';
$t_templates   = $wpdb->prefix . 'bwrg_report_template_type';
$t_formats     = $wpdb->prefix . 'bwrg_cell_formats';

// 1. Delete Sample Configuration Only (if checked)
if ( ! empty( $prefs['delete_samples'] ) ) {
    $manifest = get_option( 'bwrg_sample_manifest', array() );

    // Drop sample test data table
    if ( ! empty( $manifest['sample_table'] ) ) {
        $sample_table = esc_sql( $manifest['sample_table'] );
        $wpdb->query( "DROP TABLE IF EXISTS `{$sample_table}`" );
    }

    // Delete sample reports & their child mappings/parameters
    if ( ! empty( $manifest['report_ids'] ) && is_array( $manifest['report_ids'] ) ) {
        $r_ids        = array_map( 'absint', $manifest['report_ids'] );
        $placeholders = implode( ',', array_fill( 0, count( $r_ids ), '%d' ) );

        $wpdb->query( $wpdb->prepare( "DELETE FROM {$t_mappings} WHERE ReportID IN ($placeholders)", $r_ids ) );
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$t_parameters} WHERE ReportID IN ($placeholders)", $r_ids ) );
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$t_definitions} WHERE ReportID IN ($placeholders)", $r_ids ) );
    }

    // Delete sample template rows & Media Library attachments
    if ( ! empty( $manifest['template_ids'] ) && is_array( $manifest['template_ids'] ) ) {
        $tpl_ids      = array_map( 'absint', $manifest['template_ids'] );
        $placeholders = implode( ',', array_fill( 0, count( $tpl_ids ), '%d' ) );
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$t_templates} WHERE TemplateTypeID IN ($placeholders)", $tpl_ids ) );
    }

    if ( ! empty( $manifest['attachment_ids'] ) && is_array( $manifest['attachment_ids'] ) ) {
        foreach ( $manifest['attachment_ids'] as $att_id ) {
            wp_delete_attachment( absint( $att_id ), true );
        }
    }

    // Delete sample cell formats
    if ( ! empty( $manifest['format_ids'] ) && is_array( $manifest['format_ids'] ) ) {
        $fmt_ids      = array_map( 'absint', $manifest['format_ids'] );
        $placeholders = implode( ',', array_fill( 0, count( $fmt_ids ), '%d' ) );
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$t_formats} WHERE FormatID IN ($placeholders)", $fmt_ids ) );
    }

    delete_option( 'bwrg_sample_manifest' );
    delete_option( 'bwrg_sample_data_installed' );
}

// 2. Delete Generated Report Files & Directory (if checked)
if ( ! empty( $prefs['delete_saved_reports'] ) ) {
    $upload_dir  = wp_upload_dir();
    $reports_dir = trailingslashit( $upload_dir['basedir'] ) . 'bwrg-reports';

    if ( is_dir( $reports_dir ) ) {
        $files = glob( trailingslashit( $reports_dir ) . '*' );
        if ( is_array( $files ) ) {
            foreach ( $files as $file ) {
                if ( is_file( $file ) ) {
                    @unlink( $file );
                }
            }
        }
        @rmdir( $reports_dir );
    }
}

// 3. Drop All Core Plugin Tables (if checked)
if ( ! empty( $prefs['drop_tables'] ) ) {
    $wpdb->query( "DROP TABLE IF EXISTS `{$t_mappings}`" );
    $wpdb->query( "DROP TABLE IF EXISTS `{$t_parameters}`" );
    $wpdb->query( "DROP TABLE IF EXISTS `{$t_definitions}`" );
    $wpdb->query( "DROP TABLE IF EXISTS `{$t_templates}`" );
    $wpdb->query( "DROP TABLE IF EXISTS `{$t_formats}`" );
    $wpdb->query( "DROP TABLE IF EXISTS `{$t_types}`" );
}

// Clean up plugin options & transients
delete_option( 'bwrg_uninstall_options' );
delete_transient( 'bwrg_activation_prompt' );
