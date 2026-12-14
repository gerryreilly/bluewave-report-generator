<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// The admin pages have been largely AI generated and then manually edited to ensure that they are functional.  
// The code has been reviewed and tested to ensure that it meets the requirements of the plugin and provides a good basic user experience.
// Additional comments have not been added to the code as it is largely self explanatory and follows standard WordPress coding practices.  

add_action( 'admin_init', 'bwrg_handle_run_report_action' );
function bwrg_handle_run_report_action() {
    if ( ! isset( $_GET['page'], $_GET['action'], $_GET['id'] ) || 'run' !== $_GET['action'] ) {
        return;
    }

    $report_id = absint( $_GET['id'] );
    check_admin_referer( 'bwrg_run_report_' . $report_id );

    global $wpdb, $bwrg_report_definitions_table;
    $report_name = $wpdb->get_var( $wpdb->prepare(
        "SELECT ReportName FROM {$bwrg_report_definitions_table} WHERE ReportID = %d",
        $report_id
    ) );

    if ( $report_name && function_exists( 'bwrg_generate_report' ) ) {
        $download_url = bwrg_generate_report( $report_name );

        // Store result for 60 seconds for the current logged-in user
        set_transient(
            'bwrg_report_notice_' . get_current_user_id(),
            array(
                'report_name'  => $report_name,
                'download_url' => $download_url,
            ),
            60
        );

        $page_slug = sanitize_text_field( wp_unslash( $_GET['page'] ) );
        wp_safe_redirect( admin_url( 'admin.php?page=' . $page_slug ) );
        exit;
    }
}

// Define admin page functions using WP_LIST_TABLE for displaying reports, templates, and report types. This allows for a more structured and user-friendly interface for managing reports within the WordPress admin area.

if (!class_exists('WP_List_Table')) {
require_once(ABSPATH. 'wp-admin/includes/class-wp-list-table.php');
}

class Generate_Report_List_Table extends WP_List_Table {

    public function __construct() {
        parent::__construct( array(
            'singular' => 'report',
            'plural'   => 'reports',
            'ajax'     => false,
        ) );
    }

    public function get_columns() {
        return array(
            'cb'             => '<input type="checkbox" />',
            'ReportID'       => 'ID',
            'ReportName'     => 'Report Name',
            'ReportTypeName' => 'Report Type',
            'TemplateName'   => 'Template',
            'GroupingColumn' => 'Grouping Column',
        );
    }

    public function column_default( $item, $column_name ) {
        return isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : '';
    }

    public function column_cb( $item ) {
        return sprintf( '<input type="checkbox" name="bulk_delete[]" value="%s" />', esc_attr( $item['ReportID'] ) );
    }

