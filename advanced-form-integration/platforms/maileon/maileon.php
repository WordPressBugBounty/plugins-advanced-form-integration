<?php

add_filter( 'adfoin_action_providers', 'adfoin_maileon_actions', 10, 1 );

function adfoin_maileon_actions( $actions ) {

    $actions['maileon'] = [
        'title' => __( 'Maileon', 'advanced-form-integration' ),
        'tasks' => [
            'subscribe'   => __( 'Add Contact', 'advanced-form-integration' ),
        ]
    ];

    return $actions;
}

add_filter( 'adfoin_settings_tabs', 'adfoin_maileon_settings_tab', 10, 1 );

function adfoin_maileon_settings_tab( $providers ) {
    $providers['maileon'] = __( 'Maileon', 'advanced-form-integration' );

    return $providers;
}

add_action( 'adfoin_settings_view', 'adfoin_maileon_settings_view', 10, 1 );

function adfoin_maileon_settings_view( $current_tab ) {
    if( $current_tab != 'maileon' ) {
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
            'placeholder'   => __( 'Enter API Key', 'advanced-form-integration' ),
            'show_in_table' => true,
        ),
    );

    $instructions = sprintf(
        '<ol><li>%s</li><li>%s</li><li>%s</li></ol>',
        __( 'Go to Settings > API Keys in Maileon.', 'advanced-form-integration' ),
        __( 'Create a new API Key (v1).', 'advanced-form-integration' ),
        __( 'Paste the API Key below and save.', 'advanced-form-integration' )
    );

    ADFOIN_Account_Manager::render_settings_view( 'maileon', __( 'Maileon', 'advanced-form-integration' ), $fields, $instructions );
}

add_action( 'wp_ajax_adfoin_get_maileon_credentials', 'adfoin_get_maileon_credentials', 10, 0 );
function adfoin_get_maileon_credentials() {
    if ( ! class_exists( 'ADFOIN_Account_Manager' ) ) {
        require_once plugin_dir_path( __FILE__ ) . '../../includes/class-adfoin-account-manager.php';
    }
    ADFOIN_Account_Manager::ajax_get_credentials_list( 'maileon' );
}

add_action( 'wp_ajax_adfoin_save_maileon_credentials', 'adfoin_save_maileon_credentials', 10, 0 );
function adfoin_save_maileon_credentials() {
    if ( ! class_exists( 'ADFOIN_Account_Manager' ) ) {
        require_once plugin_dir_path( __FILE__ ) . '../../includes/class-adfoin-account-manager.php';
    }
    ADFOIN_Account_Manager::ajax_save_credentials( 'maileon', array( 'apiKey' ) );
}

// Legacy single-account import: surfaces old `adfoin_maileon_*` options
// as a Legacy Account record when the new credentials store is empty.
add_action( 'plugins_loaded', function() {
    if ( class_exists( 'ADFOIN_Account_Manager' ) ) {
        ADFOIN_Account_Manager::register_legacy_option_importer( 'maileon', array(
            'apiKey' => 'adfoin_maileon_api_key',
        ) );
    }
}, 20 );

add_action( 'adfoin_action_fields', 'adfoin_maileon_action_fields' );

function adfoin_maileon_action_fields() {
    adfoin_maileon_render_action_fields();
}

