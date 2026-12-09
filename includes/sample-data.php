<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Mandatory Report Types (seeded automatically on activation).
 */
function bwrg_get_mandatory_report_types() {
    return array(
        array(
            'ReportTypeName'   => 'Grouped Multiple Rows Per Sheet Full Template',
            'Description'      => 'Exports rows grouped by a column, with each group having its own worksheet using a specific pre-defined template.',
            'CallbackFunction' => 'bwrg_grouped_multiple_rows_per_sheet_full_template',
        ),
        array(
            'ReportTypeName'   => 'Grouped Single Row Per Sheet',
            'Description'      => 'Exports rows grouped by a column, with each group having its own worksheet using a common template.',
            'CallbackFunction' => 'bwrg_grouped_single_row_per_sheet',
        ),
        array(
            'ReportTypeName'   => 'Grouped Multiple Rows Per Sheet Common Template',
            'Description'      => 'Single sheet template, with each group generated on a separate sheet using a common template.',
            'CallbackFunction' => 'bwrg_grouped_multiple_rows_per_sheet_template',
        ),
        array(
            'ReportTypeName'   => 'Ungrouped Multiple Rows Per Sheet',
            'Description'      => 'Exports all rows into a single worksheet.',
            'CallbackFunction' => 'bwrg_ungrouped_multiple_rows_single_sheet',
        ),
    );
}

/**
 * Optional Sample Configuration (imported on user request).
 * Easily extend or modify these arrays as needed.  Long term this would be integrated with WP Data Access and loaded as a SQL file or similar.  For now this is a simple array structure that can be easily modified and extended.
 */
