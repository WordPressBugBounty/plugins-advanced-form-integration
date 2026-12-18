<?php

add_filter( 'adfoin_action_providers', 'adfoin_fluentcommunity_actions', 10, 1 );

function adfoin_fluentcommunity_actions( $actions ) {

    $actions['fluentcommunity'] = array(
        'title' => __( 'Fluent Community', 'advanced-form-integration' ),
        'tasks' => array(
            'create_space'      => __( 'Create Space', 'advanced-form-integration' ),
            'invite_member'     => __( 'Invite Member', 'advanced-form-integration' ),
            'create_space_group'=> __( 'Create Space Group', 'advanced-form-integration' ),
        ),
    );

    return $actions;
}

add_action( 'adfoin_action_fields', 'adfoin_fluentcommunity_action_fields' );

function adfoin_fluentcommunity_action_fields() {
    ?>
    <script type="text/template" id="fluentcommunity-action-template">
        <table class="form-table">
            <tr valign="top" v-if="action.task == 'create_space'">
                <th scope="row"><?php esc_attr_e( 'Instructions', 'advanced-form-integration' ); ?></th>
                <td>
                    <p><?php esc_html_e( 'Title and privacy are required. Slug defaults from the title if left blank. Settings accept a JSON string matching Fluent Community schema.', 'advanced-form-integration' ); ?></p>
                </td>
            </tr>
            <tr valign="top" v-if="action.task == 'invite_member'">
                <th scope="row"><?php esc_attr_e( 'Instructions', 'advanced-form-integration' ); ?></th>
                <td>
                    <p><?php esc_html_e( 'Space ID, inviter user ID, and invitee email are required. The invited user must not already exist in the space.', 'advanced-form-integration' ); ?></p>
                </td>
            </tr>
            <tr valign="top" v-if="action.task == 'create_space_group'">
                <th scope="row"><?php esc_attr_e( 'Instructions', 'advanced-form-integration' ); ?></th>
                <td>
                    <p><?php esc_html_e( 'Provide a group title and optionally description or parent folder ID. The current user will become group admin.', 'advanced-form-integration' ); ?></p>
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

add_action( 'adfoin_fluentcommunity_job_queue', 'adfoin_fluentcommunity_job_queue', 10, 1 );

function adfoin_fluentcommunity_job_queue( $data ) {
    adfoin_fluentcommunity_send_data( $data['record'], $data['posted_data'] );
}

// ---------------------------------------------------------------------------
// Core dispatcher
// ---------------------------------------------------------------------------

if ( ! function_exists( 'adfoin_fluentcommunity_send_data' ) ) :
function adfoin_fluentcommunity_send_data( $record, $posted_data ) {
    if ( ! class_exists( '\FluentCommunity\App\Models\Space' ) ) {
        adfoin_fluentcommunity_log( $record, __( 'Fluent Community is not active.', 'advanced-form-integration' ), array(), false );
        return;
    }

    $record_data = json_decode( $record['data'], true );

    if ( isset( $record_data['action_data']['cl'] ) && adfoin_check_conditional_logic( $record_data['action_data']['cl'], $posted_data ) ) {
        return;
    }

    $field_data = isset( $record_data['field_data'] ) ? $record_data['field_data'] : array();
    $task       = isset( $record['task'] ) ? $record['task'] : '';

    $parsed = array();

    if ( is_array( $field_data ) ) {
        foreach ( $field_data as $key => $value ) {
            $parsed[ $key ] = adfoin_get_parsed_values( $value, $posted_data );
        }
    }

    if ( 'create_space' === $task ) {
        adfoin_fluentcommunity_create_space( $record, $parsed, $field_data );
    } elseif ( 'invite_member' === $task ) {
        adfoin_fluentcommunity_invite_member( $record, $parsed, $field_data );
    } elseif ( 'create_space_group' === $task ) {
        adfoin_fluentcommunity_create_group( $record, $parsed );
    }
}
endif;

// ---------------------------------------------------------------------------
// Task: create_space
// Uses Space::create() directly so it works in the job-queue context where
// no WP user is logged in. SpaceController::create() calls getUser(true)
// which throws \Exception when unauthenticated, making it unusable here.
// ---------------------------------------------------------------------------

if ( ! function_exists( 'adfoin_fluentcommunity_create_space' ) ) :
function adfoin_fluentcommunity_create_space( $record, $parsed, $field_data = array() ) {
    if ( ! class_exists( '\FluentCommunity\App\Models\Space' ) ) {
        adfoin_fluentcommunity_log( $record, __( 'Fluent Community Space model is unavailable.', 'advanced-form-integration' ), $parsed, false );
        return;
    }

    $title   = isset( $parsed['title'] ) ? sanitize_text_field( $parsed['title'] ) : '';
    $privacy = isset( $parsed['privacy'] ) ? sanitize_text_field( $parsed['privacy'] ) : '';

    if ( '' === $title || '' === $privacy ) {
        adfoin_fluentcommunity_log(
            $record,
            __( 'Title and privacy are required for a space.', 'advanced-form-integration' ),
            array(
                'title'   => $title,
                'privacy' => $privacy,
            ),
            false
        );
        return;
    }

    $allowed_privacy = array( 'public', 'private', 'secret' );
    if ( ! in_array( $privacy, $allowed_privacy, true ) ) {
        adfoin_fluentcommunity_log(
            $record,
            __( 'Privacy must be public, private, or secret.', 'advanced-form-integration' ),
            array( 'privacy' => $privacy ),
            false
        );
        return;
    }

    // If a slug is explicitly supplied, verify it is not already taken.
    // When slug is omitted the model's boot() hook auto-generates one.
    $slug = isset( $parsed['slug'] ) ? sanitize_title( $parsed['slug'] ) : '';
    if ( '' !== $slug ) {
        $slug_taken = \FluentCommunity\App\Models\Space::withoutGlobalScopes()
            ->where( 'slug', $slug )
            ->exists();

        if ( $slug_taken ) {
            adfoin_fluentcommunity_log(
                $record,
                __( 'Slug is already taken. Provide a unique slug or leave blank for auto-generation.', 'advanced-form-integration' ),
                array( 'slug' => $slug ),
                false
            );
            return;
        }
    }

    $trusted = adfoin_fluentcommunity_is_trusted();
    $ignored = adfoin_strip_form_controlled( $parsed, $field_data, array( 'settings_json' ), $trusted );

    $description = isset( $parsed['description'] ) ? sanitize_textarea_field( $parsed['description'] ) : '';
    $parent_id   = isset( $parsed['parent_id'] ) && '' !== $parsed['parent_id'] ? absint( $parsed['parent_id'] ) : null;
    $created_by  = isset( $parsed['created_by'] ) && '' !== $parsed['created_by'] ? absint( $parsed['created_by'] ) : 0;
    $settings    = isset( $parsed['settings_json'] ) ? adfoin_fluentcommunity_decode_json( $parsed['settings_json'] ) : array();

    if ( $created_by && ! adfoin_form_user_allowed( $created_by, $field_data, 'created_by', 'fluentcommunity', 'manage_options', $record, $parsed ) ) {
        adfoin_fluentcommunity_log(
            $record,
            __( 'Not created: the space owner taken from the form must be the logged-in user who submits it.', 'advanced-form-integration' ),
            array( 'created_by' => $created_by ),
            false
        );
        return;
    }

    if ( $parent_id ) {
        if ( ! class_exists( '\FluentCommunity\App\Models\SpaceGroup' ) || ! \FluentCommunity\App\Models\SpaceGroup::find( $parent_id ) ) {
            adfoin_fluentcommunity_log(
                $record,
                __( 'Parent space group was not found.', 'advanced-form-integration' ),
                array( 'parent_id' => $parent_id ),
                false
            );
            return;
        }
    }

    // Build the data array. Omitting slug lets BaseSpace::boot() auto-generate
    // a unique one; omitting created_by lets it fall back to get_current_user_id().
    $space_data = array(
        'title'   => $title,
        'privacy' => $privacy,
    );

    if ( '' !== $slug ) {
        $space_data['slug'] = $slug;
    }

    if ( '' !== $description ) {
        $space_data['description'] = $description;
    }

    if ( $parent_id ) {
        $space_data['parent_id'] = $parent_id;
    }

    if ( $created_by ) {
        $space_data['created_by'] = $created_by;
    }

    if ( ! empty( $settings ) ) {
        $space_data['settings'] = $settings;
    }

    $space = \FluentCommunity\App\Models\Space::create( $space_data );

    if ( ! $space || ! $space->id ) {
        adfoin_fluentcommunity_log(
            $record,
            __( 'Failed to create space.', 'advanced-form-integration' ),
            $space_data,
            false
        );
        return;
    }

    do_action( 'fluent_community/space/created', $space, $space_data );

    $created_message = __( 'Space created successfully.', 'advanced-form-integration' );

    if ( ! empty( $ignored ) ) {
        /* translators: %s: comma-separated field keys */
        $created_message .= ' ' . sprintf( __( 'Ignored form values: %s.', 'advanced-form-integration' ), implode( ', ', $ignored ) );
    }

    adfoin_fluentcommunity_log(
        $record,
        $created_message,
        array(
            'space_id' => $space->id,
            'title'    => $space->title,
            'ignored'  => $ignored,
        ),
        true
    );
}
endif;

// ---------------------------------------------------------------------------
// Task: invite_member
// ---------------------------------------------------------------------------

if ( ! function_exists( 'adfoin_fluentcommunity_invite_member' ) ) :
function adfoin_fluentcommunity_invite_member( $record, $parsed, $field_data = array() ) {
    if ( ! class_exists( '\FluentCommunity\Modules\Auth\Classes\InvitationService' ) ) {
        adfoin_fluentcommunity_log( $record, __( 'Invitation service is unavailable.', 'advanced-form-integration' ), $parsed, false );
        return;
    }

    $space_id = isset( $parsed['space_id'] ) ? absint( $parsed['space_id'] ) : 0;
    $user_id  = isset( $parsed['user_id'] ) ? absint( $parsed['user_id'] ) : 0;
    $email    = isset( $parsed['invitee_email'] ) ? sanitize_email( $parsed['invitee_email'] ) : '';

    if ( ! $space_id || ! $user_id || '' === $email ) {
        adfoin_fluentcommunity_log(
            $record,
            __( 'Space ID, inviter user ID, and invitee email are required.', 'advanced-form-integration' ),
            array(
                'space_id' => $space_id,
                'user_id'  => $user_id,
                'email'    => $email,
            ),
            false
        );
        return;
    }

    $trusted = adfoin_fluentcommunity_is_trusted();

    if ( ! $trusted && adfoin_field_is_form_controlled( $field_data, 'space_id' ) && ! adfoin_may_change_existing_record( false, 'fluentcommunity', $space_id, $record, $parsed ) ) {
        adfoin_fluentcommunity_log(
            $record,
            __( 'Not invited: a space ID taken from the form is only accepted when a logged-in admin submits it.', 'advanced-form-integration' ),
            array( 'space_id' => $space_id ),
            false
        );
        return;
    }

    if ( ! adfoin_form_user_allowed( $user_id, $field_data, 'user_id', 'fluentcommunity', 'manage_options', $record, $parsed ) ) {
        adfoin_fluentcommunity_log(
            $record,
            __( 'Not invited: the inviter taken from the form must be the logged-in user who submits it.', 'advanced-form-integration' ),
            array( 'user_id' => $user_id ),
            false
        );
        return;
    }

    $space = \FluentCommunity\App\Models\Space::find( $space_id );
    if ( ! $space ) {
        adfoin_fluentcommunity_log(
            $record,
            __( 'Space not found.', 'advanced-form-integration' ),
            array( 'space_id' => $space_id ),
            false
        );
        return;
    }

    $inviter = get_user_by( 'id', $user_id );
    if ( ! $inviter ) {
        adfoin_fluentcommunity_log(
            $record,
            __( 'Inviter user not found.', 'advanced-form-integration' ),
            array( 'user_id' => $user_id ),
            false
        );
        return;
    }

    if ( ! class_exists( '\FluentCommunity\App\Models\SpaceUserPivot' ) ) {
        adfoin_fluentcommunity_log( $record, __( 'SpaceUserPivot model is unavailable.', 'advanced-form-integration' ), $parsed, false );
        return;
    }

    $existing_membership = \FluentCommunity\App\Models\SpaceUserPivot::where( 'space_id', $space_id )
        ->where( 'user_id', $user_id )
        ->first();

    if ( ! $existing_membership ) {
        adfoin_fluentcommunity_log(
            $record,
            __( 'Inviter must be a member of the space to invite others.', 'advanced-form-integration' ),
            array(
                'user_id'  => $user_id,
                'space_id' => $space_id,
            ),
            false
        );
        return;
    }

    $data = array(
        'email'    => $email,
        'user_id'  => $user_id,
        'space_id' => $space_id,
    );

    $invitee_name = isset( $parsed['invitee_name'] ) ? sanitize_text_field( $parsed['invitee_name'] ) : '';
    if ( '' !== $invitee_name ) {
        $data['invitee_name'] = $invitee_name;
    }

    $result = \FluentCommunity\Modules\Auth\Classes\InvitationService::invite( $data );

    if ( is_wp_error( $result ) ) {
        adfoin_fluentcommunity_log(
            $record,
            sprintf(
                /* translators: %s error message */
                __( 'Failed to invite member: %s', 'advanced-form-integration' ),
                $result->get_error_message()
            ),
            $data,
            false
        );
        return;
    }

    adfoin_fluentcommunity_log(
        $record,
        __( 'Invitation sent successfully.', 'advanced-form-integration' ),
        array(
            'invitation_id' => isset( $result->id ) ? $result->id : null,
            'email'         => $email,
        ),
        true
    );
}
endif;

// ---------------------------------------------------------------------------
// Task: create_space_group
// ---------------------------------------------------------------------------

if ( ! function_exists( 'adfoin_fluentcommunity_create_group' ) ) :
function adfoin_fluentcommunity_create_group( $record, $parsed ) {
    if ( ! class_exists( '\FluentCommunity\App\Models\SpaceGroup' ) ) {
        adfoin_fluentcommunity_log( $record, __( 'Space group model not available.', 'advanced-form-integration' ), $parsed, false );
        return;
    }

    $title = isset( $parsed['title'] ) ? sanitize_text_field( $parsed['title'] ) : '';
    if ( '' === $title ) {
        adfoin_fluentcommunity_log(
            $record,
            __( 'Title is required to create a space group.', 'advanced-form-integration' ),
            array(),
            false
        );
        return;
    }

    $description = isset( $parsed['description'] ) ? sanitize_textarea_field( $parsed['description'] ) : '';
    $parent_id   = isset( $parsed['parent_id'] ) && '' !== $parsed['parent_id'] ? absint( $parsed['parent_id'] ) : null;

    if ( $parent_id ) {
        if ( ! \FluentCommunity\App\Models\SpaceGroup::find( $parent_id ) ) {
            adfoin_fluentcommunity_log(
                $record,
                __( 'Parent group not found.', 'advanced-form-integration' ),
                array( 'parent_id' => $parent_id ),
                false
            );
            return;
        }
    }

    $group_data = array( 'title' => $title );

    if ( '' !== $description ) {
        $group_data['description'] = $description;
    }

    if ( $parent_id ) {
        $group_data['parent_id'] = $parent_id;
    }

    $group = \FluentCommunity\App\Models\SpaceGroup::create( $group_data );

    if ( ! $group || ! $group->id ) {
        adfoin_fluentcommunity_log(
            $record,
            __( 'Failed to create space group.', 'advanced-form-integration' ),
            array( 'title' => $title ),
            false
        );
        return;
    }

    adfoin_fluentcommunity_log(
        $record,
        __( 'Space group created successfully.', 'advanced-form-integration' ),
        array(
            'group_id' => $group->id,
            'title'    => $group->title,
        ),
        true
    );
}
endif;

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

if ( ! function_exists( 'adfoin_fluentcommunity_is_trusted' ) ) :
/**
 * Whether the logged-in submitter may set Fluent Community values for others.
 *
 * @return bool
 */
function adfoin_fluentcommunity_is_trusted() {
    return is_user_logged_in() && current_user_can( 'manage_options' );
}
endif;

if ( ! function_exists( 'adfoin_fluentcommunity_decode_json' ) ) :
function adfoin_fluentcommunity_decode_json( $value ) {
    if ( '' === $value ) {
        return array();
    }

    $decoded = json_decode( $value, true );

    if ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ) {
        return $decoded;
    }

    return array();
}
endif;

if ( ! function_exists( 'adfoin_fluentcommunity_log' ) ) :
function adfoin_fluentcommunity_log( $record, $message, $payload, $success ) {
    $log_response = array(
        'response' => array(
            'code'    => $success ? 200 : 400,
            'message' => $message,
        ),
        'body'     => array(
            'success' => $success,
            'message' => $message,
        ),
    );

    $log_args = array(
        'method' => 'LOCAL',
        'body'   => $payload,
    );

    adfoin_add_to_log( $log_response, 'fluentcommunity', $log_args, $record );
}
endif;
