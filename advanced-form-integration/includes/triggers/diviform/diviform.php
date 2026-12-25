<?php

/**
 * Read a desktop value from Divi 5 module attributes.
 *
 * @param array $attrs Module attributes.
 * @param array $path  Keys leading to the responsive value.
 * @return string
 */
function adfoin_diviform_get_block_value( $attrs, $path ) {
    foreach ( array_merge( $path, array( 'desktop', 'value' ) ) as $key ) {
        if ( ! is_array( $attrs ) || ! isset( $attrs[$key] ) ) {
            return '';
        }

        $attrs = $attrs[$key];
    }

    return is_scalar( $attrs ) ? trim( (string) $attrs ) : '';
}

/**
 * Collect all blocks with the given name, at any depth.
 *
 * @param array  $blocks Parsed blocks.
 * @param string $name   Block name.
 * @return array
 */
function adfoin_diviform_find_blocks( $blocks, $name ) {
    $found = array();

    foreach ( $blocks as $block ) {
        if ( $name === $block['blockName'] ) {
            $found[] = $block;
        }

        if ( ! empty( $block['innerBlocks'] ) ) {
            $found = array_merge( $found, adfoin_diviform_find_blocks( $block['innerBlocks'], $name ) );
        }
    }

    return $found;
}

/**
 * Get the Divi 5 contact forms saved in a post, keyed by unique ID.
 *
 * A form without a saved unique ID is keyed 'noid'. It is only returned when it is
 * the only such form in the post, otherwise submissions could not be told apart.
 *
 * @param string $content Post content.
 * @return array Form blocks.
 */
function adfoin_diviform_get_block_forms( $content ) {
    if ( false === strpos( $content, 'wp:divi/contact-form' ) ) {
        return array();
    }

    $forms = array();
    $no_id = array();

    foreach ( adfoin_diviform_find_blocks( parse_blocks( $content ), 'divi/contact-form' ) as $block ) {
        $unique_id = adfoin_diviform_get_block_value( $block['attrs'], array( 'module', 'advanced', 'uniqueId' ) );

        if ( '' === $unique_id ) {
            $no_id[] = $block;
        } else {
            $forms[$unique_id] = $block;
        }
    }

    if ( 1 === count( $no_id ) ) {
        $forms['noid'] = $no_id[0];
    }

    return $forms;
}

/**
 * Whether forms in a post type can be submitted from other pages: Theme Builder
 * layouts and Divi Library items, which hold Divi 5 global components.
 *
 * @param string $post_type Post type.
 * @return bool
 */
function adfoin_diviform_is_shared_post_type( $post_type ) {
    return in_array( $post_type, array( 'et_header_layout', 'et_body_layout', 'et_footer_layout', 'et_pb_layout' ), true );
}

/**
 * Get Divi 5 forms of a post as form ID => label.
 *
 * @param int    $post_id   Post ID.
 * @param string $content   Post content.
 * @param string $post_type Post type.
 * @return array
 */
function adfoin_diviform_get_block_form_options( $post_id, $content, $post_type ) {
    $options   = array();
    $postfix   = 0;
    $is_global = 'et_pb_layout' === $post_type;

    foreach ( adfoin_diviform_get_block_forms( $content ) as $unique_id => $block ) {
        $title = adfoin_diviform_get_block_value( $block['attrs'], array( 'title', 'innerContent' ) );

        // Without a saved ID, a shared form can't be recognized on other pages.
        if ( 'noid' === $unique_id && adfoin_diviform_is_shared_post_type( $post_type ) ) {
            continue;
        }

        if ( '' === $title && $is_global ) {
            $title = get_the_title( $post_id );
        }

        $title = '' !== $title ? $title : 'Untitled Form';
        $label = $is_global ? 'Global Form ID: %s - %s' : 'Post ID: %s - %s';

        $options[$post_id . '_' . $unique_id . '_' . $postfix] = sprintf( $label, $post_id, $title );
        $postfix++;
    }

    return $options;
}

/**
 * Split a "<post id>_<unique id>_<number>" form ID.
 *
 * @param string $form_id Form ID.
 * @return array Post ID and unique ID.
 */
function adfoin_diviform_parse_form_id( $form_id ) {
    if ( ! preg_match( '/^(\d+)_(.+)_\d*$/', (string) $form_id, $matches ) ) {
        return array( 0, '' );
    }

    return array( (int) $matches[1], $matches[2] );
}

/**
 * Find saved integrations for a Divi 5 submission.
 *
 * Matches on post and unique ID, not on the form number, which depends on render order.
 * Integrations of the submitted page take precedence over those of shared forms.
 *
 * @param array $records   Active Divi integrations.
 * @param int   $post_id   Submitted post ID.
 * @param string $unique_id Submitted form unique ID.
 * @return array
 */
