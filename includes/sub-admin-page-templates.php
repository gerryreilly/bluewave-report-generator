<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// The admin pages have been largely AI generated and then manually edited to ensure that they are functional.  
// The code has been reviewed and tested to ensure that it meets the requirements of the plugin and provides a good basic user experience.
// Additional comments have not been added to the code as it is largely self explanatory and follows standard WordPress coding practices.  

if (!class_exists('WP_List_Table')) {
require_once(ABSPATH. 'wp-admin/includes/class-wp-list-table.php');
}

class Generate_Template_List_Table extends WP_List_Table {

// Class methods will be defined here

    public function __construct() {
        parent::__construct( array(
            'singular' => 'template',
            'plural'   => 'templates',
            'ajax'     => false,
        ) );
    }

    public function column_default( $item, $column_name ) {
        return isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : '';
    }

    public function column_cb( $item ) {
        return sprintf(
            '<input type="checkbox" name="bulk_delete[]" value="%s" />',
            esc_attr( $item['TemplateTypeID'] )
        );
    }

    public function column_DisplayName( $item ) {
       $page = isset( $_REQUEST['page'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ) : '';
       $id   = absint( $item['TemplateTypeID'] );

       $edit_url = add_query_arg(
         array( 'page' => $page, 'action' => 'edit', 'id' => $id ),
         admin_url( 'admin.php' )
       );
       $delete_url = wp_nonce_url(
          add_query_arg( array( 'page' => $page, 'action' => 'delete', 'id' => $id ), admin_url( 'admin.php' ) ),
          'bwrg_delete_template_' . $id
       );

       $actions = array(
          'edit'   => sprintf( '<a href="%s">Edit</a>', esc_url( $edit_url ) ),
          'delete' => sprintf(
            '<a href="%s" onclick="return confirm(\'Delete this template?\');">Delete</a>',
            esc_url( $delete_url )
           ),
        );

       return sprintf(
          '<strong>%1$s</strong> %2$s',
           esc_html( $item['DisplayName'] ),
           $this->row_actions( $actions )
       );
    }

    public function column_PostID( $item ) {
       $post_id = absint( $item['PostID'] );
       $title   = get_the_title( $post_id );
       return $title ? sprintf( '%s (ID: %d)', esc_html( $title ), $post_id ) : esc_html( $post_id );
    }

    // Define table columns
    public function get_columns() {
        return array(
            'cb'             => '<input type="checkbox" />',
            'TemplateTypeID' => 'Template Type ID',
            'DisplayName'    => 'Display Name',
            'PostID'         => 'Post ID',
            'Description'    => 'Description',
        );
    }

    public function get_bulk_actions() {
        return array(
            'bulk-delete' => 'Delete',
        );
    }

    public function process_bulk_action() {
        global $bwrg_report_types_table;
        global $bwrg_report_definitions_table;
        global $bwrg_mappings_table;
        global $bwrg_parameters_table;
        global $bwrg_templates_table;

        if ( 'bulk-delete' === $this->current_action() ) {
            check_admin_referer( 'bulk-' . $this->_args['plural'] );

            if ( ! empty( $_POST['bulk_delete'] ) && is_array( $_POST['bulk_delete'] ) ) {
                global $wpdb;
                $ids = array_map( 'absint', $_POST['bulk_delete'] );
                $ids = array_filter( $ids );

                if ( ! empty( $ids ) ) {
                    $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
                    $wpdb->query(
                        $wpdb->prepare(
                            "DELETE FROM {$bwrg_templates_table} WHERE TemplateTypeID IN ($placeholders)",
                            $ids
                        )
                    );

                    echo '<div class="notice notice-success"><p>' . esc_html( count( $ids ) ) . ' template(s) deleted.</p></div>';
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
        $columns  = $this->get_columns();
        $hidden   = array();
        $sortable = array();
        $this->_column_headers = array( $columns, $hidden, $sortable );

        $query = "SELECT * FROM {$bwrg_templates_table}";
        $rows  = $wpdb->get_results( $query, ARRAY_A );

        $this->items = $rows;
        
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

function bwrg_render_manage_templates_page() {
    global $wpdb;
    global $bwrg_report_types_table;
    global $bwrg_report_definitions_table;
    global $bwrg_mappings_table;
    global $bwrg_parameters_table;
    global $bwrg_templates_table;

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die(
            esc_html__( 'You do not have sufficient permissions to access this page.', 'bluewave-report-generator' ),
            esc_html__( 'Unauthorized', 'bluewave-report-generator' ),
            array( 'response' => 403 )
        );
    }

    $table_name = "{$bwrg_templates_table}";
    $page_slug  = isset( $_REQUEST['page'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ) : '';
    $action     = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
    $id         = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

    // 1. Handle Form Save (Add or Edit)
    if ( isset( $_POST['bwrg_save_template'] ) && check_admin_referer( 'bwrg_save_template_nonce' ) ) {
        $edit_id      = isset( $_POST['TemplateTypeID'] ) ? absint( $_POST['TemplateTypeID'] ) : 0;
        $display_name = sanitize_text_field( wp_unslash( $_POST['DisplayName'] ) );
        $post_id      = absint( $_POST['PostID'] );
        $description  = sanitize_text_field( wp_unslash( $_POST['Description'] ) );

        $data   = array(
            'DisplayName' => $display_name,
            'PostID'      => $post_id,
            'Description' => $description,
        );
        $format = array( '%s', '%d', '%s' );

        if ( $edit_id > 0 ) {
            $wpdb->update( $table_name, $data, array( 'TemplateTypeID' => $edit_id ), $format, array( '%d' ) );
            echo '<div class="notice notice-success"><p>Template updated.</p></div>';
        } else {
            $wpdb->insert( $table_name, $data, $format );
            echo '<div class="notice notice-success"><p>Template added.</p></div>';
        }
        $action = '';
    }

    // 2. Handle Delete Action
    if ( 'delete' === $action && $id > 0 ) {
        check_admin_referer( 'bwrg_delete_template_' . $id );
        $wpdb->delete( $table_name, array( 'TemplateTypeID' => $id ), array( '%d' ) );
        echo '<div class="notice notice-success"><p>Template deleted.</p></div>';
        $action = '';
    }

    // 3. Render Add / Edit Form View
    if ( 'add' === $action || 'edit' === $action ) {
        $row = array(
            'TemplateTypeID' => 0,
            'DisplayName'    => '',
            'PostID'         => 0,
            'Description'    => '',
        );

        if ( 'edit' === $action && $id > 0 ) {
            $fetched = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_name} WHERE TemplateTypeID = %d", $id ), ARRAY_A );
            if ( $fetched ) {
                $row = $fetched;
            }
        }

        $templates = get_posts( array(
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => -1,
            'post_mime_type' => array(
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ),
        ) );
        ?>
        <div class="wrap">
            <h1><?php echo 'edit' === $action ? 'Edit Template' : 'Add New Template'; ?></h1>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=' . $page_slug ) ); ?>">
                <?php wp_nonce_field( 'bwrg_save_template_nonce' ); ?>
                <input type="hidden" name="TemplateTypeID" value="<?php echo esc_attr( $row['TemplateTypeID'] ); ?>" />

                <table class="form-table">
                    <tr>
                        <th><label for="DisplayName">Display Name</label></th>
                        <td><input type="text" name="DisplayName" id="DisplayName" maxlength="50" class="regular-text" required value="<?php echo esc_attr( $row['DisplayName'] ); ?>" /></td>
                    </tr>
                    <tr>
                        <th><label for="PostID">Excel Template File</label></th>
                        <td>
                            <select name="PostID" id="PostID" required>
                                <option value="">-- Select Media Library File --</option>
                                <?php foreach ( $templates as $file ) : ?>
                                    <option value="<?php echo esc_attr( $file->ID ); ?>" <?php selected( $row['PostID'], $file->ID ); ?>>
                                        <?php echo esc_html( $file->post_title . ' (ID: ' . $file->ID . ')' ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="Description">Description</label></th>
                        <td><input type="text" name="Description" id="Description" maxlength="100" class="large-text" value="<?php echo esc_attr( $row['Description'] ); ?>" /></td>
                    </tr>
                </table>

                <?php submit_button( 'Save Template', 'primary', 'bwrg_save_template' ); ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $page_slug ) ); ?>" class="button">Cancel</a>
            </form>
        </div>
        <?php
        return;
    }

    // 4. Default View: Render List Table with "Add New" Button
    $table = new Generate_Template_List_Table();
    $table->prepare_items();
    $add_url = add_query_arg( array( 'page' => $page_slug, 'action' => 'add' ), admin_url( 'admin.php' ) );
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline">Template List Table</h1>
        <a href="<?php echo esc_url( $add_url ); ?>" class="page-title-action">Add New</a>
        <hr class="wp-header-end">

        <form method="post">
            <?php $table->display(); ?>
        </form>
    </div>
    <?php
}