function adfoin_maileon_render_action_fields( $pro = false ) {
    $platform = $pro ? 'maileonpro' : 'maileon';
    ?>
    <script type="text/template" id="<?php echo esc_attr( $platform ); ?>-action-template">
        <table class="form-table">
            <tr valign="top" v-if="action.task == 'subscribe'">
                <th scope="row">
                    <?php esc_attr_e( 'Account', 'advanced-form-integration' ); ?>
                </th>
                <td scope="row">
                    <select name="fieldData[credId]" v-model="fielddata.credId" @change="handleAccountChange">
                        <option value=""><?php _e( 'Select Account...', 'advanced-form-integration' ); ?></option>
                        <option v-for="cred in credentialsList" :key="cred.id" :value="cred.id">{{ cred.title }}</option>
                    </select>
                    <a href="<?php echo admin_url( 'admin.php?page=advanced-form-integration-settings&tab=maileon' ); ?>" target="_blank" style="margin-left: 10px; text-decoration: none;"><span class="dashicons dashicons-admin-settings" style="margin-top: 3px;"></span> <?php esc_html_e( 'Manage Accounts', 'advanced-form-integration' ); ?></a>
                    <div class="afi-spinner" v-bind:class="{'is-active': credentialLoading}"></div>
                    <p class="description" v-if="credentialError" style="color: #b32d2e;">{{ credentialError }}</p>
                </td>
            </tr>

            <tr valign="top" v-if="action.task == 'subscribe'">
                <th scope="row">
                    <?php esc_attr_e( 'Map Fields', 'advanced-form-integration' ); ?>
                </th>
                <td scope="row">
                    <div class="afi-spinner" v-bind:class="{'is-active': fieldLoading}"></div>
                    <p class="description" v-if="fieldError" style="color: #b32d2e;">{{ fieldError }}</p>
                    <?php if ( ! $pro ) { ?>
                        <p class="description" v-if="legacyCustomFields.length"><?php esc_html_e( 'Your existing custom-field mappings are preserved. Adding new custom fields requires Maileon [PRO].', 'advanced-form-integration' ); ?></p>
                    <?php } ?>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'subscribe'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Permission', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <select name="fieldData[permission]" v-model="fielddata.permission">
                        <option value="1"> <?php _e( 'No Permission', 'advanced-form-integration' ); ?> </option>
                        <option value="2"> <?php _e( 'Single opt-in', 'advanced-form-integration' ); ?> </option>
                        <option value="3"> <?php _e( 'Confirmed opt-in', 'advanced-form-integration' ); ?> </option>
                        <option value="4"> <?php _e( 'Double opt-in', 'advanced-form-integration' ); ?> </option>
                        <option value="5"> <?php _e( 'Double opt-in plus', 'advanced-form-integration' ); ?> </option>
                        <option value="6"> <?php _e( 'Other', 'advanced-form-integration' ); ?> </option>                        
                    </select>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'subscribe'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Double opt-in', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <input type="checkbox" name="fieldData[doi]" value="true" v-model="fielddata.doi">
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'subscribe'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Double opt-in plus', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <input type="checkbox" name="fieldData[doiplus]" value="true" v-model="fielddata.doiplus">
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'subscribe'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Update existing contact', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <input type="checkbox" name="fieldData[update]" value="true" v-model="fielddata.update">
                </td>
            </tr>

            <editable-field v-for="field in fields" v-bind:key="field.value" v-bind:field="field" v-bind:trigger="trigger" v-bind:action="action" v-bind:fielddata="fielddata"></editable-field>
            <?php
            if ( ! $pro ) {
                adfoin_pro_feature_notice( 'subscribe', 'Maileon [PRO]', 'custom fields, external IDs and DOI mailing selection' );
            }
            ?>
        </table>
    </script>
    <?php
}

/*
 * maileon API Request
 */