    public function column_ReportName( $item ) {
        $page = isset( $_REQUEST['page'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ) : '';
        $id   = absint( $item['ReportID'] );

        $run_url = wp_nonce_url(
            add_query_arg( array( 'page' => $page, 'action' => 'run', 'id' => $id ), admin_url( 'admin.php' ) ),
            'bwrg_run_report_' . $id
        );
        $edit_url = add_query_arg(
            array( 'page' => $page, 'action' => 'edit', 'id' => $id ),
            admin_url( 'admin.php' )
        );
        $delete_url = wp_nonce_url(
            add_query_arg( array( 'page' => $page, 'action' => 'delete', 'id' => $id ), admin_url( 'admin.php' ) ),
            'bwrg_delete_report_' . $id
        );

        $duplicate_url = wp_nonce_url(
            add_query_arg( array( 'page'   => $page, 'action' => 'duplicate', 'id'     => $id,), admin_url( 'admin.php' )),
            'bwrg_duplicate_report_' . $id
        );

        $actions = array(
            'run'       => sprintf( '<a href="%s">Run Report</a>', esc_url( $run_url ) ),
            'edit'      => sprintf( '<a href="%s">Edit</a>', esc_url( $edit_url ) ),
            'duplicate' => sprintf( '<a href="%s">Duplicate</a>', esc_url( $duplicate_url ) ),
            'delete'    => sprintf(
                '<a href="%s" onclick="return confirm(\'Permanently delete this report and all of its mappings and parameters? This action cannot be undone.\');">Delete</a>',
                esc_url( $delete_url )
            ),
        );

        return sprintf( '<strong>%1$s</strong> %2$s', esc_html( $item['ReportName'] ), $this->row_actions( $actions ) );
    }

    public function get_bulk_actions() {
        return array(
            'bulk-delete' => 'Delete',
        );
    }

    public function process_bulk_action() {
        if ( 'bulk-delete' === $this->current_action() ) {
            check_admin_referer( 'bulk-' . $this->_args['plural'] );

            if ( ! empty( $_POST['bulk_delete'] ) && is_array( $_POST['bulk_delete'] ) ) {
                global $wpdb, $bwrg_report_definitions_table, $bwrg_mappings_table, $bwrg_parameters_table;
                $ids = array_filter( array_map( 'absint', $_POST['bulk_delete'] ) );

                if ( ! empty( $ids ) ) {
                    $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

                    $wpdb->query( $wpdb->prepare( "DELETE FROM {$bwrg_mappings_table} WHERE ReportID IN ($placeholders)", $ids ) );
                    $wpdb->query( $wpdb->prepare( "DELETE FROM {$bwrg_parameters_table} WHERE ReportID IN ($placeholders)", $ids ) );
                    $wpdb->query( $wpdb->prepare( "DELETE FROM {$bwrg_report_definitions_table} WHERE ReportID IN ($placeholders)", $ids ) );

                    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( count( $ids ) ) . ' report(s) permanently deleted.</p></div>';
                }
            }
        }
    }

    public function prepare_items() {
        global $wpdb;
        global $bwrg_report_types_table;
        global $bwrg_report_definitions_table;
        global $bwrg_mappings_table;
        global $bwrg_parameters_table;
        global $bwrg_templates_table;

        $this->process_bulk_action();
        $this->_column_headers = array( $this->get_columns(), array(), array() );

        $query = "SELECT 
                d.ReportID, 
                d.ReportName, 
                d.GroupingColumn,
                rt.ReportTypeName,
                tt.DisplayName AS TemplateName
            FROM {$bwrg_report_definitions_table} d
            LEFT JOIN {$bwrg_report_types_table} rt ON d.ReportTypeID = rt.ReportTypeID
            LEFT JOIN {$bwrg_templates_table} tt ON d.TemplateTypeID = tt.TemplateTypeID
            WHERE d.Active = 1
        ";
        $rows = $wpdb->get_results( $query, ARRAY_A );

        $per_page     = 10;
        $current_page = $this->get_pagenum();
        $total_items  = count( $rows );

        // Slice the full result set down to the 10 rows for the current page
        $this->items = array_slice( $rows, ( $current_page - 1 ) * $per_page, $per_page );

        $this->set_pagination_args( array(
            'total_items' => $total_items,
            'per_page'    => $per_page,
        ) );
    }
}

function bwrg_render_manage_reports_page() {
    global $wpdb;
    global $bwrg_report_types_table;
    global $bwrg_report_definitions_table;
    global $bwrg_mappings_table;
    global $bwrg_parameters_table;
    global $bwrg_templates_table;
    global $bwrg_cell_formats_table;

     if ( ! current_user_can( 'manage_options' ) ) {
        wp_die(
            esc_html__( 'You do not have sufficient permissions to access this page.', 'bluewave-report-generator' ),
            esc_html__( 'Unauthorized', 'bluewave-report-generator' ),
            array( 'response' => 403 )
        );
    }

    $page_slug = isset( $_REQUEST['page'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ) : '';
    $action    = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
    $id        = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

    // Display dismissible notice after running a report
    $transient_key = 'bwrg_report_notice_' . get_current_user_id();
    $notice_data   = get_transient( $transient_key );
    if ( false !== $notice_data ) {
        delete_transient( $transient_key );

        if ( ! empty( $notice_data['download_url'] ) ) {
            printf(
                '<div class="notice notice-success is-dismissible"><p><strong>%s</strong> generated successfully. <a href="%s" class="button button-small" style="margin-left: 8px;" download>Download File</a></p></div>',
                esc_html( $notice_data['report_name'] ),
                esc_url( $notice_data['download_url'] )
            );
        } else {
            printf(
                '<div class="notice notice-error is-dismissible"><p>Failed to generate report <strong>%s</strong>.</p></div>',
                esc_html( $notice_data['report_name'] )
            );
        }
    }

    // 1a. Handle Hard Delete (Report Definition + Child Mappings & Parameters)
    if ( 'delete' === $action && $id > 0 ) {
        check_admin_referer( 'bwrg_delete_report_' . $id );

        $wpdb->delete( $bwrg_mappings_table, array( 'ReportID' => $id ), array( '%d' ) );
        $wpdb->delete( $bwrg_parameters_table, array( 'ReportID' => $id ), array( '%d' ) );
        $wpdb->delete( $bwrg_report_definitions_table, array( 'ReportID' => $id ), array( '%d' ) );

        echo '<div class="notice notice-success is-dismissible"><p>Report permanently deleted.</p></div>';
        $action = '';
    }


    // 1b. Handle Duplicate Report Action
    if ( 'duplicate' === $action && $id > 0 ) {
        check_admin_referer( 'bwrg_duplicate_report_' . $id );

        $source_report = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$bwrg_report_definitions_table} WHERE ReportID = %d", $id ),
            ARRAY_A
        );

        if ( $source_report ) {
            // Ensure copied ReportName stays within VARCHAR(100)
            $new_name = mb_substr( $source_report['ReportName'], 0, 93 ) . ' (Copy)';

            $wpdb->insert(
                $bwrg_report_definitions_table,
                array(
                    'ReportName'     => $new_name,
                    'ReportTypeID'   => (int) $source_report['ReportTypeID'],
                    'TemplateTypeID' => (int) $source_report['TemplateTypeID'],
                    'SQLQuery'       => $source_report['SQLQuery'],
                    'GroupingColumn' => $source_report['GroupingColumn'],
                    'Active'         => 1,
                ),
                array( '%s', '%d', '%d', '%s', '%s', '%d' )
            );

            $new_report_id = (int) $wpdb->insert_id;

            if ( $new_report_id > 0 ) {
                // 1. Copy Field Mappings
                $source_mappings = $wpdb->get_results(
                    $wpdb->prepare( "SELECT * FROM {$bwrg_mappings_table} WHERE ReportID = %d ORDER BY MappingID ASC", $id ),
                    ARRAY_A
                );
                foreach ( $source_mappings as $map ) {
                    $fmt_id = ! empty( $map['FormatID'] ) ? (int) $map['FormatID'] : null;
                    $wpdb->insert(
                        $bwrg_mappings_table,
                        array(
                            'ReportID'  => $new_report_id,
                            'FieldName' => $map['FieldName'],
                            'ColumnRef' => $map['ColumnRef'],
                            'RowRef'    => (int) $map['RowRef'],
                            'FormatID'  => $fmt_id,
                        ),
                        array( '%d', '%s', '%s', '%d', null === $fmt_id ? '%s' : '%d' )
                    );
                }

                // 2. Copy Static Parameters
                $source_params = $wpdb->get_results(
                    $wpdb->prepare( "SELECT * FROM {$bwrg_parameters_table} WHERE ReportID = %d ORDER BY ParameterID ASC", $id ),
                    ARRAY_A
                );
                foreach ( $source_params as $param ) {
                    $fmt_id = ! empty( $param['FormatID'] ) ? (int) $param['FormatID'] : null;
                    $wpdb->insert(
                        $bwrg_parameters_table,
                        array(
                            'ReportID'      => $new_report_id,
                            'ParameterName' => $param['ParameterName'],
                            'CellRef'       => $param['CellRef'],
                            'Value'         => $param['Value'],
                            'FormatID'      => $fmt_id,
                        ),
                        array( '%d', '%s', '%s', '%s', null === $fmt_id ? '%s' : '%d' )
                    );
                }

                // Switch straight into Edit view for the newly duplicated report
                $id     = $new_report_id;
                $action = 'edit';
                echo '<div class="notice notice-success is-dismissible"><p>Report duplicated. You are now editing the new copy.</p></div>';
            } else {
                echo '<div class="notice notice-error is-dismissible"><p>Failed to duplicate report.</p></div>';
                $action = '';
            }
        } else {
            echo '<div class="notice notice-error is-dismissible"><p>Source report not found.</p></div>';
            $action = '';
        }
    }

