<?php

use function Avifinfo\read;

add_filter( 'adfoin_action_providers', 'adfoin_fluentcrm_actions', 10, 1 );

function adfoin_fluentcrm_actions( $actions ) {

    $actions['fluentcrm'] = array(
        'title' => __( 'Fluent CRM', 'advanced-form-integration' ),
        'tasks' => array(
            'addContact' => __( 'Add Contact to a list', 'advanced-form-integration' ),
            'removeContact' => __( 'Remove Contact from a list', 'advanced-form-integration' ),
            'addTag' => __( 'Add Tag to a contact', 'advanced-form-integration' ),
            'removeTag' => __( 'Remove Tag from a contact', 'advanced-form-integration' )
        )
    );

    return $actions;
}

add_filter( 'adfoin_settings_tabs', 'adfoin_fluentcrm_settings_tab', 10, 1 );

function adfoin_fluentcrm_settings_tab( $providers ) {
    $providers['fluentcrm'] = __( 'Fluent CRM', 'advanced-form-integration' );

    return $providers;
}

add_action( 'adfoin_settings_view', 'adfoin_fluentcrm_settings_view', 10, 1 );

function adfoin_fluentcrm_settings_view( $current_tab ) {
    if( $current_tab != 'fluentcrm' ) {
        return;
    }

    $nonce        = wp_create_nonce( 'adfoin_fluentcrm_settings' );
    ?>

	<div id="poststuff">
		<div id="post-body" class="metabox-holder columns-2">
			<!-- main content -->
			<div id="post-body-content">
				<div class="meta-box-sortables ui-sortable">
					
						<h2 class="hndle"><span><?php esc_attr_e( 'Fluent CRM', 'advanced-form-integration' ); ?></span></h2>
						<div class="inside">
                            <p>
                                Make sure that the plugin is activated. Then, set up a new integration and proceed.
                            </p>
						</div>
						<!-- .inside -->
					
				</div>
				<!-- .meta-box-sortables .ui-sortable -->
			</div>
			<!-- post-body-content -->


		</div>
		<!-- #post-body .metabox-holder .columns-2 -->
		<br class="clear">
	</div>
    <?php
}

add_action( 'adfoin_action_fields', 'adfoin_fluentcrm_action_fields' );

function adfoin_fluentcrm_action_fields() {
    ?>
    <script type="text/template" id="fluentcrm-action-template">
        <table class="form-table">
            <tr valign="top" v-if="action.task">
                <th scope="row">
                    <?php esc_attr_e( 'Map Fields', 'advanced-form-integration' ); ?>
                </th>
                <td scope="row">
                <div class="afi-spinner" v-bind:class="{'is-active': fieldLoading}"></div>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'addContact' || action.task == 'removeContact'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'List', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <select name="fieldData[listId]" v-model="fielddata.listId">
                        <option value=""> <?php _e( 'Select List...', 'advanced-form-integration' ); ?> </option>
                        <option v-for="(item, index) in fielddata.lists" :value="index" > {{item}}  </option>
                    </select>
                    <div class="afi-spinner" v-bind:class="{'is-active': listLoading}"></div>
                </td>
            </tr>

            <editable-field v-for="field in fields" v-bind:key="field.value" v-bind:field="field" v-bind:trigger="trigger" v-bind:action="action" v-bind:fielddata="fielddata"></editable-field>
            
        </table>
    </script>
    <?php
}

add_action( 'wp_ajax_adfoin_get_fluentcrm_lists', 'adfoin_get_fluentcrm_lists', 10, 0 );

function adfoin_get_fluentcrm_lists() {
    // Security Check
    adfoin_verify_nonce();

    $raw_lists = FluentCrm\App\Models\Lists::get();
    $lists = array();

    foreach( $raw_lists as $list ) {
        $lists[$list->id] = $list->title;
    }

    wp_send_json_success( $lists );
}

add_action( 'wp_ajax_adfoin_get_fluentcrm_fields', 'adfoin_get_fluentcrm_fields', 10, 0 );