function adfoin_maileon_request( $endpoint, $method = 'GET', $data = [], $record = [], $cred_id = '' ) {
    $credentials = adfoin_get_credentials_by_id( 'maileon', $cred_id );
    $api_key     = isset( $credentials['apiKey'] ) ? $credentials['apiKey'] : '';

    // Backward compatibility: fall back to old option
    if ( ! $api_key && '' === $cred_id ) {
        $api_key = get_option( 'adfoin_maileon_api_key' ) ? get_option( 'adfoin_maileon_api_key' ) : '';
    }

    if ( ! $api_key ) {
        $error = new WP_Error( 'missing_api_key', __( 'Maileon API key not found. Check the selected Maileon account.', 'advanced-form-integration' ) );
        if ( $record ) {
            adfoin_add_to_log( $error, '', array(), $record );
        }
        return $error;
    }

    $url     = 'https://api.maileon.com/1.0/' . $endpoint;

    $args = [
        'method'  => $method,
        'timeout' => 30,
        'headers' => [
            'Content-Type'    => 'application/vnd.maileon.api+json',
            'Accept'          => 'application/vnd.maileon.api+xml; charset=utf-8',
            'Authorization' => 'Basic ' . base64_encode( $api_key ),
        ]
    ];

    if ( 'POST' === $method || 'PUT' === $method ) {
        $args['body'] = wp_json_encode( (object) $data );
    }

    $response = wp_remote_request( $url, $args );

    if ( $record ) {
        $log_args = $args;
        $log_args['headers']['Authorization'] = '[REDACTED]';
        adfoin_add_to_log( $response, $url, $log_args, $record );
    }

    if ( is_wp_error( $response ) ) {
        return $response;
    }

    $status = (int) wp_remote_retrieve_response_code( $response );
    if ( $status < 200 || $status >= 300 ) {
        return new WP_Error(
            'maileon_http_error',
            sprintf( __( 'Maileon returned HTTP %d. Check the API key, its permissions, and the mapped fields.', 'advanced-form-integration' ), $status ),
            array( 'status' => $status )
        );
    }

    return $response;
}

add_action( 'wp_ajax_adfoin_get_maileon_fields', 'adfoin_get_maileon_fields' );

function adfoin_get_maileon_fields() {
    adfoin_verify_nonce();

    $fields = adfoin_maileon_standard_fields();
    // Only expose the custom mappings already present on this free feed.
    // Sending them remains supported, including on cron and log resends.
    $keys = isset( $_POST['customFields'] ) && is_array( $_POST['customFields'] ) ? wp_unslash( $_POST['customFields'] ) : array();
    foreach ( array_unique( array_filter( $keys, 'is_string' ) ) as $key ) {
        $field = adfoin_maileon_custom_field_definition( $key );
        if ( $field ) {
            $fields[] = $field;
        }
    }

    wp_send_json_success( $fields );
}

function adfoin_maileon_standard_fields() {
    return array(
        array( 'key' => 'email', 'value' => __( 'Email', 'advanced-form-integration' ), 'required' => true ),
        array( 'key' => 'firstName', 'value' => __( 'First Name', 'advanced-form-integration' ), 'api' => 'FIRSTNAME' ),
        array( 'key' => 'lastName', 'value' => __( 'Last Name', 'advanced-form-integration' ), 'api' => 'LASTNAME' ),
        array( 'key' => 'fullName', 'value' => __( 'Full Name', 'advanced-form-integration' ), 'api' => 'FULLNAME' ),
        array( 'key' => 'salutation', 'value' => __( 'Salutation', 'advanced-form-integration' ), 'api' => 'SALUTATION' ),
        array( 'key' => 'title', 'value' => __( 'Title', 'advanced-form-integration' ), 'api' => 'TITLE' ),
        array( 'key' => 'organization', 'value' => __( 'Organization', 'advanced-form-integration' ), 'api' => 'ORGANIZATION' ),
        array( 'key' => 'gender', 'value' => __( 'Gender', 'advanced-form-integration' ), 'api' => 'GENDER', 'description' => 'm, f, d' ),
        array( 'key' => 'birthday', 'value' => __( 'Birthday', 'advanced-form-integration' ), 'api' => 'BIRTHDAY', 'data_type' => 'date', 'description' => 'YYYY-MM-DD' ),
        array( 'key' => 'nameDay', 'value' => __( 'Name Day', 'advanced-form-integration' ), 'api' => 'NAMEDAY', 'data_type' => 'date', 'description' => 'YYYY-MM-DD' ),
        array( 'key' => 'address', 'value' => __( 'Address', 'advanced-form-integration' ), 'api' => 'ADDRESS' ),
        array( 'key' => 'houseNumber', 'value' => __( 'House Number', 'advanced-form-integration' ), 'api' => 'HNR' ),
        array( 'key' => 'city', 'value' => __( 'City', 'advanced-form-integration' ), 'api' => 'CITY' ),
        array( 'key' => 'zip', 'value' => __( 'ZIP', 'advanced-form-integration' ), 'api' => 'ZIP' ),
        array( 'key' => 'region', 'value' => __( 'Region', 'advanced-form-integration' ), 'api' => 'REGION' ),
        array( 'key' => 'state', 'value' => __( 'State', 'advanced-form-integration' ), 'api' => 'STATE' ),
        array( 'key' => 'country', 'value' => __( 'Country', 'advanced-form-integration' ), 'api' => 'COUNTRY' ),
        array( 'key' => 'locale', 'value' => __( 'Locale', 'advanced-form-integration' ), 'api' => 'LOCALE', 'description' => 'en, en_GB, de_DE' ),
        array( 'key' => 'src', 'value' => __( 'Source', 'advanced-form-integration' ) ),
    );
}

