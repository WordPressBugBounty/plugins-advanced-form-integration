<?php

/**
 * Clio — Create Contact via POST /api/v4/contacts, Create Matter via
 * POST /api/v4/matters (linked to a client contact found/created by email).
 *
 * Multi-account OAuth via AFI's OAuth Manager popup flow.
 * Auth: Bearer {access_token}; tokens refreshed automatically. Clio is
 * multi-region — the OAuth endpoints AND the API base both live on the
 * account's region host (app.clio.com / eu.app.clio.com / ca.app.clio.com /
 * au.app.clio.com); mixing regions returns errors.
 *
 * @link https://docs.developers.clio.com/api-docs/authorization/
 * @link https://docs.developers.clio.com/api-reference/
 */

class ADFOIN_Clio extends Advanced_Form_Integration_OAuth2 {

    protected $platform_slug = 'clio';

    public $region = 'us';

    private static $instance;

    public static function get_instance() {
        if ( empty( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'rest_api_init', array( $this, 'create_webhook_route' ) );

        add_filter( 'adfoin_action_providers', array( $this, 'register_actions' ), 10, 1 );
        add_filter( 'adfoin_settings_tabs', array( $this, 'register_settings_tab' ), 10, 1 );
        add_action( 'adfoin_settings_view', array( $this, 'settings_view' ), 10, 1 );
        add_action( 'adfoin_action_fields', array( $this, 'action_fields' ), 10, 1 );

        add_action( 'wp_ajax_adfoin_get_clio_credentials', array( $this, 'ajax_get_credentials' ), 10, 0 );
        add_action( 'wp_ajax_adfoin_save_clio_credentials', array( $this, 'ajax_save_credentials' ), 10, 0 );
        add_action( 'wp_ajax_adfoin_test_clio_connection', array( $this, 'ajax_test_connection' ), 10, 0 );
    }

    public function register_actions( $actions ) {
        $actions['clio'] = array(
            'title' => __( 'Clio', 'advanced-form-integration' ),
            'tasks' => array(
                'create_contact' => __( 'Create Contact', 'advanced-form-integration' ),
                'create_matter'  => __( 'Create Matter', 'advanced-form-integration' ),
            ),
        );
        return $actions;
    }

    public function register_settings_tab( $providers ) {
        $providers['clio'] = __( 'Clio', 'advanced-form-integration' );
        return $providers;
    }

    public function settings_view( $current_tab ) {
        if ( 'clio' !== $current_tab ) {
            return;
        }

        $redirect_uri = $this->get_redirect_uri();

        $fields = array(
            array(
                'name'          => 'client_id',
                'label'         => __( 'Client ID', 'advanced-form-integration' ),
                'type'          => 'text',
                'required'      => true,
                'mask'          => true,
                'show_in_table' => true,
            ),
            array(
                'name'          => 'client_secret',
                'label'         => __( 'Client Secret', 'advanced-form-integration' ),
                'type'          => 'text',
                'required'      => false,
                'mask'          => true,
                'show_in_table' => true,
                'placeholder'   => __( 'Leave blank to keep current', 'advanced-form-integration' ),
            ),
            array(
                'name'          => 'region',
                'label'         => __( 'Region', 'advanced-form-integration' ),
                'type'          => 'select',
                'required'      => false,
                'show_in_table' => false,
                'options'       => array(
                    'us' => 'United States (app.clio.com)',
                    'eu' => 'Europe (eu.app.clio.com)',
                    'ca' => 'Canada (ca.app.clio.com)',
                    'au' => 'Australia (au.app.clio.com)',
                ),
            ),
        );

        $instructions  = '<ol class="afi-instructions-list">';
        $instructions .= '<li>' . sprintf( __( 'Sign in to the %s with your Clio account and create a new application. Use the portal for the region your Clio account is in.', 'advanced-form-integration' ), '<a target="_blank" rel="noopener noreferrer" href="https://developers.clio.com/apps">Clio Developer Portal</a>' ) . '</li>';
        $instructions .= '<li>' . __( 'Enter a name and your website URL, and paste the Redirect URI below into the Redirect URIs field.', 'advanced-form-integration' ) . '</li>';
        $instructions .= '<li><code class="afi-code-block">' . esc_html( $redirect_uri ) . '</code></li>';
        $instructions .= '<li>' . __( 'Under App Permissions, give Read/Write access to Contacts, Matters and Notes, and Read access to Users and Practice Areas (the matching groups may be named differently).', 'advanced-form-integration' ) . '</li>';
        $instructions .= '<li>' . __( 'Copy the App Key (Client ID) and App Secret (Client Secret) into the Add Account form here, choose your region, then click Save & Authorize.', 'advanced-form-integration' ) . '</li>';
        $instructions .= '</ol>';

        $config = array(
            'show_status' => true,
            'enable_test' => true,
            'modal_title' => __( 'Connect Clio', 'advanced-form-integration' ),
            'submit_text' => __( 'Save & Authorize', 'advanced-form-integration' ),
        );

        if ( ! class_exists( 'ADFOIN_OAuth_Manager' ) ) {
            require_once plugin_dir_path( __FILE__ ) . '../../includes/class-adfoin-oauth-manager.php';
        }

        ADFOIN_OAuth_Manager::render_oauth_settings_view(
            'clio',
            __( 'Clio', 'advanced-form-integration' ),
            $fields,
            $instructions,
            $config
        );
    }

    public function action_fields() {
        ?>
        <script type="text/template" id="clio-action-template">
            <table class="form-table">
                <tr valign="top" v-if="action.task == 'create_contact' || action.task == 'create_matter'">
                    <th scope="row"><?php esc_attr_e( 'Map Fields', 'advanced-form-integration' ); ?></th>
                    <td><div class="afi-spinner" v-bind:class="{'is-active': fieldsLoading}"></div></td>
                </tr>
                <tr valign="top" class="alternate" v-if="action.task == 'create_contact' || action.task == 'create_matter'">
                    <td scope="row-title"><label><?php esc_attr_e( 'Clio Account', 'advanced-form-integration' ); ?></label></td>
                    <td>
                        <select name="fieldData[credId]" v-model="fielddata.credId" @change="getFields">
                            <option value=""><?php esc_html_e( 'Select Account...', 'advanced-form-integration' ); ?></option>
                            <option v-for="cred in credentialsList" :value="cred.id">{{ cred.title }}</option>
                        </select>
                        <span v-if="credentialLoading"><img src="<?php echo esc_url( admin_url( 'images/spinner-2x.gif' ) ); ?>" style="width:20px;vertical-align:middle;" /></span>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=advanced-form-integration-settings&tab=clio' ) ); ?>" target="_blank" style="margin-left: 10px; text-decoration: none; vertical-align: middle;">
                            <span class="dashicons dashicons-admin-settings" style="margin-top: 3px;"></span> <?php esc_html_e( 'Manage Accounts', 'advanced-form-integration' ); ?>
                        </a>
                    </td>
                </tr>
                <editable-field v-for="field in fields" v-bind:key="field.value" v-bind:field="field" v-bind:trigger="trigger" v-bind:action="action" v-bind:fielddata="fielddata"></editable-field>
                <?php adfoin_pro_feature_notice( 'create_contact', 'Clio [PRO]', 'Clio custom fields, attorneys and billable settings' ); ?>
            </table>
        </script>
        <?php
    }

    public function create_webhook_route() {
        register_rest_route( 'advancedformintegration', '/clio', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_webhook_data' ),
            'permission_callback' => '__return_true',
        ) );
    }

