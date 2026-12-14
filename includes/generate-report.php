<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;

// Report Generation Top Level, acts as dispatcher and then report save function
// Three parameters are passed in, the report type, an array of parameter overrides and an optional template id.  If the template id is not provided then it is retrieved from the database based on the report type.  The parameter overrides allow for dynamic report generation based on user input or other criteria.

function bwrg_generate_report($report_type, array $param_overrides = array(), $template_id=NULL)
{
    global $wpdb;
    global $reports;  
    global $styles;

    global $bwrg_report_types_table;
    global $bwrg_report_definitions_table;
    global $bwrg_mappings_table;
    global $bwrg_parameters_table;
    global $bwrg_templates_table;

    // Load the reports and styles if they are not already loaded.  This allows for the reports and styles to be defined in a separate file and loaded only when needed, rather than on every page load.  This improves performance and allows for easier maintenance of the reports and styles.
    if(!isset($reports)){
       $reports = bwrg_get_reports();
    }

    if(!isset($styles)){
       $styles = bwrg_get_styles();
    }
    
    // If a NULL template_id is passed then the id should be retrieve as the POSTID column from the bw_report_templates_types based on the TemplateTypeID 
    $query = "SELECT PostID FROM {$bwrg_templates_table} 
    WHERE (SELECT TemplateTypeID FROM {$bwrg_report_definitions_table} r WHERE r.ReportName = '{$report_type}') = TemplateTypeID";
    $template_id = is_null($template_id) ? $wpdb->get_var($query) : $template_id;

    //  Check if the template file exists

    $template = get_attached_file($template_id);

    if (!$template || !file_exists($template)) {
       wp_die('The report template could not be found.');
    }

    $spreadsheet = IOFactory::load($template);
    $config = $reports[$report_type]['field_mapping'];
    $grouping_column = $reports[$report_type]['GroupingColumn'];

    // Query needs to be sanitized and validated to prevent SQL injection and to limit to SELECT statements only. This is a basic check and should be improved for production use.
    // This is suffient for now as the queries are defined in the database and not user input, but should be enhanced to only allow SELECT statements and to prevent any other SQL commands from being executed.  This is a basic check and should be improved for production use.
    // The admin page for reports already has a check to prevent non-SELECT statements from being saved, but this is an additional check to prevent any accidental or malicious changes to the database.
    
    $query = $reports[$report_type]['query'];
    if (!preg_match('/^SELECT/i', $query)) {
        wp_die('Invalid query. Only SELECT statements are allowed.');
    }
    $rows = $wpdb->get_results($query, ARRAY_A);

    // Check that the SQL query is valid and returns results
    if (empty($rows)) {
        wp_die('No results found for the selected report.');
    }

    //  Call the appropriate report generation function based on the selected report type.

    call_user_func(
       $reports[$report_type]['report_callback'],
       $spreadsheet,
       $rows,
       $config,
       $grouping_column
    );

    // Apply parameters to the report if any are defined

    if (isset($reports[$report_type]['parameters']) && !empty($reports[$report_type]['parameters'])) {
        $parameters = $reports[$report_type]['parameters'];

        // Handle parameter overrides if provided from frontend form submission or other sources. This allows for dynamic report generation based on user input or other criteria.

        if ( ! empty( $param_overrides ) && is_array( $parameters ) ) {
            foreach ( $parameters as $p_name => &$param ) {
                if ( array_key_exists( $p_name, $param_overrides ) && '' !== trim( (string) $param_overrides[ $p_name ] ) ) {
                    $param['Value'] = $param_overrides[ $p_name ];
                }
            }
            unset( $param );
        }

        bwrg_apply_parameters_to_template($spreadsheet, $parameters);
    }

    // Save the generated report to the uploads directory and provide a download link

    $upload_dir = wp_upload_dir();
    $reports_dir = trailingslashit( $upload_dir['basedir'] ) . 'bwrg-reports';
    $reports_url = trailingslashit( $upload_dir['baseurl'] ) . 'bwrg-reports';

    // Ensure the reports directory exists
    if ( ! file_exists( $reports_dir ) ) {
       wp_mkdir_p( $reports_dir );
    }

    $filename  = sanitize_file_name( $report_type ) . '-' . gmdate( 'Ymd-His' ) . '.xlsx';
    $file_path = trailingslashit( $reports_dir ) . $filename;
    $file_url  = trailingslashit( $reports_url ) . $filename;

    $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
    $writer->save($file_path);
    
    return $file_url;
}

// This file also contains the callback functions that generate the reports based on the report definitions and formats stored in the database.  
// The functions are designed to be flexible and allow for different report types, including grouped and ungrouped reports, 
// as well as different formatting options for each field in the report.  The functions use the PhpSpreadsheet library to generate the Excel files 
// and apply the appropriate formatting to each cell based on the format definitions stored in the database.  
// The functions also handle the grouping of rows based on a specified column and can generate reports with multiple rows per sheet or a single row per sheet, 
// depending on the report type selected by the user.

// The functions follow a consistent approach therefore the first example function is commented in detail, while the subsequent functions are not commented 
// as they follow the same approach and logic.

// Use the formats table to get the format for each field.  This will allow for different formatting of fields in the report generation functions.
// and to use bwrg_set_cell_value for setting the cell value, which will handle the date conversion and formatting.