function adfoin_diviform_match_block_records( $records, $post_id, $unique_id ) {
    $matched = array();
    $shared  = array();

    foreach ( $records as $record ) {
        list( $record_post_id, $record_unique_id ) = adfoin_diviform_parse_form_id( $record['form_id'] );

        if ( ! $record_post_id ) {
            continue;
        }

        $same_post = $record_post_id === $post_id;

        if ( 'noid' === $record_unique_id ) {
            // Divi generates an ID at runtime, so accept only IDs not saved on this post.
            $forms = $same_post ? adfoin_diviform_get_block_forms( (string) get_post_field( 'post_content', $post_id ) ) : array();

            if ( isset( $forms['noid'] ) && ! isset( $forms[$unique_id] ) && ! wp_is_uuid( $unique_id ) ) {
                $matched[] = $record;
            }
        } elseif ( $record_unique_id === $unique_id ) {
            if ( $same_post ) {
                $matched[] = $record;
            } elseif ( adfoin_diviform_is_shared_post_type( get_post_type( $record_post_id ) ) ) {
                $shared[] = $record;
            }
        }
    }

    return $matched ? $matched : $shared;
}

// Get forms list
function adfoin_diviform_get_forms( $form_provider ) {

    if( $form_provider != 'diviform' ) {
        return;
    }

    global $wpdb;

    // Divi 4 stores modules as shortcodes, Divi 5 as blocks. Library items only count when
    // they are global. Checked in SQL as Divi does not register its taxonomies on this AJAX request.
    $posts = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT ID, post_title, post_content, post_type FROM $wpdb->posts
                WHERE post_status = 'publish'
                    AND (
                        ( post_type IN ( 'post', 'page', 'et_footer_layout', 'et_header_layout', 'et_body_layout' )
                            AND ( post_content LIKE %s OR post_content LIKE %s ) )
                        OR ( post_type = 'et_pb_layout' AND post_content LIKE %s
                            AND EXISTS (
                                SELECT 1 FROM $wpdb->term_relationships tr
                                    INNER JOIN $wpdb->term_taxonomy tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                                    INNER JOIN $wpdb->terms t ON t.term_id = tt.term_id
                                    WHERE tr.object_id = $wpdb->posts.ID AND tt.taxonomy = 'scope' AND t.slug = 'global'
                            ) )
                    )",
            '%' . $wpdb->esc_like( '[et_pb_contact_form' ) . '%',
            '%' . $wpdb->esc_like( 'wp:divi/contact-form' ) . '%',
            '%' . $wpdb->esc_like( 'wp:divi/contact-form' ) . '%'
        )
    );

    if( empty( $posts ) && !is_array( $posts ) ) {
        return;
    }

    $all_forms = array();

    foreach ( $posts as $post ) {
        if ( 'et_pb_layout' === $post->post_type ) {
            $all_forms = $all_forms + adfoin_diviform_get_block_form_options( $post->ID, $post->post_content, $post->post_type );
            continue;
        }

        $forms = array();
        $content_array = explode('][', $post->post_content);

        foreach ( $content_array as $line ) {
            $line_array = explode( ' ', $line );

            if ( $line_array[0] == 'et_pb_contact_form' ) {
                $regex = '/unique_id\s*=\s*"([^"]+)"/';
                preg_match($regex, $line, $unique_id );

                $title_match = '/title\s*=\s*"([^"]+)"/';
                preg_match($title_match, $line, $title);

                if (empty($unique_id[1])) {
                    continue;
                }
                $forms[$unique_id[1]] =  !empty($title[1]) ? $title[1] : 'Untitled Form';
            }

            $postfix = 0;

            foreach( $forms as $key => $form) {
                $all_forms[$post->ID . '_' . $key . '_' . $postfix] = sprintf( 'Post ID: %s - %s', $post->ID, $form );
                $postfix++;
            }
        }

        $all_forms = $all_forms + adfoin_diviform_get_block_form_options( $post->ID, $post->post_content, $post->post_type );
    }

    return $all_forms;
}

