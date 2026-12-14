<?php
/**
 * Plugin Name: Bluewave Report Generator
 * Plugin URI: https://www.bluewave.org.uk
 * Description: A plugin to generate reports based on templates and sql queries.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 8.0   
 * Author: Gerry Reilly
 * Author URI: https://www.bluewave.org.uk
 * License: GPL2
 */

if (!defined('ABSPATH')) {
    exit;
};

if ( defined( 'BWRG_ROOT_PATH' ) ) {
    return;
}
define( 'BWRG_ROOT_PATH', plugin_dir_path( __FILE__ ) );

require_once __DIR__ . '/vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;

global $wpdb;

$bwrg_report_types_table = $wpdb->prefix.'bwrg_report_types';
$bwrg_report_definitions_table = $wpdb->prefix.'bwrg_report_definitions';
$bwrg_mappings_table = $wpdb->prefix.'bwrg_report_field_mappings';
$bwrg_parameters_table = $wpdb->prefix.'bwrg_report_parameters';
$bwrg_templates_table = $wpdb->prefix.'bwrg_report_template_type';
$bwrg_cell_formats_table = $wpdb->prefix.'bwrg_cell_formats';

/*
* This plugin provides functionality to generate reports based on templates 
* and data from the database. It adds a menu item in the WordPress admin area 
* for generating reports, allowing users define a report including template, data sources as query
* and a mapping for output and static parameters.
* 
* A shortcode is also provided for running reports from the frontend, allowing for dynamic report generation based on user input or other criteria.
*
* The generated report is saved in the uploads directory, and a download link 
* is provided.
*
* There are four report types available:
* - Grouped Multiple Rows Per Sheet Full Template: Exports rows grouped by a column, with each group having its own worksheet using a template with all sheets pre-defined.
* - Grouped Single Row Per Sheet: Exports rows each on a separate worksheet, with each worksheet named after a specific column value.
* - Grouped Multiple Rows Per Sheet; Single sheet template, with each group generated on a separate sheet within the same workbook.
* - Ungrouped Multiple Rows Per Sheet: Exports all rows into a single worksheet without grouping.
*/

// Main file holds the menu and dispatches to the appropriate report generation function based on the selected report type. 

add_action('admin_menu', function () {

    add_menu_page(
        'Bluewave Reports',
        'Bluewave Report Generator',
        'manage_options',
        'bwrg-generate-report',
        'bwrg_report_management_page',
        'dashicons-media-spreadsheet'
    );

    add_submenu_page(
       'bwrg-generate-report',
        'Manage Reports',
        'Manage Reports',
        'manage_options',
        'bwrg-manage-reports-new',
        'bwrg_render_manage_reports_page'
    );

    add_submenu_page(
       'bwrg-generate-report',
        'Manage Templates',
        'Manage Templates',
        'manage_options',
        'bwrg-manage-templates',
        'bwrg_render_manage_templates_page'
    );

    add_submenu_page(
       'bwrg-generate-report',
        'Manage Report Types',
        'Manage Report Types',
        'manage_options',
        'bwrg-manage-report-types',
        'bwrg_render_manage_report_types_page'
    );

    add_submenu_page(
       'bwrg-generate-report',
        'Manage Cell Formats',
        'Manage Cell Formats',
        'manage_options',
        'bwrg-manage-cell-formats',
        'bwrg_render_manage_cell_formats_page'
    );

    add_submenu_page(
       'bwrg-generate-report',
        'Manage Saved Reports',
        'Manage Saved Reports',
        'manage_options',
        'bwrg-manage-saved-reports',
        'bwrg_render_generated_reports_page'
    );

        add_submenu_page(
       'bwrg-generate-report',
        'Settings',
        'Settings',
        'manage_options',
        'bwrg-manage-settings',
        'bwrg_render_settings_page'
    );

});  

// Style all ID columns to be appropriate width for an integer.  This avoids the column being too wide and wasting space in the list table.  This is a bit of a hack but works for now.  Could be improved by using a more robust method to set column widths.

add_action( 'admin_head', 'bwrg_custom_list_table_column_widths' );
function bwrg_custom_list_table_column_widths() {
    echo '<style>
        .wp-list-table .column-ReportID,
        .wp-list-table .column-TemplateTypeID,
        .wp-list-table .column-ReportTypeID,
        .wp-list-table .column-CellFormatID {
            width: 60px;
        }
    </style>';
}

// Handle a clear message on the bulk deletes.

add_action( 'admin_footer', 'bwrg_bulk_delete_confirmation_script' );
function bwrg_bulk_delete_confirmation_script() {
    // Only output on your plugin's admin screens
    $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
    if ( strpos( $page, 'bwrg' ) === false ) {
        return;
    }
    ?>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const topSelect    = document.getElementById('bulk-action-selector-top');
        const bottomSelect = document.getElementById('bulk-action-selector-bottom');

        if (!topSelect && !bottomSelect) {
            return;
        }

        const form = (topSelect || bottomSelect).closest('form');
        if (!form) {
            return;
        }

        form.addEventListener('submit', function(e) {
            const topAction    = topSelect ? topSelect.value : '-1';
            const bottomAction = bottomSelect ? bottomSelect.value : '-1';

            if (topAction === 'bulk-delete' || bottomAction === 'bulk-delete') {
                const checkedCount = form.querySelectorAll('input[name="bulk_delete[]"]:checked').length;

                if (checkedCount === 0) {
                    e.preventDefault();
                    alert('Please select at least one item to delete.');
                    return;
                }

                const confirmed = confirm(
                    'Are you sure you want to permanently delete ' + checkedCount + ' selected item(s)? This action cannot be undone.'
                );
                if (!confirmed) {
                    e.preventDefault();
                }
            }
        });
    });
    </script>
    <?php
}

// Load the admin pages for handling report, template, report types.  Each is implemented as a descrete class extend wp-list-table to
// allow flexibility.  However could be refactored as much of the code is common.   
// The other functions are not namespaced or encapsulated in classes yet.

require_once BWRG_ROOT_PATH . 'includes/admin-page.php'; // Load the main admin page
require_once BWRG_ROOT_PATH . 'includes/sub-admin-page-templates.php'; // Load the sub-admin page for managing templates
require_once BWRG_ROOT_PATH . 'includes/sub-admin-page-reports.php'; // Load the sub-admin page for managing reports
require_once BWRG_ROOT_PATH . 'includes/sub-admin-page-report-types.php'; // Load the sub-admin page for managing report types
require_once BWRG_ROOT_PATH . 'includes/sub-admin-page-formats.php'; // Load the sub-admin page for managing cell formats
require_once BWRG_ROOT_PATH . 'includes/sub-admin-manage-saved-reports.php'; // Load the sub-admin page for managing saved reports
require_once BWRG_ROOT_PATH . 'includes/utilities.php'; // Load utility functions
require_once BWRG_ROOT_PATH . 'includes/generate-report.php'; // Load report generation functions
require_once BWRG_ROOT_PATH . 'includes/sample-data.php'; // Load sample data functions
require_once BWRG_ROOT_PATH . 'includes/activator.php'; // Load plugin activation functions
require_once BWRG_ROOT_PATH . 'includes/settings-page.php'; // Load settings page functions
require_once BWRG_ROOT_PATH . 'includes/frontend-shortcode.php'; // Load frontend shortcode functions

register_activation_hook( __FILE__, 'bwrg_activate_plugin' );