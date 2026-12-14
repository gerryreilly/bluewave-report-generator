<?php

// The admin pages have been largely AI generated and then manually edited to ensure that they are functional.  
// The code has been reviewed and tested to ensure that it meets the requirements of the plugin and provides a good basic user experience.
// Additional comments have not been added to the code as it is largely self explanatory and follows standard WordPress coding practices.  

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Show a one-time dismissible notice after plugin activation offering sample data setup.
 */

add_action( 'admin_notices', 'bwrg_activation_admin_notice' );
function bwrg_activation_admin_notice() {
    if ( ! get_transient( 'bwrg_activation_prompt' ) || ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $settings_url = admin_url( 'admin.php?page=bwrg-manage-settings' );
    $dismiss_nonce = wp_create_nonce( 'bwrg_dismiss_activation_notice' );
    ?>
    <div id="bwrg-activation-notice" class="notice notice-info is-dismissible">
        <p>
            <strong>Report Generator Activated!</strong> Core database tables and report types are ready.
            Would you like to import the sample data table, Excel templates, and example reports?
            <a href="<?php echo esc_url( $settings_url ); ?>" class="button button-primary" style="margin-left: 10px;">Configure &amp; Import Samples</a>
        </p>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const notice = document.getElementById('bwrg-activation-notice');
        if (!notice) return;

        // WordPress core triggers 'wp-dismiss-notice' (via jQuery) when the X button is clicked
        if (window.jQuery) {
            window.jQuery(notice).on('click', '.notice-dismiss', function() {
                const data = new URLSearchParams({
                    action: 'bwrg_dismiss_activation_notice',
                    nonce: '<?php echo esc_js( $dismiss_nonce ); ?>'
                });
                fetch(ajaxurl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: data
                });
            });
        }
    });
    </script>
    <?php
}

/**
 * AJAX handler to permanently dismiss the activation notice.  This is triggered when the user clicks the "X" button on the notice, and avoids
 * a poor user experience where the notice reappears on every page load until the user visits the Settings page.
 */

add_action( 'wp_ajax_bwrg_dismiss_activation_notice', 'bwrg_ajax_dismiss_activation_notice' );
function bwrg_ajax_dismiss_activation_notice() {
    check_ajax_referer( 'bwrg_dismiss_activation_notice', 'nonce' );

    if ( current_user_can( 'manage_options' ) ) {
        delete_transient( 'bwrg_activation_prompt' );
    }

    wp_send_json_success();
}

/**
 * Render the Settings & Maintenance Admin Page.
 */
function bwrg_render_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    // Dismiss the activation prompt once the user visits the Settings page
    delete_transient( 'bwrg_activation_prompt' );

    // 1. Handle Sample Data Import Button
    if ( isset( $_POST['bwrg_import_samples'] ) && check_admin_referer( 'bwrg_import_samples_nonce' ) ) {
        // Adjust plugin root path if settings-page.php lives inside /includes/
        $plugin_root = dirname( __DIR__ );
        bwrg_install_sample_data( $plugin_root );
        echo '<div class="notice notice-success is-dismissible"><p>Sample data table, templates, formats, and 4 sample reports imported successfully.</p></div>';
    }

    // 2. Handle Uninstall Preferences Save
    if ( isset( $_POST['bwrg_save_uninstall_prefs'] ) && check_admin_referer( 'bwrg_save_uninstall_nonce' ) ) {
        $prefs = array(
            'delete_samples'       => ! empty( $_POST['delete_samples'] ) ? 1 : 0,
            'delete_saved_reports' => ! empty( $_POST['delete_saved_reports'] ) ? 1 : 0,
            'drop_tables'          => ! empty( $_POST['drop_tables'] ) ? 1 : 0,
        );
        update_option( 'bwrg_uninstall_options', $prefs );
        echo '<div class="notice notice-success is-dismissible"><p>Uninstall preferences saved.</p></div>';
    }

    $samples_installed = (bool) get_option( 'bwrg_sample_data_installed', false );
    $prefs             = get_option( 'bwrg_uninstall_options', array(
        'delete_samples'       => 1,
        'delete_saved_reports' => 0,
        'drop_tables'          => 0,
    ) );
    ?>
    <div class="wrap">
        <h1>Report Generator Settings</h1>

        <h2>1. Sample Configuration &amp; Test Data</h2>
        <p>
            Optionally populate a sample grading table, upload the 3 sample Excel templates to your Media Library,
            and create 4 pre-configured reports with cell formats and mappings.
        </p>
        <form method="post">
            <?php wp_nonce_field( 'bwrg_import_samples_nonce' ); ?>
            <p>
                <?php
                $btn_label = $samples_installed ? 'Re-run Sample Data Import' : 'Import Sample Data & Templates';
                submit_button( $btn_label, 'secondary', 'bwrg_import_samples', false );
                ?>
                <?php if ( $samples_installed ) : ?>
                    <span style="margin-left: 10px; color: #008a20;">&#10003; Sample configuration has been installed.</span>
                <?php endif; ?>
            </p>
        </form>

        <hr style="margin: 25px 0;">

        <h2>2. Plugin Uninstallation Behaviour</h2>
        <p class="description">
            Choose what should be removed if you delete this plugin from the WordPress <strong>Plugins</strong> screen.
            Unchecked items will be retained in your database and filesystem.
        </p>
        <form method="post">
            <?php wp_nonce_field( 'bwrg_save_uninstall_nonce' ); ?>
            <table class="form-table">
                <tr>
                    <th scope="row">Sample Configuration</th>
                    <td>
                        <label>
                            <input type="checkbox" name="delete_samples" value="1" <?php checked( ! empty( $prefs['delete_samples'] ) ); ?> />
                            Drop sample data table and remove imported sample reports, formats, and Media Library templates
                        </label>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Generated Report Files</th>
                    <td>
                        <label>
                            <input type="checkbox" name="delete_saved_reports" value="1" <?php checked( ! empty( $prefs['delete_saved_reports'] ) ); ?> />
                            Delete all generated Excel files and remove the <code>uploads/bwrg-reports</code> folder
                        </label>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Core Database Tables</th>
                    <td>
                        <label>
                            <input type="checkbox" name="drop_tables" value="1" <?php checked( ! empty( $prefs['drop_tables'] ) ); ?> />
                            Drop all 6 plugin database tables (removes all custom reports, templates, mappings, and formats)
                        </label>
                    </td>
                </tr>
            </table>
            <?php submit_button( 'Save Uninstall Preferences', 'primary', 'bwrg_save_uninstall_prefs' ); ?>
        </form>
    </div>
    <?php
}