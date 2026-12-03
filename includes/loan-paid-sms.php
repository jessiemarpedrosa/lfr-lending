<?php
/**
 * "Loan Fully Paid" SMS trigger.
 * Scans lfr_loans for loans that have reached a paid/closed state and haven't been
 * notified yet, and sends (or dry-run logs) a thank-you SMS to the customer.
 * Idempotency: once any attempt is logged for a loan under this trigger, it is not
 * auto-retried by the scan - review lfr_sms_logs and resend manually if needed.
 */

define('LFR_SMS_TRIGGER_LOAN_PAID', 'loan_paid');

function lfr_build_loan_paid_message($row) {
    $first_name = trim((string) $row['fname']) !== '' ? trim($row['fname']) : 'Customer';
    $loan_no = $row['loan_no'];
    $total = number_format((float) $row['totalloanamt'], 2);

    return "Hi $first_name, good news! Your loan #$loan_no with LFR Lending (Total: PHP $total) has been fully paid. Thank you for your trust and prompt payments!";
}

/**
 * Finds loans that are fully paid/closed (balance <= 0, or a closed/paid status) and
 * not yet logged under the loan_paid trigger, and sends the notification for each.
 * Returns ['results' => per-loan send outcomes, 'debug' => diagnostics for the
 * prototype tool - which loans match the balance/status condition and any SQL error -
 * so a "0 processed" result can be explained instead of just silently swallowed.
 */
function lfr_process_paid_loan_notifications($conn) {
    $results = array();
    $debug = array('sql_error' => null, 'candidates' => array());

    $where_condition = "(loans.balance <= 0 OR LOWER(loans.status) IN ('closed', 'paid', 'fully paid'))";

    // Diagnostic: raw matches before the already-notified exclusion, so mismatches (bad
    // column values, unexpected status text, etc.) are visible instead of just "0 processed".
    if ($debug_res = mysqli_query($conn, "SELECT loan_no, status, balance FROM lfr_loans loans WHERE $where_condition LIMIT 20")) {
        while ($drow = mysqli_fetch_assoc($debug_res)) {
            $debug['candidates'][] = $drow;
        }
        mysqli_free_result($debug_res);
    } else {
        $debug['sql_error'] = mysqli_error($conn);
    }

    $sql = "SELECT loans.loan_no, loans.cust_no, loans.balance, loans.status, loans.totalloanamt, loans.account, loans.payoffdate,
                   cust.fname, cust.lname, cust.wcell
            FROM lfr_loans loans
            LEFT JOIN lfr_customers cust ON cust.custnum = loans.cust_no
            WHERE $where_condition
              AND loans.loan_no COLLATE utf8mb4_unicode_ci NOT IN (
                  SELECT loan_no FROM lfr_sms_logs WHERE trigger_type = '" . LFR_SMS_TRIGGER_LOAN_PAID . "'
              )";

    if ($res = mysqli_query($conn, $sql)) {
        while ($row = mysqli_fetch_assoc($res)) {
            // Auto-fill Payoff Date the moment a loan is detected as closed, only if it's
            // still empty - never overwrites a date staff already entered themselves.
            if (empty($row['payoffdate']) || $row['payoffdate'] === '0000-00-00') {
                $esc_loan_no = mysqli_real_escape_string($conn, $row['loan_no']);
                mysqli_query($conn, "UPDATE lfr_loans SET payoffdate = CURDATE() WHERE loan_no = '$esc_loan_no' AND (payoffdate IS NULL OR payoffdate = '0000-00-00')");
            }

            $message = lfr_build_loan_paid_message($row);

            if (empty($row['wcell'])) {
                $log = lfr_log_sms_attempt($conn, $row['loan_no'], $row['cust_no'], '', $message, LFR_SMS_TRIGGER_LOAN_PAID, 'FAILED', 'No mobile number on file for this customer.');
                $results[] = array_merge(array('loan_no' => $row['loan_no']), $log);
                continue;
            }

            $send_result = lfr_semaphore_send_sms($conn, $row['wcell'], $message, LFR_SMS_TRIGGER_LOAN_PAID, $row['loan_no'], $row['cust_no']);
            $results[] = array_merge(array('loan_no' => $row['loan_no']), $send_result);
        }
        mysqli_free_result($res);
    } else {
        $debug['sql_error'] = mysqli_error($conn);
    }

    return array('results' => $results, 'debug' => $debug);
}

/**
 * One-time setup action: marks every loan that is ALREADY paid/closed right now as
 * BASELINE_SKIPPED (not SENT/DRY_RUN/FAILED), so the historical backlog is never
 * notified and never appears in the "real" dispatch log. From this point on, only
 * loans that newly become paid/closed after the baseline will trigger a notification.
 * Clears any prior loan_paid log rows first (except real SENT ones) so re-running
 * this is safe/idempotent.
 */
function lfr_baseline_existing_paid_loans($conn) {
    mysqli_query($conn, "DELETE FROM lfr_sms_logs WHERE trigger_type = '" . LFR_SMS_TRIGGER_LOAN_PAID . "' AND status != 'SENT'");

    $where_condition = "(loans.balance <= 0 OR LOWER(loans.status) IN ('closed', 'paid', 'fully paid'))";

    $count = 0;
    $sql = "SELECT loans.loan_no, loans.cust_no FROM lfr_loans loans
            WHERE $where_condition
              AND loans.loan_no COLLATE utf8mb4_unicode_ci NOT IN (
                  SELECT loan_no FROM lfr_sms_logs WHERE trigger_type = '" . LFR_SMS_TRIGGER_LOAN_PAID . "'
              )";

    if ($res = mysqli_query($conn, $sql)) {
        while ($row = mysqli_fetch_assoc($res)) {
            lfr_log_sms_attempt($conn, $row['loan_no'], $row['cust_no'], '', '', LFR_SMS_TRIGGER_LOAN_PAID, 'BASELINE_SKIPPED', 'Already paid/closed before SMS notifications were enabled - intentionally not notified.');
            $count++;
        }
        mysqli_free_result($res);
    }

    return $count;
}
