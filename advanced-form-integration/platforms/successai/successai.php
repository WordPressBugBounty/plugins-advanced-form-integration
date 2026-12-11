<?php

/**
 * Success.ai — Add Contact to Campaign via POST /v2/contact/add.
 *
 * Multi-account credential storage via ADFOIN_Account_Manager.
 * Auth: x-api-key header.
 *
 * @link https://api.success.ai/api/docs
 */

add_filter( 'adfoin_action_providers', 'adfoin_successai_actions', 10, 1 );

function adfoin_successai_actions( $actions ) {
    $actions['successai'] = array(
        'title' => __( 'Success.ai', 'advanced-form-integration' ),
        'tasks' => array(
            'add_lead' => __( 'Add Contact to Campaign', 'advanced-form-integration' ),
        ),
    );

    return $actions;
}

add_filter( 'adfoin_settings_tabs', 'adfoin_successai_settings_tab', 10, 1 );

function adfoin_successai_settings_tab( $providers ) {
    $providers['successai'] = __( 'Success.ai', 'advanced-form-integration' );

    return $providers;
}

add_action( 'adfoin_settings_view', 'adfoin_successai_settings_view', 10, 1 );

function adfoin_successai_settings_view( $current_tab ) {
    if ( 'successai' !== $current_tab ) {
        return;
    }

    if ( ! class_exists( 'ADFOIN_Account_Manager' ) ) {
        require_once plugin_dir_path( __FILE__ ) . '../../includes/class-adfoin-account-manager.php';
    }

    $fields = array(
        array(
            'name'          => 'apiKey',
            'label'         => __( 'API Key', 'advanced-form-integration' ),
            'type'          => 'text',
            'required'      => true,
            'mask'          => true,
            'placeholder'   => __( 'Success.ai → Settings → API', 'advanced-form-integration' ),
            'show_in_table' => true,
        ),
    );

    $instructions = sprintf(
        '<ol><li>%s</li><li>%s</li></ol>',
        esc_html__( 'In Success.ai open Settings → API and copy your API key.', 'advanced-form-integration' ),
        esc_html__( 'Paste it below and save. Your campaigns will then be listed in the integration settings.', 'advanced-form-integration' )
    );

    ADFOIN_Account_Manager::render_settings_view( 'successai', __( 'Success.ai', 'advanced-form-integration' ), $fields, $instructions );
}

add_action( 'wp_ajax_adfoin_get_successai_credentials', 'adfoin_get_successai_credentials', 10, 0 );

function adfoin_get_successai_credentials() {
    if ( ! class_exists( 'ADFOIN_Account_Manager' ) ) {
        require_once plugin_dir_path( __FILE__ ) . '../../includes/class-adfoin-account-manager.php';
    }
    ADFOIN_Account_Manager::ajax_get_credentials_list( 'successai' );
}

add_action( 'wp_ajax_adfoin_save_successai_credentials', 'adfoin_save_successai_credentials', 10, 0 );

function adfoin_save_successai_credentials() {
    if ( ! class_exists( 'ADFOIN_Account_Manager' ) ) {
        require_once plugin_dir_path( __FILE__ ) . '../../includes/class-adfoin-account-manager.php';
    }
    ADFOIN_Account_Manager::ajax_save_credentials( 'successai', array( 'apiKey' ) );
}

add_action( 'adfoin_action_fields', 'adfoin_successai_action_fields' );

function adfoin_successai_action_fields() {
    adfoin_successai_render_action_template( 'successai' );
}

/**
 * Action template shared by the free and Pro components.
 *
 * @param string $platform 'successai' or 'successaipro'.
 */
