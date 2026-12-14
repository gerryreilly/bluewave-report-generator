<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// The admin pages have been largely AI generated and then manually edited to ensure that they are functional.  
// The code has been reviewed and tested to ensure that it meets the requirements of the plugin and provides a good basic user experience.
// Additional comments have not been added to the code as it is largely self explanatory and follows standard WordPress coding practices.  

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class BWRG_Cell_Format_List_Table extends WP_List_Table {

    public function __construct() {
        parent::__construct( array(
            'singular' => 'format',
            'plural'   => 'formats',
            'ajax'     => false,
        ) );
    }

    public function get_columns() {
        return array(
            'cb'               => '<input type="checkbox" />',
            'FormatID'         => 'ID',
            'FormatName'       => 'Format Name',
            'NumberFormatCode' => 'Number Format',
            'StylePreview'     => 'Style Overrides',
            'Description'      => 'Description',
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
                global $wpdb, $bwrg_cell_formats_table;
                $ids = array_filter( array_map( 'absint', $_POST['bulk_delete'] ) );

                if ( ! empty( $ids ) ) {
                    $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
                    $wpdb->query(
                        $wpdb->prepare(
                            "DELETE FROM {$bwrg_cell_formats_table} WHERE FormatID IN ($placeholders)",
                            $ids
                        )
                    );
                    echo '<div class="notice notice-success"><p>' . esc_html( count( $ids ) ) . ' format(s) deleted.</p></div>';
                }
            }
        }
    }

    public function column_cb( $item ) {
        return sprintf( '<input type="checkbox" name="bulk_delete[]" value="%s" />', esc_attr( $item['FormatID'] ) );
    }

    public function column_default( $item, $column_name ) {
        return isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : '';
    }

    public function column_FormatName( $item ) {
        $page = isset( $_REQUEST['page'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ) : '';
        $id   = absint( $item['FormatID'] );

        $edit_url = add_query_arg(
            array( 'page' => $page, 'action' => 'edit', 'id' => $id ),
            admin_url( 'admin.php' )
        );
        $delete_url = wp_nonce_url(
            add_query_arg( array( 'page' => $page, 'action' => 'delete', 'id' => $id ), admin_url( 'admin.php' ) ),
            'bwrg_delete_format_' . $id
        );

        $actions = array(
            'edit'   => sprintf( '<a href="%s">Edit</a>', esc_url( $edit_url ) ),
            'delete' => sprintf(
                '<a href="%s" onclick="return confirm(\'Delete this cell format? Any mappings using it will revert to template defaults.\');">Delete</a>',
                esc_url( $delete_url )
            ),
        );

        return sprintf( '<strong>%1$s</strong> %2$s', esc_html( $item['FormatName'] ), $this->row_actions( $actions ) );
    }

    public function column_StylePreview( $item ) {
        if ( empty( $item['StyleJSON'] ) ) {
            return '<em>None</em>';
        }
        $decoded = json_decode( $item['StyleJSON'], true );
        if ( ! is_array( $decoded ) ) {
            return '<code>Invalid JSON</code>';
        }
        $summary = array();
        if ( ! empty( $decoded['font']['bold'] ) ) {
            $summary[] = 'Bold';
        }
        if ( ! empty( $decoded['font']['italic'] ) ) {
            $summary[] = 'Italic';
        }
        if ( ! empty( $decoded['alignment']['horizontal'] ) ) {
            $summary[] = 'Align: ' . ucfirst( $decoded['alignment']['horizontal'] );
        }
        if ( ! empty( $decoded['alignment']['wrapText'] ) ) {
            $summary[] = 'Wrap';
        }
        return ! empty( $summary ) ? esc_html( implode( ', ', $summary ) ) : '<code>Custom JSON</code>';
    }

    public function prepare_items() {
        global $wpdb, $bwrg_cell_formats_table;

        $this->process_bulk_action();
        $this->_column_headers = array( $this->get_columns(), array(), array() );

        $rows        = $wpdb->get_results( "SELECT * FROM {$bwrg_cell_formats_table} ORDER BY FormatName ASC", ARRAY_A );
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

function bwrg_render_manage_cell_formats_page() {
    global $wpdb, $bwrg_cell_formats_table;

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

    $validation_errors = array();
    $submitted_row     = null;

    // 1. Handle Single Delete
    if ( 'delete' === $action && $id > 0 ) {
        check_admin_referer( 'bwrg_delete_format_' . $id );
        $wpdb->delete( $bwrg_cell_formats_table, array( 'FormatID' => $id ), array( '%d' ) );
        echo '<div class="notice notice-success"><p>Cell format deleted.</p></div>';
        $action = '';
    }

    // 2. Handle Save (Add or Edit)
    if ( isset( $_POST['bwrg_save_format'] ) && check_admin_referer( 'bwrg_save_format_nonce' ) ) {
        $edit_id     = isset( $_POST['FormatID'] ) ? absint( $_POST['FormatID'] ) : 0;
        $format_name = sanitize_text_field( wp_unslash( $_POST['FormatName'] ?? '' ) );
        $description = sanitize_text_field( wp_unslash( $_POST['Description'] ?? '' ) );
        $number_code = sanitize_text_field( wp_unslash( $_POST['NumberFormatCode'] ?? '' ) );
        $raw_json    = trim( wp_unslash( $_POST['StyleJSON'] ?? '' ) );

        $is_bold   = ! empty( $_POST['style_bold'] );
        $is_italic = ! empty( $_POST['style_italic'] );
        $h_align   = sanitize_text_field( wp_unslash( $_POST['style_align'] ?? '' ) );
        $wrap_text = ! empty( $_POST['style_wrap'] );

        if ( '' === $format_name ) {
            $validation_errors[] = 'Format Name is required.';
        }

        // Validate Advanced JSON if provided
        $style_array = array();
        if ( '' !== $raw_json ) {
            $decoded = json_decode( $raw_json, true );
            if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $decoded ) ) {
                $validation_errors[] = 'Advanced Style JSON is invalid: ' . json_last_error_msg();
            } else {
                $style_array = $decoded;
            }
        }

        // Merge Basic Style Controls into $style_array
        if ( $is_bold ) {
            $style_array['font']['bold'] = true;
        } else {
            unset( $style_array['font']['bold'] );
        }

        if ( $is_italic ) {
            $style_array['font']['italic'] = true;
        } else {
            unset( $style_array['font']['italic'] );
        }

        if ( in_array( $h_align, array( 'left', 'center', 'right' ), true ) ) {
            $style_array['alignment']['horizontal'] = $h_align;
        } else {
            unset( $style_array['alignment']['horizontal'] );
        }

        if ( $wrap_text ) {
            $style_array['alignment']['wrapText'] = true;
        } else {
            unset( $style_array['alignment']['wrapText'] );
        }

        if ( isset( $style_array['font'] ) && empty( $style_array['font'] ) ) {
            unset( $style_array['font'] );
        }
        if ( isset( $style_array['alignment'] ) && empty( $style_array['alignment'] ) ) {
            unset( $style_array['alignment'] );
        }

        $final_json = ! empty( $style_array ) ? wp_json_encode( $style_array, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) : null;

        if ( empty( $validation_errors ) ) {
            $data = array(
                'FormatName'       => $format_name,
                'Description'      => '' !== $description ? $description : null,
                'NumberFormatCode' => '' !== $number_code ? $number_code : null,
                'StyleJSON'        => $final_json,
            );
            $formats = array( '%s', '%s', '%s', '%s' );

            if ( $edit_id > 0 ) {
                $wpdb->update( $bwrg_cell_formats_table, $data, array( 'FormatID' => $edit_id ), $formats, array( '%d' ) );
                echo '<div class="notice notice-success"><p>Cell format updated.</p></div>';
            } else {
                $wpdb->insert( $bwrg_cell_formats_table, $data, $formats );
                echo '<div class="notice notice-success"><p>Cell format added.</p></div>';
            }
            $action = '';
        } else {
            echo '<div class="notice notice-error"><p><strong>Please fix the following errors:</strong></p><ul style="list-style: disc; margin-left: 20px;">';
            foreach ( $validation_errors as $err ) {
                echo '<li>' . esc_html( $err ) . '</li>';
            }
            echo '</ul></div>';

            $action        = $edit_id > 0 ? 'edit' : 'add';
            $submitted_row = array(
                'FormatID'         => $edit_id,
                'FormatName'       => $format_name,
                'Description'      => $description,
                'NumberFormatCode' => $number_code,
                'StyleJSON'        => $raw_json,
            );
        }
    }
    // 3. Render Add / Edit Form View
    if ( 'add' === $action || 'edit' === $action ) {
        $row = array(
            'FormatID'         => 0,
            'FormatName'       => '',
            'Description'      => '',
            'NumberFormatCode' => '',
            'StyleJSON'        => '',
        );

        if ( null !== $submitted_row ) {
            $row = $submitted_row;
        } elseif ( 'edit' === $action && $id > 0 ) {
            $fetched = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$bwrg_cell_formats_table} WHERE FormatID = %d", $id ), ARRAY_A );
            if ( $fetched ) {
                $row = $fetched;
            }
        }

        // Parse existing StyleJSON to pre-fill basic checkboxes/select
        $parsed_style = ! empty( $row['StyleJSON'] ) ? json_decode( $row['StyleJSON'], true ) : array();
        if ( ! is_array( $parsed_style ) ) {
            $parsed_style = array();
        }
        $cur_bold   = ! empty( $parsed_style['font']['bold'] );
        $cur_italic = ! empty( $parsed_style['font']['italic'] );
        $cur_align  = $parsed_style['alignment']['horizontal'] ?? '';
        $cur_wrap   = ! empty( $parsed_style['alignment']['wrapText'] );

        $presets = array(
            ''                 => '-- Custom / None --',
            '@'                => 'Plain Text (@)',
            '0'                => 'Integer (0)',
            '#,##0'            => 'Integer with Thousands (#,##0)',
            '0.00'             => 'Decimal 2 Places (0.00)',
            '£#,##0.00'        => 'Currency GBP (£#,##0.00)',
            '0.0%'             => 'Percentage (0.0%)',
            'dd/mm/yyyy'       => 'Date UK (dd/mm/yyyy)',
            'd mmmm yyyy'      => 'Long Date (d mmmm yyyy)',
            'yyyy-mm-dd'       => 'ISO Date (yyyy-mm-dd)',
            'dd/mm/yyyy hh:mm' => 'Date & Time (dd/mm/yyyy hh:mm)',
        );
        ?>
        <div class="wrap">
            <h1><?php echo 'edit' === $action ? 'Edit Cell Format' : 'Add New Cell Format'; ?></h1>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=' . $page_slug ) ); ?>">
                <?php wp_nonce_field( 'bwrg_save_format_nonce' ); ?>
                <input type="hidden" name="FormatID" value="<?php echo esc_attr( $row['FormatID'] ); ?>" />

                <table class="form-table">
                    <tr>
                        <th><label for="FormatName">Format Name</label></th>
                        <td><input type="text" name="FormatName" id="FormatName" maxlength="50" class="regular-text" required value="<?php echo esc_attr( $row['FormatName'] ); ?>" /></td>
                    </tr>
                    <tr>
                        <th><label for="Description">Description</label></th>
                        <td><input type="text" name="Description" id="Description" maxlength="150" class="large-text" value="<?php echo esc_attr( $row['Description'] ?? '' ); ?>" /></td>
                    </tr>
                    <tr>
                        <th><label for="bwrg_number_preset">Number Format Preset</label></th>
                        <td>
                            <select id="bwrg_number_preset">
                                <?php foreach ( $presets as $code => $label ) : ?>
                                    <option value="<?php echo esc_attr( $code ); ?>" <?php selected( $row['NumberFormatCode'] ?? '', $code ); ?>>
                                        <?php echo esc_html( $label ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">Choose a preset to populate the format code below, or enter a custom Excel format string.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="NumberFormatCode">Excel Number Format Code</label></th>
                        <td><input type="text" name="NumberFormatCode" id="NumberFormatCode" maxlength="100" class="regular-text code" value="<?php echo esc_attr( $row['NumberFormatCode'] ?? '' ); ?>" placeholder="e.g. dd/mm/yyyy or £#,##0.00" /></td>
                    </tr>
                    <tr>
                        <th>Basic Style Controls</th>
                        <td>
                            <label style="margin-right: 15px;">
                                <input type="checkbox" name="style_bold" value="1" <?php checked( $cur_bold ); ?> /> <strong>Bold</strong>
                            </label>
                            <label style="margin-right: 15px;">
                                <input type="checkbox" name="style_italic" value="1" <?php checked( $cur_italic ); ?> /> <em>Italic</em>
                            </label>
                            <label style="margin-right: 15px;">
                                <input type="checkbox" name="style_wrap" value="1" <?php checked( $cur_wrap ); ?> /> Wrap Text
                            </label>
                            <div style="margin-top: 10px;">
                                <label for="style_align">Horizontal Alignment: </label>
                                <select name="style_align" id="style_align">
                                    <option value="" <?php selected( $cur_align, '' ); ?>>-- Template Default --</option>
                                    <option value="left" <?php selected( $cur_align, 'left' ); ?>>Left</option>
                                    <option value="center" <?php selected( $cur_align, 'center' ); ?>>Center</option>
                                    <option value="right" <?php selected( $cur_align, 'right' ); ?>>Right</option>
                                </select>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="StyleJSON">Advanced Style JSON (PhpSpreadsheet <code>applyFromArray</code>)</label></th>
                        <td>
                            <textarea name="StyleJSON" id="StyleJSON" rows="6" class="large-text code" placeholder='{"fill": {"fillType": "solid", "startColor": {"rgb": "F2F2F2"}}}'><?php echo esc_textarea( $row['StyleJSON'] ?? '' ); ?></textarea>
                            <p class="description">Optional valid JSON for <code>applyFromArray()</code> (e.g., borders, background fills, font colors). Basic style controls above will automatically merge into this JSON on save.</p>
                        </td>
                    </tr>
                </table>

                <p class="submit">
                    <?php submit_button( 'Save Cell Format', 'primary', 'bwrg_save_format', false ); ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $page_slug ) ); ?>" class="button">Cancel</a>
                </p>
            </form>
        </div>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            const presetSelect = document.getElementById('bwrg_number_preset');
            const codeInput    = document.getElementById('NumberFormatCode');

            presetSelect.addEventListener('change', function() {
                if (this.value !== '') {
                    codeInput.value = this.value;
                }
            });
        });
        </script>
        <?php
        return;
    }

    // 4. Default View: Render List Table
    $table = new BWRG_Cell_Format_List_Table();
    $table->prepare_items();
    $add_url = add_query_arg( array( 'page' => $page_slug, 'action' => 'add' ), admin_url( 'admin.php' ) );
    ?>
    <style>
        .wp-list-table .column-FormatID { width: 60px; }
    </style>
    <div class="wrap">
        <h1 class="wp-heading-inline">Cell Formats</h1>
        <a href="<?php echo esc_url( $add_url ); ?>" class="page-title-action">Add New</a>
        <hr class="wp-header-end">

        <form method="post">
            <?php $table->display(); ?>
        </form>
    </div>
    <?php
}
