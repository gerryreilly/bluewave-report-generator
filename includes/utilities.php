<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

// Function to ensure spreadsheet title does not contain invalid characters and is within Excel's limit of 31 characters
function bwrg_sanitize_sheet_title($title)
{
    $title = preg_replace('/[\\/*?:\[\]]/', '', $title);
    $title = substr($title, 0, 31);
    return $title;
}

// Function to clone the template sheet and return the new sheet object.  
// This is used when creating new sheets for each group in a grouped report.
// This function should be used by all report generation functions that require cloning the template sheet to ensure consistent 
// behavior and to handle any future changes in the cloning process in one place, including workaround for known
// issues such as handling umages.

function bwrg_clone_template_sheet($spreadsheet, $group)
{
    $template_sheet = $spreadsheet->getSheet(0);
    $sheet = clone $template_sheet;
    $sheet->setTitle(bwrg_sanitize_sheet_title($group));
    $spreadsheet->addSheet($sheet);
				
	 // Copy "Place in Cell" images to the cloned sheet
    foreach ($template_sheet->getInCellDrawingCollection() as $drawing) {
        $clonedDrawing = clone $drawing;
        $clonedDrawing->setInCell(true);
        $clonedDrawing->setWorksheet($sheet, true);

        // Required in PhpSpreadsheet 5.x so the Xlsx writer links richData to the cell
        $coordinates = $clonedDrawing->getCoordinates();
        $sheet->getCell($coordinates)->setValueExplicit($clonedDrawing, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_DRAWING_IN_CELL);
    }

    return $sheet;
}

// Function to iterate through the workbook and apply parameters to fixed cells in the template. 
// Parameters are applied to each worksheet iterating through the associative array passed to the function.
// This will be extended in the future to allow for dynamic parameters to be passed to the report generation functions, allowing for more dynamic report generation based on user input or other criteria.

function bwrg_apply_parameters_to_template($spreadsheet, $parameters)
{
    global $styles;

    foreach ($spreadsheet->getAllSheets() as $sheet) {
        foreach ($parameters as $param_name => $param_value) {
            // Assuming parameters are mapped to specific cells in the template
            if (isset($param_value['Cell']) && isset($param_value['Value'])) {
                bwrg_apply_cell_format($sheet, $param_value['Cell'], $styles[$param_value['FormatID']] ?? null);
                bwrg_set_cell_value($sheet, $param_value['Cell'], $param_value['Value'], $styles[$param_value['FormatID']] ?? null);
            }
        }
    }
}

// Function to fetch report definitions, field mappings, and parameters from the database. This function is not currently used but can be implemented in the future to allow for dynamic report generation based on user input or other criteria.

function bwrg_get_reports()
{
    global $wpdb;
    global $bwrg_report_types_table;
    global $bwrg_report_definitions_table;
    global $bwrg_mappings_table;
    global $bwrg_parameters_table;
    global $bwrg_templates_table;

    // Import full set of report definitions.  Map to the report structure expected for the rest of the processing.

    $getreports = "SELECT * from {$bwrg_report_definitions_table} r JOIN {$bwrg_report_types_table} t ON r.ReportTypeId = t.ReportTypeId WHERE active = TRUE";

    // Need to add validation for empty return of reports as it will cause $reports to be undefined.
    $rows = $wpdb->get_results($getreports, ARRAY_A);

    foreach ($rows as $row) {
       $reports[$row['ReportName']]['label'] = $row['ReportName'];
       $reports[$row['ReportName']]['report_callback'] = $row['CallbackFunction'];
       $reports[$row['ReportName']]['query'] = $row['SQLQuery'];
       $reports[$row['ReportName']]['GroupingColumn'] = $row['GroupingColumn'];

       // Pick up field mappings for this report
       $getmappings = "SELECT * FROM {$bwrg_mappings_table} WHERE ReportID = " . $row['ReportID'];
       $mappings = $wpdb->get_results($getmappings, ARRAY_A);

       foreach ($mappings as $map) {
          $reports[$row['ReportName']]['field_mapping'][$map['FieldName']]['Column'] = $map['ColumnRef'];
          $reports[$row['ReportName']]['field_mapping'][$map['FieldName']]['Row'] = $map['RowRef'];
          $reports[$row['ReportName']]['field_mapping'][$map['FieldName']]['FormatID'] = $map['FormatID'];
        }

        // Pick up parameters for this report
        $getparameters = "SELECT * FROM {$bwrg_parameters_table} WHERE ReportID = " . $row['ReportID'];
        $parameters = $wpdb->get_results($getparameters, ARRAY_A);
   
        foreach ($parameters as $parameter) {
           $reports[$row['ReportName']]['parameters'][$parameter['ParameterName']]['Cell'] = $parameter['CellRef'];
           $reports[$row['ReportName']]['parameters'][$parameter['ParameterName']]['Value'] = $parameter['Value'];
           $reports[$row['ReportName']]['parameters'][$parameter['ParameterName']]['FormatID'] = $parameter['FormatID'];
        }
    }

    return $reports;
}

// Function to fetch all cell formats for using in mappings and parameters. 

