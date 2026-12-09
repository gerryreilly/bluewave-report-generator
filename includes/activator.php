<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Mandatory Activation Routine:
 * 1. Create the 6 core tables via dbDelta()
 * 2. Seed the 4 mandatory report types (idempotent)
 * 3. Create the bwrg-reports directory
 * 4. Flag a transient to offer sample data import on next admin load
 */

function bwrg_activate_plugin() {
    global $wpdb;

    $bwrg_report_types_table = $wpdb->prefix.'bwrg_report_types';
    $bwrg_report_definitions_table = $wpdb->prefix.'bwrg_report_definitions';
    $bwrg_mappings_table = $wpdb->prefix.'bwrg_report_field_mappings';
    $bwrg_parameters_table = $wpdb->prefix.'bwrg_report_parameters';
    $bwrg_templates_table = $wpdb->prefix.'bwrg_report_template_type';
    $bwrg_cell_formats_table = $wpdb->prefix.'bwrg_cell_formats';

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    
    $charset_collate = $wpdb->get_charset_collate();

    $sql_types = "CREATE TABLE {$bwrg_report_types_table} (
        ReportTypeID int(11) NOT NULL AUTO_INCREMENT,
        ReportTypeName varchar(100) NOT NULL,
        Description text NULL,
        CallbackFunction varchar(100) NOT NULL,
        PRIMARY KEY  (ReportTypeID)
    ) {$charset_collate};";

    $sql_templates = "CREATE TABLE {$bwrg_templates_table} (
        TemplateTypeID int(11) NOT NULL AUTO_INCREMENT,
        PostID int(11) NOT NULL,
        DisplayName varchar(50) NOT NULL,
        Description varchar(100) NULL,
        PRIMARY KEY  (TemplateTypeID)
    ) {$charset_collate};";

    $sql_formats = "CREATE TABLE {$bwrg_cell_formats_table} (
        FormatID int(11) NOT NULL AUTO_INCREMENT,
        FormatName varchar(50) NOT NULL,
        Description varchar(100) NULL,
        NumberFormatCode varchar(100) NULL,
        StyleJSON text NULL,
        PRIMARY KEY  (FormatID)
    ) {$charset_collate};";

    $sql_definitions = "CREATE TABLE {$bwrg_report_definitions_table} (
        ReportID int(11) NOT NULL AUTO_INCREMENT,
        ReportName varchar(100) NOT NULL,
        ReportTypeID int(11) NOT NULL,
        TemplateTypeID int(11) NOT NULL,
        SQLQuery text NOT NULL,
        GroupingColumn varchar(64) NULL,
        Active tinyint(1) NOT NULL DEFAULT 1,
        PRIMARY KEY  (ReportID)
    ) {$charset_collate};";

    $sql_mappings = "CREATE TABLE {$bwrg_mappings_table} (
        MappingID int(11) NOT NULL AUTO_INCREMENT,
        ReportID int(11) NOT NULL,
        FieldName varchar(100) NOT NULL,
        ColumnRef varchar(10) NOT NULL,
        RowRef int(11) NOT NULL,
        FormatID int(11) NULL,
        PRIMARY KEY  (MappingID)
    ) {$charset_collate};";

    $sql_parameters = "CREATE TABLE {$bwrg_parameters_table} (
        ParameterID int(11) NOT NULL AUTO_INCREMENT,
        ReportID int(11) NOT NULL,
        ParameterName varchar(100) NOT NULL,
        CellRef varchar(10) NOT NULL,
        Value varchar(100) NOT NULL,
        FormatID int(11) NULL,
        PRIMARY KEY  (ParameterID)
    ) {$charset_collate};";

    dbDelta( $sql_types );
    dbDelta( $sql_templates );
    dbDelta( $sql_formats );
    dbDelta( $sql_definitions );
    dbDelta( $sql_mappings );
    dbDelta( $sql_parameters );

    // 2. Seed Mandatory Report Types (only if CallbackFunction doesn't already exist)
    $mandatory_types = bwrg_get_mandatory_report_types();
    foreach ( $mandatory_types as $rt ) {
        $exists = $wpdb->get_var( $wpdb->prepare(
            "SELECT ReportTypeID FROM {$bwrg_report_types_table} WHERE CallbackFunction = %s",
            $rt['CallbackFunction']
        ) );
        if ( ! $exists ) {
            $wpdb->insert( $bwrg_report_types_table, $rt, array( '%s', '%s', '%s' ) );
        }
    }

    // 3. Create reports directory + blank index.php for directory privacy
    $storage    = bwrg_get_reports_storage();
    $index_file = trailingslashit( $storage['dir'] ) . 'index.php';
    if ( ! file_exists( $index_file ) ) {
        file_put_contents( $index_file, "<?php\n// Silence is golden.\n" );
    }

    // 4. Trigger one-time onboarding notice offering sample data import
    if ( ! get_option( 'bwrg_sample_data_installed' ) ) {
        set_transient( 'bwrg_activation_prompt', 1, DAY_IN_SECONDS );
    }
}
/**
 * Optional Sample Data Importer:
 * Creates sample test table, copies .xlsx files to Media Library, and inserts sample formats & reports.
 * Tracks created IDs in 'bwrg_sample_manifest' so uninstall.php can cleanly remove only sample items if requested.
 */

