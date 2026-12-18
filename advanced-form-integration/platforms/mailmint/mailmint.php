<?php
add_filter( 'adfoin_action_providers', 'adfoin_mailmint_actions', 10, 1 );

function adfoin_mailmint_actions( $actions ) {

    $actions['mailmint'] = array(
        'title' => __( 'Mail Mint', 'advanced-form-integration' ),
        'tasks' => array(
            'subscribe'   => __( 'Subscribe To List', 'advanced-form-integration' ),
        )
    );

    return $actions;
}

add_action( 'adfoin_action_fields', 'adfoin_mailmint_action_fields' );

function adfoin_mailmint_action_fields() {
    ?>
    <script type="text/template" id="mailmint-action-template">
        <table class="form-table">
            <tr valign="top" v-if="action.task == 'subscribe'">
                <th scope="row">
                    <?php esc_attr_e( 'Map Fields', 'advanced-form-integration' ); ?>
                </th>
                <td scope="row">
                    <div class="afi-spinner" v-bind:class="{'is-active': fieldsLoading}"></div>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'subscribe'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'MailMint List', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <select name="fieldData[listId]" v-model="fielddata.listId" required="required">
                        <option value=""> <?php _e( 'Select List...', 'advanced-form-integration' ); ?> </option>
                        <option v-for="(item, index) in fielddata.list" :value="index" > {{item}}  </option>
                    </select>
                    <div class="afi-spinner" v-bind:class="{'is-active': listLoading}"></div>
                </td>
            </tr>

            <editable-field v-for="field in fields" v-bind:key="field.value" v-bind:field="field" v-bind:trigger="trigger" v-bind:action="action" v-bind:fielddata="fielddata"></editable-field>
        </table>
    </script>
    <?php
}

add_action( 'wp_ajax_adfoin_get_mailmint_list', 'adfoin_get_mailmint_list', 10, 0 );

function adfoin_get_mailmint_list() {
    adfoin_verify_nonce();

    $lists = [];
    if (class_exists('Mint\MRM\DataBase\Models\ContactGroupModel')) {
        $list_data = Mint\MRM\DataBase\Models\ContactGroupModel::get_all('lists');

        if (!empty($list_data)) {
            foreach ($list_data['data'] as $list) {
                $lists[$list['id']] = $list['title'];
            }
        }
    }

    wp_send_json_success($lists);
}

add_action( 'wp_ajax_adfoin_get_mailmint_fields', 'adfoin_get_mailmint_fields', 10 );

function adfoin_get_mailmint_fields() {
    adfoin_verify_nonce();

    $tags = [];

    if ( class_exists( 'Mint\MRM\DataBase\Models\ContactGroupModel' ) ) {
        $tag_data = Mint\MRM\DataBase\Models\ContactGroupModel::get_all( 'tags' );

        if ( !empty( $tag_data ) ) {
            foreach ( $tag_data['data'] as $tag ) {
                $tags[] = $tag['title']. ': ' . $tag['id'];
            }
        }
    }

    $tags_fields = implode( ', ', $tags );

    $fields = [
        ['key' => 'email', 'value' => 'Email'],
        ['key' => 'first_name', 'value' => 'First Name'],
        ['key' => 'last_name', 'value' => 'Last Name'],
        // ['key' => 'date_of_birth', 'value' => 'Date of Birth'],
        // ['key' => 'company', 'value' => 'Company Name'],
        // ['key' => 'address_line_1', 'value' => 'Address Line 1'],
        // ['key' => 'address_line_2', 'value' => 'Address Line 2'],
        // ['key' => 'postal', 'value' => 'Postal Code/ Zip'],
        // ['key' => 'city', 'value' => 'City'],
        // ['key' => 'state', 'value' => 'State'],
        // ['key' => 'country', 'value' => 'Country'],
        // ['key' => 'phone_number', 'value' => 'Phone'],
        // ['key' => 'gender', 'value' => 'Gender'],
        ['key' => 'status', 'value'    => 'Status', 'description' => 'pending, subscribed, unsubscribed, bounced. ' . __( 'Ignored when taken from the form unless a logged-in admin submits it.', 'advanced-form-integration' )],
        ['key' => 'tags', 'value'    => 'Tag IDs', 'description' => 'Enter IDs only. ' . $tags_fields],
    ];

    wp_send_json_success( $fields );
}

