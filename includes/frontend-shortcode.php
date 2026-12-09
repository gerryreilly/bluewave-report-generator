<?php

// Provide limited front end access to reports via a shortcode.  Configuration will be controlled
// in the back end, but shortcode allows for reports to be generated with optional parameter overrides.
//
// Shortcode: [bwrg_report id="1" show_params="true" params="Param1,Param2" label="Generate Report" capability="read"]
//

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_shortcode( 'bwrg_report', 'bwrg_render_frontend_report_shortcode' );
function bwrg_render_frontend_report_shortcode( $atts ) {
    global $wpdb, $bwrg_report_definitions_table, $bwrg_parameters_table;

    $atts = shortcode_atts(
        array(
            'id'          => 0,
            'show_params' => 'false',
            'params'      => '',
            'label'       => '',
            'capability'  => 'read', // Default: requires logged-in user; use 'public' for guests
        ),
        $atts,
        'bwrg_report'
    );

    $report_id = absint( $atts['id'] );
    if ( $report_id <= 0 ) {
        return '<p class="bwrg-error">Report shortcode error: missing or invalid report ID.</p>';
    }

    // 1. Access Control Check
    $required_cap = sanitize_text_field( $atts['capability'] );
    if ( 'public' !== strtolower( $required_cap ) && ! current_user_can( $required_cap ) ) {
        return '<p class="bwrg-notice">You do not have permission to generate this report.</p>';
    }

    // 2. Fetch Active Report Definition
    $report = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT ReportID, ReportName FROM {$bwrg_report_definitions_table} WHERE ReportID = %d AND Active = 1",
            $report_id
        ),
        ARRAY_A
    );

    if ( ! $report ) {
        return '<p class="bwrg-error">Report not found or inactive.</p>';
    }

    // 3. Determine Which Parameters (if any) Should Render as Editable Inputs
    $editable_params = array();
    $show_all        = filter_var( $atts['show_params'], FILTER_VALIDATE_BOOLEAN );
    $specific_list   = array_filter( array_map( 'trim', explode( ',', $atts['params'] ) ) );

    if ( $show_all || ! empty( $specific_list ) ) {
        $all_params = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ParameterID, ParameterName, Value FROM {$bwrg_parameters_table} WHERE ReportID = %d ORDER BY ParameterID ASC",
                $report_id
            ),
            ARRAY_A
        );

        foreach ( $all_params as $p ) {
            if ( $show_all || in_array( $p['ParameterName'], $specific_list, true ) ) {
                $editable_params[] = $p;
            }
        }
    }

    $button_label = '' !== trim( $atts['label'] ) ? $atts['label'] : 'Generate ' . $report['ReportName'];
    $current_url  = set_url_scheme( 'http://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'] );

    // 4. Check for Redirect Notice (after report generation)
    $notice_html         = '';
    $submitted_overrides = array();
    $transient_id        = isset( $_GET['bwrg_notice'] ) ? sanitize_key( $_GET['bwrg_notice'] ) : '';

    if ( '' !== $transient_id ) {
        $notice_data = get_transient( 'bwrg_fe_notice_' . $transient_id );
        if ( false !== $notice_data && (int) ( $notice_data['report_id'] ?? 0 ) === $report_id ) {
            delete_transient( 'bwrg_fe_notice_' . $transient_id );
            $submitted_overrides = $notice_data['overrides'] ?? array();

            if ( ! empty( $notice_data['download_url'] ) ) {
                $notice_html = sprintf(
                    '<div class="bwrg-alert bwrg-alert-success" style="padding:10px 14px; margin-bottom:12px; border-left:4px solid #008a20; background:#f0f9f1;">
                        <strong>%1$s</strong> is ready. <a href="%2$s" download style="font-weight:600; margin-left:6px;">Download Excel File</a>
                    </div>',
                    esc_html( $report['ReportName'] ),
                    esc_url( $notice_data['download_url'] )
                );
            } else {
                $notice_html = '<div class="bwrg-alert bwrg-alert-error" style="padding:10px 14px; margin-bottom:12px; border-left:4px solid #d63638; background:#fcf0f1;">Failed to generate report. Please contact an administrator.</div>';
            }
        }
    }

    // 5. Render Front-End Form
    ob_start();
    ?>
    <div class="bwrg-report-widget" style="margin: 1em 0;">
        <?php echo $notice_html; ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bwrg-report-form">
            <input type="hidden" name="action" value="bwrg_run_frontend_report" />
            <input type="hidden" name="report_id" value="<?php echo esc_attr( $report_id ); ?>" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_url( $current_url ); ?>" />
            <input type="hidden" name="required_cap" value="<?php echo esc_attr( $required_cap ); ?>" />
            <?php wp_nonce_field( 'bwrg_fe_run_' . $report_id, 'bwrg_fe_nonce' ); ?>

            <?php if ( ! empty( $editable_params ) ) : ?>
                <div class="bwrg-param-fields" style="margin-bottom: 12px;">
                    <?php foreach ( $editable_params as $ep ) :
                        $field_id  = 'bwrg_param_' . $report_id . '_' . absint( $ep['ParameterID'] );
                        $p_name    = $ep['ParameterName'];
                        $input_val = $submitted_overrides[ $p_name ] ?? $ep['Value'];
                    ?>
                        <p style="margin-bottom: 8px;">
                            <label for="<?php echo esc_attr( $field_id ); ?>" style="display:block; font-weight:600; margin-bottom:3px;">
                            <?php echo esc_html( $p_name ); ?>
                        </label>
                        <input
                            type="text"
                            id="<?php echo esc_attr( $field_id ); ?>"
                            name="bwrg_params[<?php echo esc_attr( $p_name ); ?>]"
                            value="<?php echo esc_attr( $input_val ); ?>"
                            style="max-width: 350px; width: 100%; padding: 6px 8px;"
                            />
                        </p>
                    <?php endforeach; ?>

                </div>
            <?php endif; ?>

            <button type="submit" class="bwrg-submit-btn button wp-element-button">
                <?php echo esc_html( $button_label ); ?>
            </button>
        </form>
    </div>
    <?php
    return ob_get_clean();
}