// This function generates a report where rows are grouped by a specific column and assumes a full template with pre-defined worksheets for each group.
// Parameters:
// $spreadsheet: The PhpSpreadsheet object representing the Excel file.
// $rows: An array of rows to include in the report.
// $config: An array of field configurations.
// $grouping_column: The column name to group rows by.

function bwrg_grouped_multiple_rows_per_sheet_full_template($spreadsheet,$rows,$config,$grouping_column)
{
    global $styles; // Styles preloaded for use to apply formatting to cells based on the FormatID in the config.

    $current_rows = []; // Track the current row for each field in each group to ensure data is placed correctly in the report.

    foreach ($rows as $row) {

        foreach ($config as $field_name => $field) {
            
            // First candidate starts at row in config.
            $group = trim($row[$grouping_column]);

            // Get the worksheet for the current group. If it doesn't exist, log an error and skip to the next iteration.  This possibly should be a fatal error
            // as it indicates that the table configuration and the template are not in sync, but for now we will just log the error and continue.

            $sheet = $spreadsheet->getSheetByName($group);

            // Skip unknown groups
            if (!$sheet) {
               error_log("Missing worksheet for group: {$group}");
               continue;
            }
            
            // If this is the first time we are writing to this field in this group, initialize the current row to the starting row defined in the config.
            if (!isset($current_rows[$group][$field_name])) {
                $current_rows[$group][$field_name] = $field['Row'];
            }
            else{
                $current_rows[$group][$field_name]++;
            }
  
            // Set the cell value and apply formatting based on the FormatID defined in the config.  The bwrg_set_cell_value function will handle any necessary conversions for date fields.
            $current_cell = $field['Column'] . $current_rows[$group][$field_name];
            $current_format = $styles[$field['FormatID']] ?? null;
            bwrg_apply_cell_format($sheet, $current_cell, $current_format);
            bwrg_set_cell_value($sheet, $current_cell, trim($row[$field_name]), $current_format);

            // Parameters are not used in this function, but are included for consistency with the other report types.
        }
    }
}


// This function generates a report where rows are grouped by a specific column and assumes just a single template which is closed. */

function bwrg_grouped_multiple_rows_per_sheet_template($spreadsheet,$rows,$config,$grouping_column)
{
    global $styles;

    $current_rows = [];

    foreach ($rows as $row) {

        foreach ($config as $field_name => $field) {
            // First candidate starts at row in config, if not set, default to 16
            $group = trim($row[$grouping_column]);

            $sheet = $spreadsheet->getSheetByName($group);

            // Create a new sheet for the group if it doesn't exist, cloning the template sheet which is set to the first sheet in the template. The new sheet is then renamed to the group name.
            if (!$sheet) {
                $sheet = bwrg_clone_template_sheet($spreadsheet, $group);
            }
            
            if (!isset($current_rows[$group][$field_name])) {
                $current_rows[$group][$field_name] = $field['Row'];
            }
            else{
                $current_rows[$group][$field_name]++;
            }

            $current_cell = $field['Column'] . $current_rows[$group][$field_name];
            $current_format = $styles[$field['FormatID']] ?? null;
            bwrg_apply_cell_format($sheet, $current_cell, $current_format);
            bwrg_set_cell_value($sheet, $current_cell, trim($row[$field_name]), $current_format);
        }
    }

    // Remove the template sheet from final output, as it is not needed in the generated report
    $spreadsheet->removeSheetByIndex(0);
}

// This function is intended to generate a report where each row of data is placed on a separate sheet in the spreadsheet. The sheet title is derived from the specified grouping column, and the data is populated according to the provided configuration mapping.
function bwrg_grouped_single_row_per_sheet($spreadsheet,$rows,$config,$grouping_column)
{
    global $styles;

    // Implementation for single row per sheet report
    foreach ($rows as $row) {
        $group = trim($row[$grouping_column]);
        $sheet = bwrg_clone_template_sheet($spreadsheet, $group);

        foreach ($config as $field_name => $field) {
            $current_cell = $field['Column'].$field['Row'];
            $current_format = $styles[$field['FormatID']] ?? null;
            bwrg_apply_cell_format($sheet, $current_cell, $current_format);
            bwrg_set_cell_value($sheet, $current_cell, trim($row[$field_name]), $current_format);
        }
    }

    // Remove the template sheet from final output, as it is not needed in the generated report
    $spreadsheet->removeSheetByIndex(0);
}

function bwrg_ungrouped_multiple_rows_single_sheet($spreadsheet, $rows, $config, $grouping_column)
{
    global $styles;
    
    // Implementation for ungrouped multiple rows per sheet report
    // Group column is not used in this report type, but is included for consistency with the other report types

    $sheet = $spreadsheet->getSheet(0);
    $current_rows = [];

    foreach ($rows as $row) {
        foreach ($config as $field_name => $field) {
            // First candidate starts at row in config, if not set, default to 16
            if (!isset($current_rows[$field_name])) {
                $current_rows[$field_name] = $field['Row'];
            }
            else{
                $current_rows[$field_name]++;
            }
            $current_cell = $field['Column'] . $current_rows[$field_name];
            $current_format = $styles[$field['FormatID']] ?? null;
            bwrg_apply_cell_format($sheet, $current_cell, $current_format);
            bwrg_set_cell_value($sheet, $current_cell, trim($row[$field_name]), $current_format);
        }
    }
}