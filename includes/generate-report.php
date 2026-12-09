<?php
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;

// This file contains the callback functions that generate the reports based on the report definitions and formats stored in the database.  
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
                $template_sheet = $spreadsheet->getSheet(0);
                $sheet = clone $template_sheet;
                $sheet->setTitle( bwrg_sanitize_sheet_title($group) );
                $spreadsheet->addSheet($sheet);
            }
            
            if (!isset($current_rows[$group][$field_name])) {
                $current_rows[$group][$field_name] = $field['Row'];
            }
            else{
                $current_rows[$group][$field_name]++;
            }
            /*
            $sheet->setCellValue(
               $field['Column'] . $current_rows[$group][$field_name],
               trim($row[$field_name])
            );
            */  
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
        $template_sheet = $spreadsheet->getSheet(0);
        $sheet = clone $template_sheet;
        $sheet->setTitle( bwrg_sanitize_sheet_title($group) );
        $spreadsheet->addSheet($sheet);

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

?>