    /**
     * REST callback hit by Clio with ?code=…&state=…. Resolves the saved
     * credential, exchanges the code for tokens, and closes the popup with
     * a success/failure message.
     */
    public function get_webhook_data( $request ) {
        $params = $request->get_params();
        $code   = isset( $params['code'] )  ? trim( $params['code'] )  : '';
        $state  = isset( $params['state'] ) ? trim( $params['state'] ) : '';

        $context = self::consume_oauth_state( $state, 'clio' );
        $cred_id = $context ? $context['cred_id'] : '';

        if ( ! class_exists( 'ADFOIN_OAuth_Manager' ) ) {
            require_once plugin_dir_path( __FILE__ ) . '../../includes/class-adfoin-oauth-manager.php';
        }

        if ( ! $code || ! $cred_id ) {
            ADFOIN_OAuth_Manager::handle_callback_close_popup( false, __( 'OAuth state invalid or expired. Please try again.', 'advanced-form-integration' ) );
            exit;
        }

        $this->cred_id = $cred_id;

        $found = false;
        foreach ( adfoin_read_credentials( 'clio' ) as $entry ) {
            if ( ( $entry['id'] ?? '' ) === $cred_id ) {
                $this->client_id     = $entry['client_id']     ?? $entry['clientId']     ?? '';
                $this->client_secret = $entry['client_secret'] ?? $entry['clientSecret'] ?? '';
                $this->region        = $entry['region']        ?? 'us';
                $found = true;
                break;
            }
        }

        if ( ! $found || ! $this->client_id || ! $this->client_secret ) {
            ADFOIN_OAuth_Manager::handle_callback_close_popup( false, __( 'Credential not found or incomplete.', 'advanced-form-integration' ) );
            exit;
        }

        $response = $this->request_token( $code );

        $success = false;
        $message = __( 'Unknown error.', 'advanced-form-integration' );

        if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
            $body = json_decode( wp_remote_retrieve_body( $response ), true );
            if ( ! empty( $body['access_token'] ) ) {
                $success = true;
                $message = __( 'Connected successfully!', 'advanced-form-integration' );
            } else {
                $message = $body['error'] ?? __( 'Token exchange failed.', 'advanced-form-integration' );
            }
        } elseif ( is_wp_error( $response ) ) {
            $message = $response->get_error_message();
        }

