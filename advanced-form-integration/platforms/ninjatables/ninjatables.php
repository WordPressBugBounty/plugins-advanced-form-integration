<?php

/**
 * Ninja Tables — Create / Update / Delete rows via the plugin's
 * NinjaTableItem model (Laravel-style ORM, no HTTP API).
 *
 * Active only when the Ninja Tables plugin is loaded.
 *
 * @link https://wpmanageninja.com/plugins/ninja-tables/
 */

use NinjaTables\App\Models\NinjaTableItem;

add_filter( 'adfoin_action_providers', 'adfoin_ninjatables_actions', 10, 1 );

function adfoin_ninjatables_actions( $actions ) {

    $actions['ninjatables'] = array(
        'title' => __( 'Ninja Tables', 'advanced-form-integration' ),
        'tasks' => array(
            'create_row' => __( 'Create Row', 'advanced-form-integration' ),
            'update_row' => __( 'Update Row', 'advanced-form-integration' ),
            'delete_row' => __( 'Delete Row', 'advanced-form-integration' ),
        ),
    );

    return $actions;
}

add_action( 'adfoin_action_fields', 'adfoin_ninjatables_action_fields' );

function adfoin_ninjatables_action_fields() {
    ?>
    <script type="text/template" id="ninjatables-action-template">
        <table class="form-table">
            <tr valign="top" v-if="action.task == 'create_row'">
                <th scope="row"><?php esc_attr_e( 'Instructions', 'advanced-form-integration' ); ?></th>
                <td>
                    <p><?php esc_html_e( 'Table ID and row JSON are required. Row JSON should be an object of column keys mapped to values. A table ID taken from the form is only accepted when a logged-in admin submits it.', 'advanced-form-integration' ); ?></p>
                </td>
            </tr>
            <tr valign="top" v-if="action.task == 'update_row'">
                <th scope="row"><?php esc_attr_e( 'Instructions', 'advanced-form-integration' ); ?></th>
                <td>
                    <p><?php esc_html_e( 'Provide the row ID and table ID along with the full row JSON payload that should replace the existing row. The row must have been created by the logged-in user who submits the form, or an admin must submit it.', 'advanced-form-integration' ); ?></p>
                </td>
            </tr>
            <tr valign="top" v-if="action.task == 'delete_row'">
                <th scope="row"><?php esc_attr_e( 'Instructions', 'advanced-form-integration' ); ?></th>
                <td>
                    <p><?php esc_html_e( 'Provide the table ID and row ID to remove. This permanently deletes the row from Ninja Tables. The row must have been created by the logged-in user who submits the form, or an admin must submit it.', 'advanced-form-integration' ); ?></p>
                </td>
            </tr>

            <editable-field v-for="field in fields"
                            :key="field.value"
                            :field="field"
                            :trigger="trigger"
                            :action="action"
                            :fielddata="fielddata">
            </editable-field>
        </table>
    </script>
    <?php
}

add_action( 'adfoin_ninjatables_job_queue', 'adfoin_ninjatables_job_queue', 10, 1 );

function adfoin_ninjatables_job_queue( $data ) {
    adfoin_ninjatables_send_data( $data['record'], $data['posted_data'] );
}

