<?php

if(function_exists('acf_register_block')) { 
   add_action('acf/init', 'my_acf_init');
}

add_action( 'after_setup_theme', 'theme_supports' );
add_action( 'init', 'register_post_types' );
add_action( 'init', 'register_taxonomies' );
add_action( 'init', 'register_menus' );

/**
 * Add excerpt to search API endpoint.
 */
add_action( 'rest_api_init', function () {
  // Registers a REST field for the /wp/v2/search endpoint.
  register_rest_field( 'search-result', 'excerpt', array(
      'get_callback' => function ( $post_arr ) {
          return get_the_excerpt( $post_arr['id'] );
      },
  ) );
} );

function register_menus() {
  register_nav_menus(
    array(
      'main_menu' => __( 'Main Menu' ),
      'utility_menu' => __( 'Utility Menu' ),
      'social_menu' => __( 'Social Menu' )
    )
  );
}

function get_site_menus() {
  $site = top_nav_menu(array( 'id' => 10 ));
  $socials = top_nav_menu(array( 'id' => 11 ));
  $utility = top_nav_menu(array( 'id' => 12 ));

  $result = array(
    'site' => $site,
    'social' => $socials,
    'utility' => $utility,
  );

  return $result; 
}

// Return formatted top-nav menu
function top_nav_menu($data) {
  $menu_ids = $data['id'];

  $menu = wp_get_nav_menu_items( $menu_ids );
  $child_items = [];
  $result = [];

  // pull all child menu items into separate object
  foreach ($menu as $key => $item) {
    if ($item->menu_item_parent) {
      array_push($child_items, $item);
      unset($menu[$key]);
    }
  }

  // push child items into their parent item in the original object
  foreach ($menu as $item) {
    foreach ($child_items as $key => $child) {
      if ($child->menu_item_parent == $item->post_name) {
        if (!$item->child_items) {
            $item->child_items = [];
        }

        array_push($item->child_items, $child);
        unset($child_items[$key]);
      }
    }
  }

  foreach($menu as $item) {
      $my_item = [
          'id' => $item->ID,
          'title' => $item->title,
          'url' => $item->url,
          'children' => $item->child_items
      ];
      $result[] = $my_item;
  }
  return $result;
}
// add endpoint
add_action( 'rest_api_init', function() {

  register_rest_route( 'wp/v2', 'menus', array(
    'methods' => 'GET',
    'callback' => 'get_site_menus',
  ));

  register_rest_route( 'wp/v2', 'menus/(?P<id>\d+)', array(
    'methods' => 'GET',
    'callback' => 'top_nav_menu',
    'args' => array(
      'id' => array(
        'validate_callback' => function($param, $request, $key) {
          return is_numeric( $param );
        }
      ),
      'include' => array(
        'validate_callback' => function($param, $request, $key) {
          return is_numeric( $param );
        }
      ),
    ),
  ) );

  // Breadcrumbs
  register_rest_route( 'wp/v2', 'breadcrumbs/(?P<id>\d+)', array(
    'methods' => 'GET',
    'callback' => 'get_breadcrumbs',
    'args' => array(
      'id' => array(
        'validate_callback' => function($param, $request, $key) {
          return is_numeric( $param );
        }
      ),
    ),
  ) );

  // Exhibitions and events
  register_rest_route( 'wp/v2', 'eoe', array(
    'methods' => 'GET',
    'callback' => 'get_eoe_by_date',
  ));
  register_rest_route( 'wp/v2', 'eoe/(?P<id>\d+)', array(
    'methods' => 'GET',
    'callback' => 'get_eoe_post_by_date',
  ));

  register_rest_route( 'custom/v1', '/exhibitions', [
    'methods'             => 'GET',
    'callback'            => 'get_filtered_exhibitions',
    'permission_callback' => '__return_true', // Public endpoint
  ]);

  register_rest_route( 'custom/v1', '/events', [
    'methods'             => 'GET',
    'callback'            => 'get_filtered_events',
    'permission_callback' => '__return_true', // Public endpoint
  ]);
});

function get_eoe_post_by_date( WP_REST_Request $request ) {

  $id = $request['id'];
  $type = $request->get_param('type');

  $ee = get_posts(array(
    'post_type' => $type,
    'posts_per_page' => 1,
    'include' => array($id)
  ));

  for($i = 0; $i < count($ee); $i++) {
    $ee[$i]->acf = get_fields($ee[$i]->ID);
    $ee[$i]->link = get_permalink($ee[$i]->ID);

    $featured_image_id = get_post_thumbnail_id($ee[$i]->ID);
    if ($featured_image_id) {
        $ee[$i]->featured_media = array(
            $featured_image_id,
        );
    } else {
        $ee[$i]->featured_media = null;
    }
  }
  return $ee;
}