        ADFOIN_OAuth_Manager::handle_callback_close_popup( $success, $message );
        exit;
    }

    public function ajax_get_credentials() {
        adfoin_verify_nonce();
        wp_send_json_success( $this->safe_credentials_list() );
    }

    public function ajax_save_credentials() {
        adfoin_verify_nonce();

        $platform    = 'clio';
        $credentials = adfoin_read_credentials( $platform );
        if ( ! is_array( $credentials ) ) {
            $credentials = array();
        }

        // Deletion path.
        if ( isset( $_POST['delete_index'] ) ) {
            $index = intval( wp_unslash( $_POST['delete_index'] ) );
            if ( isset( $credentials[ $index ] ) ) {
                unset( $credentials[ $index ] );
                adfoin_save_credentials( $platform, array_values( $credentials ) );
                wp_send_json_success( array( 'message' => 'Deleted' ) );
            }
            wp_send_json_error( __( 'Invalid index', 'advanced-form-integration' ) );
        }

        $id            = isset( $_POST['id'] )            ? sanitize_text_field( wp_unslash( $_POST['id'] ) )            : '';
        $title         = isset( $_POST['title'] )         ? sanitize_text_field( wp_unslash( $_POST['title'] ) )         : '';
        $client_id     = isset( $_POST['client_id'] )     ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) )     : '';
        $client_secret = isset( $_POST['client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['client_secret'] ) ) : '';
        $region        = isset( $_POST['region'] )        ? sanitize_text_field( wp_unslash( $_POST['region'] ) )        : 'us';

        if ( empty( $id ) ) {
            $id = wp_generate_uuid4();
        }

        // Locate any existing record so we can preserve hidden values
        // (client_secret is never re-sent from the browser on update).
        $existing = null;
        foreach ( $credentials as $cred ) {
            if ( ( $cred['id'] ?? '' ) === $id ) {
                $existing = $cred;
                break;
            }
        }

        if ( $existing ) {
            if ( '' === $client_id && ! empty( $existing['client_id'] ) ) {
                $client_id = $existing['client_id'];
            }
            if ( '' === $client_secret && ! empty( $existing['client_secret'] ) ) {
                $client_secret = $existing['client_secret'];
            }
        } elseif ( '' === $client_id || '' === $client_secret ) {
            wp_send_json_error( array( 'message' => __( 'Client ID and Client Secret are required.', 'advanced-form-integration' ) ) );
        }

        $new_data = array(
            'id'            => $id,
            'title'         => $title,
            'client_id'     => $client_id,
            'client_secret' => $client_secret,
            'region'        => $region,
            'access_token'  => '',
            'refresh_token' => '',
        );

        $found = false;
        foreach ( $credentials as &$cred ) {
            if ( ( $cred['id'] ?? '' ) === $id ) {
                // Preserve tokens when nothing material changed.
                $same = ( ( $cred['client_id'] ?? '' ) === $client_id )
                    && ( ( $cred['client_secret'] ?? '' ) === $client_secret )
                    && ( ( $cred['region'] ?? 'us' ) === $region );

                if ( $same ) {
                    $new_data['access_token']  = $cred['access_token']  ?? '';
                    $new_data['refresh_token'] = $cred['refresh_token'] ?? '';
                }
                $cred  = $new_data;
                $found = true;
                break;
            }
        }
        unset( $cred );

        if ( ! $found ) {
            $credentials[] = $new_data;
        }

        adfoin_save_credentials( $platform, $credentials );

        $auth_url = add_query_arg( array(
            'response_type' => 'code',
            'client_id'     => $client_id,
            'redirect_uri'  => $this->get_redirect_uri(),
            'state'         => self::issue_oauth_state( 'clio', $id ),
        ), $this->get_oauth_endpoint( 'authorize', $region ) );

        wp_send_json_success( array( 'auth_url' => $auth_url ) );
    }

    public function ajax_test_connection() {
        $this->run_test_connection_ajax( function () {
            return $this->clio_request( 'users/who_am_i.json', 'GET' );
        } );
    }

    protected function get_redirect_uri() {
        return site_url( '/wp-json/advancedformintegration/clio' );
    }

    protected function get_accounts_base( $region = 'us' ) {
        $map = array(
            'us' => 'https://app.clio.com',
            'eu' => 'https://eu.app.clio.com',
            'ca' => 'https://ca.app.clio.com',
            'au' => 'https://au.app.clio.com',
        );
        return $map[ $region ] ?? $map['us'];
    }

    protected function get_oauth_endpoint( $path = 'authorize', $region = '' ) {
        return trailingslashit( $this->get_accounts_base( $region ?: $this->region ) ) . 'oauth/' . $path;
    }

    protected function get_apis_base_url() {
        return trailingslashit( $this->get_accounts_base( $this->region ) ) . 'api/v4/';
    }

    protected function request_token( $authorization_code ) {
        $response = wp_remote_post( esc_url_raw( $this->get_oauth_endpoint( 'token' ) ), array(
            'timeout' => 30,
            'body'    => array(
                'code'          => $authorization_code,
                'client_id'     => $this->client_id,
                'client_secret' => $this->client_secret,
                'redirect_uri'  => $this->get_redirect_uri(),
                'grant_type'    => 'authorization_code',
            ),
        ) );

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( ! empty( $body['access_token'] ) ) {
            $this->apply_token_response( $body );
        }

        $this->save_data();

        return $response;
    }

    protected function refresh_token() {
        if ( empty( $this->refresh_token ) ) {
            return null;
        }

        $response = wp_remote_post( esc_url_raw( $this->get_oauth_endpoint( 'token' ) ), array(
            'timeout' => 30,
            'body'    => array(
                'refresh_token' => $this->refresh_token,
                'client_id'     => $this->client_id,
                'client_secret' => $this->client_secret,
                'grant_type'    => 'refresh_token',
            ),
        ) );

        $code = (int) wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( 401 === $code ) {
            $this->access_token  = null;
            $this->refresh_token = null;
            $this->mark_connection_failed( 'refresh_token_revoked' );
        } elseif ( 200 === $code && ! empty( $body['access_token'] ) ) {
            $this->apply_token_response( $body );
        }

        $this->save_data();

        return $response;
    }

    protected function save_data() {
        if ( ! empty( $this->cred_id ) ) {
            $this->persist_token_to_credential( array(
                'region' => $this->region,
            ) );
        }
    }

    public function set_credentials( $cred_id ) {
        $credentials = $this->get_credentials_by_id( $cred_id );
        if ( empty( $credentials ) ) {
            return false;
        }

        $this->cred_id       = $credentials['id'] ?? $cred_id;
        $this->client_id     = $credentials['client_id']     ?? $credentials['clientId']     ?? '';
        $this->client_secret = $credentials['client_secret'] ?? $credentials['clientSecret'] ?? '';
        $this->access_token  = $credentials['access_token']  ?? $credentials['accessToken']  ?? '';
        $this->refresh_token = $credentials['refresh_token'] ?? $credentials['refreshToken'] ?? '';
        $this->region         = $credentials['region']        ?? 'us';
        $this->token_expires  = isset( $credentials['tokenExpires'] ) ? (int) $credentials['tokenExpires'] : 0;

        return true;
    }

    public function get_credentials_by_id( $cred_id ) {
        if ( ! $cred_id ) {
            return array();
        }

        foreach ( adfoin_read_credentials( 'clio' ) as $single ) {
            if ( ( $single['id'] ?? '' ) === $cred_id ) {
                return $single;
            }
        }

        return array();
    }

    public function get_credentials_list() {
        foreach ( adfoin_read_credentials( 'clio' ) as $option ) {
            printf( '<option value="%s">%s</option>', esc_attr( $option['id'] ), esc_html( $option['title'] ?? '' ) );
        }
    }

    public function clio_request( $endpoint, $method = 'GET', $data = array(), $record = array() ) {
        $url    = $this->get_apis_base_url() . ltrim( $endpoint, '/' );
        $method = strtoupper( $method );

        $args = array(
            'timeout' => 30,
            'method'  => $method,
            'headers' => array(
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ),
        );

        if ( in_array( $method, array( 'POST', 'PUT', 'PATCH' ), true ) ) {
            $args['body'] = wp_json_encode( $data );
        } elseif ( 'GET' === $method && ! empty( $data ) && is_array( $data ) ) {
            $url = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $data ) ), $url );
        }

        return $this->remote_request( $url, $args, $record );
    }

    /**
     * Inject Authorization: Bearer and refresh once on 401.
     */
    protected function remote_request( $url, $request = array(), $record = array() ) {
        // Shared refresh-and-retry: refreshes once per call on 401 and
        // rebuilds the Bearer header from the new token.
        $response = $this->request_with_token_refresh( $url, $request, null, $sent_args );

        if ( $record ) {
            adfoin_add_to_log( $response, $url, $sent_args, $record );
        }

        return $response;
    }

    /**
     * Contacts created by this request, keyed by account and lowercase
     * email, so a second action on the same submission (e.g. Create Matter
     * after Create Contact) reuses them.
     */
    private static $created_contacts = array();

    public function remember_contact( $email, $contact_id ) {
        $email = strtolower( trim( (string) $email ) );
        if ( '' !== $email && $contact_id ) {
            self::$created_contacts[ $this->cred_id . '|' . $email ] = $contact_id;
        }
    }

    /**
     * Contact id whose email exactly matches $email, or ''.
     *
     * Clio's `query` search is fuzzy (names and emails), so results are
     * checked for an exact match. It is also indexed with a delay: a contact
     * created seconds ago is not found yet, so recently created contacts
     * are checked as well.
     */
    public function find_contact_by_email( $email ) {
        $email = strtolower( trim( (string) $email ) );
        if ( '' === $email ) {
            return '';
        }

        $key = $this->cred_id . '|' . $email;
        if ( isset( self::$created_contacts[ $key ] ) ) {
            return self::$created_contacts[ $key ];
        }

        $id = $this->match_contact_email( array( 'query' => $email, 'limit' => 25 ), $email );

        if ( ! $id ) {
            $id = $this->match_contact_email( array(
                'created_since' => gmdate( 'Y-m-d\TH:i:s\Z', time() - 30 * MINUTE_IN_SECONDS ),
                'limit'         => 200,
            ), $email );
        }

        return $id;
    }

    /**
     * First contact in a contacts.json listing with exactly this email.
     */
    private function match_contact_email( $params, $email ) {
        $params['fields'] = 'id,primary_email_address,email_addresses{address}';

        $response = $this->clio_request( 'contacts.json', 'GET', $params );

        if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
            return '';
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        foreach ( (array) ( $body['data'] ?? array() ) as $contact ) {
            $addresses = array( $contact['primary_email_address'] ?? '' );
            foreach ( (array) ( $contact['email_addresses'] ?? array() ) as $address ) {
                $addresses[] = $address['address'] ?? '';
            }
            foreach ( $addresses as $address ) {
                if ( strtolower( trim( (string) $address ) ) === $email ) {
                    return $contact['id'];
                }
            }
        }

        return '';
    }

    /**
     * Id of the Company contact named $name, created when missing. A Person
     * can only be linked to a company by id.
     */
    public function find_or_create_company( $name, $record = array() ) {
        $name = trim( (string) $name );
        if ( '' === $name ) {
            return '';
        }

        $response = $this->clio_request( 'contacts.json', 'GET', array(
            'type'   => 'Company',
            'query'  => $name,
            'fields' => 'id,name',
            'limit'  => 25,
        ) );

        if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
            $body = json_decode( wp_remote_retrieve_body( $response ), true );
            foreach ( (array) ( $body['data'] ?? array() ) as $company ) {
                if ( 0 === strcasecmp( trim( (string) ( $company['name'] ?? '' ) ), $name ) ) {
                    return $company['id'];
                }
            }
        }

        $created = $this->clio_request( 'contacts.json?fields=id', 'POST', array( 'data' => array( 'type' => 'Company', 'name' => $name ) ), $record );

        return adfoin_clio_response_id( $created );
    }

    /**
     * Practice area id by name (case-insensitive), or ''.
     */
    public function find_practice_area_id( $name ) {
        $name = trim( (string) $name );
        if ( '' === $name ) {
            return '';
        }
        if ( ctype_digit( $name ) ) {
            return (int) $name;
        }

        $response = $this->clio_request( 'practice_areas.json', 'GET', array( 'fields' => 'id,name', 'limit' => 200 ) );

        if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
            return '';
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        foreach ( (array) ( $body['data'] ?? array() ) as $area ) {
            if ( 0 === strcasecmp( trim( (string) ( $area['name'] ?? '' ) ), $name ) ) {
                return $area['id'];
            }
        }

        return '';
    }

    /**
     * Clio user id by email, or ''. Used for responsible / originating
     * attorneys.
     */
    public function find_user_id_by_email( $email ) {
        $email = strtolower( trim( (string) $email ) );
        if ( '' === $email ) {
            return '';
        }
        if ( ctype_digit( $email ) ) {
            return (int) $email;
        }

        $response = $this->clio_request( 'users.json', 'GET', array( 'fields' => 'id,email', 'limit' => 200 ) );

        if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
            return '';
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        foreach ( (array) ( $body['data'] ?? array() ) as $user ) {
            if ( strtolower( trim( (string) ( $user['email'] ?? '' ) ) ) === $email ) {
                return $user['id'];
            }
        }

        return '';
    }
}

