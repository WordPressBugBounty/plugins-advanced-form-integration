<?php

/**
 * Positive User (User.com) — formerly Sarbacane for new accounts.
 *
 * "Add / Update Contact": finds the contact by email, updates it or creates
 * it, then adds it to the selected list.
 *
 * - Base URL:  https://{app}.user.com/api/public/ (trailing slash required)
 * - Auth:      Authorization: Token {key}, Accept: *\/*; version=2
 * - Find:      GET  users/search/?email=   (200 user, 404 none)
 * - Create:    POST users/
 * - Update:    PUT  users/{id}/
 * - List add:  POST users/{id}/add_to_list/ { "list": id }
 * - Lists:     GET  lists/ (cursor pagination via "next")
 *
 * @link https://apidocs.user.com/
 */

add_filter( 'adfoin_action_providers', 'adfoin_usercom_actions', 10, 1 );

function adfoin_usercom_actions( $actions ) {
    $actions['usercom'] = array(
        'title' => __( 'Positive User (User.com)', 'advanced-form-integration' ),
        'tasks' => array(
            'add_contact' => __( 'Add / Update Contact', 'advanced-form-integration' ),
        ),
    );
    return $actions;
}

add_filter( 'adfoin_settings_tabs', 'adfoin_usercom_settings_tab', 10, 1 );

function adfoin_usercom_settings_tab( $providers ) {
    $providers['usercom'] = __( 'Positive User', 'advanced-form-integration' );
    return $providers;
}

function adfoin_usercom_credential_fields() {
    return array(
        array(
            'name'          => 'appDomain',
            'label'         => __( 'App Domain', 'advanced-form-integration' ),
            'type'          => 'text',
            'required'      => true,
            'show_in_table' => true,
            'placeholder'   => 'yourcompany.user.com',
            'description'   => __( 'The address you use to open your Positive User app, e.g. yourcompany.user.com.', 'advanced-form-integration' ),
        ),
        array(
            'name'     => 'apiKey',
            'label'    => __( 'API Key', 'advanced-form-integration' ),
            'type'     => 'text',
            'required' => true,
            'mask'     => true,
        ),
    );
}

add_action( 'adfoin_settings_view', 'adfoin_usercom_settings_view', 10, 1 );

function adfoin_usercom_settings_view( $current_tab ) {
    if ( 'usercom' !== $current_tab ) {
        return;
    }

    if ( ! class_exists( 'ADFOIN_Account_Manager' ) ) {
        require_once plugin_dir_path( __FILE__ ) . '../../includes/class-adfoin-account-manager.php';
    }

    $instructions = sprintf(
        '<ol><li>%s</li><li>%s</li><li>%s</li><li>%s</li></ol>',
        esc_html__( 'In Positive User (User.com), go to Workspace Settings > API & Integrations > Public API and click New API Key.', 'advanced-form-integration' ),
        esc_html__( 'Give it a name, set the scope to "All" (the integration needs to read and write contacts), and choose an expiry date.', 'advanced-form-integration' ),
        esc_html__( 'Copy the key when it is shown: it is only displayed once.', 'advanced-form-integration' ),
        esc_html__( 'Paste it below together with your app domain (the address of your app, e.g. yourcompany.user.com).', 'advanced-form-integration' )
    );

    ADFOIN_Account_Manager::render_settings_view( 'usercom', __( 'Positive User', 'advanced-form-integration' ), adfoin_usercom_credential_fields(), $instructions );
}

add_action( 'wp_ajax_adfoin_get_usercom_credentials', 'adfoin_get_usercom_credentials', 10, 0 );

function adfoin_get_usercom_credentials() {
    if ( ! class_exists( 'ADFOIN_Account_Manager' ) ) {
        require_once plugin_dir_path( __FILE__ ) . '../../includes/class-adfoin-account-manager.php';
    }
    ADFOIN_Account_Manager::ajax_get_credentials_list( 'usercom' );
}

add_action( 'wp_ajax_adfoin_save_usercom_credentials', 'adfoin_save_usercom_credentials', 10, 0 );

