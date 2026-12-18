<?php

// AFI action provider filter.
add_filter( 'adfoin_action_providers', 'adfoin_wordpress_actions', 10, 1 );

function adfoin_wordpress_actions( $actions ) {

    $actions['wordpress'] = array(
        'title' => __( 'WordPress', 'advanced-form-integration' ),
        'tasks' => array(
            'create_post' => __( 'Create New Post', 'advanced-form-integration' ),
            'create_user' => __( 'Create New User', 'advanced-form-integration' ),
            'update_role' => __( 'Update User Role', 'advanced-form-integration' )
        )
    );

    return $actions;
}

add_action( 'adfoin_action_fields', 'adfoin_wordpress_action_fields' );

function adfoin_wordpress_action_fields() {
    ?>

    <script type="text/template" id="wordpress-action-template">
        <table class="form-table">
            <tr valign="top" v-if="action.task == 'create_post'">
                <th scope="row">
                    <?php esc_attr_e( 'Post Fields', 'advanced-form-integration' ); ?>
                </th>
                <td scope="row">

                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_post'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Post Type', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <select name="fieldData[postTypeId]" v-model="fielddata.postTypeId">
                        <option value=""><?php _e( 'Select Post Type...', 'advanced-form-integration' ); ?></option>
                        <?php
                        $args = array( 'public' => true );
                        $post_types = get_post_types( $args, 'objects' );
                        foreach ( $post_types as $post_type ) {
                            printf(
                                '<option value="%s">%s</option>',
                                esc_attr( $post_type->name ),
                                esc_html( $post_type->label )
                            );
                        }
                        ?>
                    </select>
                    <div class="afi-spinner" v-bind:class="{'is-active': postTypeLoading}"></div>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_post'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Status', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <select name="fieldData[status]" v-model="fielddata.status">
                        <option value=""> <?php _e( 'Select Status...', 'advanced-form-integration' ); ?> </option>
                        <option value="publish"> <?php _e( 'Published', 'advanced-form-integration' ); ?> </option>
                        <option value="draft"> <?php _e( 'Draft', 'advanced-form-integration' ); ?> </option>
                        <option value="pending"> <?php _e( 'Pending', 'advanced-form-integration' ); ?> </option>
                        <option value="private"> <?php _e( 'Private', 'advanced-form-integration' ); ?> </option>
                        <option value="trash"> <?php _e( 'Trash', 'advanced-form-integration' ); ?> </option>                        
                    </select>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_post'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Author', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <input type="text" class="regular-text" v-model="fielddata.author" name="fieldData[author]">
                    <select @change="updateFieldValue('author')" v-model="author">
                        <option value=""><?php _e( 'Form Fields...', 'advanced-form-integration' ); ?></option>
                        <option v-for="(item, index) in trigger.formFields" :value="index" > {{item}}  </option>
                    </select>
                    <p class="description"><?php _e( 'Username, email or User ID. A fixed author always works; an author taken from the form must be the logged-in user who submits it.', 'advanced-form-integration' ); ?></p>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_post'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Title', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <input type="text" class="regular-text" v-model="fielddata.title" name="fieldData[title]" required="required">
                    <select @change="updateFieldValue('title')" v-model="title">
                        <option value=""><?php _e( 'Form Fields...', 'advanced-form-integration' ); ?></option>
                        <option v-for="(item, index) in trigger.formFields" :value="index" > {{item}}  </option>
                    </select>
                    <p class="description"><?php _e( 'Title of the post.', 'advanced-form-integration' ); ?></p>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_post'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Slug', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <input type="text" class="regular-text" v-model="fielddata.slug" name="fieldData[slug]">
                    <select @change="updateFieldValue('slug')" v-model="slug">
                        <option value=""><?php _e( 'Form Fields...', 'advanced-form-integration' ); ?></option>
                        <option v-for="(item, index) in trigger.formFields" :value="index" > {{item}}  </option>
                    </select>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_post'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Content', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <textarea class="regular-text" v-model="fielddata.content" name="fieldData[content]" rows="8"></textarea>
                    <select @change="updateFieldValue('content')" v-model="content">
                        <option value=""><?php _e( 'Form Fields...', 'advanced-form-integration' ); ?></option>
                        <option v-for="(item, index) in trigger.formFields" :value="index" > {{item}}  </option>
                    </select>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_post'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Post Meta', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <textarea class="regular-text" v-model="fielddata.postMeta" name="fieldData[postMeta]" rows="4"></textarea>
                    <select @change="updateFieldValue('postMeta')" v-model="postMeta">
                        <option value=""><?php _e( 'Form Fields...', 'advanced-form-integration' ); ?></option>
                        <option v-for="(item, index) in trigger.formFields" :value="index" > {{item}}  </option>
                    </select>
                    <p class="description"><?php _e( 'Accepts <code>meta_key:meta_value</code> pair. Use double pipe (||) between multiple meta key value pair.', 'advanced-form-integration' ); ?></p>
                </td>
            </tr>

            <tr valign="top" v-if="action.task == 'create_user'">
                <th scope="row">
                    <?php esc_attr_e( 'User Fields', 'advanced-form-integration' ); ?>
                </th>
                <td scope="row">

                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_user'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Username', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <input type="text" class="regular-text" v-model="fielddata.username" name="fieldData[username]" required="required">
                    <select @change="updateFieldValue('username')" v-model="username">
                        <option value=""><?php _e( 'Form Fields...', 'advanced-form-integration' ); ?></option>
                        <option v-for="(item, index) in trigger.formFields" :value="index" > {{item}}  </option>
                    </select>
                    <p class="description"><?php _e( 'Login username', 'advanced-form-integration' ); ?></p>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_user'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Password', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <input type="text" class="regular-text" v-model="fielddata.password" name="fieldData[password]">
                    <select @change="updateFieldValue('password')" v-model="password">
                        <option value=""><?php _e( 'Form Fields...', 'advanced-form-integration' ); ?></option>
                        <option v-for="(item, index) in trigger.formFields" :value="index" > {{item}}  </option>
                    </select>
                    <p class="description"><?php _e( 'Auto-generated password will be used if left blank', 'advanced-form-integration' ); ?></p>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_user'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Role', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <select name="fieldData[role]" v-model="fielddata.role">
                        <option value=""> <?php _e( 'Select Role...', 'advanced-form-integration' ); ?> </option>
                        <?php wp_dropdown_roles(); ?>
                    </select>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_user'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Email', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <input type="text" class="regular-text" v-model="fielddata.email" name="fieldData[email]" required="required">
                    <select @change="updateFieldValue('email')" v-model="email">
                        <option value=""><?php _e( 'Form Fields...', 'advanced-form-integration' ); ?></option>
                        <option v-for="(item, index) in trigger.formFields" :value="index" > {{item}}  </option>
                    </select>
                    <!-- <p class="description"><?php _e( 'Email address of the user', 'advanced-form-integration' ); ?></p> -->
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_user'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'First Name', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <input type="text" class="regular-text" v-model="fielddata.firstName" name="fieldData[firstName]">
                    <select @change="updateFieldValue('firstName')" v-model="firstName">
                        <option value=""><?php _e( 'Form Fields...', 'advanced-form-integration' ); ?></option>
                        <option v-for="(item, index) in trigger.formFields" :value="index" > {{item}}  </option>
                    </select>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_user'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Last Name', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <input type="text" class="regular-text" v-model="fielddata.lastName" name="fieldData[lastName]">
                    <select @change="updateFieldValue('lastName')" v-model="lastName">
                        <option value=""><?php _e( 'Form Fields...', 'advanced-form-integration' ); ?></option>
                        <option v-for="(item, index) in trigger.formFields" :value="index" > {{item}}  </option>
                    </select>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_user'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Website', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <input type="text" class="regular-text" v-model="fielddata.website" name="fieldData[website]">
                    <select @change="updateFieldValue('website')" v-model="website">
                        <option value=""><?php _e( 'Form Fields...', 'advanced-form-integration' ); ?></option>
                        <option v-for="(item, index) in trigger.formFields" :value="index" > {{item}}  </option>
                    </select>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'create_user'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'User Meta', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <textarea class="regular-text" v-model="fielddata.userMeta" name="fieldData[userMeta]" rows="4"></textarea>
                    <select @change="updateFieldValue('userMeta')" v-model="userMeta">
                        <option value=""><?php _e( 'Form Fields...', 'advanced-form-integration' ); ?></option>
                        <option v-for="(item, index) in trigger.formFields" :value="index" > {{item}}  </option>
                    </select>
                    <p class="description"><?php _e( 'Accepts <code>meta_key:meta_value</code> pair. Use double pipe (||) between multiple meta key value pair.', 'advanced-form-integration' ); ?></p>
                </td>
            </tr>

            <tr valign="top" v-if="action.task == 'update_role'">
                <th scope="row">
                    <?php esc_attr_e( 'Update Role Fields', 'advanced-form-integration' ); ?>
                </th>
                <td scope="row">

                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'update_role'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'User', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <input type="text" class="regular-text" v-model="fielddata.userIdentifier" name="fieldData[userIdentifier]">
                    <select @change="updateFieldValue('userIdentifier')" v-model="userIdentifier">
                        <option value=""><?php _e( 'Form Fields...', 'advanced-form-integration' ); ?></option>
                        <option v-for="(item, index) in trigger.formFields" :value="index" > {{item}}  </option>
                    </select>
                    <p class="description"><?php _e( 'Username, email or User ID of the account to update. Leave empty to update the logged-in user. Administrators and users with a blocked role are never changed.', 'advanced-form-integration' ); ?></p>
                </td>
            </tr>

            <tr valign="top" class="alternate" v-if="action.task == 'update_role'">
                <td scope="row-title">
                    <label for="tablecell">
                        <?php esc_attr_e( 'Role', 'advanced-form-integration' ); ?>
                    </label>
                </td>
                <td>
                    <select name="fieldData[updateRole]" v-model="fielddata.updateRole">
                        <option value=""> <?php _e( 'Select Role...', 'advanced-form-integration' ); ?> </option>
                        <?php wp_dropdown_roles(); ?>
                    </select>
                </td>
            </tr>
        </table>
    </script>

    <?php
}