ADFOIN_Clio::get_instance();

add_action( 'wp_ajax_adfoin_get_clio_fields', 'adfoin_get_clio_fields' );
function adfoin_get_clio_fields() {
    adfoin_verify_nonce();

    $task = isset( $_POST['task'] ) ? sanitize_text_field( wp_unslash( $_POST['task'] ) ) : 'create_contact';

    wp_send_json_success( adfoin_clio_base_fields( $task ) );
}

/**
 * Field list shared by the free and Pro actions.
 */
function adfoin_clio_base_fields( $task ) {
    if ( 'create_matter' === $task ) {
        return array(
            array( 'key' => 'description',     'value' => __( 'Matter Description', 'advanced-form-integration' ), 'required' => true, 'description' => '' ),
            array( 'key' => 'client_email',    'value' => __( 'Client Email', 'advanced-form-integration' ), 'required' => true, 'description' => __( 'The matter is linked to the contact with this email. If none exists, a contact is created.', 'advanced-form-integration' ) ),
            array( 'key' => 'client_first_name', 'value' => __( 'Client First Name', 'advanced-form-integration' ), 'description' => __( 'Used when a new client contact is created.', 'advanced-form-integration' ) ),
            array( 'key' => 'client_last_name',  'value' => __( 'Client Last Name', 'advanced-form-integration' ), 'description' => __( 'Used when a new client contact is created.', 'advanced-form-integration' ) ),
            array( 'key' => 'client_phone',    'value' => __( 'Client Phone', 'advanced-form-integration' ), 'description' => __( 'Used when a new client contact is created.', 'advanced-form-integration' ) ),
            array( 'key' => 'practiceArea',    'value' => __( 'Practice Area', 'advanced-form-integration' ), 'description' => __( 'Name of an existing practice area in Clio.', 'advanced-form-integration' ) ),
            array( 'key' => 'status',          'value' => __( 'Status', 'advanced-form-integration' ), 'description' => __( 'Open, Pending or Closed. Default: Open.', 'advanced-form-integration' ) ),
            array( 'key' => 'openDate',        'value' => __( 'Open Date', 'advanced-form-integration' ), 'description' => 'YYYY-MM-DD' ),
            array( 'key' => 'clientReference', 'value' => __( 'Client Reference', 'advanced-form-integration' ), 'description' => '' ),
            array( 'key' => 'location',        'value' => __( 'Location', 'advanced-form-integration' ), 'description' => '' ),
            array( 'key' => 'note',            'value' => __( 'Note', 'advanced-form-integration' ), 'description' => __( 'Added to the matter as a note.', 'advanced-form-integration' ) ),
        );
    }

    return array(
        array( 'key' => 'firstName',  'value' => __( 'First Name', 'advanced-form-integration' ), 'description' => '' ),
        array( 'key' => 'middleName', 'value' => __( 'Middle Name', 'advanced-form-integration' ), 'description' => '' ),
        array( 'key' => 'lastName',   'value' => __( 'Last Name', 'advanced-form-integration' ), 'description' => '' ),
        array( 'key' => 'email',      'value' => __( 'Email', 'advanced-form-integration' ), 'description' => __( 'An existing contact with this email is updated instead of creating a duplicate.', 'advanced-form-integration' ) ),
        array( 'key' => 'emailType',  'value' => __( 'Email Type', 'advanced-form-integration' ), 'description' => 'Work, Home or Other' ),
        array( 'key' => 'phone',      'value' => __( 'Phone', 'advanced-form-integration' ), 'description' => '' ),
        array( 'key' => 'phoneType',  'value' => __( 'Phone Type', 'advanced-form-integration' ), 'description' => 'Work, Home, Mobile, Fax or Other' ),
        array( 'key' => 'type',       'value' => __( 'Contact Type', 'advanced-form-integration' ), 'description' => __( 'Person or Company. Default: Person.', 'advanced-form-integration' ) ),
        array( 'key' => 'company',    'value' => __( 'Company', 'advanced-form-integration' ), 'description' => __( 'For a Person, links (or creates) a Company contact with this name. For a Company, it is the company name.', 'advanced-form-integration' ) ),
        array( 'key' => 'jobTitle',   'value' => __( 'Job Title', 'advanced-form-integration' ), 'description' => '' ),
        array( 'key' => 'street',     'value' => __( 'Street', 'advanced-form-integration' ), 'description' => '' ),
        array( 'key' => 'city',       'value' => __( 'City', 'advanced-form-integration' ), 'description' => '' ),
        array( 'key' => 'province',   'value' => __( 'State / Province', 'advanced-form-integration' ), 'description' => '' ),
        array( 'key' => 'postal',     'value' => __( 'Postal / Zip', 'advanced-form-integration' ), 'description' => '' ),
        array( 'key' => 'country',    'value' => __( 'Country', 'advanced-form-integration' ), 'description' => '' ),
        array( 'key' => 'website',    'value' => __( 'Website', 'advanced-form-integration' ), 'description' => '' ),
        array( 'key' => 'note',       'value' => __( 'Note', 'advanced-form-integration' ), 'description' => __( 'Added to the contact as a note.', 'advanced-form-integration' ) ),
    );
}