function get_eoe_by_date( WP_REST_Request $request ) {

  $type = $request->get_param('type');
  $key = $request->get_param('key');
  $order = $request->get_param('order');
  $chronology = $request->get_param('chronology');
  $page = $request->get_param('page');
  $per_page = $request->get_param('per_page');
  $variant = $request->get_param('variant');

  if ($variant) {
    $tax_q = array(
      'taxonomy' => 'variant',
      'terms' => $variant,
    );
  } else {
    if ($chronology == 'past') {
      $tax_q = array(
        'taxonomy' => 'chronologies',
        'field' => 'slug',
        'terms' => 'past',
      );
    } elseif ($chronology == 'current' || $chronology == 'future') {
      $tax_q = array(
        'taxonomy' => 'chronologies',
        'field' => 'slug',
        'terms' => $chronology,
      );
    } else {
      $tax_q = array(
        'taxonomy' => 'chronologies',
        'field' => 'slug',
        'terms' => 'past',
        'operator' => 'NOT IN'
      );
    }
  }

  $ee = get_posts(array(
    'post_type' => $type,
    'posts_per_page' => $per_page,
    'offset' => ($per_page * $page) - $per_page,
    'page' => $page,
    'meta_key' => $key,
    'meta_type' => 'DATE',
    'orderby' => 'meta_value',
    'order' => $order,
    'tax_query' => array(
      $tax_q
    )
  ));

  for($i = 0; $i < count($ee); $i++) {
    $ee[$i]->acf = get_fields($ee[$i]->ID);
    $ee[$i]->link = get_permalink($ee[$i]->ID);

    $featured_image_id = get_post_thumbnail_id($ee[$i]->ID);
    if ($featured_image_id) {
        $ee[$i]->featured_media = array(
            $featured_image_id,
        );
    } else {
        $ee[$i]->featured_media = null;
    }
  }

  return $ee;
}

function register_post_types() {
  register_post_type(
    'events',
    array(
      'labels'            => array(
        'name'               => __( 'Events' ),
        'singular_name'      => __( 'Event' ),
        'add_new_item'       => __( 'Add Event' ),
        'edit_item'          => __( 'Edit Event' ),
        'new_item'           => __( 'New Event' ),
        'view_item'          => __( 'View Event' ),
        'search_items'       => __( 'Search Events' ),
        'not_found'          => __( 'Event not found.' ),
        'not_found_in_trash' => __( 'No Event found in trash.' ),
      ),
      'public'            => true,
      'show_in_rest'      => true,
      'menu_icon'         => 'dashicons-calendar-alt',
      'show_in_nav_menus' => true,
      'supports'          => array( 'title', 'editor', 'revisions', 'excerpt', 'thumbnail' ),
    )
  );

  register_post_type(
    'exhibitions',
    array(
      'labels'            => array(
        'name'               => __( 'Exhibitions' ),
        'singular_name'      => __( 'Exhibition' ),
        'add_new_item'       => __( 'Add Exhibition' ),
        'edit_item'          => __( 'Edit Exhibition' ),
        'new_item'           => __( 'New Exhibition' ),
        'view_item'          => __( 'View Exhibition' ),
        'search_items'       => __( 'Search Exhibitions' ),
        'not_found'          => __( 'Exhibition not found.' ),
        'not_found_in_trash' => __( 'No Exhibition found in trash.' ),
      ),
      'public'            => true,
      'show_in_rest'      => true,
      'menu_icon'         => 'dashicons-art',
      'show_in_nav_menus' => true,
      'supports'          => array( 'title', 'editor', 'revisions', 'excerpt', 'thumbnail' ),
      'show_in_graphql' => true, 
      'graphql_single_name' => 'exhibition',
      'graphql_plural_name' => 'exhibitions',
    )
  );

  register_post_type(
    'collections',
    array(
      'labels'            => array(
        'name'               => __( 'Collections' ),
        'singular_name'      => __( 'Collection' ),
        'add_new_item'       => __( 'Add Collection' ),
        'edit_item'          => __( 'Edit Collection' ),
        'new_item'           => __( 'New Collection' ),
        'view_item'          => __( 'View Collection' ),
        'search_items'       => __( 'Search Collections' ),
        'not_found'          => __( 'Collection not found.' ),
        'not_found_in_trash' => __( 'No Collection found in trash.' ),
      ),
      'public'            => true,
      'show_in_rest'      => true,
      'menu_icon'         => 'dashicons-images-alt',
      'show_in_nav_menus' => true,
      'supports'          => array( 'title', 'editor', 'revisions', 'excerpt', 'thumbnail' ),
    )
  );
}