function bwrg_get_sample_configuration() {
    global $wpdb;

    return array(
        // 1. Sample Test Data Table & Rows
        // Anonymised sample data for testing and demonstration purposes.  

        'sample_table_name' => $wpdb->prefix . 'bwrg_sample_gradings',
        'sample_rows'       => array(
array( 'MemberID' => 1653, 'FullName' => 'Alice Smith', 'CurrentGrade' => '10th Kup', 'Result' => 'Pass', 'NewGrade' => '9th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1651, 'FullName' => 'Leo Harris', 'CurrentGrade' => '10th Kup', 'Result' => 'Pass', 'NewGrade' => '9th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1647, 'FullName' => 'Evie Hall', 'CurrentGrade' => '10th Kup', 'Result' => 'Double', 'NewGrade' => '8th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1622, 'FullName' => 'Oliver Jackson', 'CurrentGrade' => '10th Kup', 'Result' => 'Pass', 'NewGrade' => '9th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1545, 'FullName' => 'Noah Ward', 'CurrentGrade' => '10th Kup', 'Result' => 'Credit', 'NewGrade' => '9th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1443, 'FullName' => 'Lucas Turner', 'CurrentGrade' => '9th Kup', 'Result' => 'Pass', 'NewGrade' => '8th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1223, 'FullName' => 'Florence Thompson', 'CurrentGrade' => '9th Kup', 'Result' => 'Pass', 'NewGrade' => '8th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1403, 'FullName' => 'Samuel Scott', 'CurrentGrade' => '8th Kup', 'Result' => 'Pass', 'NewGrade' => '7th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1401, 'FullName' => 'Ivy Green', 'CurrentGrade' => '8th Kup', 'Result' => 'Double', 'NewGrade' => '6th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1400, 'FullName' => 'Max Hill', 'CurrentGrade' => '6th Kup', 'Result' => 'Pass', 'NewGrade' => '5th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1378, 'FullName' => 'Ella Taylor', 'CurrentGrade' => '6th Kup', 'Result' => 'Pass', 'NewGrade' => '5th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1377, 'FullName' => 'Sophie Wright', 'CurrentGrade' => '6th Kup', 'Result' => 'Probation', 'NewGrade' => '5th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1356, 'FullName' => 'Amelia Edwards', 'CurrentGrade' => '5th Kup', 'Result' => 'Pass', 'NewGrade' => '4th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1352, 'FullName' => 'Poppy Shah', 'CurrentGrade' => '5th Kup', 'Result' => 'Pass', 'NewGrade' => '4th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1350, 'FullName' => 'Alfie Moore', 'CurrentGrade' => '5th Kup', 'Result' => 'Pass', 'NewGrade' => '4th Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1299, 'FullName' => 'Jack Brown', 'CurrentGrade' => '4th Kup', 'Result' => 'Pass', 'NewGrade' => '3rd Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1280, 'FullName' => 'Theo Cooper', 'CurrentGrade' => '4th Kup', 'Result' => 'Pass', 'NewGrade' => '3rd Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1276, 'FullName' => 'Harry White', 'CurrentGrade' => '3rd Kup', 'Result' => 'Credit', 'NewGrade' => '2nd Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1255, 'FullName' => 'Ruby Davies', 'CurrentGrade' => '2nd Kup', 'Result' => 'Pass', 'NewGrade' => '1st Kup','GradingDate' => '2026-09-12'  ),
            array( 'MemberID' => 1253, 'FullName' => 'Freddie Walker', 'CurrentGrade' => '2nd Kup', 'Result' => 'Pass', 'NewGrade' => '1st Kup','GradingDate' => '2026-09-12'  ),
        ),

        // 2. Sample Cell Formats. Currency example not currently used in the sample reports but included for demonstration purposes. 
        'cell_formats' => array(
            array(
                'FormatName'       => 'UK Date',
                'Description'      => 'Formats dates as DD/MM/YYYY',
                'NumberFormatCode' => 'dd/mm/yyyy',
                'StyleJSON'        => null,
            ),
            array(
                'FormatName'       => 'GBP Currency',
                'Description'      => 'Formats numbers as £#,##0.00',
                'NumberFormatCode' => '£#,##0.00',
                'StyleJSON'        => null,
            ),
            array(
                'FormatName'       => 'Bold Header',
                'Description'      => 'Bold text for sheet titles and headings',
                'NumberFormatCode' => null,
                'StyleJSON'        => '{"font":{"bold":true}}',
            ),
        ),

        // 3. Sample Excel Templates (files located in plugin_dir/sample-templates/)
        'templates' => array(
            array(
                'DisplayName' => 'Grading Sheet Template',
                'Description' => 'Standard grading register template',
                'FileName'    => 'grading-template.xlsx',
            ),
            array(
                'DisplayName' => 'Blank Template',
                'Description' => 'Simple single-sheet blank template',
                'FileName'    => 'blank-template.xlsx',
            ),
            array(
                'DisplayName' => 'Individual Certificate Template',
                'Description' => 'One-record-per-sheet certificate layout',
                'FileName'    => 'certificate-template.xlsx',
            ),
        ),

        // 4. Sample Reports (referencing ReportTypeName, TemplateName, and FormatName).  These match the sample data and templates above, and demonstrate different report generation scenarios.
           'reports' => array(
            array(
                'ReportName'     => 'Sample Candidate List',
                'ReportTypeName' => 'Grouped Multiple Rows Per Sheet Full Template',
                'TemplateName'   => 'Grading Sheet Template',
                'SQLQuery'       => "SELECT CurrentGrade, FullName, GradingDate FROM {$wpdb->prefix}bwrg_sample_gradings WHERE GradingDate = '2026-09-12' AND CurrentGrade != '10th Kup' ORDER BY CurrentGrade, FullName",
                'GroupingColumn' => 'CurrentGrade',
                'mappings'       => array(
                    array( 'FieldName' => 'FullName',    'ColumnRef' => 'A', 'RowRef' => 16, 'FormatName' => '' ),
                ),
                'parameters'     => array(
                    array( 'ParameterName' => 'Grading Date', 'CellRef' => 'H3', 'Value' => '12/02/2026', 'FormatName' => 'UK Date' ),
                ),
            ),
            array(
                'ReportName'     => 'Grading Summary Report',
                'ReportTypeName' => 'Ungrouped Multiple Rows Per Sheet',
                'TemplateName'   => 'Blank Template',
                'SQLQuery'       => "SELECT CurrentGrade, FullName, GradingDate FROM {$wpdb->prefix}bwrg_sample_gradings ORDER BY CurrentGrade, FullName",
                'GroupingColumn' => NULL,
                'mappings'       => array(
                    array( 'FieldName' => 'FullName',     'ColumnRef' => 'A', 'RowRef' => 4, 'FormatName' => '' ),
                    array( 'FieldName' => 'CurrentGrade', 'ColumnRef' => 'B', 'RowRef' => 4, 'FormatName' => '' ),
                    array( 'FieldName' => 'GradingDate',  'ColumnRef' => 'C', 'RowRef' => 4, 'FormatName' => 'UK Date' ),

                ),
                'parameters'     => array(
                    array( 'ParameterName' => 'Header', 'CellRef' => 'A1', 'Value' => 'Grading Summary Report', 'FormatName' => 'Bold Header' ),
                ),
            ),
            array(
                'ReportName'     => 'Sample Grade Breakdown',
                'ReportTypeName' => 'Grouped Multiple Rows Per Sheet Common Template',
                'TemplateName'   => 'Blank Template',
                'SQLQuery'       => "SELECT CurrentGrade, FullName, GradingDate FROM {$wpdb->prefix}bwrg_sample_gradings ORDER BY CurrentGrade, FullName",
                'GroupingColumn' => 'CurrentGrade',
                'mappings'       => array(
                    array( 'FieldName' => 'FullName',    'ColumnRef' => 'A', 'RowRef' => 5, 'FormatName' => '' ),
                    array( 'FieldName' => 'GradingDate', 'ColumnRef' => 'B', 'RowRef' => 5, 'FormatName' => 'UK Date' ),
                ),
                'parameters'     => array(),
            ),
            array(
                'ReportName'     => 'Sample Individual Certificates',
                'ReportTypeName' => 'Grouped Single Row Per Sheet',
                'TemplateName'   => 'Individual Certificate Template',
                'SQLQuery'       => "SELECT NewGrade, CurrentGrade, Result, FullName, GradingDate, CONCAT(\"BW-\",MemberID,\"-\",NewGrade) As CertNo  FROM {$wpdb->prefix}bwrg_sample_gradings WHERE CurrentGrade != '10th Kup'",
                'GroupingColumn' => 'FullName',
                'mappings'       => array(
                    array( 'FieldName' => 'FullName',     'ColumnRef' => 'A', 'RowRef' => 15, 'FormatName' => 'Bold Header' ),
                    array( 'FieldName' => 'NewGrade', 'ColumnRef' => 'A', 'RowRef' => 17, 'FormatName' => '' ),
                    array( 'FieldName' => 'Result', 'ColumnRef' => 'A', 'RowRef' => 19, 'FormatName' => '' ),
                    array( 'FieldName' => 'GradingDate',  'ColumnRef' => 'G', 'RowRef' => 26, 'FormatName' => 'UK Date' ),
                    array( 'FieldName' => 'CertNo',  'ColumnRef' => 'F', 'RowRef' => 28, 'FormatName' => '' ),
                ),
                'parameters'     => array(),            
            ),
        ),
    );
}