/**
 * Id from a Clio create/update response, or ''.
 */
function adfoin_clio_response_id( $response ) {
    if ( is_wp_error( $response ) ) {
        return '';
    }
    $code = (int) wp_remote_retrieve_response_code( $response );
    if ( $code < 200 || $code >= 300 ) {
        return '';
    }
    $body = json_decode( wp_remote_retrieve_body( $response ), true );
    return $body['data']['id'] ?? '';
}

/**
 * Clio only accepts fixed labels for emails, phones, websites and
 * addresses ("name must be one of Work, Home, or Other"); anything else
 * would reject the whole contact, so unknown values fall back to $default.
 */
function adfoin_clio_label( $value, $allowed, $default = 'Work' ) {
    $value = trim( (string) $value );
    foreach ( $allowed as $label ) {
        if ( 0 === strcasecmp( $value, $label ) ) {
            return $label;
        }
    }
    return $default;
}

/**
 * Build a Clio Contact payload from parsed field values. Company linking
 * (which needs an API lookup) is done in adfoin_clio_save_contact().
 *
 * Clio rejects a Person without a first or last name, and a Person with a
 * `name`; a Company needs `name`.
 */
function adfoin_clio_build_contact_payload( $fields ) {
    $is_company = 0 === strcasecmp( trim( (string) ( $fields['type'] ?? '' ) ), 'Company' );
    $first      = trim( (string) ( $fields['firstName'] ?? '' ) );
    $last       = trim( (string) ( $fields['lastName'] ?? '' ) );
    $email      = trim( (string) ( $fields['email'] ?? '' ) );

    if ( $is_company ) {
        $name = trim( (string) ( $fields['company'] ?? '' ) );
        if ( '' === $name ) {
            $name = trim( $first . ' ' . $last );
        }
        if ( '' === $name ) {
            $name = $email;
        }
        $contact = array(
            'type' => 'Company',
            'name' => $name,
        );
    } else {
        if ( '' === $first && '' === $last ) {
            // Clio requires a first or last name; use the email's local part.
            $last = $email ? strstr( $email, '@', true ) : '';
        }
        $contact = array(
            'type'        => 'Person',
            'first_name'  => $first,
            'middle_name' => trim( (string) ( $fields['middleName'] ?? '' ) ),
            'last_name'   => $last,
        );
        if ( ! empty( $fields['jobTitle'] ) ) {
            $contact['title'] = $fields['jobTitle'];
        }
    }

    if ( '' !== $email ) {
        $contact['email_addresses'] = array( array(
            'address'       => $email,
            'name'          => adfoin_clio_label( $fields['emailType'] ?? '', array( 'Work', 'Home', 'Other' ) ),
            'default_email' => true,
        ) );
    }
    if ( ! empty( $fields['phone'] ) ) {
        $contact['phone_numbers'] = array( array(
            'number'         => $fields['phone'],
            'name'           => adfoin_clio_label( $fields['phoneType'] ?? '', array( 'Work', 'Home', 'Mobile', 'Fax', 'Pager', 'Skype', 'Other' ) ),
            'default_number' => true,
        ) );
    }
    if ( ! empty( $fields['website'] ) ) {
        $contact['web_sites'] = array( array( 'address' => $fields['website'], 'name' => 'Work', 'default_web_site' => true ) );
    }

    $address = array();
    foreach ( array( 'street' => 'street', 'city' => 'city', 'province' => 'province', 'postal' => 'postal_code', 'country' => 'country' ) as $local => $remote ) {
        if ( ! empty( $fields[ $local ] ) ) {
            $address[ $remote ] = $fields[ $local ];
        }
    }
    if ( $address ) {
        $address['name']     = 'Work';
        $address['primary']  = true;
        $contact['addresses'] = array( $address );
    }

    return array_filter( $contact, function ( $value ) {
        return '' !== $value && null !== $value && array() !== $value;
    } );
}