function adfoin_maileon_custom_field_definition( $key ) {
    $parts = explode( '__', $key, 3 );
    if ( count( $parts ) !== 3 || 'custom' !== $parts[0] || '' === $parts[2] || ! in_array( $parts[1], array( 'string', 'boolean', 'integer', 'float', 'date' ), true ) ) {
        return false;
    }

    $hints = array(
        'string'  => __( 'Text, maximum 255 characters.', 'advanced-form-integration' ),
        'boolean' => __( 'true/false, yes/no, or 1/0.', 'advanced-form-integration' ),
        'integer' => __( 'Whole number, from -2147483648 to 2147483647.', 'advanced-form-integration' ),
        'float'   => __( 'Number using a dot as the decimal separator.', 'advanced-form-integration' ),
        'date'    => 'YYYY-MM-DD',
    );

    return array( 'key' => $key, 'value' => $parts[2], 'description' => $hints[ $parts[1] ] );
}

function adfoin_maileon_read_xml( $response ) {
    if ( is_wp_error( $response ) ) {
        return $response;
    }
    if ( ! function_exists( 'simplexml_load_string' ) ) {
        return new WP_Error( 'maileon_missing_xml', __( 'Maileon requires the PHP SimpleXML extension.', 'advanced-form-integration' ) );
    }

    $previous = libxml_use_internal_errors( true );
    $xml      = simplexml_load_string( wp_remote_retrieve_body( $response ), 'SimpleXMLElement', LIBXML_NONET );
    libxml_clear_errors();
    libxml_use_internal_errors( $previous );

    if ( false === $xml ) {
        return new WP_Error( 'maileon_invalid_xml', __( 'Maileon returned an invalid XML response.', 'advanced-form-integration' ) );
    }

    return $xml;
}

function adfoin_get_maileon_custom_fields( $cred_id = '' ) {
    $xml = adfoin_maileon_read_xml( adfoin_maileon_request( 'contacts/fields/custom', 'GET', array(), array(), $cred_id ) );
    if ( is_wp_error( $xml ) ) {
        return $xml;
    }
    if ( 'custom_fields' !== $xml->getName() ) {
        return new WP_Error( 'maileon_invalid_fields', __( 'Maileon returned an unexpected custom-fields response.', 'advanced-form-integration' ) );
    }

    $fields = array();
    foreach ( $xml->custom_field as $field ) {
        $definition = adfoin_maileon_custom_field_definition( 'custom__' . (string) $field->type . '__' . (string) $field->name );
        if ( $definition ) {
            $fields[] = $definition;
        }
    }
    return $fields;
}