function adfoin_ninjatables_send_data( $record, $posted_data ) {
    $task = $record['task'] ?? '';

    if ( ! in_array( $task, array( 'create_row', 'update_row', 'delete_row' ), true ) ) {
        return;
    }

    if ( ! class_exists( '\NinjaTables\App\Models\NinjaTableItem' ) ) {
        adfoin_ninjatables_action_log( $record, __( 'Ninja Tables is not active.', 'advanced-form-integration' ), array(), false );
        return;
    }

    $record_data = json_decode( $record['data'], true );

    if ( adfoin_check_conditional_logic( $record_data['action_data']['cl'] ?? array(), $posted_data ) ) {
        return;
    }

    $field_data = isset( $record_data['field_data'] ) ? $record_data['field_data'] : array();

    $parsed = array();

    if ( is_array( $field_data ) ) {
        foreach ( $field_data as $key => $value ) {
            $parsed[ $key ] = adfoin_get_parsed_values( $value, $posted_data );
        }
    }

    switch ( $task ) {
        case 'create_row':
            adfoin_ninjatables_action_create_row( $record, $parsed, $field_data );
            break;
        case 'update_row':
            adfoin_ninjatables_action_update_row( $record, $parsed, $field_data );
            break;
        case 'delete_row':
            adfoin_ninjatables_action_delete_row( $record, $parsed, $field_data );
            break;
        default:
            adfoin_ninjatables_action_log(
                $record,
                __( 'Unknown Ninja Tables task received.', 'advanced-form-integration' ),
                array( 'task' => $task ),
                false
            );
            break;
    }
}

function adfoin_ninjatables_action_create_row( $record, $parsed, $field_data = array() ) {
    $table_id = isset( $parsed['table_id'] ) ? absint( $parsed['table_id'] ) : 0;
    if ( ! $table_id ) {
        adfoin_ninjatables_action_log(
            $record,
            __( 'Table ID is required.', 'advanced-form-integration' ),
            $parsed,
            false
        );
        return;
    }

    if ( adfoin_field_is_form_controlled( $field_data, 'table_id' ) && ! adfoin_ninjatables_is_trusted()
        && ! adfoin_may_change_existing_record( false, 'ninjatables', $table_id, $record, $parsed ) ) {
        adfoin_ninjatables_action_log(
            $record,
            __( 'Not created: a table ID taken from the form is only accepted when a logged-in admin submits it.', 'advanced-form-integration' ),
            array( 'table_id' => $table_id ),
            false
        );
        return;
    }

    $row_json = isset( $parsed['row_json'] ) ? $parsed['row_json'] : '';
    $row      = adfoin_ninjatables_prepare_row( $row_json, $table_id );

    if ( false === $row ) {
        adfoin_ninjatables_action_log(
            $record,
            __( 'Row JSON is invalid.', 'advanced-form-integration' ),
            array( 'row_json' => $row_json ),
            false
        );
        return;
    }

    if ( empty( $row ) ) {
        adfoin_ninjatables_action_log(
            $record,
            __( 'Row data is empty after sanitization.', 'advanced-form-integration' ),
            array( 'row_json' => $row_json ),
            false
        );
        return;
    }

    $created_at    = isset( $parsed['created_at'] ) && $parsed['created_at'] !== '' ? sanitize_text_field( $parsed['created_at'] ) : null;
    $insert_after  = isset( $parsed['insert_after_id'] ) && $parsed['insert_after_id'] !== '' ? absint( $parsed['insert_after_id'] ) : null;
    $settings_json = isset( $parsed['settings_json'] ) ? $parsed['settings_json'] : '';
    $settings      = adfoin_ninjatables_prepare_settings( $settings_json );

    $result = NinjaTableItem::insertTableItem(
        0,
        $table_id,
        $row,
        $created_at,
        $insert_after,
        $settings
    );

    if ( ! $result ) {
        adfoin_ninjatables_action_log(
            $record,
            __( 'Failed to create table row.', 'advanced-form-integration' ),
            array(
                'table_id' => $table_id,
            ),
            false
        );
        return;
    }

    adfoin_ninjatables_action_log(
        $record,
        __( 'Row created successfully.', 'advanced-form-integration' ),
        array(
            'table_id' => $table_id,
            'row_id'   => $result['id'] ?? null,
        ),
        true
    );
}