/**
 * Create a contact, or update the existing one with the same email.
 * On update only names, title and company are changed: Clio would add the
 * email, phone, website and address again as extra entries.
 *
 * @param ADFOIN_Clio $clio
 * @param array       $fields Parsed field values.
 * @param array       $record Integration record (for logging).
 * @param array       $extra  Extra contact attributes (Pro: custom fields).
 * @return string|int Contact id, or '' on failure.
 */
function adfoin_clio_save_contact( $clio, $fields, $record, $extra = array() ) {
    $contact = adfoin_clio_build_contact_payload( $fields );

    if ( 'Person' === $contact['type'] && ! empty( $fields['company'] ) ) {
        $company_id = $clio->find_or_create_company( $fields['company'], $record );
        if ( $company_id ) {
            $contact['company'] = array( 'id' => $company_id );
        }
    }

    $contact     = array_merge( $contact, $extra );
    $existing_id = ! empty( $fields['email'] ) ? $clio->find_contact_by_email( $fields['email'] ) : '';

    if ( $existing_id ) {
        unset( $contact['email_addresses'], $contact['phone_numbers'], $contact['web_sites'], $contact['addresses'], $contact['type'] );

        // Only overwrite names that were actually submitted, never the
        // fallbacks built for new contacts.
        foreach ( array( 'firstName' => 'first_name', 'middleName' => 'middle_name', 'lastName' => 'last_name' ) as $local => $remote ) {
            if ( empty( $fields[ $local ] ) ) {
                unset( $contact[ $remote ] );
            }
        }
        if ( empty( $fields['company'] ) ) {
            unset( $contact['name'] );
        }

        if ( ! $contact ) {
            $contact_id = $existing_id;
            if ( ! empty( $fields['note'] ) ) {
                adfoin_clio_add_note( $clio, 'Contact', $contact_id, $fields['note'], $record );
            }
            return $contact_id;
        }

        $response   = $clio->clio_request( 'contacts/' . rawurlencode( $existing_id ) . '.json?fields=id', 'PATCH', array( 'data' => $contact ), $record );
        $contact_id = adfoin_clio_response_id( $response ) ? $existing_id : '';
    } else {
        $response   = $clio->clio_request( 'contacts.json?fields=id', 'POST', array( 'data' => $contact ), $record );
        $contact_id = adfoin_clio_response_id( $response );

        if ( $contact_id && ! empty( $fields['email'] ) && method_exists( $clio, 'remember_contact' ) ) {
            $clio->remember_contact( $fields['email'], $contact_id );
        }
    }

    if ( $contact_id && ! empty( $fields['note'] ) ) {
        adfoin_clio_add_note( $clio, 'Contact', $contact_id, $fields['note'], $record );
    }

    return $contact_id;
}