function adfoin_successai_render_action_template( $platform ) {
    $is_pro = ( 'successaipro' === $platform );
    ?>
    <script type="text/template" id="<?php echo esc_attr( $platform ); ?>-action-template">
        <table class="form-table" v-if="action.task == 'add_lead'">
            <tr>
                <th scope="row"><?php esc_html_e( 'Map Fields', 'advanced-form-integration' ); ?></th>
                <td></td>
            </tr>

            <tr class="alternate">
                <td scope="row-title">
                    <label><?php esc_html_e( 'Success.ai Account', 'advanced-form-integration' ); ?></label>
                </td>
                <td>
                    <select name="fieldData[credId]" v-model="fielddata.credId">
                        <option value=""><?php esc_html_e( 'Select Account...', 'advanced-form-integration' ); ?></option>
                        <option v-for="cred in credentialsList" :value="cred.id">{{ cred.title }}</option>
                    </select>
                    <div class="afi-spinner" v-bind:class="{'is-active': credLoading}"></div>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=advanced-form-integration-settings&tab=successai' ) ); ?>" target="_blank" style="margin-left: 10px; text-decoration: none; vertical-align: middle;">
                        <span class="dashicons dashicons-admin-settings" style="margin-top: 3px;"></span> <?php esc_html_e( 'Manage Accounts', 'advanced-form-integration' ); ?>
                    </a>
                </td>
            </tr>

            <tr class="alternate">
                <td scope="row-title">
                    <label><?php esc_html_e( 'Campaign', 'advanced-form-integration' ); ?></label>
                </td>
                <td>
                    <select name="fieldData[campaign]" v-model="fielddata.campaign" required="required">
                        <option value=""><?php esc_html_e( 'Select Campaign...', 'advanced-form-integration' ); ?></option>
                        <option v-for="(name, id) in campaigns" :value="id">{{ name }}</option>
                    </select>
                    <div class="afi-spinner" v-bind:class="{'is-active': campaignLoading}"></div>
                    <p class="description" v-if="campaignError">{{ campaignError }}</p>
                </td>
            </tr>

            <editable-field v-for="field in fields"
                v-bind:key="field.value"
                v-bind:field="field"
                v-bind:trigger="trigger"
                v-bind:action="action"
                v-bind:fielddata="fielddata"></editable-field>

            <?php if ( $is_pro ) : ?>
            <tr class="alternate">
                <td scope="row-title">
                    <label><?php esc_html_e( 'Custom Variables', 'advanced-form-integration' ); ?></label>
                </td>
                <td>
                    <table>
                        <tr v-for="(row, index) in fielddata.customVariables" :key="index">
                            <td>
                                <input type="text" :name="'fieldData[customVariables]['+index+'][key]'" v-model="row.key" placeholder="<?php esc_attr_e( 'Variable name', 'advanced-form-integration' ); ?>">
                            </td>
                            <td>
                                <input type="text" :name="'fieldData[customVariables]['+index+'][value]'" v-model="row.value" placeholder="<?php esc_attr_e( 'Form tag or text', 'advanced-form-integration' ); ?>">
                            </td>
                            <td>
                                <button type="button" class="button" @click="removeCustomVariable(index)">&times;</button>
                            </td>
                        </tr>
                    </table>
                    <button type="button" class="button" @click="addCustomVariable"><?php esc_html_e( '+ Add Custom Variable', 'advanced-form-integration' ); ?></button>
                    <p class="description"><?php esc_html_e( 'Use the same variable names as in your campaign templates.', 'advanced-form-integration' ); ?></p>
                </td>
            </tr>
            <?php else : ?>
                <?php adfoin_pro_feature_notice( 'add_lead', 'Success.ai [PRO]', 'icebreaker and custom variables' ); ?>
            <?php endif; ?>
        </table>
    </script>
    <?php
}

add_action( 'wp_ajax_adfoin_get_successai_campaigns', 'adfoin_get_successai_campaigns', 10, 0 );

/**
 * AJAX: list campaigns for the selected account (id => name).
 */