function adfoin_save_usercom_credentials() {
    if ( ! class_exists( 'ADFOIN_Account_Manager' ) ) {
        require_once plugin_dir_path( __FILE__ ) . '../../includes/class-adfoin-account-manager.php';
    }
    ADFOIN_Account_Manager::ajax_save_credentials( 'usercom', array(
        'appDomain' => 'text',
        'apiKey'    => 'token',
    ) );
}

function adfoin_usercom_credentials_list() {
    foreach ( adfoin_read_credentials( 'usercom' ) as $option ) {
        printf( '<option value="%s">%s</option>', esc_attr( $option['id'] ), esc_html( $option['title'] ) );
    }
}

/**
 * The app's host, e.g. "yourcompany.user.com", from whatever the user
 * pasted (bare name, host or full URL). Only *.user.com hosts are accepted,
 * so the API key is never sent anywhere else.
 */
function adfoin_usercom_host( $domain ) {
    $domain = strtolower( trim( (string) $domain ) );

    if ( '' === $domain ) {
        return '';
    }

    if ( false !== strpos( $domain, '://' ) ) {
        $domain = (string) wp_parse_url( $domain, PHP_URL_HOST );
    } else {
        $domain = preg_replace( '#[/?\#].*$#', '', $domain );
    }

    if ( false === strpos( $domain, '.' ) ) {
        $domain .= '.user.com';
    }

    return preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*\.user\.com$/', $domain ) ? $domain : '';
}

/**
 * Request to the User.com public API.
 *
 * @param string $endpoint Path after /api/public/, or a full URL on the
 *                         account's own host (pagination "next" links).
 * @return array|WP_Error
 */
function adfoin_usercom_request( $endpoint, $method = 'GET', $data = array(), $record = array(), $cred_id = '' ) {
    $credentials = adfoin_get_credentials_by_id( 'usercom', $cred_id );
    $host        = adfoin_usercom_host( $credentials['appDomain'] ?? '' );
    $api_key     = $credentials['apiKey'] ?? '';

    if ( ! $host || ! $api_key ) {
        return new WP_Error( 'usercom_credentials', __( 'Positive User app domain or API key is missing or invalid.', 'advanced-form-integration' ) );
    }

    $base = 'https://' . $host . '/api/public/';

    if ( 0 === strpos( $endpoint, 'https://' ) ) {
        if ( wp_parse_url( $endpoint, PHP_URL_HOST ) !== $host ) {
            return new WP_Error( 'usercom_host', __( 'Unexpected Positive User host.', 'advanced-form-integration' ) );
        }
        $url = $endpoint;
    } else {
        $url = $base . ltrim( $endpoint, '/' );
    }

    $method = strtoupper( $method );
    $args   = array(
        'timeout' => 30,
        'method'  => $method,
        'headers' => array(
            'Authorization' => 'Token ' . $api_key,
            'Accept'        => '*/*; version=2',
            'Content-Type'  => 'application/json',
        ),
    );

    if ( in_array( $method, array( 'POST', 'PUT', 'PATCH' ), true ) ) {
        $args['body'] = wp_json_encode( (object) $data );
    } elseif ( $data ) {
        $url = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $data ) ), $url );
    }

    $response = wp_remote_request( $url, $args );

    // 10 requests/second per workspace: wait briefly and retry once on 429.
    if ( ! is_wp_error( $response ) && 429 === (int) wp_remote_retrieve_response_code( $response ) ) {
        sleep( 2 );
        $response = wp_remote_request( $url, $args );
    }

    if ( $record ) {
        $args['headers']['Authorization'] = 'Token ***';
        adfoin_add_to_log( $response, $url, $args, $record );
    }

    return $response;
}

/**
 * Decoded JSON body when the response status is 2xx, otherwise WP_Error.
 */
function adfoin_usercom_body( $response ) {
    if ( is_wp_error( $response ) ) {
        return $response;
    }

    $code = (int) wp_remote_retrieve_response_code( $response );
    $body = json_decode( wp_remote_retrieve_body( $response ), true );

    if ( $code < 200 || $code >= 300 ) {
        $message = is_array( $body ) && isset( $body['detail'] ) ? $body['detail'] : sprintf( 'HTTP %d', $code );
        return new WP_Error( 'usercom_http_' . $code, $message );
    }

    return is_array( $body ) ? $body : array();
}

