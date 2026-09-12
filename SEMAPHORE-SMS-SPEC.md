# Semaphore SMS Automated Delinquency Notification System

## 1. Overview
This document specifies the technical design, database architecture, and integration flow for automatically sending SMS payment reminders and delinquency notifications to LFR Lending customers using the **Semaphore SMS API** and **WordPress WP-Cron / Server Cron**.

---

## 2. Core Business Rules & Trigger Milestones

1. **Active Loans Only**: Only loans with `status = 'Active'` and `balance > 0` are evaluated.
2. **Consecutive Days Without Payment**:
   - Evaluates the most recent transaction date from `lfr_transactions` (where `amt_received > 0` or `paid = 'TRUE'`). If no transactions exist, it falls back to `loan_date`.
   - Counts elapsed collection days up to today, **excluding Sundays** (non-collection days).
3. **Trigger Milestones**:
   - **Milestone 1 (3 Days Unpaid)**: Friendly payment reminder.
   - **Milestone 2 (5 Days Unpaid)**: Urgent delinquency notice warning of penalties.
4. **Idempotency (No Duplicate SMS)**:
   - The system checks `lfr_sms_logs` to ensure a customer/loan is never sent the same milestone SMS more than once per overdue period on the same day.

---

## 3. Database Schema

### Table: `lfr_sms_logs`
Tracks every SMS dispatch attempt and outcome for audits and duplicate prevention.

```sql
CREATE TABLE IF NOT EXISTS `lfr_sms_logs` (
  `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `loan_no` VARCHAR(50) NOT NULL,
  `cust_no` VARCHAR(50) NOT NULL,
  `mobile_number` VARCHAR(30) NOT NULL,
  `message` TEXT NOT NULL,
  `trigger_type` VARCHAR(50) NOT NULL COMMENT 'e.g., 3_days_due, 5_days_due, manual',
  `semaphore_message_id` VARCHAR(100) DEFAULT NULL,
  `status` VARCHAR(30) NOT NULL COMMENT 'SENT, FAILED, QUEUED',
  `api_response` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_loan_date` (`loan_no`, `created_at`),
  KEY `idx_trigger_status` (`trigger_type`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 4. Semaphore API Integration Service

* **API Endpoint**: `https://api.semaphore.co/api/v4/messages` (or `/priority`)
* **HTTP Method**: `POST`
* **Payload Parameters**:
  - `apikey`: API Key from Semaphore dashboard.
  - `number`: Philippine mobile number (standardized format: `09XXXXXXXXX` or `639XXXXXXXXX`).
  - `message`: Personalized message body.
  - `sendername`: Approved Sender Name (e.g. `LFRLENDING` or default `SEMAPHORE`).

### Mobile Number Normalization
Sanitizes raw numbers stored in `lfr_customers.wcell`:
- Removes spaces, dashes, parentheses, and prefixes (`+63`, `63`, `0`).
- Validates 10-digit Philippine mobile format (`9XXXXXXXXX`) and formats as `09XXXXXXXXX`.

---

## 5. SMS Message Templates & Dynamic Tags

### 3-Day Overdue (Friendly Reminder)
> *"Hi {first_name}, gentle reminder from LFR Lending: Your daily installment of PHP {daily_rate} for Loan #{loan_no} has no recorded payment for 3 days. Remaining balance: PHP {balance}. Please settle with your collector or visit our office. Thank you!"*

### 5-Day Overdue (Urgent Delinquency Warning)
> *"URGENT: Hi {first_name}, Loan #{loan_no} with LFR Lending is now 5 days overdue (Balance: PHP {balance}). Please settle immediately to avoid late penalties and formal demand letter issuance. Contact us @ 09772577244."*

**Supported Dynamic Placeholders**:
- `{first_name}`: Customer first name (`lfr_customers.fname`)
- `{full_name}`: Full name (`fname` + `lname`)
- `{loan_no}`: Loan identifier (`lfr_loans.loan_no`)
- `{cust_no}`: Customer number (`lfr_loans.cust_no`)
- `{daily_rate}`: Daily payment amount (`lfr_loans.dailyrate`)
- `{balance}`: Current remaining loan balance (`lfr_loans.balance`)
- `{days_unpaid}`: Calculated consecutive unpaid collection days

---

## 6. Scheduled Task Execution (WP-Cron & Server Cron)

1. **WP-Cron Hook**:
   ```php
   add_action('lfr_daily_sms_delinquency_cron', 'lfr_process_daily_delinquency_sms');
   ```
2. **Server-Level Cron (Recommended)**:
   Add a Linux crontab / cPanel Cron job running at 8:00 AM daily (Asia/Manila time):
   ```bash
   0 8 * * * curl -s https://yourdomain.com/wp-cron.php?doing_wp_cron > /dev/null 2>&1
   ```

---

## 7. WP Admin Management Features

1. **Settings Page** (`LFR Lending > SMS Settings`):
   - Semaphore API Key
   - Sender Name
   - Automation Enable/Disable Switch
   - Notification Time of Day
   - Template Editor for 3-Day & 5-Day messages
2. **Tools & Dry Run**:
   - "Send Test SMS" (sends a sample message to admin's phone number).
   - "Dry Run / Preview Recipients" (shows all customers who would receive SMS today without sending).
3. **SMS Dispatch Logs**:
   - Table displaying recent dispatches, recipient name, phone, loan number, status, and Semaphore response code.

