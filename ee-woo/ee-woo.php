<?php
/*
Plugin Name: EE Woo Promotions Integration
Description: Custom Plugin.
Author: Faraz The Web Guy
Author URI: https://farazthewebguy.com
Version: 1.0
Text Domain: iid_ee_woo
*/

// block direct access
defined('ABSPATH') or die('No script kiddies please!');

add_action('woocommerce_email_before_order_table', 'iid_woocommerce_email_before_order_table', 20, 4);  
function iid_woocommerce_email_before_order_table($order, $sent_to_admin, $plain_text, $email) {
    if ($email->id == 'customer_processing_order') {    
        if (class_exists('EE_Promotions')) {
            global $wpdb;
            $PRT_ID = 3;
            
            $order_number = $order->get_order_number();
            
            $message = '<p><strong>Below is / are your gift code(s) to be used on <a href="'.home_url('/calendar-2/').'">'.home_url('/calendar-2/').'</a>. You will get the option to avail them on the event checkout page. Only one code can be used at a time for each event.</strong></p>';
            
            // Flag to track if any "Gift Certificates" item is present
            $has_gift_certificates = false;

            foreach ($order->get_items() as $item_id => $item) {
                $quantity = $item->get_quantity();
                $product_id = $item->get_product_id();
                $product = $item->get_product();
                $categories = wp_get_post_terms($product->get_id(), 'product_cat', array('fields' => 'names'));

                // Start with the default product details
                $name = $product->get_name();
                $subtotal = $product->get_price();

                // Retrieve the 'package' custom field if it exists
                $package = get_post_meta($product_id, 'package', true);

                if (!empty($package)) {
                    $has_gift_certificates = true;
                    
                    // Handle multiple package entries
                    $packages = explode("\n", $package);
                    foreach ($packages as $pkg) {
                        if (!empty($pkg)) {
                            list($pkg_name, $pkg_price) = explode('-', $pkg, 2);
                            $name = trim($pkg_name);
                            $subtotal = trim($pkg_price);
                        }

                        for ($q = 1; $q <= $quantity; $q++) {
                            $PRC_name = "#$order_number-$name-$q";
                            $esp_price_table = $wpdb->prefix . 'esp_price';
                            $data = array('PRT_ID' => $PRT_ID, 'PRC_amount' => $subtotal, 'PRC_name' => $PRC_name, 'PRC_desc' => '', 'PRC_is_default' => 0, 'PRC_overrides' => 0, 'PRC_order' => 1, 'PRC_wp_user' => 1);
                            $wpdb->insert($esp_price_table, $data);
                            $PRC_ID = $wpdb->insert_id;

                            $esp_promotion_table = $wpdb->prefix . 'esp_promotion';
                            $PRO_code = substr(md5($PRC_name . 'salt'), 0, 20);
                            $data = array('PRC_ID' => $PRC_ID, 'PRO_code' => $PRO_code, 'PRO_global' => 1, 'PRO_global_uses' => 1, 'PRO_exclusive' => 1, 'PRO_accept_msg' => 'Accepted', 'PRO_decline_msg' => 'Declined', 'PRO_order' => 0);
                            $wpdb->insert($esp_promotion_table, $data);

                            $message .= "<p><strong>$name</strong>: $PRO_code</p>";
                        }
                    }
                }
                // Check if the product's categories include "Gift Certificates"
                else if (in_array('Gift Certificates', $categories)) {
                    $has_gift_certificates = true;

                    for ($q = 1; $q <= $quantity; $q++) {
                        $PRC_name = "#$order_number-$name-$q";
                        $esp_price_table = $wpdb->prefix.'esp_price';
                        $data = array(
                            'PRT_ID' => $PRT_ID,
                            'PRC_amount' => $subtotal,
                            'PRC_name' => $PRC_name,
                            'PRC_desc' => '',
                            'PRC_is_default' => 0,
                            'PRC_overrides' => 0,
                            'PRC_order' => 1,
                            'PRC_wp_user' => 1
                        );
                        $wpdb->insert($esp_price_table, $data);
                        $PRC_ID = $wpdb->insert_id;
                        
                        $esp_promotion_table = $wpdb->prefix.'esp_promotion';
                        $PRO_code = substr(md5($PRC_name.'salt'), 0, 20);
                        $data = array(
                            'PRC_ID' => $PRC_ID,
                            'PRO_code' => $PRO_code,
                            'PRO_global' => 1,
                            'PRO_global_uses' => 1,
                            'PRO_exclusive' => 1,
                            'PRO_accept_msg' => 'Accepted',
                            'PRO_decline_msg' => 'Declined',
                            'PRO_order' => 0
                        );
                        $wpdb->insert($esp_promotion_table, $data);
                        
                        $message .= "<p><strong>$name</strong>: $PRO_code</p>";
                    }
                }
            }

            // Only send the email and echo the message if there was at least one "Gift Certificates" item
            if ($has_gift_certificates) {
                echo $message;
                wp_mail('EMAIL_HERE', "Gift Certificate Purchase #$order_number", $message, array('Content-Type: text/html; charset=UTF-8'));
            }
        }
    }
}

