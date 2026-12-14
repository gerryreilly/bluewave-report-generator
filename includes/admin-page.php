<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;

// Define a basic Admin Page to allow users to select a report and generate it.  This page will be accessible from the WordPress admin menu.  This is
// for a simple use case where the user wants to run a report without any modification or overrides.  The report will be generated and a download link will be provided.

function bwrg_report_management_page()
{
    global $reports;   

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die(
            esc_html__( 'You do not have sufficient permissions to access this page.', 'bluewave-report-generator' ),
            esc_html__( 'Unauthorized', 'bluewave-report-generator' ),
            array( 'response' => 403 )
        );
    }
    
    $reports = bwrg_get_reports();

    ?>

    <div class="wrap">
        <h1>Run Report</h1>

        <h3>Select a Report</h3>
        <form method="post">
            <?php wp_nonce_field('bwrg_generate'); ?>

        <select name="report_name">

        <?php foreach ($reports as $key => $report) : ?>

        <option value="<?php echo esc_attr($key); ?>">
            <?php echo esc_html($report['label']); ?>
        </option>

        <?php endforeach; ?>

        </select>

        <br><br>

        <input type="submit"
             name="bwrg_export"
            class="button button-primary"
            value="Generate Excel File">
        </form>
    </div>
    <?php

    if (
       isset($_POST['bwrg_export']) &&
       check_admin_referer('bwrg_generate')
    ) {

    $report_name = sanitize_text_field($_POST['report_name']);

    $file_url = bwrg_generate_report($report_name);
    
    printf(
                '<div class="notice notice-success is-dismissible"><p><strong>%s</strong> generated successfully. <a href="%s" class="button button-small" style="margin-left: 8px;" download>Download File</a></p></div>',
                esc_html( $report_name ),
                esc_url( $file_url )
        );
    }
}