function adfoin_get_fluentcrm_fields() {
    // Security Check
    adfoin_verify_nonce();

    $task = sanitize_text_field( wp_unslash( $_POST['task'] ) );
    $tags = adfoin_get_fluentcrm_tags();
    $fields = array();

    if( $task == 'addContact' ) {
        $fields = array(
            array( 'key' => 'prefix', 'value' => 'Prefix', 'description' => '' ),
            array( 'key' => 'email', 'value' => 'Email', 'description' => '' ),
            array( 'key' => 'first_name', 'value' => 'First Name', 'description' => '' ),
            array( 'key' => 'last_name', 'value' => 'Last Name', 'description' => '' ),
            array( 'key' => 'phone', 'value' => 'Phone', 'description' => '' ),
            array( 'key' => 'date_of_birth', 'value' => 'Date of Birth', 'description' => '' ),
            array( 'key' => 'address_line_1', 'value' => 'Address Line 1', 'description' => '' ),
            array( 'key' => 'address_line_2', 'value' => 'Address Line 2', 'description' => '' ),
            array( 'key' => 'city', 'value' => 'City', 'description' => '' ),
            array( 'key' => 'state', 'value' => 'State', 'description' => '' ),
            array( 'key' => 'postal_code', 'value' => 'ZIP Code', 'description' => '' ),
            array( 'key' => 'country', 'value' => 'Country', 'description' => '' ),
            array( 'key' => 'ip', 'value' => 'IP Address', 'description' => '' ),
            array( 'key' => 'source', 'value' => 'Source', 'description' => '' ),
            array( 'key' => 'avatar', 'value' => 'Avatar', 'description' => '' ),
            array( 'key' => 'status', 'value' => 'Status', 'description' => __( 'Ignored when taken from the form unless a logged-in admin submits it.', 'advanced-form-integration' ) ),
            array( 'key' => 'tags', 'value' => 'Tag IDs', 'description' => implode( ',', $tags ) )
        );

        $custom_fields = adfoin_get_fluentcrm_custom_fields();

        if( !empty( $custom_fields ) ) {
            foreach( $custom_fields as $key => $value ) {
                array_push( $fields, array( 'key' => $key, 'value' => $value, 'description' => '' ) );
            }
        }


    } else if( $task == 'removeContact' ) {
        $fields = array(
            array( 'key' => 'email', 'value' => 'Email', 'description' => __( 'An email taken from the form must be the logged-in user\'s own.', 'advanced-form-integration' ) )
        );
    } else if( $task == 'addTag' ) {
        $fields = array(
            array( 'key' => 'email', 'value' => 'Email', 'description' => '' ),
            array( 'key' => 'tags', 'value' => 'Tag IDs', 'description' => implode( ',', $tags ) . ' ' . __( 'Tag IDs taken from the form are only added to the logged-in user\'s own contact.', 'advanced-form-integration' ) )
        );
    } else if( $task == 'removeTag' ) {
        $fields = array(
            array( 'key' => 'email', 'value' => 'Email', 'description' => __( 'An email taken from the form must be the logged-in user\'s own.', 'advanced-form-integration' ) ),
            array( 'key' => 'tags', 'value' => 'Tag IDs', 'description' => implode( ',', $tags ) )
        );
    }

    wp_send_json_success( $fields );
}

function adfoin_get_fluentcrm_custom_field_raw() {
    global $wpdb;
    $table = $wpdb->prefix . 'fc_meta';
    $row   = $wpdb->get_row( "SELECT * FROM $table WHERE `key` = 'contact_custom_fields'" );

    // No row yet (FluentCRM is installed but no contact custom fields have
    // been defined). Return an empty array so callers can safely iterate
    // / pluck without warnings.
    if ( ! $row || ! isset( $row->value ) ) {
        return array();
    }

    $raw_custom_fields = maybe_unserialize( $row->value );

    return is_array( $raw_custom_fields ) ? $raw_custom_fields : array();
}

function adfoin_get_fluentcrm_custom_fields() {
    $raw_custom_fields = adfoin_get_fluentcrm_custom_field_raw();

    if ( empty( $raw_custom_fields ) ) {
        return array();
    }

    return wp_list_pluck( $raw_custom_fields, 'label', 'slug' );
}

function adfoin_get_custom_field_types() {
    $raw_custom_fields = adfoin_get_fluentcrm_custom_field_raw();

    if ( empty( $raw_custom_fields ) ) {
        return array();
    }

    return wp_list_pluck( $raw_custom_fields, 'type', 'slug' );
}

function adfoin_get_fluentcrm_tags() {

    $raw_tags = FluentCrm\App\Models\Tag::get();
    $tags = array();

    foreach( $raw_tags as $tag ) {
        array_push( $tags, $tag->title . ': ' . $tag->id );
    }

    return $tags;
}

add_action( 'adfoin_fluentcrm_job_queue', 'adfoin_fluentcrm_job_queue', 10, 1 );

function adfoin_fluentcrm_job_queue( $data ) {
    adfoin_fluentcrm_send_data( $data['record'], $data['posted_data'] );
}