add_action( 'wp_ajax_adfoin_get_wordpress_post_types', 'adfoin_get_wordpress_post_types', 10, 0 );
/*
 * Get wordpress post types
 */
function adfoin_get_wordpress_post_types() {
    // Security Check
    adfoin_verify_nonce();

    $get_cpt_args = array(
        'public'   => true
    );

    $types      = get_post_types( $get_cpt_args, 'object' );
    $post_types = wp_list_pluck( $types, 'label', 'name' );

    wp_send_json_success( $post_types );
}

add_action( 'adfoin_wordpress_job_queue', 'adfoin_wordpress_job_queue', 10, 1 );

function adfoin_wordpress_job_queue( $data ) {
    adfoin_wordpress_send_data( $data['record'], $data['posted_data'] );
}

/*
 * Handles creating new WordPress post
 */
function adfoin_wordpress_send_data( $record, $posted_data ) {

    $record_data = json_decode( $record["data"], true );

    if ( adfoin_check_conditional_logic( $record_data['action_data']['cl'] ?? array(), $posted_data ) ) {
        return;
    }

    $data       = $record_data["field_data"];
    $task       = $record["task"];

    if( $task == "create_post" ) {

        $default_data = array(
            'post_title'    => '',
            'post_name'     => '',
            'post_type'     => 'post',
            'post_status'   => 'draft',
            'post_date'     => '',
            'post_author'   => '',
            'post_content'  => '',
            'post_excerpt'  => '',
            'post_parent'   => '',
            'menu_order'    => '0',
            'post_password' => '',
        );

        $submitted_data = array(
            'post_type'    => empty( $data["postTypeId"] ) ? "" : $data["postTypeId"],
            'post_status'  => empty( $data["status"] ) ? "" : $data["status"],
            'post_title'   => empty( $data["title"] ) ? "" : adfoin_get_parsed_values( $data["title"], $posted_data ),
            'post_name'    => empty( $data["slug"] ) ? "" : sanitize_title( adfoin_get_parsed_values( $data["slug"], $posted_data ) ),
            'post_content' => empty( $data["content"] ) ? "" : adfoin_get_parsed_values( $data["content"], $posted_data ),
        );

        $author = empty( $data["author"] ) ? "" : adfoin_get_parsed_values( $data["author"], $posted_data );

        if( $author ) {
            if ( is_numeric( $author ) ) {
                $submitted_data['post_author'] = absint( $author );
            } else {
                // get author by username or email
                $user = get_user_by( 'login', $author );
                if ( ! $user ) {
                    $user = get_user_by( 'email', $author );
                }
                if ( ! $user ) {
                    $user = get_user_by( 'slug', $author );
                }
                if ( ! empty( $user ) ) {
                    $submitted_data['post_author'] = absint( $user->ID );
                }
            }
        }

        // SECURITY: an author taken from the form must be the logged-in user
        // who submitted it (or a user who may edit others' posts), otherwise a
        // visitor could publish as any user, including an administrator.
        // A fixed author typed into the action settings by the admin is allowed.
        if ( ! empty( $submitted_data['post_author'] ) && adfoin_field_is_form_controlled( $data, 'author' ) && get_current_user_id() !== (int) $submitted_data['post_author'] ) {
            $post_type_object = get_post_type_object( $submitted_data['post_type'] ? $submitted_data['post_type'] : 'post' );
            $can_edit_others  = $post_type_object && isset( $post_type_object->cap->edit_others_posts ) ? current_user_can( $post_type_object->cap->edit_others_posts ) : current_user_can( 'edit_others_posts' );

            if ( ! apply_filters( 'adfoin_wordpress_allow_author', $can_edit_others, (int) $submitted_data['post_author'], $record, $data ) ) {
                adfoin_log_skipped_action(
                    $record,
                    'wordpress',
                    __( 'Post not created: the author comes from the form and is not the logged-in user who submitted it.', 'advanced-form-integration' ),
                    array( 'author_id' => (int) $submitted_data['post_author'] )
                );
                return;
            }
        }

        $post_data = wp_parse_args( $submitted_data, $default_data );
        $post_id   = wp_insert_post( $post_data );

        if( is_numeric( $post_id ) ) {
            $post_metas = empty( $data["postMeta"] ) ? '' : sanitize_text_field( $data["postMeta"] );
            $post_metas = explode( "||", $post_metas );
            $post_metas = array_filter( $post_metas );

            if( is_array( $post_metas ) && !empty( $post_metas ) ) {
                foreach( $post_metas as $post_meta ) {
                    if( false !== strpos( $post_meta, ":" ) ) {
                        list( $meta_key, $meta_value ) = explode(':', $post_meta, 2);
                        $meta_value = adfoin_get_parsed_values( trim( $meta_value ), $posted_data );

                        if( $meta_key && $meta_value ) {
                            update_post_meta( absint( $post_id ), $meta_key, $meta_value );
                        }
                    }
                }
            }
        }
    }

    if( $task == 'create_user' ) {
        $user_data = array(
            'user_login' => adfoin_get_parsed_values( $data['username'], $posted_data ),
            'user_email' => adfoin_get_parsed_values( $data['email'], $posted_data )
        );

        $role = ! empty( $data['role'] ) ? sanitize_key( $data['role'] ) : 'subscriber';

        // Security: users created here come from (possibly public) form
        // submissions, so only low-privilege roles may be assigned.
        if ( ! adfoin_is_assignable_role( $role, 'wordpress_create_user' ) ) {
            adfoin_log_blocked_role( $role, 'WordPress Create User', $record );
            $role = 'subscriber';
        }

        $user_data['role'] = $role;

        if( $data['password'] ) {
            $user_data['user_pass'] = adfoin_get_parsed_values( $data['password'], $posted_data );
        } else{
            $user_data['user_pass'] = wp_generate_password( 24 );
        }

        if( $data['firstName'] ) {
            $user_data['first_name'] = adfoin_get_parsed_values( $data['firstName'], $posted_data );
        }

        if( $data['lastName'] ) {
            $user_data['last_name'] = adfoin_get_parsed_values( $data['lastName'], $posted_data );
        }

        if( $data['website'] ) {
            $user_data['user_url'] = adfoin_get_parsed_values( $data['website'], $posted_data );
        }

        $user_id = wp_insert_user( $user_data );

        if( $user_id && is_numeric( $user_id ) && $data['userMeta'] ) {

            $user_metas = empty( $data['userMeta'] ) ? '' : sanitize_text_field( $data['userMeta'] );
            $user_metas = explode( '||', $user_metas );

            if( is_array( $user_metas ) && !empty( $user_metas ) ) {
                foreach( $user_metas as $user_meta ) {
                    if( false !== strpos( $user_meta, ':' ) ) {
                        list( $meta_key, $meta_value ) = explode(':', $user_meta, 2);
                        $meta_value = adfoin_get_parsed_values( trim( $meta_value ), $posted_data );

                        if( $meta_key && $meta_value ) {
                            update_user_meta( absint( $user_id ), $meta_key, $meta_value );
                        }
                    }
                }
            }
        }
    }

    if( $task == 'update_role' ) {
        $identifier = empty( $data['userIdentifier'] ) ? '' : adfoin_get_parsed_values( $data['userIdentifier'], $posted_data );
        $role       = empty( $data['updateRole'] ) ? '' : $data['updateRole'];

        if ( $role ) {
            $user = false;

            if ( '' === trim( (string) $identifier ) ) {
                // No user given: update the logged-in user submitting the form.
                $user = is_user_logged_in() ? wp_get_current_user() : false;
            } else {
                if ( is_numeric( $identifier ) ) {
                    $user = get_user_by( 'id', absint( $identifier ) );
                }

                if ( ! $user ) {
                    $user = get_user_by( 'login', $identifier );
                }

                if ( ! $user ) {
                    $user = get_user_by( 'email', $identifier );
                }
            }

            if ( ! empty( $user ) ) {
                // Security: Never change the role of an account that can manage
                // the site or holds any privileged role — otherwise any visitor
                // could demote staff by submitting their ID, login or email.
                $is_protected_user = user_can( $user, 'manage_options' );

                foreach ( (array) $user->roles as $current_role ) {
                    if ( ! adfoin_is_assignable_role( $current_role, 'wordpress_update_role_target' ) ) {
                        $is_protected_user = true;
                        break;
                    }
                }

                if ( ! $is_protected_user && ! adfoin_may_act_on_existing_user( $user, 'wordpress_update_role', $record, array( 'role' => $role ) ) ) {
                    // SECURITY: only the logged-in user's own role may be changed
                    // from a form submission, otherwise anyone could change any
                    // member's role by submitting their ID, login or email.
                    adfoin_log_skipped_action(
                        $record,
                        'WordPress Update Role',
                        sprintf(
                            /* translators: %d: user ID */
                            __( 'User #%d was not changed because it is not the logged-in user who submitted the form.', 'advanced-form-integration' ),
                            $user->ID
                        ),
                        array( 'user_id' => $user->ID, 'role' => $role )
                    );
                } elseif ( $is_protected_user ) {
                    error_log(
                        sprintf(
                            'AFI Security: Blocked attempt to change the role of privileged user #%d via WordPress Update Role integration (Integration ID: %s)',
                            $user->ID,
                            isset( $record['id'] ) ? $record['id'] : 'unknown'
                        )
                    );

                    adfoin_log_skipped_action(
                        $record,
                        'WordPress Update Role',
                        sprintf(
                            /* translators: %d: user ID */
                            __( 'User #%d was not changed: administrators and staff accounts are protected.', 'advanced-form-integration' ),
                            $user->ID
                        ),
                        array( 'user_id' => $user->ID, 'current_roles' => array_values( (array) $user->roles ), 'role' => $role )
                    );
                } elseif ( adfoin_is_assignable_role( $role, 'wordpress_update_role' ) ) {
                    $user->set_role( $role );
                } else {
                    adfoin_log_blocked_role( $role, 'WordPress Update Role', $record );
                }
            } else {
                adfoin_log_skipped_action(
                    $record,
                    'WordPress Update Role',
                    '' === trim( (string) $identifier )
                        ? __( 'No user found: the User field is empty and nobody is logged in.', 'advanced-form-integration' )
                        : sprintf(
                            /* translators: %s: submitted user identifier */
                            __( 'No user found for "%s" (e.g. a guest order).', 'advanced-form-integration' ),
                            sanitize_text_field( (string) $identifier )
                        ),
                    array( 'user' => sanitize_text_field( (string) $identifier ), 'role' => $role )
                );
            }
        }
    }

    return;
}