function register_taxonomies() {
  register_taxonomy(
    'chronologies',
    array('events', 'exhibitions'),
    array(
      'hierarchical'      => true,
      'show_ui'           => true,
      'show_in_rest'      => true,
      'show_admin_column' => true,
      'query_var'         => true,
      'public'            => true,
      'show_tagcloud'     => false,
      'capabilities'      => array(
        'manage_terms' => 'manage_options',
        'edit_terms'   => 'manage_options',
        'delete_terms' => 'manage_options',
        'assign_terms' => 'manage_options',
      ),
      'labels'            => array(
        'name'          => __( 'Chronologies' ),
        'singular_name' => __( 'Chronology' ),
        'add_new_item'  => __( 'Add New Chronology' ),
        'menu_name'     => __( 'Chronology' ),
      ),
    )
  );

  register_taxonomy(
    'variant',
    array('exhibitions'),
    array(
      'hierarchical'      => true,
      'show_ui'           => true,
      'show_in_rest'      => true,
      'show_admin_column' => true,
      'query_var'         => true,
      'public'            => true,
      'show_tagcloud'     => false,
      'capabilities'      => array(
        'manage_terms' => 'manage_options',
        'edit_terms'   => 'manage_options',
        'delete_terms' => 'manage_options',
        'assign_terms' => 'manage_options',
      ),
      'labels'            => array(
        'name'          => __( 'Variants' ),
        'singular_name' => __( 'Variant' ),
        'add_new_item'  => __( 'Add New Variant' ),
        'menu_name'     => __( 'Variants' ),
      ),
    )
  );
}

function my_acf_init() {

  // check function exists
  if ( function_exists( 'acf_register_block' ) ) {

    // register intro context
    acf_register_block(
      array(
        'name'				    => 'intro-context',
        'title'				    => __('Intro Context'),
        'description'	    => __('Introductory text block with optional CTA button'),
        'render_callback'	=> 'my_acf_block_render_callback',
        'category'			  => 'layout',
        'icon'				    => 'block-default',
        'keywords'			  => array( 'heading', 'subheading', 'context', 'arrow', 'button', 'layout' ),
      )
    );

    // register article grid
    acf_register_block(
      array(
        'name'				    => 'article-grid',
        'title'				    => __('Article Grid'),
        'description'	    => __('Grid of semantic articles and collection of associated items with heading, subheading, paragraph, and optional image and CTA.'),
        'render_callback'	=> 'my_acf_block_render_callback',
        'category'			  => 'layout',
        'icon'				    => 'block-default',
        'keywords'			  => array( 'article', 'grid', 'button', 'layout' ),
      )
    );

    // register media context
    acf_register_block(
      array(
        'name'				    => 'media-context',
        'title'				    => __('Media Context'),
        'description'	    => __('Image with supporting context featuring an optional carousel for numerous items.'),
        'render_callback'	=> 'my_acf_block_render_callback',
        'category'			  => 'layout',
        'icon'				    => 'block-default',
        'keywords'			  => array( 'media', 'context', 'carousel', 'layout' ),
      )
    );

    // register toggle context
    acf_register_block(
      array(
        'name'				    => 'toggle-context',
        'title'				    => __('Toggle Context'),
        'description'	    => __('List with optional toggle featue for a supporting image.'),
        'render_callback'	=> 'my_acf_block_render_callback',
        'category'			  => 'layout',
        'icon'				    => 'block-default',
        'keywords'			  => array( 'toggle', 'context', 'carousel', 'layout' ),
      )
    );

    // register marquee
    acf_register_block(
      array(
        'name'				    => 'marquee',
        'title'				    => __('Marquee'),
        'description'	    => __('Display style component featuring horizontally scrolling text.'),
        'render_callback'	=> 'my_acf_block_render_callback',
        'category'			  => 'layout',
        'icon'				    => 'block-default',
        'keywords'			  => array( 'marquee', 'display', 'layout' ),
      )
    );

    // register accordion section
    acf_register_block(
      array(
        'name'				    => 'accordion-section',
        'title'				    => __('Accordion Section'),
        'description'	    => __('Full-width section component housing one single-select accordion.'),
        'render_callback'	=> 'my_acf_block_render_callback',
        'category'			  => 'layout',
        'icon'				    => 'block-default',
        'keywords'			  => array( 'accordion', 'section', 'toggle', 'select' ),
      )
    );

    // register ordered list section
    acf_register_block(
      array(
        'name'				    => 'ordered-list-section',
        'title'				    => __('Ordered List Section'),
        'description'	    => __('Full-width section component housing one ordered list.'),
        'render_callback'	=> 'my_acf_block_render_callback',
        'category'			  => 'layout',
        'icon'				    => 'block-default',
        'keywords'			  => array( 'ordered', 'list', 'section' ),
      )
    );

    // register the video block
    acf_register_block(
      array(
        'name'				=> 'video',
        'title'				=> __('Video'),
        'description'		=> __('Inset video component for standalone instances.'),
        'render_callback'	=> 'my_acf_block_render_callback',
        'category'			=> 'layout',
        'icon'				=> 'block-default',
        'keywords'        => array( 'media', 'video' ),
      )
    );

    // register embed
    acf_register_block(
      array(
        'name'				    => 'embed',
        'title'				    => __('Embed'),
        'description'	    => __('Custom embed codes'),
        'render_callback'	=> 'my_acf_block_render_callback',
        'category'			  => 'layout',
        'icon'				    => 'block-default',
        'keywords'			  => array( 'embed', 'embeds', 'embed code' ),
      )
    );
    
    // register embed
    acf_register_block(
      array(
        'name'				    => 'pdf-embed',
        'title'				    => __('PDF Embed'),
        'description'	    => __('PDF embed viewer'),
        'render_callback'	=> 'my_acf_block_render_callback',
        'category'			  => 'layout',
        'icon'				    => 'block-default',
        'keywords'			  => array( 'embed', 'embeds', 'embed code', 'pdf' ),
      )
    );
  }
}

