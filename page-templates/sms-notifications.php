<?php
/**
 * Template Name: SMS Notifications
 * Template Post Type: page, post
 */

get_header();
?>

<main id="primary" class="site-main sms-notifications-page" role="main">

	<?php
	while ( have_posts() ) :
		the_post();

		if ( is_single() ) {
			get_template_part( 'template-parts/content', get_post_type() );
		} else {
			get_template_part( 'template-parts/content', 'page' );
		}

	endwhile; // End of the loop.
	?>

<?php
include __DIR__ . '/../includes/db-config.php';
include __DIR__ . '/../includes/semaphore-sms.php';
lfr_ensure_sms_logs_table($conn);

$is_live = defined('SEMAPHORE_LIVE_MODE') && SEMAPHORE_LIVE_MODE === true;

// BASELINE_SKIPPED rows (historical loans already paid/closed before this feature existed)
// are kept for idempotency but excluded from this view - only genuinely new triggers show here.
$logs = [];
if ($res = mysqli_query($conn, "SELECT * FROM lfr_sms_logs WHERE status != 'BASELINE_SKIPPED' ORDER BY created_at DESC LIMIT 100")) {
    while ($row = mysqli_fetch_assoc($res)) {
        $logs[] = $row;
    }
    mysqli_free_result($res);
}

$baselined_count = 0;
if ($res_bc = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM lfr_sms_logs WHERE status = 'BASELINE_SKIPPED'")) {
    $baselined_count = (int) mysqli_fetch_assoc($res_bc)['cnt'];
    mysqli_free_result($res_bc);
}

$status_badge_class = [
    'SENT'    => 'bg-success',
    'DRY_RUN' => 'bg-info text-dark',
    'FAILED'  => 'bg-danger',
    'QUEUED'  => 'bg-warning text-dark',
];
?>

<div class="smsCard bg-white rounded shadow-sm border mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center smsCardHeader px-4 py-3">
        <h6 class="mb-0 smsCardTitle">SMS Notifications - Loan Fully Paid (Prototype)</h6>
        <button type="button" class="btn btn-success px-4" id="btnRunSmsCheck">
            <i class="fa fa-play me-1"></i> Run Check Now
        </button>
    </div>
    <div class="px-4 py-3">
        <?php if ($is_live): ?>
            <div class="alert alert-danger mb-3">
                <strong><i class="fa fa-exclamation-triangle me-1"></i> LIVE MODE</strong> - <code>SEMAPHORE_LIVE_MODE</code> is enabled. Real SMS messages will be sent and Semaphore credits will be used.
            </div>
        <?php else: ?>
            <div class="alert alert-info mb-3">
                <strong><i class="fa fa-flask me-1"></i> DRY RUN MODE</strong> - No real SMS will be sent. Every check below is simulated and logged so you can review exactly what would go out. Set <code>SEMAPHORE_LIVE_MODE</code> to <code>true</code> in <code>wp-config.php</code> once credits are purchased to go live.
            </div>
        <?php endif; ?>
        <p class="text-muted small mb-0">Checks all loans where the balance is fully paid off (or status reads Closed/Paid) and haven't been notified yet, and sends a thank-you SMS to the customer's mobile number on file. Runs automatically once a day, or click "Run Check Now" to test immediately.</p>
        <div id="smsCheckResult" class="mt-3"></div>

        <div class="border-top mt-3 pt-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="small text-muted">
                <?php if ($baselined_count > 0): ?>
                    <?php echo (int) $baselined_count; ?> historical loan(s) already paid/closed before this feature existed have been baselined (excluded from the log below, will never be texted).
                <?php else: ?>
                    One-time setup: baseline any loans that are already paid/closed today so only <em>new</em> closures trigger a notification going forward.
                <?php endif; ?>
            </div>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnBaselineSms">
                <i class="fa fa-history me-1"></i> Baseline Existing Paid Loans
            </button>
        </div>
    </div>
</div>

<div class="smsCard bg-white rounded shadow-sm border">
    <div class="smsCardHeader px-4 py-3">
        <h6 class="mb-0 smsCardTitle">Dispatch Log <small class="text-muted text-normal">(most recent 100, excludes baselined history)</small></h6>
    </div>
    <div class="table-responsive">
    <table class="table align-middle mb-0 sms-log-table">
        <thead>
            <tr>
                <th style="width: 150px;">Date</th>
                <th style="width: 90px;">Loan #</th>
                <th style="width: 110px;">Mobile</th>
                <th style="width: 100px;">Trigger</th>
                <th style="width: 90px;">Status</th>
                <th>Message</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($logs)): ?>
                <?php foreach ($logs as $log):
                    $badge_class = $status_badge_class[$log['status']] ?? 'bg-secondary';
                ?>
                <tr>
                    <td class="small text-muted"><?php echo esc_html(date('M d, Y g:i A', strtotime($log['created_at']))); ?></td>
                    <td class="small fw-bold"><?php echo esc_html($log['loan_no']); ?></td>
                    <td class="small"><?php echo esc_html($log['mobile_number'] ?: '&mdash;'); ?></td>
                    <td class="small"><?php echo esc_html($log['trigger_type']); ?></td>
                    <td><span class="badge <?php echo $badge_class; ?>"><?php echo esc_html($log['status']); ?></span></td>
                    <td class="small" title="<?php echo esc_attr($log['api_response']); ?>"><?php echo esc_html($log['message']); ?></td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No SMS activity yet. Click "Run Check Now" above to test.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

