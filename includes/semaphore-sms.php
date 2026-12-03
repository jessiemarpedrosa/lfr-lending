<?php
/**
 * Semaphore SMS API integration service (see SEMAPHORE-SMS-SPEC.md).
 * Reusable sender + log table shared by any SMS trigger (loan-paid, delinquency reminders, etc.).
 *
 * Safety: unless SEMAPHORE_LIVE_MODE is defined as true in wp-config.php, every send is a
 * DRY RUN - the exact payload is built and logged, but the Semaphore API is never called.
 */

/**
 * Ensures the lfr_sms_logs table exists. Self-installing, same pattern as the other
 * schema-bootstrap includes in this theme.
 */
function lfr_ensure_sms_logs_table($conn) {
    $check = mysqli_query($conn, "SHOW TABLES LIKE 'lfr_sms_logs'");
    if ($check && mysqli_num_rows($check) == 0) {
        mysqli_query($conn, "CREATE TABLE lfr_sms_logs (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            loan_no VARCHAR(50) NOT NULL,
            cust_no VARCHAR(50) NOT NULL,
            mobile_number VARCHAR(30) NOT NULL,
            message TEXT NOT NULL,
            trigger_type VARCHAR(50) NOT NULL COMMENT 'e.g., loan_paid, 3_days_due, 5_days_due, manual',
            semaphore_message_id VARCHAR(100) DEFAULT NULL,
            status VARCHAR(30) NOT NULL COMMENT 'SENT, FAILED, QUEUED, DRY_RUN',
            api_response TEXT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_loan_date (loan_no, created_at),
            KEY idx_trigger_status (trigger_type, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
}

/**
 * Normalizes a raw phone number into Semaphore's expected 09XXXXXXXXX format.
 * Strips spaces/dashes/parentheses and +63/63/0 prefixes. Returns false if it
 * doesn't resolve to a valid 10-digit PH mobile number.
 */
function lfr_normalize_ph_mobile($raw) {
    $digits = preg_replace('/[^0-9]/', '', (string) $raw);

    if (strpos($digits, '63') === 0 && strlen($digits) === 12) {
        $digits = substr($digits, 2);
    } elseif (strpos($digits, '0') === 0 && strlen($digits) === 11) {
        $digits = substr($digits, 1);
    }

    if (strlen($digits) === 10 && $digits[0] === '9') {
        return '0' . $digits;
    }

    return false;
}

/**
 * Records every send attempt (real or dry-run) for auditing and idempotency checks.
 */
function lfr_log_sms_attempt($conn, $loan_no, $cust_no, $mobile, $message, $trigger_type, $status, $api_response, $message_id = null) {
    $esc_loan_no = mysqli_real_escape_string($conn, $loan_no);
    $esc_cust_no = mysqli_real_escape_string($conn, $cust_no);
    $esc_mobile = mysqli_real_escape_string($conn, $mobile);
    $esc_message = mysqli_real_escape_string($conn, $message);
    $esc_trigger = mysqli_real_escape_string($conn, $trigger_type);
    $esc_status = mysqli_real_escape_string($conn, $status);
    $esc_response = mysqli_real_escape_string($conn, (string) $api_response);
    $message_id_sql = $message_id !== null ? "'" . mysqli_real_escape_string($conn, $message_id) . "'" : "NULL";

    mysqli_query($conn, "INSERT INTO lfr_sms_logs
        (loan_no, cust_no, mobile_number, message, trigger_type, status, api_response, semaphore_message_id)
        VALUES ('$esc_loan_no', '$esc_cust_no', '$esc_mobile', '$esc_message', '$esc_trigger', '$esc_status', '$esc_response', $message_id_sql)");

    return array(
        'success' => in_array($status, array('SENT', 'DRY_RUN'), true),
        'status' => $status,
        'mobile' => $mobile,
        'message' => $message,
        'api_response' => $api_response,
    );
}

/**
 * Sends (or, in dry-run mode, simulates + logs) a single SMS via Semaphore.
 */
function lfr_semaphore_send_sms($conn, $raw_number, $message, $trigger_type, $loan_no = '', $cust_no = '') {
    $mobile = lfr_normalize_ph_mobile($raw_number);

    if (!$mobile) {
        return lfr_log_sms_attempt($conn, $loan_no, $cust_no, (string) $raw_number, $message, $trigger_type, 'FAILED', 'Invalid or unparseable mobile number.');
    }

    $is_live = defined('SEMAPHORE_LIVE_MODE') && SEMAPHORE_LIVE_MODE === true;

    if (!$is_live) {
        return lfr_log_sms_attempt($conn, $loan_no, $cust_no, $mobile, $message, $trigger_type, 'DRY_RUN', 'Dry run - no SMS sent (SEMAPHORE_LIVE_MODE is false).');
    }

    if (!defined('SEMAPHORE_API_KEY') || empty(SEMAPHORE_API_KEY)) {
        return lfr_log_sms_attempt($conn, $loan_no, $cust_no, $mobile, $message, $trigger_type, 'FAILED', 'SEMAPHORE_API_KEY is not configured.');
    }

    $response = wp_remote_post('https://api.semaphore.co/api/v4/messages', array(
        'timeout' => 15,
        'body' => array(
            'apikey'     => SEMAPHORE_API_KEY,
            'number'     => $mobile,
            'message'    => $message,
            'sendername' => defined('SEMAPHORE_SENDER_NAME') ? SEMAPHORE_SENDER_NAME : 'SEMAPHORE',
        ),
    ));

    if (is_wp_error($response)) {
        return lfr_log_sms_attempt($conn, $loan_no, $cust_no, $mobile, $message, $trigger_type, 'FAILED', $response->get_error_message());
    }

    $body = wp_remote_retrieve_body($response);
    $code = wp_remote_retrieve_response_code($response);
    $status = ($code >= 200 && $code < 300) ? 'SENT' : 'FAILED';

    $message_id = null;
    if ($status === 'SENT') {
        $decoded = json_decode($body, true);
        if (is_array($decoded) && isset($decoded[0]['message_id'])) {
            $message_id = $decoded[0]['message_id'];
        }
    }

    return lfr_log_sms_attempt($conn, $loan_no, $cust_no, $mobile, $message, $trigger_type, $status, $body, $message_id);
}