function theme_supports() {
  add_image_size( 'desktop', 1200, 1200, false );
	add_image_size( 'mobile', 600, 600, false );
  add_post_type_support( 'page', 'excerpt' );

  if ( function_exists( 'acf_add_options_page' ) ) {
    acf_add_options_page(
      array(
        'page_title' => 'Global Settings',
        'menu_title' => 'Global Settings',
        'menu_slug'  => 'global-settings',
        'capability' => 'edit_posts',
        'redirect'   => false,
      )
    );
  }
}

function set_current_event_date( $post_id ) {
  if ( get_post_meta( $post_id, $key = 'date', $single = true ) ) {

    // Get the start date of the event in unix grenwich mean time
    $acf_current_date = get_post_meta( $post_id, $key = 'date', $single = true );

  } else {

    // No start or end date. Lets delete any CRON jobs related to this post and end the function.
    wp_clear_scheduled_hook( 'make_current_event', array( $post_id ) );
    return;

  }

  // Convert our date to the correct format
  $unix_acf_end_date = strtotime( $acf_current_date );

  // Temporarily remove from 'Current Event' category
  wp_remove_object_terms( $post_id, array('past', 'current'), 'chronologies' );

  // If a CRON job exists with this post_id them remove it
  wp_clear_scheduled_hook( 'make_current_event', array( $post_id ) );
  // Add the new CRON job to run the day after the event with the post_id as an argument
  wp_schedule_single_event( $unix_acf_end_date , 'make_current_event', array( $post_id ) );
}

// Hook into the save_post_{post-type} function to create/update the cron job everytime an event is saved.
add_action( 'acf/save_post', 'set_current_event_date', 20 );

// Create a function that adds the post to the past-events category
function set_current_event_category( $post_id ){

  // Set the post category to 'Current Event'
  wp_set_post_terms( $post_id, array( 9 ), 'chronologies' , true );

}

// Hook into the make_past_event CRON job so that the set_past_event_category function runs when the CRON job is fired.
add_action( 'make_current_event', 'set_current_event_category' );

////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

// Create a cron job to run the day after an event happens or ends
function set_expiry_date( $post_id ) {

  // See if an event_end_date or event_date has been entered and if not then end the function
  if( get_post_meta( $post_id, $key = 'end_date', $single = true ) ) {

    // Get the end date of the event in unix grenwich mean time
    $acf_end_date = get_post_meta( $post_id, $key = 'end_date', $single = true );

  } elseif ( get_post_meta( $post_id, $key = 'date', $single = true ) ) {

    // Get the start date of the event in unix grenwich mean time
    $acf_end_date = get_post_meta( $post_id, $key = 'date', $single = true );

  } else {

    // No start or end date. Lets delete any CRON jobs related to this post and end the function.
    wp_clear_scheduled_hook( 'make_past_event', array( $post_id ) );
    return;

  }

  // Convert our date to the correct format
  $unix_acf_end_date = strtotime( $acf_end_date.' +1 day' );

  // Get the number of seconds in a day
  $delay = 24 * 60 * 60; //24 hours * 60 minutes * 60 seconds

  // Add 1 day to the end date to get the day after the event
  $day_after_event = $unix_acf_end_date;

  // Temporarily remove from 'Past Event' category. Permanently remove currennt.
  wp_remove_object_terms( $post_id, array('past', 'current'), 'chronologies' );

  // If a CRON job exists with this post_id them remove it
  wp_clear_scheduled_hook( 'make_past_event', array( $post_id ) );
  // Add the new CRON job to run the day after the event with the post_id as an argument
  wp_schedule_single_event( $day_after_event , 'make_past_event', array( $post_id ) );

}

