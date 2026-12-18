<?php

add_filter('adfoin_action_providers', 'adfoin_civicrm_actions', 10, 1);

function adfoin_civicrm_actions($actions) {
    $actions['civicrm'] = array(
        'title' => __('CiviCRM', 'advanced-form-integration'),
        'tasks' => array(
            'add_contact' => __('Add Contact', 'advanced-form-integration'),
        )
    );

    return $actions;
}

add_action('adfoin_action_fields', 'adfoin_civicrm_action_fields');

function adfoin_civicrm_action_fields() {
    ?>
    <script type="text/template" id="civicrm-action-template">
        <table class="form-table">
            <tr valign="top" v-if="action.task == 'add_contact'">
                <th scope="row">
                    <?php esc_attr_e('Map Fields', 'advanced-form-integration'); ?>
                </th>
                <td scope="row"></td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'add_contact'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e('CiviCRM Group', 'advanced-form-integration'); ?>
                    </label>
                </td>
                <td>
                    <select name="fieldData[groupId]" v-model="fielddata.groupId" required="required">
                        <option value=""><?php _e('Select Group...', 'advanced-form-integration'); ?></option>
                        <option v-for="(item, index) in fielddata.groupList" :value="index">{{item}}</option>
                    </select>
                    <div class="afi-spinner" v-bind:class="{'is-active': groupLoading}"></div>
                </td>
            </tr>

            <editable-field v-for="field in fields" v-bind:key="field.value" v-bind:field="field" v-bind:trigger="trigger" v-bind:action="action" v-bind:fielddata="fielddata"></editable-field>
        </table>
    </script>
    <?php
}

add_action('wp_ajax_adfoin_get_civicrm_groups', 'adfoin_get_civicrm_groups', 10, 0);

/*
 * Get CiviCRM groups
 */
function adfoin_get_civicrm_groups() {
    adfoin_verify_nonce();

    if ( ! function_exists( 'civicrm_api3' ) ) {
        wp_send_json_error( __( 'CiviCRM is not active.', 'advanced-form-integration' ) );
    }

    // Set 'options' => ['limit' => 0] to get all groups
    $civicrm_api = civicrm_api3('Group', 'get', [
        'options' => ['limit' => 0]
    ]);
    $groups = [];

    foreach ($civicrm_api['values'] as $group) {
        $groups[$group['id']] = $group['title'];
    }

    wp_send_json_success($groups);
}

add_action('wp_ajax_adfoin_get_civicrm_contact_fields', 'adfoin_get_civicrm_contact_fields', 10);

/*
 * Get CiviCRM contact fields
 */
function adfoin_get_civicrm_contact_fields() {
    adfoin_verify_nonce();

    if ( ! function_exists( 'civicrm_api3' ) ) {
        wp_send_json_error( __( 'CiviCRM is not active.', 'advanced-form-integration' ) );
    }

    $contact_fields = civicrm_api3('Contact', 'getfields', []);
    $all_fields = [];

    $contact_types = adfoin_get_civicrm_contact_types();

    foreach ($contact_fields['values'] as $field => $details) {

        if( 'contact_type' == $field ) {
            $all_fields[] = [
                'key' => $field,
                'value' => $details['title'],
                'description' => __('Required field. Possible values are: ', 'advanced-form-integration') . implode(', ', $contact_types),
            ];

            continue;
        }
        $description = ! empty( $details['description'] ) ? $details['description'] : '';

        if ( in_array( $field, array( 'id', 'contact_id' ), true ) ) {
            $description = trim( $description . ' ' . __( 'Ignored when taken from the form unless a logged-in admin submits it.', 'advanced-form-integration' ) );
        }

        $all_fields[] = [
            'key' => $field,
            'value' => $details['title'],
            'description' => $description,
        ];
    }

    wp_send_json_success($all_fields);
}

function adfoin_get_civicrm_contact_types() {
    if ( ! function_exists( 'civicrm_api3' ) ) {
        return array();
    }

    $contact_types = civicrm_api3('Contact', 'getoptions', [
        'field' => 'contact_type',
    ]);

    return array_values( $contact_types['values'] );
}

add_action('adfoin_civicrm_job_queue', 'adfoin_civicrm_job_queue', 10, 1);

function adfoin_civicrm_job_queue($data) {
    adfoin_civicrm_send_data($data['record'], $data['posted_data']);
}

/*
 * Handles sending data to CiviCRM API
 */
function adfoin_civicrm_send_data($record, $posted_data) {
    if ( ! function_exists( 'civicrm_api3' ) ) {
        return;
    }

    $record_data = json_decode($record['data'], true);

    if ( adfoin_check_conditional_logic( $record_data['action_data']['cl'] ?? array(), $posted_data ) ) {
        return;
    }

    $data = $record_data['field_data'];
    $task = $record['task'];

    if ($task == 'add_contact') {
        $group_id = isset($data['groupId']) ? $data['groupId'] : '';
        $contact_data = [];

        foreach ($data as $key => $value) {
            if ($key != 'groupId' && $value != '') {
                $contact_data[$key] = adfoin_get_parsed_values($value, $posted_data);
            }
        }

        // A visitor must not pick an existing contact to overwrite by ID.
        $trusted = current_user_can( 'edit_all_contacts' ) || current_user_can( 'manage_options' );

        /**
         * Filter whether the submitter may set the contact ID from the form.
         *
         * @param bool  $trusted      Default: logged-in user with "edit_all_contacts" or manage_options.
         * @param array $record       Integration record.
         * @param array $contact_data Parsed values.
         */
        $trusted = (bool) apply_filters( 'adfoin_civicrm_trusted_submitter', $trusted, $record, $contact_data );
        $ignored = adfoin_strip_form_controlled( $contact_data, $data, array( 'id', 'contact_id' ), $trusted );

        if ( ! empty( $ignored ) ) {
            $ignored_message = sprintf(
                /* translators: %s: comma-separated field keys */
                __( 'Ignored form values for %s: an existing contact ID can only be taken from the form when a logged-in admin submits it. The contact is saved without it.', 'advanced-form-integration' ),
                implode( ', ', $ignored )
            );

            adfoin_add_to_log(
                array(
                    'response' => array( 'code' => 200, 'message' => $ignored_message ),
                    'body'     => wp_json_encode( array( 'ignored' => $ignored, 'message' => $ignored_message ) ),
                ),
                'civicrm',
                array( 'method' => 'LOCAL', 'body' => $contact_data ),
                $record
            );
        }

        try {
            $contact = civicrm_api3('Contact', 'create', $contact_data);

            if (!empty($contact['id']) && $group_id) {
                civicrm_api3('GroupContact', 'create', [
                    'contact_id' => $contact['id'],
                    'group_id'   => $group_id,
                    'status'     => 'Added',
                ]);
            }
        } catch (\Exception $e) {
            error_log('ADFOIN CiviCRM: ' . $e->getMessage());
            return;
        }
    }

    return;
}