// Get form fields
function adfoin_diviform_get_form_fields( $form_provider, $form_id ) {

    if( $form_provider != 'diviform' ) {
        return;
    }

    $post_id = intval( explode( '_', $form_id )[0] );

    if( empty( $post_id ) ) {
        return;
    }

    $post_content = get_post_field( 'post_content', $post_id );

    if( empty( $post_content ) ) {
        return;
    }

    $content_array = explode('][', $post_content);

    $fields = array();

    // Divi 5: only the fields inside the selected form.
    $block_forms     = adfoin_diviform_get_block_forms( $post_content );
    $block_unique_id = adfoin_diviform_parse_form_id( $form_id )[1];

    if ( isset( $block_forms[$block_unique_id] ) ) {
        $content_array = array();

        foreach ( adfoin_diviform_find_blocks( $block_forms[$block_unique_id]['innerBlocks'], 'divi/contact-field' ) as $block ) {
            $block_field_id = adfoin_diviform_get_block_value( $block['attrs'], array( 'fieldItem', 'advanced', 'id' ) );
            $block_title    = adfoin_diviform_get_block_value( $block['attrs'], array( 'fieldItem', 'innerContent' ) );

            if ( '' === $block_field_id ) {
                continue;
            }

            $fields[strtolower( $block_field_id )] = '' !== $block_title ? $block_title : 'Untitled Field';
        }
    }

    foreach ( $content_array as $line ) {
        $line_array = explode( ' ', $line );

        if ( $line_array[0] == 'et_pb_contact_field' ) {
            $regex = '/field_id\s*=\s*"([^"]+)"/';
            preg_match($regex, $line, $field_id );

            $title_match = '/field_title\s*=\s*"([^"]+)"/';
            preg_match($title_match, $line, $title);

            if (empty($field_id[1])) {
                continue;
            }
            $fields[strtolower( $field_id[1] )] = !empty( $title[1] ) ? $title[1] : 'Untitled Field';
        }
    }

    $fields['form_id']  = __( 'Form ID', 'advanced-form-integration' );

    $special_tags = adfoin_get_special_tags();
    if ( is_array( $fields ) && is_array( $special_tags ) ) {
        $fields = $fields + $special_tags;
    }

    return $fields;
}

// Get form name
function adfoin_diviform_get_form_name( $form_id ) {
    $post_id = intval( explode( '_', $form_id )[0] );

    if( empty( $post_id ) ) {
        return;
    }

    $post_title = get_the_title( $post_id );

    if( empty( $post_title ) ) {
        return;
    }

    return $post_title;
}

add_action( 'et_pb_contact_form_submit', 'adfoin_diviform_submission', 10, 3 );

function adfoin_diviform_submission( $et_pb_contact_form_submit, $et_contact_error, $contact_form_info ) {

    $is_divi_5   = isset( $contact_form_info['module_slug'] ) && 'divi/contact-form' === $contact_form_info['module_slug'];
    $integration = new Advanced_Form_Integration_Integration();

    if ( $is_divi_5 ) {
        $has_error = is_wp_error( $et_contact_error ) ? $et_contact_error->has_errors() : ! empty( $et_contact_error );

        if ( $has_error ) {
            return;
        }

        $post_id       = isset( $contact_form_info['post_id'] ) ? (int) $contact_form_info['post_id'] : 0;
        $unique_id     = isset( $contact_form_info['contact_form_unique_id'] ) ? (string) $contact_form_info['contact_form_unique_id'] : '';
        $form_number   = isset( $contact_form_info['contact_form_number'] ) ? $contact_form_info['contact_form_number'] : 0;
        $form_id       = $post_id . '_' . $unique_id . '_' . $form_number;
        $saved_records = adfoin_diviform_match_block_records( $integration->get_by_trigger( 'diviform' ), $post_id, $unique_id );
    } else {
        $form_id = $contact_form_info['post_id'] . '_' . $contact_form_info['contact_form_unique_id'] . '_' . $contact_form_info['contact_form_number'];
        $saved_records = $integration->get_by_trigger( 'diviform', $form_id );
    }

    if( empty( $saved_records ) ) {
        return;
    }

    global $post;

    $posted_data = array();

    if( is_array( $et_pb_contact_form_submit ) ) {
        foreach( $et_pb_contact_form_submit as $key => $value ) {
            // The field list uses lowercase IDs.
            $key = $is_divi_5 ? strtolower( $key ) : $key;
            $posted_data[$key] = isset( $value['value'] ) ? $value['value'] : '';
        }
    }

    // Inside Theme Builder layouts the global post is the layout, not the visited page.
    $source_post        = $is_divi_5 && $post_id ? get_post( $post_id ) : null;
    $special_tag_values = adfoin_get_special_tags_values( $source_post ? $source_post : $post );

    if( is_array( $posted_data ) && is_array( $special_tag_values ) ) {
        $posted_data = $posted_data + $special_tag_values;
    }

    $posted_data['form_id'] = $form_id;

    adfoin_dispatch_integrations( $saved_records, $posted_data );
}