function adfoin_ninjatables_action_update_row( $record, $parsed, $field_data = array() ) {
    $table_id = isset( $parsed['table_id'] ) ? absint( $parsed['table_id'] ) : 0;
    $row_id   = isset( $parsed['row_id'] ) ? absint( $parsed['row_id'] ) : 0;

    if ( ! $table_id || ! $row_id ) {
        adfoin_ninjatables_action_log(
            $record,
            __( 'Table ID and Row ID are required for updating.', 'advanced-form-integration' ),
            $parsed,
            false
        );
        return;
    }

    if ( adfoin_any_form_controlled( $field_data, array( 'row_id', 'table_id' ) ) && ! adfoin_ninjatables_may_change_row( $table_id, $row_id, $record, $parsed ) ) {
        adfoin_ninjatables_action_log(
            $record,
            __( 'Not updated: the row does not belong to the logged-in user who submitted the form.', 'advanced-form-integration' ),
            array( 'table_id' => $table_id, 'row_id' => $row_id ),
            false
        );
        return;
    }

    $row_json = isset( $parsed['row_json'] ) ? $parsed['row_json'] : '';
    $row      = adfoin_ninjatables_prepare_row( $row_json, $table_id );

    if ( false === $row ) {
        adfoin_ninjatables_action_log(
            $record,
            __( 'Row JSON is invalid.', 'advanced-form-integration' ),
            array( 'row_json' => $row_json ),
            false
        );
        return;
    }

    if ( empty( $row ) ) {
        adfoin_ninjatables_action_log(
            $record,
            __( 'Row data is empty after sanitization.', 'advanced-form-integration' ),
            array( 'row_json' => $row_json ),
            false
        );
        return;
    }

    $created_at    = isset( $parsed['created_at'] ) && $parsed['created_at'] !== '' ? sanitize_text_field( $parsed['created_at'] ) : null;
    $settings_json = isset( $parsed['settings_json'] ) ? $parsed['settings_json'] : '';
    $settings      = adfoin_ninjatables_prepare_settings( $settings_json );

    $result = NinjaTableItem::insertTableItem(
        $row_id,
        $table_id,
        $row,
        $created_at,
        null,
        $settings
    );

    if ( ! $result ) {
        adfoin_ninjatables_action_log(
            $record,
            __( 'Failed to update table row.', 'advanced-form-integration' ),
            array(
                'table_id' => $table_id,
                'row_id'   => $row_id,
            ),
            false
        );
        return;
    }

    adfoin_ninjatables_action_log(
        $record,
        __( 'Row updated successfully.', 'advanced-form-integration' ),
        array(
            'table_id' => $table_id,
            'row_id'   => $row_id,
        ),
        true
    );
}

function adfoin_ninjatables_action_delete_row( $record, $parsed, $field_data = array() ) {
    $table_id = isset( $parsed['table_id'] ) ? absint( $parsed['table_id'] ) : 0;
    $row_id   = isset( $parsed['row_id'] ) ? absint( $parsed['row_id'] ) : 0;

    if ( ! $table_id || ! $row_id ) {
        adfoin_ninjatables_action_log(
            $record,
            __( 'Table ID and Row ID are required for deletion.', 'advanced-form-integration' ),
            $parsed,
            false
        );
        return;
    }

    if ( adfoin_any_form_controlled( $field_data, array( 'row_id', 'table_id' ) ) && ! adfoin_ninjatables_may_change_row( $table_id, $row_id, $record, $parsed ) ) {
        adfoin_ninjatables_action_log(
            $record,
            __( 'Not deleted: the row does not belong to the logged-in user who submitted the form.', 'advanced-form-integration' ),
            array( 'table_id' => $table_id, 'row_id' => $row_id ),
            false
        );
        return;
    }

    NinjaTableItem::deleteTableItem( $table_id, array( $row_id ) );

    adfoin_ninjatables_action_log(
        $record,
        __( 'Row deleted successfully.', 'advanced-form-integration' ),
        array(
            'table_id' => $table_id,
            'row_id'   => $row_id,
        ),
        true
    );
}

/**
 * Whether the submitter may manage any Ninja Tables table.
 */