function adfoin_get_successai_campaigns() {
    adfoin_verify_nonce();

    $cred_id = isset( $_POST['credId'] ) ? sanitize_text_field( wp_unslash( $_POST['credId'] ) ) : '';

    if ( ! $cred_id ) {
        wp_send_json_error( __( 'Select an account first.', 'advanced-form-integration' ) );
    }

    $campaigns = array();
    $limit     = 50;

    for ( $page = 0; $page < 20; $page++ ) {
        $body = adfoin_successai_body(
            adfoin_successai_request( 'campaign/list', 'GET', array( 'skip' => $page * $limit, 'limit' => $limit ), array(), $cred_id )
        );

        if ( is_wp_error( $body ) ) {
            if ( $campaigns ) {
                break;
            }
            wp_send_json_error( $body->get_error_message() );
        }

        $items = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();

        foreach ( $items as $item ) {
            if ( ! empty( $item['_id'] ) ) {
                $campaigns[ (string) $item['_id'] ] = isset( $item['name'] ) && '' !== $item['name'] ? (string) $item['name'] : (string) $item['_id'];
            }
        }

        if ( count( $items ) < $limit ) {
            break;
        }
    }

    wp_send_json_success( $campaigns );
}

add_action( 'wp_ajax_adfoin_get_successai_fields', 'adfoin_get_successai_fields', 10, 0 );

function adfoin_get_successai_fields() {
    adfoin_verify_nonce();

    wp_send_json_success( adfoin_successai_base_fields() );
}

/**
 * Mappable contact fields. Keys are kept from earlier versions so saved
 * integrations keep their mappings; adfoin_successai_api_keys() translates them.
 */
function adfoin_successai_base_fields() {
    return array(
        array( 'key' => 'email',        'value' => __( 'Email', 'advanced-form-integration' ), 'required' => true ),
        array( 'key' => 'first_name',   'value' => __( 'First Name', 'advanced-form-integration' ) ),
        array( 'key' => 'last_name',    'value' => __( 'Last Name', 'advanced-form-integration' ) ),
        array( 'key' => 'company_name', 'value' => __( 'Company Name', 'advanced-form-integration' ) ),
        array( 'key' => 'website',      'value' => __( 'Website', 'advanced-form-integration' ) ),
        array( 'key' => 'location',     'value' => __( 'Location', 'advanced-form-integration' ) ),
    );
}

/**
 * Saved field key => Success.ai contact property.
 */
function adfoin_successai_api_keys() {
    return array(
        'first_name'   => 'firstName',
        'last_name'    => 'lastName',
        'company_name' => 'companyName',
        'website'      => 'website',
        'location'     => 'location',
    );
}

add_action( 'adfoin_successai_job_queue', 'adfoin_successai_job_queue', 10, 1 );

function adfoin_successai_job_queue( $data ) {
    adfoin_successai_send_data( $data['record'], $data['posted_data'] );
}

function adfoin_successai_send_data( $record, $posted_data ) {
    if ( 'add_lead' !== ( $record['task'] ?? '' ) ) {
        return;
    }

    $record_data = json_decode( $record['data'], true );

    if ( adfoin_check_conditional_logic( $record_data['action_data']['cl'] ?? array(), $posted_data ) ) {
        return;
    }

    $field_data = isset( $record_data['field_data'] ) ? $record_data['field_data'] : array();
    $contact    = adfoin_successai_build_contact( $field_data, $posted_data, $record );

    if ( ! $contact ) {
        return;
    }

    $contact = apply_filters( 'adfoin_successai_lead_payload', $contact, $field_data, $posted_data );

    adfoin_successai_add_contact( $field_data, $contact, $record );
}

/**
 * Build the contact object from the mapped standard fields.
 *
 * @return array Empty when the submission has no valid email (skip is logged).
 */
function adfoin_successai_build_contact( $field_data, $posted_data, $record ) {
    $email = isset( $field_data['email'] )
        ? sanitize_email( trim( (string) adfoin_get_parsed_values( $field_data['email'], $posted_data ) ) )
        : '';

    if ( ! is_email( $email ) ) {
        adfoin_log_skipped_action( $record, 'successai', __( 'Success.ai: no valid email address in the submission.', 'advanced-form-integration' ) );
        return array();
    }

    $contact = array( 'email' => $email );

    foreach ( adfoin_successai_api_keys() as $key => $api_key ) {
        if ( empty( $field_data[ $key ] ) ) {
            continue;
        }
        $value = trim( (string) adfoin_get_parsed_values( $field_data[ $key ], $posted_data ) );
        if ( '' !== $value ) {
            $contact[ $api_key ] = $value;
        }
    }

    return $contact;
}