// Hook into the save_post_{post-type} function to create/update the cron job everytime an event is saved.
add_action( 'acf/save_post', 'set_expiry_date', 20 );

// Create a function that adds the post to the past-events category
function set_past_event_category( $post_id ){

  // Set the post category to 'Past Event'
  wp_set_post_terms( $post_id, array( 8 ), 'chronologies' , false );

}

// Hook into the make_past_event CRON job so that the set_past_event_category function runs when the CRON job is fired.
add_action( 'make_past_event', 'set_past_event_category' );

function get_breadcrumbs( $data ) {
  
  $crumbs = get_post_ancestors( $data['id'] );

  if ( $crumbs ) {
    $breadcrumbs_menu = array();

    foreach ( $crumbs as $ancestor ) {
      array_push(
        $breadcrumbs_menu,
        array(
          'id'    => $ancestor,
          'title' => get_the_title( $ancestor ),
          'url'   => get_permalink( $ancestor ),
        )
      );
    }
  }

  if ( isset( $breadcrumbs_menu ) ) {
    $breadcrumbs = array_reverse( $breadcrumbs_menu );
  }

  return $breadcrumbs;
}

add_action( 'rest_api_init', function() {
    
  // 1. Remove default CORS filters to prevent conflicts
  remove_filter( 'rest_pre_serve_request', 'rest_send_cors_headers' );
  
  // 2. Add our own headers
  add_filter( 'rest_pre_serve_request', function( $value ) {
      header( 'Access-Control-Allow-Origin: *' ); // Replace '*' with 'https://your-frontend.com' for better security later
      header( 'Access-Control-Allow-Methods: POST, GET, OPTIONS, PUT, DELETE' );
      header( 'Access-Control-Allow-Credentials: true' );
      
      // 🛑 I added 'User-Agent' to the end of this list
      header( 'Access-Control-Allow-Headers: Authorization, X-WP-Nonce, Content-Type, X-Requested-With, User-Agent, Cache-Control, Pragma' );

      return $value;
  });
}, 15 );

function my_admin_confirm_delete_script() {
  // Get the path to your script
  $script_url = get_stylesheet_directory_uri() . '/js/admin-tools.js'; 

  // Load the script
  wp_enqueue_script(
      'admin-confirm-delete', 
      $script_url, 
      array('jquery'), // Make sure jQuery is loaded first
      '1.0', 
      true // Load in the footer
  );
}
// Hook into the admin to load the script
add_action('admin_enqueue_scripts', 'my_admin_confirm_delete_script');

