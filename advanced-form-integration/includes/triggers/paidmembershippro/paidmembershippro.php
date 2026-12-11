<?php
// Get PMPro triggers
function adfoin_paidmembershippro_get_forms( $form_provider ) {
    if( $form_provider !== 'paidmembershippro' ) {
        return;
    }
    $triggers = array(
        'membershipLevelAssigned' => __( 'Membership level assigned to a user', 'advanced-form-integration' ),
        'membershipCanceled'      => __( 'User cancels a membership', 'advanced-form-integration' ),
        'membershipPurchased'     => __( 'User purchases a membership', 'advanced-form-integration' ),
        'membershipExpired'        => __( 'Subscription to a membership expires', 'advanced-form-integration' )
    );
    
    return $triggers;
}

// Get PMPro fields
function adfoin_paidmembershippro_get_form_fields( $form_provider, $trigger ) {
    if( $form_provider !== 'paidmembershippro' ) {
        return;
    }
    $fields = array();

    if( in_array( $trigger, array( 'membershipLevelAssigned', 'membershipCanceled', 'membershipPurchased', 'membershipExpired' ) ) ) {
        $fields['membershipId'] = __( 'Membership ID', 'advanced-form-integration' );
        $fields['membershipName'] = __( 'Membership Name', 'advanced-form-integration' );
        $fields['description'] = __( 'Description', 'advanced-form-integration' );
        $fields['confirmation'] = __( 'Confirmation', 'advanced-form-integration' );
        $fields['initialPayment'] = __( 'Initial Payment', 'advanced-form-integration' );
        $fields['billingAmount'] = __( 'Billing Amount', 'advanced-form-integration' );
    }

    $fields['user_id'] = __( 'User ID', 'advanced-form-integration' );
    $fields['first_name'] = __( 'First Name', 'advanced-form-integration' );
    $fields['last_name'] = __( 'Last Name', 'advanced-form-integration' );
    $fields['nickname'] = __( 'Nick Name', 'advanced-form-integration' );
    $fields['avatar_url'] = __( 'Avatar URL', 'advanced-form-integration' );
    $fields['user_email'] = __( 'Email', 'advanced-form-integration' );

    return $fields;
}

function adfoin_paidmembershippro_get_userdata( $user_id ) {
    $user_data = array();
    $user      = get_userdata($user_id);

    if ($user) {
        $user_data["user_id"]    = $user->ID;
        $user_data["first_name"] = $user->first_name;
        $user_data["last_name"]  = $user->last_name;
        $user_data["nickname"]   = $user->nickname;
        $user_data["avatar_url"] = get_avatar_url($user->ID);
        // {{user_email}} is the tag offered in the field list; "email" is kept
        // for integrations that were mapped to it by hand.
        $user_data["user_email"] = $user->user_email;
        $user_data["email"]      = $user->user_email;
    }

    return $user_data;
}

/**
 * Look up a membership level: the user's own copy first, then the level itself.
 *
 * @return object|null
 */
function adfoin_paidmembershippro_get_level( $user_id, $level_id ) {
    $level_id = absint( $level_id );

    if ( ! $level_id ) {
        return null;
    }

    $level = null;

    if ( $user_id && function_exists( 'pmpro_getSpecificMembershipLevelForUser' ) ) {
        $level = pmpro_getSpecificMembershipLevelForUser( $user_id, $level_id );
    }

    if ( empty( $level ) && function_exists( 'pmpro_getLevel' ) ) {
        $level = pmpro_getLevel( $level_id );
    }

    return is_object( $level ) ? $level : null;
}

/**
 * Membership level values exposed to integrations (empty when unknown).
 */
function adfoin_paidmembershippro_level_data( $level ) {
    $props = array(
        'membershipId'   => 'id',
        'membershipName' => 'name',
        'description'    => 'description',
        'confirmation'   => 'confirmation',
        'initialPayment' => 'initial_payment',
        'billingAmount'  => 'billing_amount',
    );

    $data = array();

    foreach ( $props as $key => $prop ) {
        $data[ $key ] = ( is_object( $level ) && isset( $level->$prop ) ) ? $level->$prop : '';
    }

    return $data;
}