// check for prerequisites
//add_action('AHEE__Single_Page_Checkout__before_attendee_information__process_reg_step', 'iid_check_prerequisites_action');
function iid_check_prerequisites_action($current_step) {
    global $wpdb;

    $attendees = $_POST['ee_reg_qstn'];
    $error_message_template = 'To sign up for this event %s, you will first need to sign up for %s. We didn\'t find your email address %s associated with that event.';

    // Define prerequisite hierarchy
    $prerequisite_hierarchy = [
        'Test Event 3' => 'Test Event 2',
        'Test Event 2' => 'Test Event'
    ];

    $has_errors = false; // Flag to track if errors are encountered

    foreach ($attendees as $registration_id => $attendee) {
        $attendee_email = $attendee['email'];

        // Step 1: Fetch EVT_ID from wp_esp_registration using REG_ID
        $evt_id = $wpdb->get_var($wpdb->prepare(
            "SELECT EVT_ID FROM {$wpdb->prefix}esp_registration WHERE REG_ID = %s",
            $registration_id
        ));

        if (!$evt_id) continue;

        // Step 2: Fetch post_title from wp_posts using EVT_ID
        $current_event_title = $wpdb->get_var($wpdb->prepare(
            "SELECT post_title FROM {$wpdb->prefix}posts WHERE ID = %d",
            $evt_id
        ));

        if (!$current_event_title) continue;

        // Check if the event title matches one of the predefined names
        if (!array_key_exists($current_event_title, $prerequisite_hierarchy)) continue;

        // Find the prerequisite event for this event
        $prerequisite_event_title = $prerequisite_hierarchy[$current_event_title];

        // Step 3: Compare attendee email with ATT_email in wp_esp_attendee_meta
        $att_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ATT_ID FROM {$wpdb->prefix}esp_attendee_meta WHERE ATT_email = %s",
            $attendee_email
        ));

        if (empty($att_ids)) {
            EE_Error::add_error(sprintf(
                $error_message_template,
                $current_event_title,
                $prerequisite_event_title,
                $attendee_email
            ));
            $has_errors = true;
            continue;
        }

        // Step 4: Fetch EVT_IDs from wp_esp_registration using ATT_ID and STS_ID = 'RAP'
        $completed_event_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT EVT_ID FROM {$wpdb->prefix}esp_registration 
             WHERE ATT_ID IN (" . implode(',', array_map('intval', $att_ids)) . ") 
             AND STS_ID = %s",
            'RAP'
        ));

        if (empty($completed_event_ids)) {
            EE_Error::add_error(sprintf(
                $error_message_template,
                $current_event_title,
                $prerequisite_event_title,
                $attendee_email
            ));
            $has_errors = true;
            continue;
        }

        // Step 5: Fetch post_titles for completed EVT_IDs from wp_posts
        $completed_event_titles = $wpdb->get_col("
            SELECT post_title FROM {$wpdb->prefix}posts
            WHERE ID IN (" . implode(',', array_map('intval', $completed_event_ids)) . ")
        ");

        // Step 6: Check if the prerequisite event was purchased
        if (!in_array($prerequisite_event_title, $completed_event_titles)) {
            EE_Error::add_error(sprintf(
                $error_message_template,
                $current_event_title,
                $prerequisite_event_title,
                $attendee_email
            ));
            $has_errors = true;
        }
    }

    // Return true if there are no errors
    return !$has_errors;
}



add_filter('AHEE__Single_Page_Checkout__process_reg_step__attendee_information__process_reg_step', 'iid_check_prerequisites_filter', 10, 3);
function iid_check_prerequisites_filter($status, $current_step, $object) {
    $status = iid_check_prerequisites_action($current_step);
    return $status;
}