add_action( 'adfoin_mailmint_job_queue', 'adfoin_mailmint_job_queue', 10, 1 );

function adfoin_mailmint_job_queue( $data ) {
    adfoin_mailmint_send_data( $data['record'], $data['posted_data'] );
}

function adfoin_mailmint_send_data( $record, $posted_data ) {

    $record_data = json_decode( $record["data"], true );

    if ( adfoin_check_conditional_logic( $record_data['action_data']['cl'] ?? array(), $posted_data ) ) {
        return;
    }

    $data = $record_data["field_data"];
    $task = $record["task"];

    if( $task == "subscribe" ) {
        $list_id = isset($data["listId"]) ? $data["listId"] : '';
        $tags = isset($data["tags"]) ? $data["tags"] : '';

        unset( $data["listId"] );
        unset( $data["tags"] );

        $subscriber_data = [];

        foreach( $data as $key => $value ) {
            if( $value != "" ) {
                $subscriber_data[$key] = adfoin_get_parsed_values( $value, $posted_data );
            }
        }

        $trusted = current_user_can( 'manage_options' );

        /**
         * Filter whether the submitter may set the contact status from the form.
         *
         * @param bool  $trusted         Default: logged-in user with manage_options.
         * @param array $record          Integration record.
         * @param array $subscriber_data Parsed values.
         */
        $trusted = (bool) apply_filters( 'adfoin_mailmint_trusted_submitter', $trusted, $record, $subscriber_data );

        // A visitor must not choose the status (e.g. unsubscribe someone).
        $ignored = adfoin_strip_form_controlled( $subscriber_data, $data, array( 'status' ), $trusted );

        if (class_exists('Mint\MRM\DataStores\ContactData') && class_exists('Mint\MRM\DataBase\Models\ContactModel')) {
            $existing_contact_id = Mint\MRM\DataBase\Models\ContactModel::is_contact_exist($subscriber_data['email']);

            if ( ! empty( $ignored ) ) {
                $ignored_message = sprintf(
                    /* translators: %s: comma-separated field keys */
                    __( 'Ignored form values for %s: only a logged-in admin may set them from the form. The contact is still saved.', 'advanced-form-integration' ),
                    implode( ', ', array_unique( $ignored ) )
                );

                adfoin_add_to_log(
                    array(
                        'response' => array( 'code' => 200, 'message' => $ignored_message ),
                        'body'     => wp_json_encode( array( 'ignored' => array_values( array_unique( $ignored ) ), 'message' => $ignored_message ) ),
                    ),
                    'mailmint',
                    array( 'method' => 'LOCAL', 'body' => $subscriber_data ),
                    $record
                );
            }

            if ($existing_contact_id) {
                Mint\MRM\DataBase\Models\ContactModel::update($subscriber_data, $existing_contact_id);
                $contact_id = $existing_contact_id;
            } else {
                $contact_id = Mint\MRM\DataBase\Models\ContactModel::insert(new Mint\MRM\DataStores\ContactData($subscriber_data['email'], $subscriber_data));
            }

            if ($contact_id && $list_id) {
                Mint\MRM\DataBase\Models\ContactGroupModel::set_lists_to_contact([['id' => $list_id]], $contact_id);
            }

            if ($contact_id && $tags) {
                $tag_ids = explode(',', $tags);
                $formatted_tag_ids = [];

                foreach ($tag_ids as $key => $tag_id) {
                    $formatted_tag_ids[] = ['id' => $tag_id];
                }

                Mint\MRM\DataBase\Models\ContactGroupModel::set_tags_to_contact($formatted_tag_ids, $contact_id);
            }
        }
    }

    return;
}