# WP Theme - Small Web App for Micro Lending

Updated: Dec 04, 2026

A small web app for managing micro lending. It keeps track of customers, loans, transactions and collectors, and includes reports, demand letters and SMS notifications.

This uses wpDataTable plugin to display the data and use the filter functionalities of the plugin.

The theme is a child theme of Bootspress WP Theme - https://pcm.wordpress.org/themes/bootspress/

Custom coded features/pages are:

## Transactions
- add-multiple-transactions.php - This will add/edit multiple payments of specific customers of each loan


## Loans
- loan-details-list.php - Display all the records and view each payments per Loans, can search with Customer No. or Loan No.
- print-loan-card.php - Printable loan card
- statement-of-account.php - Statement of Account of a loan


## Collectors
- collector-management.php - Add, edit and delete collector profiles (name, contact details, employment status, photo, notes, etc.)
- Collectors are stored in the `lfr_collectors` table, which is created automatically on first load
- Renaming a collector also updates the name in `lfr_loans.account` and `lfr_transactions.account`, so existing reports keep working
- A collector cannot be deleted while loans are still assigned to them, mark them as Resigned instead


## Reports
- daily-transactions.php - Reports for daily transactions and have the ability to print in PDF
- delinquent-customer-reports.php - Delinquency reports tracking consecutive unpaid collection days (excluding Sundays), follow-up CRM actions (Call Date, Promise to Pay Date, Memo), and top urgent follow-ups alert table. Shows a loading overlay while the report loads.
- delinquent-customers.php - List of delinquent customers


## Demand Letters
- demand-letter-1.php - Generate and print the 1st Demand Letter for a specific loan
- demand-letter-2.php - Generate and print the 2nd Demand Letter for a specific loan
- Both letters calculate outstanding balance including overdue penalties
- Print events are tracked with a timestamp saved to the `lfr_loans` table (`tracked_dl1`, `tracked_dl2`)
- A warning is shown if a demand letter has already been printed, including the date it was issued


## SMS Notifications
- sms-notifications.php - View the SMS log, run the check manually and baseline existing paid loans
- Sends a thank you SMS (via Semaphore) when a loan becomes fully paid/closed. The 3-day/5-day delinquency reminders in `SEMAPHORE-SMS-SPEC.md` are not built yet
- The check runs when a loan is edited in wpDataTables, daily through WP-Cron, and from the "Run Check Now" button
- Payoff Date is set to today when a loan is detected as closed, only if it is empty
- All attempts are logged in the `lfr_sms_logs` table, which is created automatically on first use
- Dry-run only by default, no SMS is sent unless `SEMAPHORE_LIVE_MODE` is set to `true` in `wp-config.php`
- `SEMAPHORE_API_KEY` and `SEMAPHORE_SENDER_NAME` are also set in `wp-config.php` (not in this repo)


## Other Info
- all scripts are found in js/myscript.js
- copy `includes/db-config-sample.php` to `includes/db-config.php` and add the database credentials (git-ignored)
- see `HANDOFF.md` and `WPDATATABLES-UPGRADE-NOTES.md` for more notes