/**
 * Send one contact to the selected campaign.
 */
function adfoin_successai_add_contact( $field_data, $contact, $record ) {
    $cred_id  = isset( $field_data['credId'] ) ? $field_data['credId'] : '';
    $campaign = isset( $field_data['campaign'] ) ? trim( (string) $field_data['campaign'] ) : '';

    if ( ! $cred_id || ! $campaign ) {
        adfoin_log_skipped_action( $record, 'successai', __( 'Success.ai: account or campaign is not selected.', 'advanced-form-integration' ) );
        return;
    }

    return adfoin_successai_request(
        'contact/add',
        'POST',
        array(
            'campaignId' => $campaign,
            'contacts'   => array( $contact ),
        ),
        $record,
        $cred_id
    );
}

/**
 * Decode a successful response, or return a WP_Error with the API message.
 *
 * @param array|WP_Error $response
 * @return array|WP_Error
 */
function adfoin_successai_body( $response ) {
    if ( is_wp_error( $response ) ) {
        return $response;
    }

    $code = (int) wp_remote_retrieve_response_code( $response );
    $body = json_decode( wp_remote_retrieve_body( $response ), true );

    if ( $code < 200 || $code >= 300 || ( is_array( $body ) && isset( $body['success'] ) && false === $body['success'] ) ) {
        $message = is_array( $body ) && ! empty( $body['message'] ) ? $body['message'] : ( is_array( $body ) && ! empty( $body['error'] ) ? $body['error'] : '' );
        if ( 'ERR_AUTH_FAILED' === $message || 401 === $code ) {
            $message = __( 'Success.ai rejected the API key.', 'advanced-form-integration' );
        }
        /* translators: %d: HTTP status code */
        return new WP_Error( 'successai_http_' . $code, $message ? $message : sprintf( __( 'Success.ai returned HTTP %d.', 'advanced-form-integration' ), $code ) );
    }

    return is_array( $body ) ? $body : array();
}

if ( ! function_exists( 'adfoin_successai_request' ) ) :
/**
 * Call the Success.ai v2 API.
 *
 * @param string $endpoint Path under /v2/.
 * @param string $method   HTTP verb.
 * @param mixed  $data     Body (POST/PUT/PATCH) or query (GET).
 * @param array  $record   Submission record for logging.
 * @param string $cred_id  Saved credential id.
 *
 * @return array|WP_Error
 */
function adfoin_successai_request( $endpoint, $method = 'GET', $data = array(), $record = array(), $cred_id = '' ) {
    $api_key = '';

    if ( $cred_id && function_exists( 'adfoin_get_credentials_by_id' ) ) {
        $credentials = adfoin_get_credentials_by_id( 'successai', $cred_id );
        if ( is_array( $credentials ) && isset( $credentials['apiKey'] ) ) {
            $api_key = trim( (string) $credentials['apiKey'] );
        }
    }

    if ( ! $api_key ) {
        return new WP_Error( 'successai_missing_key', __( 'Success.ai API key is missing.', 'advanced-form-integration' ) );
    }

    $url    = 'https://api.success.ai/v2/' . ltrim( $endpoint, '/' );
    $method = strtoupper( $method );

    $args = array(
        'timeout' => 30,
        'method'  => $method,
        'headers' => array(
            'x-api-key' => $api_key,
            'Accept'    => 'application/json',
        ),
    );

    if ( 'GET' === $method ) {
        if ( is_array( $data ) && ! empty( $data ) ) {
            $url = add_query_arg( array_map( 'rawurlencode', $data ), $url );
        }
    } else {
        $args['headers']['Content-Type'] = 'application/json';
        $args['body']                    = wp_json_encode( $data );
    }

    $response = wp_remote_request( $url, $args );

    if ( $record ) {
        $log_args                         = $args;
        $log_args['headers']['x-api-key'] = '***';
        adfoin_add_to_log( $response, $url, $log_args, $record );
    }

    return $response;
}
endif;