function bwrg_install_sample_data( $plugin_root_dir ) {
    global $wpdb;

    $bwrg_report_types_table = $wpdb->prefix.'bwrg_report_types';
    $bwrg_report_definitions_table = $wpdb->prefix.'bwrg_report_definitions';
    $bwrg_mappings_table = $wpdb->prefix.'bwrg_report_field_mappings';
    $bwrg_parameters_table = $wpdb->prefix.'bwrg_report_parameters';
    $bwrg_templates_table = $wpdb->prefix.'bwrg_report_template_type';
    $bwrg_cell_formats_table = $wpdb->prefix.'bwrg_cell_formats';

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $config   = bwrg_get_sample_configuration();
    $manifest = get_option( 'bwrg_sample_manifest', array(
        'sample_table'   => '',
        'attachment_ids' => array(),
        'template_ids'   => array(),
        'format_ids'     => array(),
        'report_ids'     => array(),
    ) );

    // 1. Create & Populate Sample Data Table
    $sample_table    = $config['sample_table_name'];
    $charset_collate = $wpdb->get_charset_collate();

    $sql_sample = "CREATE TABLE {$sample_table} (
        ID int(11) NOT NULL AUTO_INCREMENT,
        MemberID int(11) NOT NULL,
        FullName varchar(50) NOT NULL,
        CurrentGrade varchar(10) NOT NULL,
        NewGrade varchar(10) NOT NULL,
        GradingDate date NOT NULL,
        Result varchar(20) DEFAULT NULL,
        PRIMARY KEY  (ID)
    ) {$charset_collate};";
    dbDelta( $sql_sample );
    $manifest['sample_table'] = $sample_table;

    $row_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sample_table}" );
    if ( 0 === $row_count ) {
        foreach ( $config['sample_rows'] as $s_row ) {
            $wpdb->insert( $sample_table, $s_row, array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' ) );
        }
    }

    // 2. Import Sample Cell Formats (mapped by FormatName => FormatID)
    $format_map = array();
    foreach ( $config['cell_formats'] as $fmt ) {
        $existing_id = $wpdb->get_var( $wpdb->prepare(
            "SELECT FormatID FROM {$bwrg_cell_formats_table} WHERE FormatName = %s",
            $fmt['FormatName']
        ) );
        if ( $existing_id ) {
            $format_map[ $fmt['FormatName'] ] = (int) $existing_id;
        } else {
            $wpdb->insert( $bwrg_cell_formats_table, $fmt, array( '%s', '%s', '%s', '%s' ) );
            $new_id                           = (int) $wpdb->insert_id;
            $format_map[ $fmt['FormatName'] ] = $new_id;
            $manifest['format_ids'][]         = $new_id;
        }
    }

    // 3. Copy Sample .xlsx Templates to Media Library & Insert into Templates Table
    $template_map = array();
    $sample_dir   = trailingslashit( $plugin_root_dir ) . 'sample-templates/';

    foreach ( $config['templates'] as $tpl ) {
        $existing_tpl_id = $wpdb->get_var( $wpdb->prepare(
            "SELECT TemplateTypeID FROM {$bwrg_templates_table} WHERE DisplayName = %s",
            $tpl['DisplayName']
        ) );
        if ( $existing_tpl_id ) {
            $template_map[ $tpl['DisplayName'] ] = (int) $existing_tpl_id;
            continue;
        }

        $source_path = $sample_dir . $tpl['FileName'];
        if ( ! file_exists( $source_path ) ) {
            continue;
        }

        // Copy to a temp file because media_handle_sideload() moves/deletes the source file
        $tmp_file = wp_tempnam( $tpl['FileName'] );
        copy( $source_path, $tmp_file );

        $file_array = array(
            'name'     => $tpl['FileName'],
            'tmp_name' => $tmp_file,
        );

        $attachment_id = media_handle_sideload( $file_array, 0, $tpl['DisplayName'] );
        if ( is_wp_error( $attachment_id ) ) {
            @unlink( $tmp_file );
            continue;
        }

        $manifest['attachment_ids'][] = (int) $attachment_id;

        $wpdb->insert(
            $bwrg_templates_table,
            array(
                'PostID'      => (int) $attachment_id,
                'DisplayName' => $tpl['DisplayName'],
                'Description' => $tpl['Description'],
            ),
            array( '%d', '%s', '%s' )
        );
        $new_tpl_id                          = (int) $wpdb->insert_id;
        $template_map[ $tpl['DisplayName'] ] = $new_tpl_id;
        $manifest['template_ids'][]          = $new_tpl_id;
    }

    // 4. Insert Sample Reports + Mappings + Parameters
    foreach ( $config['reports'] as $rep ) {
        $existing_rep_id = $wpdb->get_var( $wpdb->prepare(
            "SELECT ReportID FROM {$bwrg_report_definitions_table} WHERE ReportName = %s",
            $rep['ReportName']
        ) );
        if ( $existing_rep_id ) {
            continue;
        }

        $type_id = $wpdb->get_var( $wpdb->prepare(
            "SELECT ReportTypeID FROM {$bwrg_report_types_table} WHERE ReportTypeName = %s",
            $rep['ReportTypeName']
        ) );
        $tpl_id  = $template_map[ $rep['TemplateName'] ] ?? 0;

        if ( ! $type_id || ! $tpl_id ) {
            continue;
        }

        $wpdb->insert(
            $bwrg_report_definitions_table,
            array(
                'ReportName'     => $rep['ReportName'],
                'ReportTypeID'   => (int) $type_id,
                'TemplateTypeID' => (int) $tpl_id,
                'SQLQuery'       => $rep['SQLQuery'],
                'GroupingColumn' => $rep['GroupingColumn'],
                'Active'         => 1,
            ),
            array( '%s', '%d', '%d', '%s', '%s', '%d' )
        );
        $report_id              = (int) $wpdb->insert_id;
        $manifest['report_ids'][] = $report_id;

        foreach ( $rep['mappings'] as $map ) {
            $fmt_id = ! empty( $map['FormatName'] ) ? ( $format_map[ $map['FormatName'] ] ?? null ) : null;
            $wpdb->insert(
                $bwrg_mappings_table,
                array(
                    'ReportID'  => $report_id,
                    'FieldName' => $map['FieldName'],
                    'ColumnRef' => $map['ColumnRef'],
                    'RowRef'    => (int) $map['RowRef'],
                    'FormatID'  => $fmt_id,
                ),
                array( '%d', '%s', '%s', '%d', null === $fmt_id ? '%s' : '%d' )
            );
        }

        foreach ( $rep['parameters'] as $param ) {
            $fmt_id = ! empty( $param['FormatName'] ) ? ( $format_map[ $param['FormatName'] ] ?? null ) : null;
            $wpdb->insert(
                $bwrg_parameters_table,
                array(
                    'ReportID'      => $report_id,
                    'ParameterName' => $param['ParameterName'],
                    'CellRef'       => $param['CellRef'],
                    'Value'         => $param['Value'],
                    'FormatID'      => $fmt_id,
                ),
                array( '%d', '%s', '%s', '%s', null === $fmt_id ? '%s' : '%d' )
            );
        }
    }

    update_option( 'bwrg_sample_manifest', $manifest );
    update_option( 'bwrg_sample_data_installed', 1 );
    delete_transient( 'bwrg_activation_prompt' );
}