function get_filtered_exhibitions( WP_REST_Request $request ) {

  // 1. Get Arguments from the Request
  $chronology = $request->get_param( 'chronology' ); 
  $sort_field = $request->get_param( 'orderby' );    
  $sort_order = $request->get_param( 'order' );      
  $limit      = $request->get_param( 'limit' );
  $search_term = $request->get_param( 'search' ); // [NEW] Get search term
  $location_param = $request->get_param( 'location' );

  $variant = $request->get_param('variant');

  // [NEW] Get the current page number (default to 1)
  $page_param = $request->get_param( 'page' );
  $paged      = isset( $page_param ) ? intval( $page_param ) : 1;

  // 2. Set Defaults
  $posts_per_page = isset( $limit ) ? intval( $limit ) : 10;
  $order          = ( $sort_order && strtoupper( $sort_order ) === 'ASC' ) ? 'ASC' : 'DESC';
  // $meta_key_sort  = $sort_field; 
  $today          = current_time( 'Ymd' );

  // 3. Build the Query Arguments
  $args = [
      'post_type'      => 'exhibitions', // [NOTE] Ensure this matches your CPT slug (usually singular)
      'posts_per_page' => $posts_per_page,
      'post_status'    => 'publish',
      'order'          => $order,
      'paged'          => $paged, // [NEW] Tell WP_Query which page to fetch
      'meta_query'     => [],
  ];

  if ($variant) {
    $tax_q = array(
      'taxonomy' => 'variant',
      'terms' => $variant,
    );

    $args['tax_query'] = array(
      $tax_q
    );
  }

  // [NEW] Add Search Parameter to Query
  if ( ! empty( $search_term ) ) {
    $args['s'] = sanitize_text_field( $search_term );
  }

  if ($sort_field !== 'title') {
    $args['meta_key'] = $sort_field;
    $args['orderby'] = 'meta_value_num';
  } else {
    $args['orderby'] = 'title';
  }

  if ( ! empty( $location_param ) ) {
      
    // 1. Normalize to Array
    // If it came in as ?location=campus, it's a string.
    // If it came in as ?location[0]=campus&location[1]=downtown, it's an array.
    $locations = is_array($location_param) ? $location_param : [ $location_param ];

    // 2. Sanitize the array values
    $locations = array_map( 'sanitize_text_field', $locations );

    // 3. Add Meta Query with 'IN' comparison
    $args['meta_query'][] = [
        'key'     => 'location', // Your ACF field name
        'value'   => $locations,
        'compare' => 'IN',       // 'IN' allows matching ANY value in the array
    ];
  }

  // 4. Handle Chronology Logic (Same as before)
  if ( $chronology ) {
      switch ( strtolower( $chronology ) ) {
          case 'future':
              $args['meta_query'][] = [
                  'key'     => 'date', 
                  'value'   => $today,
                  'compare' => '>',
                  'type'    => 'NUMERIC'
              ];
              break;
          case 'past':
              $args['meta_query'][] = [
                  'key'     => 'end_date',
                  'value'   => $today,
                  'compare' => '<',
                  'type'    => 'NUMERIC'
              ];
              break;
          case 'current':
              $args['meta_query']['relation'] = 'AND';
              $args['meta_query'][] = [
                  'key'     => 'date',
                  'value'   => $today,
                  'compare' => '<=',
                  'type'    => 'NUMERIC'
              ];
              $args['meta_query'][] = [
                  'key'     => 'end_date',
                  'value'   => $today,
                  'compare' => '>=',
                  'type'    => 'NUMERIC'
              ];
              break;
          case 'all':
              $args['meta_query']['relation'] = 'OR';
              $args['meta_query'][] = [
                  'key'     => 'date',
                  'value'   => $today,
                  'compare' => '<=',
                  'type'    => 'NUMERIC'
              ];
              $args['meta_query'][] = [
                  'key'     => 'end_date',
                  'value'   => $today,
                  'compare' => '>=',
                  'type'    => 'NUMERIC'
              ];
              break;
      }
  }

  // 5. Run the Query
  $query = new WP_Query( $args );
  $results = [];

  $media_controller = new WP_REST_Attachments_Controller('attachment');

  if ( $query->have_posts() ) {
      while ( $query->have_posts() ) {
        
          // global $post;
          $current_exhibition = $query->the_post();

          $id = get_the_ID();
          
          // --- NEW: ROBUST IMAGE LOGIC ---
          $feat_img_id = get_post_thumbnail_id();
          $feat_img_data = null; // Default to null if no image

          if ( $feat_img_id ) {
              // 1. Get the Attachment Post Object
              $attachment_post = get_post( $feat_img_id );

              // 2. Ask the Controller to generate the standard REST response
              // This automatically builds 'media_details', 'sizes', 'mime_type', etc.
              $req = new WP_REST_Request( 'GET', '/wp/v2/media/' . $feat_img_id );
              $response = $media_controller->prepare_item_for_response( $attachment_post, $req );
              $feat_img_data = $response->get_data();

              // 3. Inject ACF fields specific to the IMAGE (not the exhibition)
              // We manually fetch these because standard REST responses often exclude ACF by default
              $feat_img_data['acf'] = [
                  'artist_name'          => get_field( 'artist_name', $feat_img_id ) ?: '',
                  'object_title'         => get_field( 'object_title', $feat_img_id ) ?: '',
                  'object_creation_date' => get_field( 'object_creation_date', $feat_img_id ) ?: '',
              ];

              setup_postdata( $current_exhibition );
          }
          // -------------------------------
          
          $start_date = get_field( 'date', $id );
          $end_date   = get_field( 'end_date', $id );
          $location   = get_field( 'location', $id );

          $results[] = [
            'id'        => $id,
            'title'     => [ 'rendered' => get_the_title($id) ],
            'slug'      => get_post_field( 'post_name', $id ),
            'type'      => 'exhibitions',
            'content'   => get_the_content($id),
            'link'      => get_permalink($id),
            'acf'       => [
                'address'   => get_field('address', $id), 
                'date'      => $start_date,
                'end_date'   => $end_date,
                'location'  => $location,
            ],
            '_embedded' => [ 
              'wp:featuredmedia' => [ $feat_img_data, ]
            ],
            'featured_media' => get_post_thumbnail_id($id),
            'post_excerpt' => get_the_excerpt($id),
          ];
      }
      wp_reset_postdata();
  }

  // 6. [NEW] Create the Response Object
  $response = new WP_REST_Response( $results, 200 );

  // 7. [NEW] Add Pagination Headers
  // This allows the frontend to know how many pages exist without polluting the results array
  $response->header( 'X-WP-Total', $query->found_posts ); // Total number of exhibitions found
  $response->header( 'X-WP-TotalPages', $query->max_num_pages ); // Total number of pages available

  return $response;
}

