<?php

add_filter( 'adfoin_action_providers', 'adfoin_academylms_actions', 10, 1 );

function adfoin_academylms_actions( $actions ) {

    $actions['academylms'] = array(
        'title' => __( 'Academy LMS', 'advanced-form-integration' ),
        'tasks' => array(
            'enroll'   => __( 'Enroll to a course', 'advanced-form-integration' ),
            'unenroll' => __( 'Unenroll from a course', 'advanced-form-integration' )
        )
    );

    return $actions;
}

add_filter( 'adfoin_settings_tabs', 'adfoin_academylms_settings_tab', 10, 1 );

function adfoin_academylms_settings_tab( $providers ) {
    $providers['academylms'] = __( 'Academy LMS', 'advanced-form-integration' );

    return $providers;
}

add_action( 'adfoin_settings_view', 'adfoin_academylms_settings_view', 10, 1 );

function adfoin_academylms_settings_view( $current_tab ) {
    if( $current_tab != 'academylms' ) {
        return;
    }

    $nonce        = wp_create_nonce( 'adfoin_academylms_settings' );
    ?>

	<div id="poststuff">
		<div id="post-body" class="metabox-holder columns-2">
			<!-- main content -->
			<div id="post-body-content">
				<div class="meta-box-sortables ui-sortable">
					
						<h2 class="hndle"><span><?php esc_attr_e( 'Academy LMS', 'advanced-form-integration' ); ?></span></h2>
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

add_action( 'adfoin_action_fields', 'adfoin_academylms_action_fields' );

function adfoin_academylms_action_fields() {
    ?>
    <script type="text/template" id="academylms-action-template">
        <table class="form-table">
            <tr valign="top" v-if="action.task">
                <th scope="row">
                    <?php esc_attr_e( 'Map Fields', 'advanced-form-integration' ); ?>
                </th>
                <td scope="row">

                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Course', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <select name="fieldData[courseId]" v-model="fielddata.courseId">
                        <option value=""> <?php _e( 'Select Course...', 'advanced-form-integration' ); ?> </option>
                        <option v-for="(item, index) in fielddata.courses" :value="index" > {{item}}  </option>
                    </select>
                    <div class="afi-spinner" v-bind:class="{'is-active': courseLoading}"></div>
                </td>
            </tr>

            <editable-field v-for="field in fields" v-bind:key="field.value" v-bind:field="field" v-bind:trigger="trigger" v-bind:action="action" v-bind:fielddata="fielddata"></editable-field>
            
        </table>
    </script>
    <?php
}

add_action( 'wp_ajax_adfoin_get_academylms_courses', 'adfoin_get_academylms_courses', 10, 0 );

function adfoin_get_academylms_courses() {
    // Security Check
    adfoin_verify_nonce();

    $course_list = get_posts( array(
        'post_type' => 'academy_courses',
        'post_status' => 'publish',
        'posts_per_page' => -1,
    ) );

    $courses = wp_list_pluck( $course_list, 'post_title', 'ID' );
    
    wp_send_json_success( $courses );
}

add_action( 'wp_ajax_adfoin_get_academylms_lessons', 'adfoin_get_academylms_lessons', 10, 0 );

function adfoin_get_academylms_lessons() {
    // Security Check
    adfoin_verify_nonce();

    $lesson_list = \Academy\Traits\Lessons::get_lessons();

    $lessons = array();

    foreach( $lesson_list as $lesson ) {
        $lessons[$lesson->ID] = $lesson->lesson_title;
    }
    
    wp_send_json_success( $lessons );
}

add_action( 'adfoin_academylms_job_queue', 'adfoin_academylms_job_queue', 10, 1 );

function adfoin_academylms_job_queue( $data ) {
    adfoin_academylms_send_data( $data['record'], $data['posted_data'] );
}

/*
 * Handles sending data to academylms API
 */
function adfoin_academylms_send_data( $record, $posted_data ) {

    $record_data    = json_decode( $record['data'], true );

    if ( adfoin_check_conditional_logic( $record_data['action_data']['cl'] ?? array(), $posted_data ) ) {
        return;
    }

    $data    = $record_data['field_data'];
    $task    = $record['task'];

    // The course is chosen by the admin in the integration settings. A value
    // taken from the submission would let the visitor pick any course.
    $course_raw = isset( $data['courseId'] ) ? (string) $data['courseId'] : '';
    $course_id  = ( '' !== $course_raw && false === strpos( $course_raw, '{{' ) ) ? absint( $course_raw ) : 0;
    $email      = isset( $data['email'] ) ? sanitize_email( trim( (string) adfoin_get_parsed_values( $data['email'], $posted_data ) ) ) : '';

    if ( ! in_array( $task, array( 'enroll', 'unenroll' ), true ) ) {
        return;
    }

    if ( ! $course_id || 'academy_courses' !== get_post_type( $course_id ) ) {
        adfoin_academylms_log( $record, $task, false, __( 'Select a course in the integration settings. Courses cannot be taken from form fields.', 'advanced-form-integration' ), array( 'course_id' => $course_raw ) );
        return;
    }

    if ( ! is_email( $email ) ) {
        adfoin_academylms_log( $record, $task, false, __( 'A valid student email is required.', 'advanced-form-integration' ), array( 'course_id' => $course_id ) );
        return;
    }

    $existing = get_user_by( 'email', $email );

    // SECURITY: an existing account may only be enrolled or unenrolled by its
    // own logged-in owner, otherwise anyone could change another student's
    // enrolments (including removing a paid one) by typing their email.
    if ( $existing && ! adfoin_may_act_on_existing_user( $existing, 'academylms', $record, array( 'email' => $email, 'course_id' => $course_id ) ) ) {
        adfoin_academylms_log( $record, $task, false, __( 'A user with this email already exists. They were not changed because it is not the logged-in user who submitted the form.', 'advanced-form-integration' ), array( 'course_id' => $course_id, 'user_id' => $existing->ID ) );
        return;
    }

    if ( 'enroll' === $task ) {
        adfoin_academylms_enroll_course( $course_id, $email, $data, $posted_data, $record );
    } else {
        adfoin_academylms_unenroll_course( $course_id, $email, $record );
    }
}

/**
 * Write an Academy LMS result to the AFI log.
 */
function adfoin_academylms_log( $record, $task, $success, $message, $details = array() ) {
    if ( ! $success ) {
        adfoin_log_skipped_action( $record, 'Academy LMS', $message, $details );
        return;
    }

    adfoin_add_to_log(
        array(
            'response' => array( 'code' => 200, 'message' => $message ),
            'body'     => array_merge( array( 'success' => true, 'message' => $message ), $details ),
        ),
        'academylms',
        array( 'method' => 'LOCAL', 'body' => array_merge( array( 'task' => $task ), $details ) ),
        $record
    );
}

/**
 * The student's enrolment row for a course, or null.
 */
function adfoin_academylms_get_enrolment( $course_id, $user_id ) {
    global $wpdb;

    return $wpdb->get_row(
        $wpdb->prepare(
            "SELECT ID, post_status FROM {$wpdb->posts} WHERE post_type = %s AND post_parent = %d AND post_author = %d LIMIT 1",
            'academy_enrolled',
            $course_id,
            $user_id
        )
    );
}

function adfoin_academylms_enroll_course( $course_id, $email, $data, $posted_data, $record = array() ) {
    if ( ! class_exists( '\Academy\Helper' ) || ! method_exists( '\Academy\Helper', 'do_enroll' ) ) {
        adfoin_academylms_log( $record, 'enroll', false, __( 'Academy LMS is not active.', 'advanced-form-integration' ) );
        return;
    }

    $user_id = email_exists( $email );

    if ( ! $user_id ) {
        $first_name = isset( $data['firstName'] ) ? sanitize_text_field( adfoin_get_parsed_values( $data['firstName'], $posted_data ) ) : '';
        $last_name  = isset( $data['lastName'] ) ? sanitize_text_field( adfoin_get_parsed_values( $data['lastName'], $posted_data ) ) : '';
        $username   = isset( $data['username'] ) ? sanitize_user( adfoin_get_parsed_values( $data['username'], $posted_data ), true ) : '';
        $password   = isset( $data['password'] ) ? (string) adfoin_get_parsed_values( $data['password'], $posted_data ) : '';

        if ( '' === $username ) {
            $username = sanitize_user( current( explode( '@', $email ) ), true );
        }

        if ( username_exists( $username ) ) {
            $username .= wp_rand( 100, 999 );
        }

        if ( '' === $password ) {
            $password = wp_generate_password( 12, false );
        }

        $user_id = wp_create_user( $username, $password, $email );

        if ( is_wp_error( $user_id ) ) {
            adfoin_academylms_log( $record, 'enroll', false, $user_id->get_error_message(), array( 'course_id' => $course_id ) );
            return;
        }

        wp_update_user( array( 'ID' => $user_id, 'first_name' => $first_name, 'last_name' => $last_name ) );
    }

    // Academy's own duplicate check only looks at the logged-in user, so check here.
    if ( adfoin_academylms_get_enrolment( $course_id, $user_id ) ) {
        adfoin_academylms_log( $record, 'enroll', true, __( 'The student is already enrolled in this course.', 'advanced-form-integration' ), array( 'course_id' => $course_id, 'user_id' => $user_id ) );
        return;
    }

    $user = new WP_User( $user_id );
    $user->add_role( 'academy_student' );

    add_filter( 'is_course_purchasable', '__return_false', 10 );
    $result = \Academy\Helper::do_enroll( $course_id, $user_id );
    remove_filter( 'is_course_purchasable', '__return_false', 10 );

    if ( $result ) {
        adfoin_academylms_log( $record, 'enroll', true, __( 'Student enrolled.', 'advanced-form-integration' ), array( 'course_id' => $course_id, 'user_id' => $user_id ) );
    } else {
        adfoin_academylms_log( $record, 'enroll', false, __( 'Academy LMS could not enroll the student.', 'advanced-form-integration' ), array( 'course_id' => $course_id, 'user_id' => $user_id ) );
    }
}

function adfoin_academylms_unenroll_course( $course_id, $email, $record = array() ) {
    global $wpdb;

    $user_id = email_exists( $email );

    if ( ! $user_id ) {
        adfoin_academylms_log( $record, 'unenroll', false, __( 'No user with this email.', 'advanced-form-integration' ), array( 'course_id' => $course_id ) );
        return;
    }

    $enrolled = adfoin_academylms_get_enrolment( $course_id, $user_id );

    if ( ! $enrolled ) {
        adfoin_academylms_log( $record, 'unenroll', false, __( 'The student is not enrolled in this course.', 'advanced-form-integration' ), array( 'course_id' => $course_id, 'user_id' => $user_id ) );
        return;
    }

    $wpdb->delete(
        $wpdb->posts,
        array(
            'post_type'   => 'academy_enrolled',
            'post_author' => $user_id,
            'post_parent' => $course_id,
        )
    );

    $order_id = get_post_meta( $enrolled->ID, 'academy_enrolled_by_order_id', true );
    delete_post_meta( $enrolled->ID, 'academy_enrolled_by_order_id' );
    delete_post_meta( $enrolled->ID, 'academy_enrolled_by_product_id' );
    if ( $order_id ) {
        delete_post_meta( $order_id, 'is_academy_order_for_course' );
        delete_post_meta( $order_id, 'academy_order_for_course_id_' . $course_id );
    }
    delete_user_meta( $user_id, 'academy_course_' . $course_id . '_completed_topics' );

    adfoin_academylms_log( $record, 'unenroll', true, __( 'Student unenrolled.', 'advanced-form-integration' ), array( 'course_id' => $course_id, 'user_id' => $user_id ) );
}