/*
 * Handles sending data to fluentcrm
 */
function adfoin_fluentcrm_send_data( $record, $posted_data ) {

    $record_data = json_decode( $record['data'], true );

    if ( adfoin_check_conditional_logic( $record_data['action_data']['cl'] ?? array(), $posted_data ) ) {
        return;
    }

    $data    = $record_data['field_data'];
    $list_id = empty( $data['listId'] ) ? '' : adfoin_get_parsed_values( $data['listId'], $posted_data );
    $task    = $record['task'];

    unset( $data['listId'] );

    $parsed_data = array();

    foreach( $data as $key => $value ) {
        if( $key == 'tags' ) {
            $tags = explode( ',', $value );
            $parsed_tags = array();

            foreach( $tags as $tag ) {
                $parsed_tag = adfoin_get_parsed_values( $tag, $posted_data );

                if( !empty( $parsed_tag ) ) {
                    $parsed_tags[] = $parsed_tag;
                }
            }

            if( !empty( $parsed_tags ) ) {
                $parsed_data['tags'] = $parsed_tags;
            }

            continue;
        }

        $parsed_data[$key] = adfoin_get_parsed_values( $value, $posted_data );
    }

    $custom_fields_types = adfoin_get_custom_field_types();

    foreach( $parsed_data as $key => $value ) {
        if( array_key_exists( $key, $custom_fields_types ) ) {
            $type = $custom_fields_types[$key];

            $array_types = array( 'select-multi', 'checkbox' );

            if( in_array( $type, $array_types ) && !empty( $value ) ) {
                $parsed_data[$key] = explode( ',', $value );
            }
        }
    }

    $parsed_data = array_filter( $parsed_data );
    $parsed_data['lists'] = array( $list_id );

    if( $task == 'addContact' ) {
        adfoin_fluentcrm_add_contact( $parsed_data, $data, $record );
    } else if( $task == 'removeContact' ) {
        adfoin_fluentcrm_remove_contact( $parsed_data, $data, $record );
    } else if( $task == 'addTag' ) {
        adfoin_fluentcrm_add_tag( $parsed_data, $data, $record );
    } else if( $task == 'removeTag' ) {
        adfoin_fluentcrm_remove_tag( $parsed_data, $data, $record );
    }

    return;
}

/**
 * Whether the submitter is trusted to change any contact from the form.
 *
 * @param array $record Integration record.
 * @param array $data   Parsed values.
 * @return bool
 */
function adfoin_fluentcrm_is_trusted( $record = array(), $data = array() ) {
    /**
     * Filter whether the submitter may change any FluentCRM contact from the form.
     *
     * @param bool  $trusted Default: logged-in user with manage_options.
     * @param array $record  Integration record.
     * @param array $data    Parsed values.
     */
    return (bool) apply_filters( 'adfoin_fluentcrm_trusted_submitter', current_user_can( 'manage_options' ), $record, $data );
}

/**
 * Whether the submitter may change an existing contact: the contact is the
 * logged-in user (same email or linked WP user), the email was typed in by
 * the admin, or the submitter is trusted.
 *
 * @param object $subscriber FluentCRM subscriber.
 * @param array  $field_data Saved field mapping.
 * @param array  $record     Integration record.
 * @param array  $data       Parsed values.
 * @return bool
 */
function adfoin_fluentcrm_may_change_contact( $subscriber, $field_data, $record, $data ) {
    $allowed = ! adfoin_field_is_form_controlled( $field_data, 'email' ) || adfoin_fluentcrm_is_trusted( $record, $data );

    if ( ! $allowed && is_user_logged_in() ) {
        $current = wp_get_current_user();
        $allowed = ( ! empty( $subscriber->user_id ) && (int) $subscriber->user_id === (int) $current->ID )
            || ( ! empty( $subscriber->email ) && 0 === strcasecmp( (string) $subscriber->email, (string) $current->user_email ) );
    }

    return adfoin_may_change_existing_record( $allowed, 'fluentcrm', isset( $subscriber->id ) ? (int) $subscriber->id : 0, $record, $data );
}

/**
 * Finds the subscriber for a task, logging when it is missing.
 *
 * @param array  $data   Parsed values.
 * @param array  $record Integration record.
 * @param string $task   Task slug.
 * @return object|null
 */