function adfoin_ninjatables_is_trusted() {
    return current_user_can( 'manage_options' ) || current_user_can( 'ninja_tables_admin' );
}

/**
 * A row may be changed or deleted by a trusted submitter, or by the logged-in
 * user who owns it (owner_id). If the owner cannot be determined, only a
 * trusted submitter may change it.
 */
function adfoin_ninjatables_may_change_row( $table_id, $row_id, $record, $parsed ) {
    $allowed = adfoin_ninjatables_is_trusted();

    if ( ! $allowed ) {
        $current = get_current_user_id();
        $owner   = 0;

        if ( $current > 0 ) {
            try {
                $row = NinjaTableItem::where( 'id', $row_id )->where( 'table_id', $table_id )->first();
                if ( $row && isset( $row->owner_id ) ) {
                    $owner = (int) $row->owner_id;
                }
            } catch ( \Throwable $e ) {
                $owner = 0;
            }
        }

        $allowed = $current > 0 && $owner === $current;
    }

    return adfoin_may_change_existing_record( $allowed, 'ninjatables', $row_id, $record, $parsed );
}

function adfoin_ninjatables_prepare_row( $row_json, $table_id ) {
    if ( '' === trim( (string) $row_json ) ) {
        return array();
    }

    $decoded = adfoin_ninjatables_decode_json( $row_json );

    if ( false === $decoded ) {
        return false;
    }

    if ( ! is_array( $decoded ) ) {
        return array();
    }

    if ( function_exists( 'ninja_tables_sanitize_table_content_array' ) ) {
        if ( function_exists( 'user_can_richedit' ) && user_can_richedit() ) {
            $sanitized = ninja_tables_sanitize_table_content_array( $decoded, $table_id );
        } else {
            if ( function_exists( 'ninja_tables_allowed_css_properties' ) ) {
                ninja_tables_allowed_css_properties();
            }
            if ( function_exists( 'ninja_tables_sanitize_array' ) ) {
                $sanitized = ninja_tables_sanitize_array( $decoded );
            } else {
                $sanitized = $decoded;
            }
        }
    } else {
        $sanitized = array();
        foreach ( $decoded as $key => $value ) {
            $clean_key = sanitize_text_field( $key );
            if ( is_array( $value ) ) {
                $sanitized[ $clean_key ] = array_map( 'wp_kses_post', $value );
            } else {
                $sanitized[ $clean_key ] = wp_kses_post( $value );
            }
        }
    }

    $formatted = array();
    foreach ( $sanitized as $key => $value ) {
        $formatted[ $key ] = is_array( $value ) ? $value : wp_unslash( $value );
    }

    return $formatted;
}

function adfoin_ninjatables_prepare_settings( $settings_json ) {
    if ( '' === trim( (string) $settings_json ) ) {
        return 'null';
    }

    $decoded = adfoin_ninjatables_decode_json( $settings_json );

    if ( false === $decoded ) {
        return 'null';
    }

    if ( function_exists( 'ninja_tables_sanitize_array' ) && is_array( $decoded ) ) {
        $decoded = ninja_tables_sanitize_array( $decoded );
    }

    return $decoded;
}

function adfoin_ninjatables_decode_json( $value ) {
    if ( '' === trim( (string) $value ) ) {
        return array();
    }

    $decoded = json_decode( $value, true );

    if ( JSON_ERROR_NONE !== json_last_error() ) {
        return false;
    }

    return $decoded;
}

function adfoin_ninjatables_action_log( $record, $message, $payload, $success ) {
    $log_response = array(
        'response' => array(
            'code'    => $success ? 200 : 400,
            'message' => $message,
        ),
        'body' => array(
            'success' => $success,
            'message' => $message,
        ),
    );

    $log_args = array(
        'method' => 'LOCAL',
        'body'   => $payload,
    );

    adfoin_add_to_log( $log_response, 'ninjatables', $log_args, $record );
}