function bwrg_get_styles()
{
    global $wpdb;
    global $bwrg_report_types_table;
    global $bwrg_report_definitions_table;
    global $bwrg_mappings_table;
    global $bwrg_parameters_table;
    global $bwrg_templates_table;
    global $bwrg_cell_formats_table;

   $styles = [];

    // Import full set of styles.  Map to the format_row structure keyed on format id 

    $getstyles= "SELECT * from {$bwrg_cell_formats_table}";

    // Need to add validation for empty return of reports as it will cause $reports to be undefined.
    $rows = $wpdb->get_results($getstyles, ARRAY_A);

    foreach ($rows as $row) {
       $styles[$row['FormatID']]['FormatName'] = $row['FormatName'];
       $styles[$row['FormatID']]['Description'] = $row['Description'];
       $styles[$row['FormatID']]['NumberFormatCode'] = $row['NumberFormatCode'];
       $styles[$row['FormatID']]['StyleJSON'] = $row['StyleJSON'];
    }

    return $styles;
}

// Apply a style to a cell or range of cells.  Called from report generation callbacks and from parameter application to template.  

function bwrg_apply_cell_format( \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, string $cell_range, ?array $format_row ) {
    if ( empty( $format_row ) ) {
        return;
    }

    // 1. Apply Number/Date Format if specified
    if ( ! empty( $format_row['NumberFormatCode'] ) ) {
        $sheet->getStyle( $cell_range )
              ->getNumberFormat()
              ->setFormatCode( $format_row['NumberFormatCode'] );
    }

    // 2. Apply PhpSpreadsheet styleArray if JSON is present
    if ( ! empty( $format_row['StyleJSON'] ) ) {
        $style_array = json_decode( $format_row['StyleJSON'], true );
        if ( is_array( $style_array ) && ! empty( $style_array ) ) {
            $sheet->getStyle( $cell_range )->applyFromArray( $style_array );
        }
    }
}

/**
 * Sets a cell's value, automatically converting date-like strings to Excel serial dates
 * when a date NumberFormatCode is applied or the string strictly matches a date pattern.
 */
function bwrg_set_cell_value( Worksheet $sheet, string $cell_ref, $value, ?array $format_row = null ) {
    if ( null === $value || '' === $value ) {
        $sheet->setCellValue( $cell_ref, '' );
        return;
    }

    $format_code    = $format_row['NumberFormatCode'] ?? '';
    $is_text_format = ( '@' === trim( $format_code ) );

    // 1. If explicitly formatted as Plain Text (@), force string so leading zeros aren't stripped
    if ( $is_text_format ) {
        $sheet->setCellValueExplicit( $cell_ref, (string) $value, DataType::TYPE_STRING );
        return;
    }

    // 2. Check if the assigned NumberFormatCode looks like a date/time format
    // (Strip quoted literals like "GBP" or escaped chars before checking for d, m, y, h, s)
    $cleaned_code   = preg_replace( '/"[^"]*"|\\\\./', '', $format_code );
    $is_date_format = ( '' !== $cleaned_code && preg_match( '/[dmyhs]/i', $cleaned_code ) );

    // 3. Attempt date conversion if it's a DateTime object OR a date-like string
    if ( $value instanceof \DateTimeInterface ) {
        $sheet->setCellValue( $cell_ref, ExcelDate::PHPToExcel( $value ) );
        return;
    }

    if ( is_string( $value ) ) {
        $trimmed = trim( $value );

        // Only parse strings if either a date format is assigned OR the string strictly matches YYYY-MM-DD / DD/MM/YYYY
        $looks_like_date = preg_match(
            '/^(\d{4}-\d{2}-\d{2}|\d{2}\/\d{2}\/\d{4})(\s+\d{2}:\d{2}(:\d{2})?)?$/',
            $trimmed
        );

        if ( $is_date_format || $looks_like_date ) {
            $dt = bwrg_parse_date_string( $trimmed );
            if ( null !== $dt ) {
                $sheet->setCellValue( $cell_ref, ExcelDate::PHPToExcel( $dt ) );
                return;
            }
        }
    }

    // 4. Default: Let PhpSpreadsheet handle numbers, booleans, and regular strings normally
    $sheet->setCellValue( $cell_ref, $value );
}

/**
 * Safely parses ISO (YYYY-MM-DD) and UK (DD/MM/YYYY) date/datetime strings
 * without US MM/DD ambiguity or false-positive text matches.
 */
function bwrg_parse_date_string( string $date_str ): ?\DateTimeImmutable {
    // Reject MySQL zero dates
    if ( str_starts_with( $date_str, '0000-00-00' ) ) {
        return null;
    }

    $formats = array(
        '!Y-m-d',
        '!Y-m-d H:i:s',
        '!Y-m-d H:i',
        '!d/m/Y',
        '!d/m/Y H:i:s',
        '!d/m/Y H:i',
    );

    foreach ( $formats as $fmt ) {
        $dt = \DateTimeImmutable::createFromFormat( $fmt, $date_str );
        $errors = \DateTimeImmutable::getLastErrors();

        // Ensure exact match with no rolled-over dates (e.g., rejecting 31/02/2026)
        if ( false !== $dt && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) ) {
            return $dt;
        }
    }

    return null;
}