// Send data
function adfoin_paidmembershippro_send_data( $saved_records, $posted_data ) {
    adfoin_dispatch_integrations( $saved_records, $posted_data );
}

add_action( 'pmpro_after_change_membership_level', 'adfoin_paidmembershippro_change_membership_level', 10, 3 );

function adfoin_paidmembershippro_change_membership_level( $level_id, $user_id, $cancel_level ) {
    if( $level_id == 0 ) {
        return;
    }

    $integration   = new Advanced_Form_Integration_Integration();
    $saved_records = $integration->get_by_trigger( 'paidmembershippro', 'membershipLevelAssigned' );

    if ( empty( $saved_records ) ) {
        return;
    }

    $level = adfoin_paidmembershippro_get_level( $user_id, $level_id );

    $data = adfoin_paidmembershippro_level_data( $level );

    $user_data = adfoin_paidmembershippro_get_userdata( $user_id );
    $data = array_merge( $data, $user_data );

    adfoin_paidmembershippro_send_data( $saved_records, $data );
}

add_action( 'pmpro_after_change_membership_level', 'adfoin_paidmembershippro_cancel_membership_level', 10, 3 );

function adfoin_paidmembershippro_cancel_membership_level( $level_id, $user_id, $cancel_level ) {
    if( 0 !== absint( $level_id ) ) {
        return;
    }

    $integration   = new Advanced_Form_Integration_Integration();
    $saved_records = $integration->get_by_trigger( 'paidmembershippro', 'membershipCanceled' );

    if ( empty( $saved_records ) ) {
        return;
    }

    // The user no longer has the cancelled level, so look it up by its ID.
    $level = adfoin_paidmembershippro_get_level( 0, $cancel_level );

    $data = adfoin_paidmembershippro_level_data( $level );

    $user_data = adfoin_paidmembershippro_get_userdata( $user_id );
    $data = array_merge( $data, $user_data );

    adfoin_paidmembershippro_send_data( $saved_records, $data );
}

add_action( 'pmpro_after_checkout', 'adfoin_paidmembershippro_purchase_membership_level', 10, 2 );

function adfoin_paidmembershippro_purchase_membership_level( $user_id, $order ) {
    $integration   = new Advanced_Form_Integration_Integration();
    $saved_records = $integration->get_by_trigger( 'paidmembershippro', 'membershipPurchased' );

    if ( empty( $saved_records ) ) {
        return;
    }

    $user          = is_object( $order ) && method_exists( $order, 'getUser' ) ? $order->getUser() : null;
    $membership    = is_object( $order ) && method_exists( $order, 'getMembershipLevel' ) ? $order->getMembershipLevel() : null;
    $user_id       = ! empty( $user->ID ) ? $user->ID : $user_id;
    $membership_id = ! empty( $membership->id ) ? $membership->id : ( ! empty( $order->membership_id ) ? $order->membership_id : 0 );

    $level = adfoin_paidmembershippro_get_level( $user_id, $membership_id );

    $data = adfoin_paidmembershippro_level_data( $level );

    $user_data = adfoin_paidmembershippro_get_userdata( $user_id );
    $data = array_merge( $data, $user_data );

    adfoin_paidmembershippro_send_data( $saved_records, $data );
}

add_action( 'pmpro_membership_post_membership_expiry', 'adfoin_paidmembershippro_membership_expiry', 10, 2 );

function adfoin_paidmembershippro_membership_expiry( $user_id, $membership_id ) {
    $integration   = new Advanced_Form_Integration_Integration();
    $saved_records = $integration->get_by_trigger( 'paidmembershippro', 'membershipExpired' );

    if ( empty( $saved_records ) ) {
        return;
    }

    $level = adfoin_paidmembershippro_get_level( $user_id, $membership_id );

    $data = adfoin_paidmembershippro_level_data( $level );

    $user_data = adfoin_paidmembershippro_get_userdata( $user_id );
    $data = array_merge( $data, $user_data );

    adfoin_paidmembershippro_send_data( $saved_records, $data );
}