    $validation_errors = array();
    $submitted_data    = null;

    // 2. Handle Save (Validate + Persist Report Definition, Field Mappings, Parameters)
    if ( isset( $_POST['bwrg_save_report'] ) && check_admin_referer( 'bwrg_save_report_nonce' ) ) {
        $edit_id         = isset( $_POST['ReportID'] ) ? absint( $_POST['ReportID'] ) : 0;
        $report_name     = sanitize_text_field( wp_unslash( $_POST['ReportName'] ) );
        $report_type_id  = absint( $_POST['ReportTypeID'] );
        $template_id     = absint( $_POST['TemplateTypeID'] );
        $sql_query       = trim( wp_unslash( $_POST['SQLQuery'] ) );
        $grouping_column = sanitize_text_field( wp_unslash( $_POST['GroupingColumn'] ) );

        // Collect submitted mappings and parameters for validation & form repopulation
        $raw_mappings   = ( ! empty( $_POST['mappings'] ) && is_array( $_POST['mappings'] ) ) ? wp_unslash( $_POST['mappings'] ) : array();
        $raw_parameters = ( ! empty( $_POST['parameters'] ) && is_array( $_POST['parameters'] ) ) ? wp_unslash( $_POST['parameters'] ) : array();

        // A. Basic SQL Safety Checks
        $clean_sql = rtrim( $sql_query, "; \t\n\r\0\x0B" );
        if ( ! preg_match( '/^\s*SELECT\b/i', $clean_sql ) ) {
            $validation_errors[] = 'SQL Query must begin with a SELECT statement.';
        } elseif ( strpos( $clean_sql, ';' ) !== false ) {
            $validation_errors[] = 'Multiple SQL statements (semicolons) are not allowed.';
        } elseif ( preg_match( '/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|CREATE|REPLACE|GRANT|REVOKE)\b/i', $clean_sql ) ) {
            $validation_errors[] = 'SQL Query contains restricted write or schema keywords.';
        }

        // B. Dry-Run Query to Extract Returned Column Names
        $returned_columns = array();
        if ( empty( $validation_errors ) ) {
            $wpdb->suppress_errors( true );
            $wpdb->get_results( "SELECT * FROM ({$clean_sql}) AS bw_validation_subquery LIMIT 1", ARRAY_A );
            $db_error = $wpdb->last_error;

            if ( ! empty( $db_error ) ) {
                $validation_errors[] = 'SQL Syntax / Execution Error: ' . $db_error;
            } else {
                // get_col_info('name') gets column metadata even if 0 rows matched the WHERE clause
                $returned_columns = $wpdb->get_col_info( 'name' );
                if ( empty( $returned_columns ) || ! is_array( $returned_columns ) ) {
                    $validation_errors[] = 'Could not detect any columns returned by the SQL Query.';
                }
            }
            $wpdb->suppress_errors( false );
        }

        // C. Validate GroupingColumn & Field Mappings against Returned Columns
        if ( empty( $validation_errors ) && ! empty( $returned_columns ) ) {
            if ( '' !== $grouping_column && ! in_array( $grouping_column, $returned_columns, true ) ) {
                $validation_errors[] = sprintf(
                    'Grouping Column "%s" was not found in the SQL query output. Available columns: %s',
                    $grouping_column,
                    implode( ', ', $returned_columns )
                );
            }

            foreach ( $raw_mappings as $idx => $map ) {
                $field_name = sanitize_text_field( $map['FieldName'] ?? '' );
                $col_ref    = strtoupper( sanitize_text_field( $map['ColumnRef'] ?? '' ) );

                if ( '' !== $field_name && ! in_array( $field_name, $returned_columns, true ) ) {
                    $validation_errors[] = sprintf(
                        'Field Mapping #%d ("%s") does not match any column returned by the SQL query. Available columns: %s',
                        $idx + 1,
                        $field_name,
                        implode( ', ', $returned_columns )
                    );
                }

                if ( '' !== $col_ref && ! preg_match( '/^[A-Z]{1,3}$/', $col_ref ) ) {
                    $validation_errors[] = sprintf(
                        'Field Mapping #%d has an invalid Excel Column Ref "%s" (expected letters like A, B, AA).',
                        $idx + 1,
                        $col_ref
                    );
                }
            }
        }

        // D. Validate Static Parameter Cell References (e.g. A1, H12)
        foreach ( $raw_parameters as $idx => $param ) {
            $cell_ref = strtoupper( sanitize_text_field( $param['CellRef'] ?? '' ) );
            if ( '' !== $cell_ref && ! preg_match( '/^[A-Z]{1,3}[1-9][0-9]*$/', $cell_ref ) ) {
                $validation_errors[] = sprintf(
                    'Parameter #%d has an invalid Excel Cell Ref "%s" (expected format like H12).',
                    $idx + 1,
                    $cell_ref
                );
            }
        }

        // E. Save if Valid, Otherwise Keep User on Form with Error Notices
        if ( empty( $validation_errors ) ) {
            $data = array(
                'ReportName'     => $report_name,
                'ReportTypeID'   => $report_type_id,
                'TemplateTypeID' => $template_id,
                'SQLQuery'       => $clean_sql,
                'GroupingColumn' => '' !== $grouping_column ? $grouping_column : null,
                'Active'         => 1,
            );
            $formats = array( '%s', '%d', '%d', '%s', '%s', '%d' );

            if ( $edit_id > 0 ) {
                $wpdb->update( "{$bwrg_report_definitions_table}", $data, array( 'ReportID' => $edit_id ), $formats, array( '%d' ) );
                $report_id = $edit_id;
            } else {
                $wpdb->insert( "{$bwrg_report_definitions_table}", $data, $formats );
                $report_id = $wpdb->insert_id;
            }

            // Sync Field Mappings
            $wpdb->delete( "{$bwrg_mappings_table}", array( 'ReportID' => $report_id ), array( '%d' ) );
            foreach ( $raw_mappings as $map ) {
                $field_name = sanitize_text_field( $map['FieldName'] ?? '' );
                $col_ref    = strtoupper( sanitize_text_field( $map['ColumnRef'] ?? '' ) );
                $row_ref    = absint( $map['RowRef'] ?? 0 );
                $format_id = ! empty( $map['FormatID'] ) ? absint( $map['FormatID'] ) : null;

                if ( '' !== $field_name && '' !== $col_ref ) {
                    $wpdb->insert($bwrg_mappings_table,
                    array(
                        'ReportID'  => $report_id,
                        'FieldName' => $field_name,
                        'ColumnRef' => $col_ref,
                        'RowRef'    => $row_ref,
                        'FormatID'  => $format_id,
                    ),
                    array( '%d', '%s', '%s', '%d', null === $format_id ? '%s' : '%d' )
                    );
                }
            }

            // Sync Static Parameters
            $wpdb->delete( "{$bwrg_parameters_table}", array( 'ReportID' => $report_id ), array( '%d' ) );
            foreach ( $raw_parameters as $param ) {
                $param_name = sanitize_text_field( $param['ParameterName'] ?? '' );
                $cell_ref   = strtoupper( sanitize_text_field( $param['CellRef'] ?? '' ) );
                $val        = sanitize_text_field( $param['Value'] ?? '' );
                $format_id = ! empty( $param['FormatID'] ) ? absint( $param['FormatID'] ) : null;

                if ( '' !== $param_name && '' !== $cell_ref ) {
                    $wpdb->insert($bwrg_parameters_table,
                    array(
                        'ReportID'      => $report_id,
                        'ParameterName' => $param_name,
                        'CellRef'       => $cell_ref,
                        'Value'         => $val,
                        'FormatID'      => $format_id,
                    ),
                    array( '%d', '%s', '%s', '%s', null === $format_id ? '%s' : '%d' )
                    );
                }
                
            }

            echo '<div class="notice notice-success"><p>Report validated and saved successfully.</p></div>';
            $action = '';
        } else {
            echo '<div class="notice notice-error"><p><strong>Please fix the following errors before saving:</strong></p><ul style="list-style: disc; margin-left: 20px;">';
            foreach ( $validation_errors as $err ) {
                echo '<li>' . esc_html( $err ) . '</li>';
            }
            echo '</ul></div>';

            // Keep user in the Add/Edit form and preserve their submitted inputs
            $action         = $edit_id > 0 ? 'edit' : 'add';
            $submitted_data = array(
                'report' => array(
                    'ReportID'       => $edit_id,
                    'ReportName'     => $report_name,
                    'ReportTypeID'   => $report_type_id,
                    'TemplateTypeID' => $template_id,
                    'SQLQuery'       => $sql_query,
                    'GroupingColumn' => $grouping_column,
                ),
                'mappings'   => array_values( $raw_mappings ),
                'parameters' => array_values( $raw_parameters ),
            );
        }
    }