add_action( 'adfoin_maileon_job_queue', 'adfoin_maileon_job_queue', 10, 1 );

function adfoin_maileon_job_queue( $data ) {
    adfoin_maileon_send_data( $data['record'], $data['posted_data'] );
}

/*
 * Handles sending data to maileon API
 */
function adfoin_maileon_send_data( $record, $posted_data, $pro = false ) {
    $record_data = json_decode( isset( $record['data'] ) ? $record['data'] : '', true );

    if ( ! is_array( $record_data ) || empty( $record_data['field_data'] ) || ! is_array( $record_data['field_data'] ) || 'subscribe' !== ( $record['task'] ?? '' ) ) {
        return;
    }
    if ( adfoin_check_conditional_logic( $record_data['action_data']['cl'] ?? array(), $posted_data ) ) {
        return;
    }

    $data = $record_data['field_data'];
    $cred_id = isset( $data['credId'] ) ? $data['credId'] : '';

    // Backward compatibility: if no credId, use first available credential
    if ( empty( $cred_id ) ) {
        $all_credentials = adfoin_read_credentials( 'maileon' );
        if ( ! empty( $all_credentials ) ) {
            $cred_id = $all_credentials[0]['id'];
        }
    }

    $email = adfoin_maileon_field_value( $data, 'email', $posted_data );
    if ( ! is_email( $email ) ) {
        adfoin_add_to_log( new WP_Error( 'maileon_invalid_email', __( 'A valid Maileon email address is required.', 'advanced-form-integration' ) ), '', array(), $record );
        return;
    }

    $payload = array();
    foreach ( adfoin_maileon_standard_fields() as $field ) {
        if ( empty( $field['api'] ) ) {
            continue;
        }
        $value = adfoin_maileon_field_value( $data, $field['key'], $posted_data );
        if ( '' === $value ) {
            continue;
        }
        $value = adfoin_maileon_validate_value( $value, $field['data_type'] ?? 'string' );
        if ( is_wp_error( $value ) ) {
            adfoin_maileon_log_field_error( $value, $field['value'], $record );
            return;
        }
        if ( 'GENDER' === $field['api'] && ! in_array( $value, array( 'm', 'f', 'd' ), true ) ) {
            adfoin_maileon_log_field_error( new WP_Error( 'maileon_invalid_gender', __( 'Use m, f, or d.', 'advanced-form-integration' ) ), $field['value'], $record );
            return;
        }
        if ( 'LOCALE' === $field['api'] && ! preg_match( '/^[a-z]{2}(?:_[A-Z]{2})?$/D', $value ) ) {
            adfoin_maileon_log_field_error( new WP_Error( 'maileon_invalid_locale', __( 'Use a language code such as en or en_GB.', 'advanced-form-integration' ) ), $field['value'], $record );
            return;
        }
        $payload['standard_fields'][ $field['api'] ] = $value;
    }

    // Legacy free mappings use these same keys. Do not gate their execution.
    foreach ( $data as $key => $mapping ) {
        if ( ! adfoin_maileon_custom_field_definition( $key ) ) {
            continue;
        }
        $value = adfoin_maileon_field_value( $data, $key, $posted_data );
        if ( '' === $value ) {
            continue;
        }
        list( , $type, $name ) = explode( '__', $key, 3 );
        $value = adfoin_maileon_validate_value( $value, $type );
        if ( is_wp_error( $value ) ) {
            adfoin_maileon_log_field_error( $value, $name, $record );
            return;
        }
        $payload['custom_fields'][ $name ] = $value;
    }

    $permission = adfoin_maileon_field_value( $data, 'permission', $posted_data );
    $query = array(
        'permission' => in_array( $permission, array( '1', '2', '3', '4', '5', '6' ), true ) ? $permission : '1',
        'sync_mode'  => adfoin_maileon_is_enabled( $data['update'] ?? false ) ? 1 : 2,
        'doi'        => adfoin_maileon_is_enabled( $data['doi'] ?? false ) ? 'true' : 'false',
    );
    if ( 'true' === $query['doi'] ) {
        $query['doiplus'] = adfoin_maileon_is_enabled( $data['doiplus'] ?? false ) ? 'true' : 'false';
        $mailing = $pro ? adfoin_maileon_field_value( $data, 'doimailing', $posted_data ) : '';
        if ( '' !== $mailing ) {
            $query['doimailing'] = $mailing;
        }
    }
    $source = adfoin_maileon_field_value( $data, 'src', $posted_data );
    if ( '' !== $source ) {
        $query['src'] = $source;
    }

    $external_id = $pro ? adfoin_maileon_field_value( $data, 'externalId', $posted_data ) : '';
    $endpoint    = 'contacts/email/' . rawurlencode( $email );
    if ( '' !== $external_id ) {
        $endpoint         = 'contacts/externalid/' . rawurlencode( $external_id );
        $payload['email'] = $email;
    }

    // POST supports create/update atomically and respects sync_mode and DOI.
    return adfoin_maileon_request( add_query_arg( $query, $endpoint ), 'POST', $payload, $record, $cred_id );
}

