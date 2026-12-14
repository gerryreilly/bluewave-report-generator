<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// The admin pages have been largely AI generated and then manually edited to ensure that they are functional.  
// The code has been reviewed and tested to ensure that it meets the requirements of the plugin and provides a good basic user experience.
// Additional comments have not been added to the code as it is largely self explanatory and follows standard WordPress coding practices.  

// Helper function to get the storage directory for reports.  This is in the uploads directory and will be created if it does not exist.

function bwrg_get_reports_storage() {
    $upload_dir = wp_upload_dir();
    $dir        = trailingslashit( $upload_dir['basedir'] ) . 'bwrg-reports';
    $url        = trailingslashit( $upload_dir['baseurl'] ) . 'bwrg-reports';

    if ( ! file_exists( $dir ) ) {
        wp_mkdir_p( $dir );
    }

    return array(
        'dir' => $dir,
        'url' => $url,
    );
}

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class BWRG_Generated_Reports_List_Table extends WP_List_Table {

    public function __construct() {
        parent::__construct( array(
            'singular' => 'generated_report',
            'plural'   => 'generated_reports',
            'ajax'     => false,
        ) );
    }

    public function get_columns() {
        return array(
            'cb'        => '<input type="checkbox" />',
            'filename'  => 'File Name',
            'generated' => 'Date Generated',
            'filesize'  => 'File Size',
        );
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
                $storage = bwrg_get_reports_storage();
                $deleted = 0;

                foreach ( wp_unslash( $_POST['bulk_delete'] ) as $raw_file ) {
                    $safe_name = basename( sanitize_file_name( $raw_file ) );
                    $full_path = trailingslashit( $storage['dir'] ) . $safe_name;

                    if ( '' !== $safe_name && is_file( $full_path ) && wp_delete_file( $full_path ) ) {
                        $deleted++;
                    }
                }

                if ( $deleted > 0 ) {
                    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $deleted ) . ' report file(s) deleted.</p></div>';
                }
            }
        }
    }

    public function column_cb( $item ) {
        return sprintf(
            '<input type="checkbox" name="bulk_delete[]" value="%s" />',
            esc_attr( $item['filename'] )
        );
    }

    public function column_default( $item, $column_name ) {
        return isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : '';
    }

    public function column_filename( $item ) {
        $page      = isset( $_REQUEST['page'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ) : '';
        $file_name = $item['filename'];

        $delete_url = wp_nonce_url(
            add_query_arg(
                array(
                    'page'   => $page,
                    'action' => 'delete',
                    'file'   => rawurlencode( $file_name ),
                ),
                admin_url( 'admin.php' )
            ),
            'bwrg_delete_file_' . $file_name
        );

        $actions = array(
            'download' => sprintf(
                '<a href="%s" download>Download</a>',
                esc_url( $item['url'] )
            ),
            'delete'   => sprintf(
                '<a href="%s" onclick="return confirm(\'Permanently delete %s?\');">Delete</a>',
                esc_url( $delete_url ),
                esc_js( $file_name )
            ),
        );

        return sprintf(
            '<strong><a href="%1$s" download>%2$s</a></strong> %3$s',
            esc_url( $item['url'] ),
            esc_html( $file_name ),
            $this->row_actions( $actions )
        );
    }

    public function prepare_items() {
        $this->process_bulk_action();
        $this->_column_headers = array( $this->get_columns(), array(), array() );

        $storage = bwrg_get_reports_storage();
        $files   = glob( trailingslashit( $storage['dir'] ) . '*.{xlsx,xls}', GLOB_BRACE );
        $rows    = array();

        if ( is_array( $files ) ) {
            foreach ( $files as $path ) {
                if ( ! is_file( $path ) ) {
                    continue;
                }
                $basename  = basename( $path );
                $timestamp = filemtime( $path );

                $rows[] = array(
                    'filename'  => $basename,
                    'timestamp' => $timestamp,
                    'generated' => wp_date( 'd/m/Y H:i:s', $timestamp ),
                    'filesize'  => size_format( filesize( $path ), 1 ),
                    'url'       => trailingslashit( $storage['url'] ) . rawurlencode( $basename ),
                );
            }
        }

        // Sort newest generated reports first
        usort( $rows, function ( $a, $b ) {
            return $b['timestamp'] <=> $a['timestamp'];
        } );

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

function bwrg_render_generated_reports_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die(
            esc_html__( 'You do not have sufficient permissions to access this page.', 'bluewave-report-generator' ),
            esc_html__( 'Unauthorized', 'bluewave-report-generator' ),
            array( 'response' => 403 )
        );
    }

    $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
    $file   = isset( $_GET['file'] ) ? basename( sanitize_file_name( wp_unslash( $_GET['file'] ) ) ) : '';

    // Handle Single File Delete
    if ( 'delete' === $action && '' !== $file ) {
        check_admin_referer( 'bwrg_delete_file_' . $file );

        $storage   = bwrg_get_reports_storage();
        $full_path = trailingslashit( $storage['dir'] ) . $file;

        if ( is_file( $full_path ) ) {
            wp_delete_file( $full_path );
            echo '<div class="notice notice-success is-dismissible"><p>Report file <strong>' . esc_html( $file ) . '</strong> deleted.</p></div>';
        } else {
            echo '<div class="notice notice-error is-dismissible"><p>File not found.</p></div>';
        }
    }

    $table = new BWRG_Generated_Reports_List_Table();
    $table->prepare_items();
    ?>
    <style>
        .wp-list-table .column-generated { width: 180px; }
        .wp-list-table .column-filesize { width: 110px; }
    </style>
    <div class="wrap">
        <h1 class="wp-heading-inline">Generated Reports</h1>
        <hr class="wp-header-end">

        <form method="post">
            <?php $table->display(); ?>
        </form>
    </div>
    <?php
}