    // 3. Render Add / Edit Form View
    if ( 'add' === $action || 'edit' === $action ) {
        if ( null !== $submitted_data ) {
            // Repopulate form with unsaved user input after a validation error
            $report     = $submitted_data['report'];
            $mappings   = $submitted_data['mappings'];
            $parameters = $submitted_data['parameters'];
        } else {
            $report = array(
                'ReportID'       => 0,
                'ReportName'     => '',
                'ReportTypeID'   => 0,
                'TemplateTypeID' => 0,
                'SQLQuery'       => '',
                'GroupingColumn' => '',
            );
            $mappings   = array();
            $parameters = array();

            if ( 'edit' === $action && $id > 0 ) {
                $fetched = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$bwrg_report_definitions_table} WHERE ReportID = %d", $id ), ARRAY_A );
                if ( $fetched ) {
                $report     = $fetched;
                $mappings   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$bwrg_mappings_table} WHERE ReportID = %d ORDER BY MappingID ASC", $id ), ARRAY_A );
                $parameters = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$bwrg_parameters_table} WHERE ReportID = %d ORDER BY ParameterID ASC", $id ), ARRAY_A );
                }
            }
        }

        $report_types = $wpdb->get_results( "SELECT ReportTypeID, ReportTypeName FROM {$bwrg_report_types_table} ORDER BY ReportTypeName ASC", ARRAY_A );
        $templates    = $wpdb->get_results( "SELECT TemplateTypeID, DisplayName FROM {$bwrg_templates_table} ORDER BY DisplayName ASC", ARRAY_A );
        $formats_list = $wpdb->get_results( "SELECT FormatID, FormatName FROM {$bwrg_cell_formats_table} ORDER BY FormatName ASC", ARRAY_A );
        ?>
        <div class="wrap">
            <h1><?php echo 'edit' === $action ? 'Edit Report' : 'Add New Report'; ?></h1>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=' . $page_slug ) ); ?>">
                <?php wp_nonce_field( 'bwrg_save_report_nonce' ); ?>
                <input type="hidden" name="ReportID" value="<?php echo esc_attr( $report['ReportID'] ); ?>" />

                <h2>1. Report Definition</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="ReportName">Report Name</label></th>
                        <td><input type="text" name="ReportName" id="ReportName" maxlength="100" class="regular-text" required value="<?php echo esc_attr( $report['ReportName'] ); ?>" /></td>
                    </tr>
                    <tr>
                        <th><label for="ReportTypeID">Report Type</label></th>
                        <td>
                            <select name="ReportTypeID" id="ReportTypeID" required>
                                <option value="">-- Select Report Type --</option>
                                <?php foreach ( $report_types as $rt ) : ?>
                                    <option value="<?php echo esc_attr( $rt['ReportTypeID'] ); ?>" <?php selected( $report['ReportTypeID'], $rt['ReportTypeID'] ); ?>>
                                        <?php echo esc_html( $rt['ReportTypeName'] ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="TemplateTypeID">Excel Template</label></th>
                        <td>
                            <select name="TemplateTypeID" id="TemplateTypeID" required>
                                <option value="">-- Select Template --</option>
                                <?php foreach ( $templates as $tpl ) : ?>
                                    <option value="<?php echo esc_attr( $tpl['TemplateTypeID'] ); ?>" <?php selected( $report['TemplateTypeID'], $tpl['TemplateTypeID'] ); ?>>
                                        <?php echo esc_html( $tpl['DisplayName'] ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="SQLQuery">SQL Query (SELECT only)</label></th>
                        <td>
                            <textarea name="SQLQuery" id="SQLQuery" rows="5" class="large-text code" required><?php echo esc_textarea( $report['SQLQuery'] ); ?></textarea>
                            <p class="description">Must return columns matching your Field Mappings and Grouping Column below.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="GroupingColumn">Grouping Column (Optional)</label></th>
                        <td><input type="text" name="GroupingColumn" id="GroupingColumn" maxlength="64" class="regular-text" value="<?php echo esc_attr( $report['GroupingColumn'] ); ?>" /></td>
                    </tr>
                </table>
                <hr>
                <h2>2. Dynamic Field Mappings</h2>
                <p class="description">Map columns from your SQL query to Excel columns and starting rows.</p>
                <table class="widefat striped" id="bw-mappings-table" style="max-width: 960px; margin-bottom: 10px;">
                    <thead>
                        <tr>
                            <th>SQL Field Name</th>
                            <th>Excel Column Ref (e.g. A, B)</th>
                            <th>Start Row Ref (e.g. 5)</th>
                            <th>Cell Format</th>
                            <th style="width: 80px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $mappings as $idx => $m ) : ?>
                            <tr>
                                <td><input type="text" name="mappings[<?php echo $idx; ?>][FieldName]" value="<?php echo esc_attr( $m['FieldName'] ); ?>" class="regular-text" required /></td>
                                <td><input type="text" name="mappings[<?php echo $idx; ?>][ColumnRef]" value="<?php echo esc_attr( $m['ColumnRef'] ); ?>" maxlength="10" style="width: 100px;" required /></td>
                                <td><input type="number" name="mappings[<?php echo $idx; ?>][RowRef]" value="<?php echo esc_attr( $m['RowRef'] ); ?>" min="1" style="width: 100px;" required /></td>
                                <td>
                                    <select name="mappings[<?php echo $idx; ?>][FormatID]">
                                        <option value="">-- Template Default --</option>
                                        <?php foreach ( $formats_list as $fmt ) : ?>
                                            <option value="<?php echo esc_attr( $fmt['FormatID'] ); ?>" <?php selected( $m['FormatID'] ?? '', $fmt['FormatID'] ); ?>>
                                                <?php echo esc_html( $fmt['FormatName'] ); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><button type="button" class="button bw-remove-row">Remove</button></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <button type="button" class="button" id="bw-add-mapping">+ Add Field Mapping</button>

                <hr style="margin-top: 25px;">
                <h2>3. Static Report Parameters</h2>
                <p class="description">Fixed values (such as sheet titles or dates) placed at exact cell references.</p>
                <table class="widefat striped" id="bw-params-table" style="max-width: 960px; margin-bottom: 10px;">
                    <thead>
                        <tr>
                            <th>Parameter Name</th>
                            <th>Cell Ref (e.g. H12)</th>
                            <th>Value</th>
                            <th>Cell Format</th>
                            <th style="width: 80px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $parameters as $idx => $p ) : ?>
                            <tr>
                                <td><input type="text" name="parameters[<?php echo $idx; ?>][ParameterName]" value="<?php echo esc_attr( $p['ParameterName'] ); ?>" class="regular-text" required /></td>
                                <td><input type="text" name="parameters[<?php echo $idx; ?>][CellRef]" value="<?php echo esc_attr( $p['CellRef'] ); ?>" maxlength="10" style="width: 100px;" required /></td>
                                <td><input type="text" name="parameters[<?php echo $idx; ?>][Value]" value="<?php echo esc_attr( $p['Value'] ); ?>" class="regular-text" required /></td>
                                <td>
                                    <select name="parameters[<?php echo $idx; ?>][FormatID]">
                                        <option value="">-- Template Default --</option>
                                        <?php foreach ( $formats_list as $fmt ) : ?>
                                            <option value="<?php echo esc_attr( $fmt['FormatID'] ); ?>" <?php selected( $p['FormatID'] ?? '', $fmt['FormatID'] ); ?>>
                                                <?php echo esc_html( $fmt['FormatName'] ); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><button type="button" class="button bw-remove-row">Remove</button></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>                
                <button type="button" class="button" id="bw-add-param">+ Add Parameter</button>

                <p class="submit" style="margin-top: 25px;">
                    <?php submit_button( 'Save Report', 'primary', 'bwrg_save_report', false ); ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $page_slug ) ); ?>" class="button">Cancel</a>
                </p>
            </form>
        </div>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            let mapIndex = <?php echo count( $mappings ); ?>;
            let paramIndex = <?php echo count( $parameters ); ?>;
            const availableFormats = <?php echo wp_json_encode( $formats_list ); ?> || [];

            function buildFormatSelect(nameAttr) {
                const select = document.createElement('select');
                select.name = nameAttr;

                const defaultOpt = document.createElement('option');
                defaultOpt.value = '';
                defaultOpt.textContent = '-- Template Default --';
                select.appendChild(defaultOpt);

                availableFormats.forEach(function(fmt) {
                    const opt = document.createElement('option');
                    opt.value = fmt.FormatID;
                    opt.textContent = fmt.FormatName;
                    select.appendChild(opt);
                });

                return select;
            }

            document.getElementById('bw-add-mapping').addEventListener('click', function() {
                const tbody = document.querySelector('#bw-mappings-table tbody');
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td><input type="text" name="mappings[${mapIndex}][FieldName]" class="regular-text" required /></td>
                    <td><input type="text" name="mappings[${mapIndex}][ColumnRef]" maxlength="10" style="width: 100px;" required /></td>
                    <td><input type="number" name="mappings[${mapIndex}][RowRef]" min="1" value="1" style="width: 100px;" required /></td>
                    <td class="bw-format-cell"></td>
                    <td><button type="button" class="button bw-remove-row">Remove</button></td>
                `;
                row.querySelector('.bw-format-cell').appendChild(
                    buildFormatSelect(`mappings[${mapIndex}][FormatID]`)
                );
                tbody.appendChild(row);
                mapIndex++;
            });

            document.getElementById('bw-add-param').addEventListener('click', function() {
                const tbody = document.querySelector('#bw-params-table tbody');
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td><input type="text" name="parameters[${paramIndex}][ParameterName]" class="regular-text" required /></td>
                    <td><input type="text" name="parameters[${paramIndex}][CellRef]" maxlength="10" style="width: 100px;" required /></td>
                    <td><input type="text" name="parameters[${paramIndex}][Value]" class="regular-text" required /></td>
                    <td class="bw-format-cell"></td>
                    <td><button type="button" class="button bw-remove-row">Remove</button></td>
                `;
                row.querySelector('.bw-format-cell').appendChild(
                    buildFormatSelect(`parameters[${paramIndex}][FormatID]`)
                );
                tbody.appendChild(row);
                paramIndex++;
            });

            document.addEventListener('click', function(e) {
                if (e.target && e.target.classList.contains('bw-remove-row')) {
                    e.target.closest('tr').remove();
                }
            });
        });
        </script>
        <?php
        return;
    }

    // 4. Default View: Render Active Reports Table
    $table = new Generate_Report_List_Table();
    $table->prepare_items();
    $add_url = add_query_arg( array( 'page' => $page_slug, 'action' => 'add' ), admin_url( 'admin.php' ) );
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline">Reports</h1>
        <a href="<?php echo esc_url( $add_url ); ?>" class="page-title-action">Add New</a>
        <hr class="wp-header-end">

        <form method="post">
            <?php $table->display(); ?>
        </form>
    </div>
    <?php
}