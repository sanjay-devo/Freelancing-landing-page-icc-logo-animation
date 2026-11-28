<?php
/**
 * ICC Brand Animation Inquiry handler
 *
 * Add this code using the WPCode plugin as a PHP snippet (Run Everywhere),
 * or place it in a small site-specific plugin. Do not paste PHP into the HTML block.
 * Uses wp_mail(), so your existing WordPress SMTP plugin/settings are reused.
 */

add_action('wp_ajax_nopriv_icc_brand_animation_inquiry', 'icc_brand_animation_inquiry_handler');
add_action('wp_ajax_icc_brand_animation_inquiry', 'icc_brand_animation_inquiry_handler');

function icc_brand_animation_inquiry_handler() {
    // Honeypot: silently reject automated submissions.
    if (!empty($_POST['website'])) {
        wp_send_json_success(array('message' => 'Thank you. Your inquiry has been received.'));
    }

    // Basic rate limit per visitor IP.
    $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
    $rate_key = 'icc_inquiry_' . md5($ip);
    if (get_transient($rate_key)) {
        wp_send_json_error(array('message' => 'Please wait a little before sending another inquiry.'), 429);
    }

    $name     = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
    $company  = isset($_POST['company']) ? sanitize_text_field(wp_unslash($_POST['company'])) : '';
    $email    = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
    $project_type = isset($_POST['project_type']) ? sanitize_text_field(wp_unslash($_POST['project_type'])) : '';
    $output_format = isset($_POST['output_format']) ? sanitize_text_field(wp_unslash($_POST['output_format'])) : '';
    $use_case = isset($_POST['use_case']) ? sanitize_text_field(wp_unslash($_POST['use_case'])) : '';
    $message  = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';

    if (!$name || !$email || !is_email($email) || !$message) {
        wp_send_json_error(array('message' => 'Please complete all required fields with a valid email address.'), 400);
    }

    $recipient = get_option('admin_email');
    if (!$recipient || !is_email($recipient)) {
        wp_send_json_error(array('message' => 'The website administrator email is not configured.'), 500);
    }

    $attachments = array();
    $upload = isset($_FILES['logo_file']) ? $_FILES['logo_file'] : null;
    if ($upload && $upload['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 10 * MB_IN_BYTES) {
            wp_send_json_error(array('message' => 'The logo file could not be uploaded or exceeds the 10 MB limit.'), 400);
        }

        $allowed_mimes = array(
            'png'  => 'image/png',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'svg'  => 'image/svg+xml',
            'pdf'  => 'application/pdf',
        );
        $filetype = wp_check_filetype_and_ext($upload['tmp_name'], $upload['name'], $allowed_mimes);
        if (empty($filetype['ext']) || empty($filetype['type'])) {
            wp_send_json_error(array('message' => 'Please attach a PNG, JPG, SVG, or PDF logo file.'), 400);
        }

        $temp_file = wp_tempnam();
        $safe_name = sanitize_file_name(pathinfo($upload['name'], PATHINFO_FILENAME));
        $attachment_path = $temp_file ? $temp_file . '-' . ($safe_name ? $safe_name : 'logo') . '.' . $filetype['ext'] : '';
        if (!$temp_file || !rename($temp_file, $attachment_path) || !copy($upload['tmp_name'], $attachment_path)) {
            if ($temp_file && file_exists($temp_file)) {
                unlink($temp_file);
            }
            if ($attachment_path && file_exists($attachment_path)) {
                unlink($attachment_path);
            }
            wp_send_json_error(array('message' => 'The logo file could not be prepared for email.'), 500);
        }

        $attachments[] = $attachment_path;
    }

    $subject = 'New Brand Animation Inquiry — ' . $name;
    $body = "A new inquiry was submitted through the India Cyber Cafe Brand Animation page.\n\n";
    $body .= "Name: {$name}\n";
    $body .= "Company / Brand: {$company}\n";
    $body .= "Email: {$email}\n";
    $body .= "Project type: {$project_type}\n";
    $body .= "Preferred output format: {$output_format}\n";
    $body .= "Intended use: {$use_case}\n\n";
    $body .= "Logo file: " . ($attachments ? sanitize_file_name($upload['name']) : 'Not attached') . "\n\n";
    $body .= "Project details:\n{$message}\n";

    $headers = array(
        'Content-Type: text/plain; charset=UTF-8',
        'Reply-To: ' . $name . ' <' . $email . '>',
        'Cc: indiacybercafe.com@gmail.com'
    );

    $sent = wp_mail($recipient, $subject, $body, $headers, $attachments);
    foreach ($attachments as $attachment) {
        if (file_exists($attachment)) {
            unlink($attachment);
        }
    }

    if (!$sent) {
        wp_send_json_error(array('message' => 'The email could not be sent. Please try again later.'), 500);
    }

    set_transient($rate_key, 1, 60);
    wp_send_json_success(array('message' => 'Thank you. Your inquiry has been sent successfully.'));
}
