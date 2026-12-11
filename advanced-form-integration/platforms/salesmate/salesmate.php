<?php

add_filter( 'adfoin_action_providers', 'adfoin_salesmate_actions', 10, 1 );

function adfoin_salesmate_actions( $actions ) {
    $actions['salesmate'] = array(
        'title' => __( 'Salesmate', 'advanced-form-integration' ),
        'tasks' => array(
            'create_contact' => __( 'Create Contact (Basic)', 'advanced-form-integration' ),
        ),
    );

    return $actions;
}

add_filter( 'adfoin_settings_tabs', 'adfoin_salesmate_settings_tab', 10, 1 );

function adfoin_salesmate_settings_tab( $providers ) {
    $providers['salesmate'] = __( 'Salesmate', 'advanced-form-integration' );

    return $providers;
}

add_action( 'adfoin_settings_view', 'adfoin_salesmate_settings_view', 10, 1 );

function adfoin_salesmate_settings_view( $current_tab ) {
    if ( 'salesmate' !== $current_tab ) {
        return;
    }

    $title = __( 'Salesmate', 'advanced-form-integration' );
    $key   = 'salesmate';

    $arguments = wp_json_encode( array(
        'platform' => $key,
        'fields'   => array(
            array( 'key' => 'domain', 'label' => __( 'Salesmate Domain (without https://)', 'advanced-form-integration' ), 'hidden' => false ),
            array( 'key' => 'accessToken', 'label' => __( 'Access Token', 'advanced-form-integration' ), 'hidden' => true ),
        ),
    ) );

    $instructions = sprintf(
        '<ol>
            <li><strong>%1$s</strong>
                <ol>
                    <li>%2$s</li>
                    <li>%3$s</li>
                    <li>%4$s</li>
                </ol>
            </li>
            <li><strong>%5$s</strong>
                <ol>
                    <li>%6$s</li>
                    <li>%7$s</li>
                </ol>
            </li>
        </ol>
        <p>%8$s</p>',
        esc_html__( 'Get your Access Token', 'advanced-form-integration' ),
        esc_html__( 'Log in to Salesmate, click your profile picture and choose Go to my account.', 'advanced-form-integration' ),
        esc_html__( 'Open the Access Key tab and copy the Session Token.', 'advanced-form-integration' ),
        esc_html__( 'Note your workspace domain (for example, mycompany.salesmate.io).', 'advanced-form-integration' ),
        esc_html__( 'Configure AFI', 'advanced-form-integration' ),
        esc_html__( 'Click Add Account, enter a title, the domain (without https://) and paste the token as the Access Token.', 'advanced-form-integration' ),
        esc_html__( 'Save the account. Repeat to add more workspaces or users.', 'advanced-form-integration' ),
        esc_html__( 'Upgrade to Salesmate [PRO] to assign tags, owners, and deals, or to trigger built-in sequences.', 'advanced-form-integration' )
    );

    echo adfoin_platform_settings_template( $title, $key, $arguments, $instructions ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

add_action( 'adfoin_action_fields', 'adfoin_salesmate_action_fields' );

function adfoin_salesmate_action_fields() {
    ?>
    <script type="text/template" id="salesmate-action-template">
        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e( 'Map Fields', 'advanced-form-integration' ); ?></th>
                <td></td>
            </tr>

            <tr class="alternate">
                <td scope="row-title">
                    <label><?php esc_html_e( 'Salesmate Credentials', 'advanced-form-integration' ); ?></label>
                </td>
                <td>
                    <select name="fieldData[credId]" v-model="fielddata.credId">
                        <option value=""><?php esc_html_e( 'Select credentials…', 'advanced-form-integration' ); ?></option>
                        <?php adfoin_salesmate_credentials_list(); ?>
                    </select>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=advanced-form-integration-settings&tab=salesmate' ) ); ?>" target="_blank" style="margin-left: 10px; text-decoration: none;"><span class="dashicons dashicons-admin-settings" style="margin-top: 3px;"></span> <?php esc_html_e( 'Manage Accounts', 'advanced-form-integration' ); ?></a>
                </td>
            </tr>

            <editable-field v-for="field in fields"
                v-bind:key="field.value"
                v-bind:field="field"
                v-bind:trigger="trigger"
                v-bind:action="action"
                v-bind:fielddata="fielddata"></editable-field>
            <?php adfoin_pro_feature_notice( 'create_contact', 'Salesmate [PRO]', 'tags and custom fields' ); ?>

            <tr class="alternate">
                <th scope="row"><?php esc_html_e( 'Need more fields?', 'advanced-form-integration' ); ?></th>
                <td>
                    <p><?php printf( __( 'Upgrade to <a href="%s" target="_blank" rel="noopener">Salesmate [PRO]</a> to add tags, owner assignments, custom fields, and deal creation.', 'advanced-form-integration' ), esc_url( admin_url( 'admin.php?page=advanced-form-integration-settings-pricing' ) ) ); ?></p>
                </td>
            </tr>
        </table>
    </script>
    <?php
}

add_action( 'wp_ajax_adfoin_get_salesmate_credentials', 'adfoin_get_salesmate_credentials' );

function adfoin_get_salesmate_credentials() {
    adfoin_verify_nonce();

    wp_send_json_success( adfoin_read_credentials( 'salesmate' ) );
}

add_action( 'wp_ajax_adfoin_save_salesmate_credentials', 'adfoin_save_salesmate_credentials' );

function adfoin_save_salesmate_credentials() {

    adfoin_verify_nonce();

    if ( isset( $_POST['platform'] ) && 'salesmate' === $_POST['platform'] ) {
        $data = isset( $_POST['data'] ) ? adfoin_array_map_recursive( 'sanitize_text_field', wp_unslash( $_POST['data'] ) ) : array();
        adfoin_save_credentials( 'salesmate', $data );
    }

    wp_send_json_success();
}

add_action( 'wp_ajax_adfoin_get_salesmate_fields', 'adfoin_get_salesmate_fields' );

function adfoin_get_salesmate_fields() {
    adfoin_verify_nonce();

    $fields = array(
        array( 'key' => 'firstName', 'value' => __( 'First Name', 'advanced-form-integration' ) ),
        array( 'key' => 'lastName', 'value' => __( 'Last Name', 'advanced-form-integration' ) ),
        array( 'key' => 'email', 'value' => __( 'Email', 'advanced-form-integration' ), 'required' => true ),
        array( 'key' => 'jobTitle', 'value' => __( 'Job Title', 'advanced-form-integration' ) ),
        array( 'key' => 'phone', 'value' => __( 'Phone', 'advanced-form-integration' ) ),
        array( 'key' => 'mobile', 'value' => __( 'Mobile', 'advanced-form-integration' ) ),
        array( 'key' => 'website', 'value' => __( 'Website', 'advanced-form-integration' ) ),
    );

    wp_send_json_success( $fields );
}

add_action( 'adfoin_salesmate_job_queue', 'adfoin_salesmate_job_queue', 10, 1 );

function adfoin_salesmate_job_queue( $data ) {
    adfoin_salesmate_send_data( $data['record'], $data['posted_data'] );
}

function adfoin_salesmate_send_data( $record, $posted_data ) {
    $record_data = json_decode( $record['data'], true );

    if ( adfoin_check_conditional_logic( $record_data['action_data']['cl'] ?? array(), $posted_data ) ) {
        return;
    }

    $data    = isset( $record_data['field_data'] ) ? $record_data['field_data'] : array();
    $cred_id = isset( $data['credId'] ) ? $data['credId'] : '';

    if ( ! $cred_id ) {
        return;
    }

    $fields = array();
    foreach ( $data as $key => $value ) {
        if ( 'credId' === $key ) {
            continue;
        }

        $parsed = adfoin_get_parsed_values( $value, $posted_data );
        if ( '' !== $parsed && null !== $parsed ) {
            $fields[ $key ] = $parsed;
        }
    }

    if ( empty( $fields['email'] ) ) {
        return;
    }

    $payload = adfoin_salesmate_prepare_contact_payload( $fields );

    adfoin_salesmate_request( 'contacts', 'POST', $payload, $record, $cred_id );
}

if ( ! function_exists( 'adfoin_salesmate_request' ) ) :
function adfoin_salesmate_request( $endpoint, $method = 'GET', $data = array(), $record = array(), $cred_id = '' ) {
    $credentials = adfoin_get_credentials_by_id( 'salesmate', $cred_id );

    if ( ! $credentials ) {
        return new WP_Error( 'missing_credentials', __( 'Salesmate credentials not found.', 'advanced-form-integration' ) );
    }

    $domain       = adfoin_salesmate_normalize_domain( isset( $credentials['domain'] ) ? $credentials['domain'] : '' );
    $access_token = isset( $credentials['accessToken'] ) ? trim( $credentials['accessToken'] ) : '';

    if ( ! $domain || ! $access_token ) {
        return new WP_Error( 'missing_auth', __( 'Salesmate domain or access token missing.', 'advanced-form-integration' ) );
    }

    // Legacy endpoint names (v1) map to the current v4 endpoints.
    $legacy = array(
        'contacts'  => 'contact/v4',
        'deals'     => 'deal/v4',
        'companies' => 'company/v4',
    );
    $endpoint = ltrim( $endpoint, '/' );
    if ( isset( $legacy[ $endpoint ] ) ) {
        $endpoint = $legacy[ $endpoint ];
    }

    $url = 'https://' . $domain . '/apis/' . $endpoint;

    $args = array(
        'timeout' => 30,
        'method'  => $method,
        'headers' => array(
            'Content-Type' => 'application/json',
            'accessToken'  => $access_token,
            'x-linkname'   => $domain,
        ),
    );

    if ( in_array( strtoupper( $method ), array( 'POST', 'PUT', 'PATCH' ), true ) ) {
        $args['body'] = wp_json_encode( $data );
    }

    $response = wp_remote_request( $url, $args );

    if ( $record ) {
        adfoin_add_to_log( $response, $url, $args, $record );
    }

    return $response;
}
endif;

if ( ! function_exists( 'adfoin_salesmate_normalize_domain' ) ) :
function adfoin_salesmate_normalize_domain( $domain ) {
    $domain = strtolower( trim( (string) $domain ) );
    $domain = preg_replace( '#^https?://#', '', $domain );
    $domain = trim( preg_replace( '#/.*$#', '', $domain ) );

    if ( $domain && false === strpos( $domain, '.' ) ) {
        $domain .= '.salesmate.io';
    }

    return $domain;
}
endif;

if ( ! function_exists( 'adfoin_salesmate_get_base_url' ) ) :
function adfoin_salesmate_get_base_url( $domain ) {
    return 'https://' . adfoin_salesmate_normalize_domain( $domain ) . '/apis';
}
endif;

if ( ! function_exists( 'adfoin_salesmate_prepare_contact_payload' ) ) :
function adfoin_salesmate_prepare_contact_payload( $fields ) {
    $email      = $fields['email'] ?? '';
    $first_name = $fields['firstName'] ?? '';
    $last_name  = $fields['lastName'] ?? '';

    // Salesmate requires a last name.
    if ( '' === $last_name ) {
        $last_name = '' !== $first_name ? $first_name : ( $email ? strstr( $email, '@', true ) : '' );
        if ( $last_name === $first_name ) {
            $first_name = '';
        }
    }

    $payload = array(
        'firstName' => $first_name,
        'lastName'  => $last_name,
        'email'     => $email,
    );

    $map = array(
        'jobTitle' => 'designation',
        'phone'    => 'phone',
        'mobile'   => 'mobile',
        'website'  => 'website',
    );

    foreach ( $map as $field => $key ) {
        if ( isset( $fields[ $field ] ) && '' !== $fields[ $field ] ) {
            $payload[ $key ] = $fields[ $field ];
        }
    }

    return $payload;
}
endif;

function adfoin_salesmate_credentials_list() {
    foreach ( adfoin_read_credentials( 'salesmate' ) as $option ) {
        printf( '<option value="%s">%s</option>', esc_attr( $option['id'] ), esc_html( $option['title'] ) );
    }
}