function get_filtered_events( WP_REST_Request $request ) {

  // 1. Get Arguments from the Request
  $chronology = $request->get_param( 'chronology' ); 
  $sort_field = $request->get_param( 'orderby' );    
  $sort_order = $request->get_param( 'order' );      
  $limit      = $request->get_param( 'limit' );
  $search_term = $request->get_param( 'search' ); // [NEW] Get search term
  $location_param = $request->get_param( 'location' );

  // [NEW] Get the current page number (default to 1)
  $page_param = $request->get_param( 'page' );
  $paged      = isset( $page_param ) ? intval( $page_param ) : 1;

  // 2. Set Defaults
  $posts_per_page = isset( $limit ) ? intval( $limit ) : 10;
  $order          = ( $sort_order && strtoupper( $sort_order ) === 'ASC' ) ? 'ASC' : 'DESC';
  // $meta_key_sort  = $sort_field; 
  $today          = current_time( 'Ymd' );

  // 3. Build the Query Arguments
  $args = [
      'post_type'      => 'events', // [NOTE] Ensure this matches your CPT slug (usually singular)
      'posts_per_page' => $posts_per_page,
      'post_status'    => 'publish',
      'order'          => $order,
      'paged'          => $paged, // [NEW] Tell WP_Query which page to fetch
      'meta_query'     => [],
  ];

  // [NEW] Add Search Parameter to Query
  if ( ! empty( $search_term ) ) {
    $args['s'] = sanitize_text_field( $search_term );
  }

  if ($sort_field !== 'title') {
    $args['meta_key'] = $sort_field;
    $args['orderby'] = 'meta_value_num';
  } else {
    $args['orderby'] = 'title';
  }

  if ( ! empty( $location_param ) ) {
      
    // 1. Normalize to Array
    // If it came in as ?location=campus, it's a string.
    // If it came in as ?location[0]=campus&location[1]=downtown, it's an array.
    $locations = is_array($location_param) ? $location_param : [ $location_param ];

    // 2. Sanitize the array values
    $locations = array_map( 'sanitize_text_field', $locations );

    // 3. Add Meta Query with 'IN' comparison
    $args['meta_query'][] = [
        'key'     => 'location', // Your ACF field name
        'value'   => $locations,
        'compare' => 'IN',       // 'IN' allows matching ANY value in the array
    ];
  }

  // 4. Handle Chronology Logic (Same as before)
  if ( $chronology ) {
      switch ( strtolower( $chronology ) ) {
          case 'future':
              $args['meta_query'][] = [
                  'key'     => 'date', 
                  'value'   => $today,
                  'compare' => '>',
                  'type'    => 'NUMERIC'
              ];
              break;
          case 'past':
              $args['meta_query'][] = [
                  'key'     => 'end_date',
                  'value'   => $today,
                  'compare' => '<',
                  'type'    => 'NUMERIC'
              ];
              break;
          case 'current':
              $args['meta_query']['relation'] = 'AND';
              $args['meta_query'][] = [
                  'key'     => 'date',
                  'value'   => $today,
                  'compare' => '<=',
                  'type'    => 'NUMERIC'
              ];
              $args['meta_query'][] = [
                  'key'     => 'end_date',
                  'value'   => $today,
                  'compare' => '>=',
                  'type'    => 'NUMERIC'
              ];
              break;
          case 'all':
            $args['meta_query']['relation'] = 'OR';
            $args['meta_query'][] = [
                'key'     => 'date',
                'value'   => $today,
                'compare' => '<=',
                'type'    => 'NUMERIC'
            ];
            $args['meta_query'][] = [
                'key'     => 'end_date',
                'value'   => $today,
                'compare' => '>=',
                'type'    => 'NUMERIC'
            ];
            break;
          case 'current-future':
            $args['meta_query']['relation'] = 'OR';
            $args['meta_query'][] = [
                'key'     => 'date',
                'value'   => $today,
                'compare' => '>',
                'type'    => 'NUMERIC'
            ];
            $args['meta_query'][] = [
                'key'     => 'end_date',
                'value'   => $today,
                'compare' => '>=',
                'type'    => 'NUMERIC'
            ];
            break;
      }
  }

  // 5. Run the Query
  $query = new WP_Query( $args );
  $results = [];

  $media_controller = new WP_REST_Attachments_Controller('attachment');

  if ( $query->have_posts() ) {
      while ( $query->have_posts() ) {
        
          // global $post;
          $current_exhibition = $query->the_post();

          $id = get_the_ID();
          
          // --- NEW: ROBUST IMAGE LOGIC ---
          $feat_img_id = get_post_thumbnail_id();
          $feat_img_data = null; // Default to null if no image

          if ( $feat_img_id ) {
              // 1. Get the Attachment Post Object
              $attachment_post = get_post( $feat_img_id );

              // 2. Ask the Controller to generate the standard REST response
              // This automatically builds 'media_details', 'sizes', 'mime_type', etc.
              $req = new WP_REST_Request( 'GET', '/wp/v2/media/' . $feat_img_id );
              $response = $media_controller->prepare_item_for_response( $attachment_post, $req );
              $feat_img_data = $response->get_data();

              // 3. Inject ACF fields specific to the IMAGE (not the exhibition)
              // We manually fetch these because standard REST responses often exclude ACF by default
              $feat_img_data['acf'] = [
                  'artist_name'          => get_field( 'artist_name', $feat_img_id ) ?: '',
                  'object_title'         => get_field( 'object_title', $feat_img_id ) ?: '',
                  'object_creation_date' => get_field( 'object_creation_date', $feat_img_id ) ?: '',
              ];

              setup_postdata( $current_exhibition );
          }
          // -------------------------------
          
          $start_date = get_field( 'date', $id );
          $end_date   = get_field( 'end_date', $id );
          $start_time = get_field( 'start_time', $id );
          $end_time   = get_field( 'end_time', $id );
          $location   = get_field( 'location', $id );
		  $timezone = get_field( 'timezone', $id );

          $results[] = [
            'id'        => $id,
            'title'     => [ 'rendered' => get_the_title($id) ],
            'slug'      => get_post_field( 'post_name', $id ),
            'type'      => 'events',
            'content'   => get_the_content($id),
            'link'      => get_permalink($id),
            'acf'       => [
                'address'   => get_field('address', $id), 
                'date'      => $start_date,
                'end_date'   => $end_date,
                'location'  => $location,
                'start_time' => $start_time,
                'end_time' => $end_time,
			    'timezone' => $timezone,
            ],
            '_embedded' => [ 
              'wp:featuredmedia' => [ $feat_img_data, ]
            ],
            'featured_media' => get_post_thumbnail_id($id),
            'post_excerpt' => get_the_excerpt($id),
          ];
      }
      wp_reset_postdata();
  }

  // 6. [NEW] Create the Response Object
  $response = new WP_REST_Response( $results, 200 );

  // 7. [NEW] Add Pagination Headers
  // This allows the frontend to know how many pages exist without polluting the results array
  $response->header( 'X-WP-Total', $query->found_posts ); // Total number of exhibitions found
  $response->header( 'X-WP-TotalPages', $query->max_num_pages ); // Total number of pages available

  return $response;
}