/**
 * Attach a note to a contact or matter. Clio keeps notes as separate
 * records, not as a field on the contact or matter.
 */
function adfoin_clio_add_note( $clio, $type, $id, $detail, $record ) {
    $data = array(
        'type'    => $type,
        'subject' => __( 'Form submission', 'advanced-form-integration' ),
        'detail'  => (string) $detail,
    );
    $data[ 'Matter' === $type ? 'matter' : 'contact' ] = array( 'id' => $id );

    return $clio->clio_request( 'notes.json?fields=id', 'POST', array( 'data' => $data ), $record );
}

/**
 * Create a matter linked to the client found (or created) by email.
 * Clio requires a client and a description.
 *
 * @param array $extra Extra matter attributes (Pro: attorneys, billable,
 *                     custom fields).
 * @return string|int Matter id, or ''.
 */
function adfoin_clio_save_matter( $clio, $fields, $record, $extra = array() ) {
    $client_email = trim( (string) ( $fields['client_email'] ?? '' ) );
    $client_id    = $client_email ? $clio->find_contact_by_email( $client_email ) : '';

    if ( ! $client_id && $client_email ) {
        $client_id = adfoin_clio_save_contact( $clio, array(
            'email'     => $client_email,
            'firstName' => $fields['client_first_name'] ?? '',
            'lastName'  => $fields['client_last_name'] ?? '',
            'phone'     => $fields['client_phone'] ?? '',
        ), $record );
    }

    if ( ! $client_id ) {
        adfoin_log_skipped_action( $record, 'Clio', __( 'Matter not created: Clio requires a client. Map Client Email to a form field.', 'advanced-form-integration' ) );
        return '';
    }

    $matter = array(
        'client'      => array( 'id' => $client_id ),
        'description' => ! empty( $fields['description'] ) ? $fields['description'] : __( 'Website inquiry', 'advanced-form-integration' ),
        'status'      => adfoin_clio_label( $fields['status'] ?? '', array( 'Open', 'Pending', 'Closed' ), 'Open' ),
    );

    if ( ! empty( $fields['openDate'] ) )        $matter['open_date']        = $fields['openDate'];
    if ( ! empty( $fields['clientReference'] ) ) $matter['client_reference'] = $fields['clientReference'];
    if ( ! empty( $fields['location'] ) )        $matter['location']         = $fields['location'];

    if ( ! empty( $fields['practiceArea'] ) ) {
        $area_id = $clio->find_practice_area_id( $fields['practiceArea'] );
        if ( $area_id ) {
            $matter['practice_area'] = array( 'id' => $area_id );
        }
    }

    $matter    = array_merge( $matter, $extra );
    $response  = $clio->clio_request( 'matters.json?fields=id,display_number', 'POST', array( 'data' => $matter ), $record );
    $matter_id = adfoin_clio_response_id( $response );

    if ( $matter_id && ! empty( $fields['note'] ) ) {
        adfoin_clio_add_note( $clio, 'Matter', $matter_id, $fields['note'], $record );
    }

    return $matter_id;
}