</main><!-- #primary -->

<style>
.sms-notifications-page,
.sms-notifications-page.site-main,
body.page-template-sms-notifications .container,
body.page-template-sms-notifications .site-main {
    max-width: 1400px !important;
    width: 98% !important;
    margin-left: auto !important;
    margin-right: auto !important;
    padding-left: 15px !important;
    padding-right: 15px !important;
}
.smsCardHeader {
    border-bottom: 1px solid #eee;
}
.smsCardTitle {
    text-transform: uppercase;
    letter-spacing: .04em;
    font-weight: 700;
    color: #333;
    font-size: 13px;
}
.sms-log-table thead th {
    background: #fff;
    border-bottom: 2px solid #eee;
    color: #212529;
    text-transform: uppercase;
    font-size: 12px;
    letter-spacing: .04em;
    font-weight: 700;
    padding: 12px;
    white-space: nowrap;
}
.sms-log-table tbody td {
    border-bottom: 1px solid #f0f0f0;
    padding: 10px 12px;
    font-size: 13px;
    vertical-align: middle;
}
.sms-log-table tbody tr:last-child td {
    border-bottom: none;
}
.sms-log-table tbody tr:nth-child(even) {
    background-color: #e1e1e14f;
}
</style>

<script>
jQuery(function($) {

    $(document).on('click', '#btnRunSmsCheck', function() {
        var $btn = $(this);
        var origHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Running...');
        $('#smsCheckResult').html('');

        $.ajax({
            url: '/wp-content/themes/lfr-lending/includes/api/run_sms_check.php',
            type: 'POST',
            dataType: 'json',
            success: function(response) {
                $btn.prop('disabled', false).html(origHtml);

                if (response && response.statusCode == 200) {
                    var modeLabel = response.live_mode ? 'LIVE' : 'DRY RUN';
                    var html = '<div class="alert alert-success mb-0">Check complete (' + modeLabel + '). ' + response.processed + ' loan(s) processed.</div>';

                    if (response.processed === 0 && response.debug) {
                        if (response.debug.sql_error) {
                            html += '<div class="alert alert-danger mt-2 mb-0"><strong>SQL Error:</strong> ' + response.debug.sql_error + '</div>';
                        } else if (response.debug.candidates && response.debug.candidates.length > 0) {
                            var rows = response.debug.candidates.map(function(c) {
                                return '<tr><td>' + c.loan_no + '</td><td>[' + c.status + ']</td><td>' + c.balance + '</td></tr>';
                            }).join('');
                            html += '<div class="alert alert-warning mt-2 mb-0">' +
                                '<strong>' + response.debug.candidates.length + ' loan(s) already match balance/status but were already logged before</strong> (so not re-processed this time). Delete their row(s) from lfr_sms_logs to re-test the same loan, or use a different one.' +
                                '<table class="table table-sm mt-2 mb-0 bg-white"><thead><tr><th>Loan #</th><th>Status (raw)</th><th>Balance</th></tr></thead><tbody>' + rows + '</tbody></table>' +
                                '</div>';
                        } else {
                            html += '<div class="alert alert-warning mt-2 mb-0">No loans currently match balance &le; 0 or a closed/paid status. Double-check the exact stored status text and balance value for your test loan.</div>';
                        }
                    }

                    $('#smsCheckResult').html(html);

                    if (response.processed > 0) {
                        setTimeout(function() { location.reload(); }, 1200);
                    }
                } else {
                    $('#smsCheckResult').html('<div class="alert alert-danger mb-0">Error: ' + (response.error || 'Unknown error occurred.') + '</div>');
                }
            },
            error: function(xhr, status, error) {
                console.error('SMS Check Error:', status, error, xhr.responseText);
                $btn.prop('disabled', false).html(origHtml);
                $('#smsCheckResult').html('<div class="alert alert-danger mb-0">AJAX error: ' + error + '</div>');
            }
        });
    });

    $(document).on('click', '#btnBaselineSms', function() {
        if (!confirm('This marks every loan that is ALREADY paid/closed today as handled, so they will never be texted - only loans that close from now on will trigger a notification. Safe to re-run. Continue?')) {
            return false;
        }

        var $btn = $(this);
        var origHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Baselining...');

        $.ajax({
            url: '/wp-content/themes/lfr-lending/includes/api/baseline_sms_check.php',
            type: 'POST',
            dataType: 'json',
            success: function(response) {
                $btn.prop('disabled', false).html(origHtml);

                if (response && response.statusCode == 200) {
                    alert(response.baselined + ' loan(s) baselined. They will never be texted; only new closures from now on will trigger a notification.');
                    location.reload();
                } else {
                    alert('Error: ' + (response.error || 'Unknown error occurred.'));
                }
            },
            error: function(xhr, status, error) {
                console.error('Baseline SMS Error:', status, error, xhr.responseText);
                $btn.prop('disabled', false).html(origHtml);
                alert('AJAX error: ' + error);
            }
        });
    });

});
</script>

<?php
mysqli_close($conn);
get_footer();