function adfoin_fluentcrm_find_subscriber( $data, $record, $task ) {
    $subscriber = empty( $data['email'] ) ? null : FluentCrm\App\Models\Subscriber::where( 'email', $data['email'] )->first();

    if ( ! $subscriber ) {
        adfoin_log_skipped_action( $record, 'fluentcrm', __( 'Not updated: no FluentCRM contact exists with this email.', 'advanced-form-integration' ), array( 'task' => $task ) );
    }

    return $subscriber;
}

function adfoin_fluentcrm_add_contact( $data, $field_data = array(), $record = array() ) {
    // A visitor must not set the subscription status (e.g. unsubscribe someone).
    $ignored = adfoin_strip_form_controlled( $data, $field_data, array( 'status' ), adfoin_fluentcrm_is_trusted( $record, $data ) );

    // Existing contact that isn't the submitter's: don't let form values add
    // tags/lists or overwrite their details. Admin-fixed tags/lists still apply.
    $existing = empty( $data['email'] ) ? null : FluentCrm\App\Models\Subscriber::where( 'email', $data['email'] )->first();

    if ( $existing && ! adfoin_fluentcrm_may_change_contact( $existing, $field_data, $record, $data ) ) {
        $ignored = array_merge( $ignored, adfoin_strip_form_controlled( $data, $field_data, array( 'tags', 'lists' ), false ) );

        foreach ( array_keys( $data ) as $key ) {
            if ( ! in_array( $key, array( 'email', 'tags', 'lists' ), true ) ) {
                unset( $data[ $key ] );
            }
        }

        $ignored[] = 'profile fields (existing contact)';
    }

    $return = FluentCrmApi('contacts')->createOrUpdate( $data, false, false );

    if ( ! empty( $ignored ) && ! empty( $record ) ) {
        $message = sprintf(
            /* translators: %s: comma-separated field keys */
            __( 'Contact saved. Ignored form values for %s (only a logged-in admin may set them from the form).', 'advanced-form-integration' ),
            implode( ', ', $ignored )
        );

        adfoin_add_to_log(
            array(
                'response' => array( 'code' => 200, 'message' => $message ),
                'body'     => wp_json_encode( array( 'ignored' => $ignored, 'message' => $message ) ),
            ),
            'fluentcrm',
            array( 'method' => 'LOCAL', 'body' => $data ),
            $record
        );
    }
}

function adfoin_fluentcrm_remove_contact( $data, $field_data = array(), $record = array() ) {
    $subscriber = adfoin_fluentcrm_find_subscriber( $data, $record, 'removeContact' );

    if ( ! $subscriber ) {
        return;
    }

    if ( ! adfoin_fluentcrm_may_change_contact( $subscriber, $field_data, $record, $data ) ) {
        adfoin_log_skipped_action( $record, 'fluentcrm', __( 'Not updated: the contact does not belong to the logged-in user who submitted the form.', 'advanced-form-integration' ), array( 'task' => 'removeContact' ) );
        return;
    }

    $return = $subscriber->detachLists( $data['lists'] );
}

function adfoin_fluentcrm_add_tag( $data, $field_data = array(), $record = array() ) {
    $subscriber = adfoin_fluentcrm_find_subscriber( $data, $record, 'addTag' );

    if ( ! $subscriber || empty( $data['tags'] ) ) {
        return;
    }

    // Admin-chosen tags on an existing contact are fine (normal re-submission);
    // tag IDs taken from the form are only applied to the submitter's own contact.
    if ( adfoin_field_is_form_controlled( $field_data, 'tags' ) && ! adfoin_fluentcrm_may_change_contact( $subscriber, $field_data, $record, $data ) ) {
        adfoin_log_skipped_action( $record, 'fluentcrm', __( 'Not updated: tag IDs taken from the form can only be added to the contact of the logged-in user who submitted the form.', 'advanced-form-integration' ), array( 'task' => 'addTag' ) );
        return;
    }

    $return = $subscriber->attachTags( $data['tags'] );
}

function adfoin_fluentcrm_remove_tag( $data, $field_data = array(), $record = array() ) {
    $subscriber = adfoin_fluentcrm_find_subscriber( $data, $record, 'removeTag' );

    if ( ! $subscriber || empty( $data['tags'] ) ) {
        return;
    }

    if ( ! adfoin_fluentcrm_may_change_contact( $subscriber, $field_data, $record, $data ) ) {
        adfoin_log_skipped_action( $record, 'fluentcrm', __( 'Not updated: the contact does not belong to the logged-in user who submitted the form.', 'advanced-form-integration' ), array( 'task' => 'removeTag' ) );
        return;
    }

    $return = $subscriber->detachTags( $data['tags'] );
}