/*
 * Handle Front-End Form Submission via admin-post.php (Logged-in & Public)
 */

add_action( 'admin_post_bwrg_run_frontend_report', 'bwrg_handle_frontend_report_submission' );
add_action( 'admin_post_nopriv_bwrg_run_frontend_report', 'bwrg_handle_frontend_report_submission' );

function bwrg_handle_frontend_report_submission() {
    $report_id = isset( $_POST['report_id'] ) ? absint( $_POST['report_id'] ) : 0;

    if ( $report_id <= 0 || ! isset( $_POST['bwrg_fe_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bwrg_fe_nonce'] ) ), 'bwrg_fe_run_' . $report_id ) ) {
        wp_die( 'Security check failed. Please refresh the page and try again.', 'Invalid Request', array( 'response' => 403 ) );
    }

    $required_cap = isset( $_POST['required_cap'] ) ? sanitize_text_field( wp_unslash( $_POST['required_cap'] ) ) : 'read';
    if ( 'public' !== strtolower( $required_cap ) && ! current_user_can( $required_cap ) ) {
        wp_die( 'You do not have permission to run this report.', 'Unauthorized', array( 'response' => 403 ) );
    }

    global $wpdb, $bwrg_report_definitions_table;
    $report_name = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT ReportName FROM {$bwrg_report_definitions_table} WHERE ReportID = %d AND Active = 1",
            $report_id
        )
    );

    if ( ! $report_name ) {
        wp_die( 'Report not found or inactive.', 'Not Found', array( 'response' => 404 ) );
    }

    // Sanitize submitted parameter overrides (keyed by ParameterName)
    $overrides = array();
    if ( ! empty( $_POST['bwrg_params'] ) && is_array( $_POST['bwrg_params'] ) ) {
        foreach ( wp_unslash( $_POST['bwrg_params'] ) as $param_name => $param_val ) {
            $clean_key               = sanitize_text_field( $param_name );
            $clean_val               = sanitize_text_field( $param_val );
            $overrides[ $clean_key ] = $clean_val;
        }
    }

    // Run report with parameter overrides
    $download_url = '';
    if ( function_exists( 'bwrg_generate_report' ) ) {
        $download_url = bwrg_generate_report( $report_name, $overrides );
    }

    // Store one-time notice token and redirect back to the front-end page.  Ensure all parameters remain at the same values as submitted,
    //  so that the user sees the same form state after the redirect.
    
    $token = wp_generate_password( 12, false );

    set_transient(
        'bwrg_fe_notice_' . $token,
        array(
            'report_id'    => $report_id,
            'download_url' => $download_url,
            'overrides'    => $overrides,
        ),
        60
    );

    $redirect_url = ! empty( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : home_url();
    $redirect_url = remove_query_arg( 'bwrg_notice', $redirect_url );
    $redirect_url = add_query_arg( 'bwrg_notice', $token, $redirect_url );

    wp_safe_redirect( $redirect_url );
    exit;
}