add_action( 'wp_ajax_adfoin_get_usercom_lists', 'adfoin_get_usercom_lists', 10, 0 );

function adfoin_get_usercom_lists() {
    adfoin_verify_nonce();

    $cred_id = isset( $_POST['credId'] ) ? sanitize_text_field( wp_unslash( $_POST['credId'] ) ) : '';
    $lists   = array();
    $next    = 'lists/';

    for ( $page = 0; $next && $page < 20; $page++ ) {
        $body = adfoin_usercom_body( adfoin_usercom_request( $next, 'GET', array(), array(), $cred_id ) );

        if ( is_wp_error( $body ) ) {
            if ( $page > 0 && 'usercom_http_404' === $body->get_error_code() ) {
                break; // Empty last page.
            }
            wp_send_json_error( array( 'message' => $body->get_error_message() ) );
        }

        foreach ( (array) ( $body['results'] ?? array() ) as $list ) {
            if ( isset( $list['id'] ) ) {
                $lists[ $list['id'] ] = $list['name'] ?? (string) $list['id'];
            }
        }

        $next = $body['next'] ?? '';
    }

    wp_send_json_success( $lists );
}

/**
 * Contact id for this email, '' when none, or WP_Error.
 */
function adfoin_usercom_find_user( $email, $cred_id ) {
    $response = adfoin_usercom_request( 'users/search/', 'GET', array( 'email' => $email ), array(), $cred_id );

    if ( ! is_wp_error( $response ) && 404 === (int) wp_remote_retrieve_response_code( $response ) ) {
        return '';
    }

    $body = adfoin_usercom_body( $response );

    if ( is_wp_error( $body ) ) {
        return $body;
    }

    return $body['id'] ?? '';
}

/**
 * Create or update the contact, then add it to the list.
 *
 * @param array $contact Contact attributes (email, first_name, …; Pro adds
 *                       custom attributes as top-level keys).
 * @param array $extra   'list' => list id, 'tags' => string[] (Pro).
 * @return int|string Contact id, or '' on failure.
 */
function adfoin_usercom_save_contact( $contact, $extra, $record, $cred_id ) {
    $existing_id = adfoin_usercom_find_user( $contact['email'], $cred_id );

    if ( is_wp_error( $existing_id ) ) {
        adfoin_log_skipped_action( $record, 'Positive User', sprintf( __( 'Contact lookup failed: %s', 'advanced-form-integration' ), $existing_id->get_error_message() ) );
        return '';
    }

    if ( $existing_id ) {
        $response = adfoin_usercom_request( 'users/' . rawurlencode( $existing_id ) . '/', 'PUT', $contact, $record, $cred_id );
    } else {
        $response = adfoin_usercom_request( 'users/', 'POST', $contact, $record, $cred_id );
    }

    $body       = adfoin_usercom_body( $response );
    $contact_id = is_wp_error( $body ) ? '' : ( $body['id'] ?? $existing_id );

    if ( ! $contact_id ) {
        return '';
    }

    if ( ! empty( $extra['list'] ) ) {
        adfoin_usercom_request( 'users/' . rawurlencode( $contact_id ) . '/add_to_list/', 'POST', array( 'list' => (int) $extra['list'] ), $record, $cred_id );
    }

    if ( ! empty( $extra['tags'] ) ) {
        adfoin_usercom_request( 'users/' . rawurlencode( $contact_id ) . '/add_many_tags/', 'POST', array( 'tag_names' => array_values( $extra['tags'] ) ), $record, $cred_id );
    }

    return $contact_id;
}

/**
 * Standard contact fields shared by the free and Pro actions.
 */
function adfoin_usercom_standard_contact( $field_data, $posted_data ) {
    $contact = array();

    foreach ( array( 'email' => 'email', 'firstName' => 'first_name', 'lastName' => 'last_name', 'phone' => 'phone_number' ) as $local => $remote ) {
        if ( empty( $field_data[ $local ] ) ) {
            continue;
        }
        $value = trim( (string) adfoin_get_parsed_values( $field_data[ $local ], $posted_data ) );
        if ( '' !== $value ) {
            $contact[ $remote ] = in_array( $remote, array( 'first_name', 'last_name' ), true ) ? mb_substr( $value, 0, 40 ) : $value;
        }
    }

    return $contact;
}