/**
 * Parse the mapped field templates against the submission.
 */
function adfoin_clio_parse_fields( $data, $posted_data ) {
    $fields = array();
    foreach ( $data as $key => $value ) {
        if ( in_array( $key, array( 'credId' ), true ) || is_array( $value ) ) {
            continue;
        }
        $parsed = adfoin_get_parsed_values( $value, $posted_data );
        if ( '' !== $parsed && null !== $parsed ) {
            $fields[ $key ] = is_string( $parsed ) ? trim( $parsed ) : $parsed;
        }
    }
    return $fields;
}

add_action( 'adfoin_clio_job_queue', 'adfoin_clio_job_queue', 10, 1 );
function adfoin_clio_job_queue( $data ) {
    adfoin_clio_send_data( $data['record'], $data['posted_data'] );
}

function adfoin_clio_send_data( $record, $posted_data ) {
    $record_data = json_decode( $record['data'], true );
    if ( isset( $record_data['action_data']['cl'] ) && adfoin_check_conditional_logic( $record_data['action_data']['cl'], $posted_data ) ) {
        return;
    }

    $data    = isset( $record_data['field_data'] ) ? $record_data['field_data'] : array();
    $cred_id = $data['credId'] ?? '';
    $clio    = ADFOIN_Clio::get_instance();

    if ( ! $cred_id || ! $clio->set_credentials( $cred_id ) ) {
        return;
    }

    $fields = adfoin_clio_parse_fields( $data, $posted_data );

    if ( 'create_contact' === $record['task'] ) {
        if ( empty( $fields['email'] ) && empty( $fields['firstName'] ) && empty( $fields['lastName'] ) && empty( $fields['company'] ) ) {
            adfoin_log_skipped_action( $record, 'Clio', __( 'Contact not created: no name, company or email was submitted.', 'advanced-form-integration' ) );
            return;
        }
        adfoin_clio_save_contact( $clio, $fields, $record );
    } elseif ( 'create_matter' === $record['task'] ) {
        adfoin_clio_save_matter( $clio, $fields, $record );
    }
}