add_filter('preview_post_link', function ($link, $post) {
  $frontend_url = 'http://museum.colby.edu/'; // Nuxt production or staging URL
  $secret_token = defined('PLATFORM_VARIABLES') ? PLATFORM_VARIABLES['NUXT_PREVIEW_SECRET'] : '';
  
  // Pass Post ID, post type, and a secret token to verify authenticity
  return sprintf(
      '%s/api/preview?id=%d&type=%s&secret=%s',
      $frontend_url,
      $post->ID,
      $post->post_type,
      $secret_token
  );
}, 10, 2);

add_action('template_redirect', function () {
  if (is_preview() || isset($_GET['preview'])) {
      // Extract post ID from current query or URL params
      $post_id = get_the_ID() 
          ?: (isset($_GET['page_id']) ? intval($_GET['page_id']) 
          : (isset($_GET['p']) ? intval($_GET['p']) : 0));

      $post_type = get_post_type($post_id) 
          ?: (isset($_GET['post_type']) ? sanitize_text_field($_GET['post_type']) : 'page');

      if ($post_id) {
          $redirect_url = sprintf(
              '%s/preview?id=%d&type=%s',
              untrailingslashit('http://museum.colby.edu'),
              $post_id,
              $post_type
          );

          wp_redirect($redirect_url);
          exit;
      }
  }
});

add_filter( 'big_image_size_threshold', '__return_false' );