add_action( 'adfoin_usercom_job_queue', 'adfoin_usercom_job_queue', 10, 1 );

function adfoin_usercom_job_queue( $data ) {
    adfoin_usercom_send_data( $data['record'], $data['posted_data'] );
}

function adfoin_usercom_send_data( $record, $posted_data ) {
    if ( 'add_contact' !== ( $record['task'] ?? '' ) ) {
        return;
    }

    $record_data = json_decode( $record['data'], true );

    if ( adfoin_check_conditional_logic( $record_data['action_data']['cl'] ?? array(), $posted_data ) ) {
        return;
    }

    $field_data = $record_data['field_data'] ?? array();
    $cred_id    = $field_data['credId'] ?? '';

    if ( ! $cred_id ) {
        return;
    }

    $contact = adfoin_usercom_standard_contact( $field_data, $posted_data );

    if ( empty( $contact['email'] ) || ! is_email( $contact['email'] ) ) {
        adfoin_log_skipped_action( $record, 'Positive User', __( 'Contact not sent: no valid email address was submitted.', 'advanced-form-integration' ) );
        return;
    }

    adfoin_usercom_save_contact( $contact, array( 'list' => $field_data['listId'] ?? '' ), $record, $cred_id );
}

add_action( 'adfoin_action_fields', 'adfoin_usercom_action_fields' );

function adfoin_usercom_action_fields() {
    adfoin_usercom_render_action_template( 'usercom' );
}

/**
 * Shared template for the free and Pro actions.
 */
function adfoin_usercom_render_action_template( $platform ) {
    ?>
    <script type="text/template" id="<?php echo esc_attr( $platform ); ?>-action-template">
        <table class="form-table" v-if="action.task == 'add_contact'">
            <tr>
                <th scope="row"><?php esc_html_e( 'Map Fields', 'advanced-form-integration' ); ?></th>
                <td><div class="afi-spinner" v-bind:class="{'is-active': fieldsLoading}"></div></td>
            </tr>
            <tr class="alternate">
                <td scope="row-title"><label><?php esc_html_e( 'Positive User Account', 'advanced-form-integration' ); ?></label></td>
                <td>
                    <select name="fieldData[credId]" v-model="fielddata.credId">
                        <option value=""><?php esc_html_e( 'Select Account...', 'advanced-form-integration' ); ?></option>
                        <?php adfoin_usercom_credentials_list(); ?>
                    </select>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=advanced-form-integration-settings&tab=usercom' ) ); ?>" target="_blank" style="margin-left: 10px; text-decoration: none;"><span class="dashicons dashicons-admin-settings" style="margin-top: 3px;"></span> <?php esc_html_e( 'Manage Accounts', 'advanced-form-integration' ); ?></a>
                </td>
            </tr>
            <tr class="alternate">
                <td scope="row-title"><label><?php esc_html_e( 'List', 'advanced-form-integration' ); ?></label></td>
                <td>
                    <select name="fieldData[listId]" v-model="fielddata.listId">
                        <option value=""><?php esc_html_e( 'Do not add to a list', 'advanced-form-integration' ); ?></option>
                        <option v-for="(name, id) in fielddata.lists" :value="id">{{ name }}</option>
                    </select>
                    <div class="afi-spinner" v-bind:class="{'is-active': listLoading}"></div>
                    <p class="description" v-if="listError">{{ listError }}</p>
                </td>
            </tr>
            <editable-field v-for="field in fields" v-bind:key="field.value" v-bind:field="field" v-bind:trigger="trigger" v-bind:action="action" v-bind:fielddata="fielddata"></editable-field>
            <?php if ( 'usercom' === $platform ) { adfoin_pro_feature_notice( 'add_contact', 'Positive User [PRO]', 'custom attributes and tags' ); } ?>
        </table>
    </script>
    <?php
}