function adfoin_maileon_field_value( $data, $key, $posted_data ) {
    if ( ! isset( $data[ $key ] ) || ! is_scalar( $data[ $key ] ) ) {
        return '';
    }
    $value = adfoin_get_parsed_values( (string) $data[ $key ], $posted_data );
    return is_scalar( $value ) ? trim( (string) $value ) : '';
}

function adfoin_maileon_is_enabled( $value ) {
    return is_scalar( $value ) && in_array( strtolower( (string) $value ), array( '1', 'true', 'yes', 'on' ), true );
}

function adfoin_maileon_log_field_error( $error, $name, $record ) {
    adfoin_add_to_log(
        new WP_Error( 'maileon_invalid_field', sprintf( __( 'Maileon field "%1$s": %2$s', 'advanced-form-integration' ), $name, $error->get_error_message() ) ),
        '', array(), $record
    );
}

function adfoin_maileon_validate_value( $value, $type ) {
    switch ( $type ) {
        case 'boolean':
            $value = strtolower( $value );
            if ( in_array( $value, array( 'true', 'yes', '1', 'on' ), true ) ) {
                return true;
            }
            if ( in_array( $value, array( 'false', 'no', '0', 'off' ), true ) ) {
                return false;
            }
            break;
        case 'integer':
            if ( preg_match( '/^[+-]?\d+$/D', $value ) && (float) $value >= -2147483648 && (float) $value <= 2147483647 ) {
                return (int) $value;
            }
            break;
        case 'float':
            if ( is_numeric( $value ) && is_finite( (float) $value ) ) {
                return (float) $value;
            }
            break;
        case 'date':
            if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D', $value ) ) {
                break;
            }
            $format = strlen( $value ) === 10 ? 'Y-m-d' : 'Y-m-d H:i:s';
            $date   = DateTime::createFromFormat( '!' . $format, $value );
            if ( $date && $date->format( $format ) === $value ) {
                return $date->format( 'Y-m-d' );
            }
            break;
        case 'string':
            if ( preg_match( '//u', $value ) && preg_match_all( '/./us', $value ) <= 255 ) {
                return $value;
            }
            break;
    }
    return new WP_Error( 'maileon_invalid_value', __( 'The value does not match the field type or exceeds Maileon’s field limits.', 'advanced-form-integration' ) );
}

function adfoin_maileon_contact_exists( $email, $cred_id = '' ) {
    $xml = adfoin_maileon_read_xml( adfoin_maileon_request( 'contacts/email/' . rawurlencode( $email ), 'GET', array(), array(), $cred_id ) );
    return ! is_wp_error( $xml ) && isset( $xml->email ) && 0 === strcasecmp( (string) $xml->email, $email );
}
