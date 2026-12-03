<?php
/**
 * Template Name: Collector Management
 * Template Post Type: page, post
 */

get_header();
?>

<main id="primary" class="site-main collector-management-page" role="main">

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
include __DIR__ . '/../includes/collector-schema.php';
lfr_ensure_collectors_table($conn);

// Fetch all collectors
$collectors = [];
if ($res = mysqli_query($conn, "SELECT * FROM lfr_collectors ORDER BY full_name ASC")) {
    while ($row = mysqli_fetch_assoc($res)) {
        $collectors[] = $row;
    }
    mysqli_free_result($res);
}

// Aggregate loan counts per account in a single query (avoid N+1 queries per row)
$loan_counts = [];
if ($res2 = mysqli_query($conn, "SELECT account, COUNT(*) AS total_loans, SUM(status = 'Active') AS active_loans FROM lfr_loans GROUP BY account")) {
    while ($row = mysqli_fetch_assoc($res2)) {
        $loan_counts[$row['account']] = $row;
    }
    mysqli_free_result($res2);
}

// Lookups for succession traceability (no extra queries, built from the collectors already fetched)
$id_to_name = [];
foreach ($collectors as $c) {
    $id_to_name[(int) $c['id']] = $c['full_name'];
}
$replaced_by = []; // resigned collector's id => name of the collector replacing them
foreach ($collectors as $c) {
    if (!empty($c['replaces_collector_id'])) {
        $replaced_by[(int) $c['replaces_collector_id']] = $c['full_name'];
    }
}

$status_badge_class = [
    'Active'   => 'bg-success',
    'On Leave' => 'bg-warning text-dark',
    'Resigned' => 'bg-secondary',
];

/**
 * Renders a circular avatar: the collector's photo if set, otherwise a
 * color-coded initials badge (color derived deterministically from the name).
 */
function lfr_collector_avatar($full_name, $photo_url) {
    if (!empty($photo_url)) {
        return '<img src="' . esc_url($photo_url) . '" class="collectorAvatar" alt="">';
    }

    $parts = preg_split('/\s+/', trim($full_name));
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $initials .= mb_substr($p, 0, 1);
    }
    $initials = mb_strtoupper($initials);

    $palette = ['#7C3AED', '#2563EB', '#059669', '#DC2626', '#D97706', '#DB2777', '#0891B2'];
    $hash = 0;
    for ($i = 0; $i < strlen($full_name); $i++) {
        $hash += ord($full_name[$i]);
    }
    $color = $palette[$hash % count($palette)];

    return '<div class="collectorAvatar collectorAvatarInitials" style="background-color: ' . esc_attr($color) . ';">' . esc_html($initials) . '</div>';
}
?>

<div class="collectorCard bg-white rounded shadow-sm border">
    <div class="d-flex flex-wrap justify-content-between align-items-center collectorCardHeader px-4 py-3">
        <h6 class="mb-0 collectorCardTitle">LFR Collectors</h6>
        <button type="button" class="btn btn-success px-4 btn_add_collector">
            <i class="fa fa-plus me-1"></i> Add New Collector
        </button>
    </div>
    <div class="table-responsive">
    <table class="table align-middle mb-0 collector-table">
        <thead>
            <tr>
                <th style="width: 60px;">ID</th>
                <th>Collector</th>
                <th style="width: 110px;">Status</th>
                <th style="width: 170px;">Contact</th>
                <th style="width: 200px;">Employment Dates</th>
                <th style="width: 120px;">Loans</th>
                <th style="width: 220px;">Succession</th>
                <th style="width: 130px; text-align: center;">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($collectors)): ?>
                <?php foreach ($collectors as $c):
                    $counts = $loan_counts[$c['full_name']] ?? ['total_loans' => 0, 'active_loans' => 0];
                    $badge_class = $status_badge_class[$c['employment_status']] ?? 'bg-secondary';
                ?>
                <tr class="collector-row" data-collector='<?php echo esc_attr(json_encode($c)); ?>'>
                    <td class="collectorIdCell"><?php echo (int) $c['id']; ?></td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <?php echo lfr_collector_avatar($c['full_name'], $c['photo_url']); ?>
                            <div>
                                <div class="fw-bold collectorNameText"><?php echo esc_html($c['full_name']); ?></div>
                                <?php if (!empty($c['nickname'])): ?>
                                    <small class="text-muted">"<?php echo esc_html($c['nickname']); ?>"</small>
                                <?php endif; ?>
                                <?php if (!empty($c['previous_name'])): ?>
                                    <small class="text-muted d-block collectorFormerName">Formerly: <?php echo esc_html($c['previous_name']); ?></small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </td>
                    <td><span class="badge <?php echo $badge_class; ?>"><?php echo esc_html($c['employment_status']); ?></span></td>
                    <td>
                        <?php if (!empty($c['contact_number'])): ?>
                            <div class="small"><i class="fa fa-phone text-success me-1"></i><?php echo esc_html($c['contact_number']); ?></div>
                        <?php endif; ?>
                        <?php if (!empty($c['email'])): ?>
                            <div class="small text-muted"><?php echo esc_html($c['email']); ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <div>Hired: <?php echo !empty($c['date_hired']) ? esc_html(date('M d, Y', strtotime($c['date_hired']))) : '&mdash;'; ?></div>
                        <?php if (!empty($c['date_resigned'])): ?>
                            <div class="text-danger">Left: <?php echo esc_html(date('M d, Y', strtotime($c['date_resigned']))); ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ((int) $counts['active_loans'] > 0): ?>
                            <span class="collectorLoanBadge"><?php echo (int) $counts['active_loans']; ?></span>
                        <?php endif; ?>
                        <small class="d-block text-muted mt-1"><?php echo (int) $counts['total_loans']; ?> total</small>
                    </td>
                    <td class="small">
                        <?php if (!empty($c['replaces_collector_id']) && isset($id_to_name[(int) $c['replaces_collector_id']])): ?>
                            <div><i class="fa fa-arrow-right text-muted me-1"></i>Replacing: <strong><?php echo esc_html($id_to_name[(int) $c['replaces_collector_id']]); ?></strong></div>
                        <?php endif; ?>
                        <?php if (isset($replaced_by[(int) $c['id']])): ?>
                            <div><i class="fa fa-arrow-left text-muted me-1"></i>Replaced by: <strong><?php echo esc_html($replaced_by[(int) $c['id']]); ?></strong></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-outline-primary btn-sm btn_edit_collector w-100 mb-1" title="Edit Collector">
                            <i class="fa fa-edit"></i> Edit
                        </button>
                        <button type="button" class="btn btn-outline-danger btn-sm btn_delete_collector w-100" data-collector-id="<?php echo (int) $c['id']; ?>" data-collector-name="<?php echo esc_attr($c['full_name']); ?>" title="Delete Collector">
                            <i class="fa fa-trash"></i> Delete
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No collectors yet. Click "Add New Collector" to create one.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

<!-- SLIDE-OUT PANEL: Add / Edit Collector -->
<div id="slide-out-panel" class="slide-out-panel">
    <section class="p-4">
        <h3 class="mb-4" id="collectorPanelTitle">Add New Collector</h3>

        <input type="hidden" id="collectorId" value="0">
        <input type="hidden" id="collectorOriginalName" value="">

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label fw-bold small">Full Name *</label>
                <input type="text" class="form-control" id="collectorFullName" required>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold small">Nickname</label>
                <input type="text" class="form-control" id="collectorNickname">
            </div>

            <div class="col-md-6">
                <label class="form-label fw-bold small">Birthday</label>
                <input type="date" class="form-control" id="collectorBirthday">
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold small">Contact Number</label>
                <input type="text" class="form-control" id="collectorContactNumber">
            </div>

            <div class="col-md-6">
                <label class="form-label fw-bold small">Email</label>
                <input type="email" class="form-control" id="collectorEmail">
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold small">Address</label>
                <input type="text" class="form-control" id="collectorAddress">
            </div>

            <div class="col-md-4">
                <label class="form-label fw-bold small">Date Hired</label>
                <input type="date" class="form-control" id="collectorDateHired">
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold small">Employment Status</label>
                <select class="form-select" id="collectorEmploymentStatus">
                    <option value="Active">Active</option>
                    <option value="On Leave">On Leave</option>
                    <option value="Resigned">Resigned</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold small">Date Resigned</label>
                <input type="date" class="form-control" id="collectorDateResigned" disabled>
            </div>

            <div class="col-md-6">
                <label class="form-label fw-bold small">Emergency Contact Name</label>
                <input type="text" class="form-control" id="collectorEmergencyContactName">
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold small">Emergency Contact Number</label>
                <input type="text" class="form-control" id="collectorEmergencyContactNumber">
            </div>

            <div class="col-md-12">
                <label class="form-label fw-bold small">Photo URL <small class="text-muted">(paste a Media Library link)</small></label>
                <input type="text" class="form-control" id="collectorPhotoUrl" placeholder="https://...">
            </div>

            <div class="col-md-12">
                <label class="form-label fw-bold small">Replacing Collector <small class="text-muted">(optional, for traceability only - does not move any loans)</small></label>
                <select class="form-select" id="collectorReplaces">
                    <option value="0">&mdash; None &mdash;</option>
                    <?php foreach ($collectors as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" data-name="<?php echo esc_attr($c['full_name']); ?>">
                            <?php echo esc_html($c['full_name']); ?><?php echo $c['employment_status'] === 'Resigned' ? ' (Resigned)' : ''; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-12">
                <label class="form-label fw-bold small">Bio</label>
                <textarea class="form-control" id="collectorBio" rows="3"></textarea>
            </div>
            <div class="col-md-12">
                <label class="form-label fw-bold small">Notes</label>
                <textarea class="form-control" id="collectorNotes" rows="3" placeholder="Internal notes..."></textarea>
            </div>

            <div class="col-md-12 mt-4">
                <button type="button" class="btn btn-success px-4" id="btnSaveCollector">
                    <i class="fa fa-save"></i> Save Collector
                </button>
            </div>
        </div>
    </section>
</div>

<div class="mb-5"></div>

</main><!-- #primary -->

<style>
.collector-management-page,
.collector-management-page.site-main,
body.page-template-collector-management .container,
body.page-template-collector-management .site-main {
    max-width: 1500px !important;
    width: 98% !important;
    margin-left: auto !important;
    margin-right: auto !important;
    padding-left: 15px !important;
    padding-right: 15px !important;
}

.collectorCardHeader {
    border-bottom: 1px solid #eee;
}
.collectorCardTitle {
    text-transform: uppercase;
    letter-spacing: .04em;
    font-weight: 700;
    color: #333;
}

.collector-table {
    border-collapse: collapse;
}
.collector-table thead th {
    background: #fff;
    border-bottom: 2px solid #eee;
    color: #212529;
    text-transform: uppercase;
    font-size: 12px;
    letter-spacing: .04em;
    font-weight: 700;
    padding: 14px 12px;
    white-space: nowrap;
}
.collector-table tbody td {
    border-bottom: 1px solid #f0f0f0;
    padding: 12px;
    font-size: 14px;
    vertical-align: middle;
}
.collector-table tbody tr:last-child td {
    border-bottom: none;
}
.collector-table tbody tr:nth-child(even) {
    background-color: #e1e1e14f;
}
.collector-table tbody tr:hover {
    background-color: #fafbfc;
}
.collectorIdCell {
    color: #333;
    font-weight: 600;
}
.collector-table .badge {
    font-size: 0.9rem;
}
.collectorNameText {
    color: #212529;
}
.collectorFormerName {
    font-style: italic;
    font-size: 11px;
}

.collectorAvatar {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    object-fit: cover;
    flex-shrink: 0;
}
.collectorAvatarInitials {
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-weight: 700;
    font-size: 14px;
}

.collectorLoanBadge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 22px;
    padding: 0 6px;
    border-radius: 5px;
    background-color: #16a34a;
    color: #fff;
    font-size: 12px;
    font-weight: 700;
}
</style>

<script>
jQuery(function($) {

    function resetCollectorForm() {
        $('#collectorId').val('0');
        $('#collectorOriginalName').val('');
        $('#collectorPanelTitle').text('Add New Collector');
        $('#collectorFullName, #collectorNickname, #collectorBirthday, #collectorContactNumber, #collectorEmail, #collectorAddress, #collectorDateHired, #collectorDateResigned, #collectorPhotoUrl, #collectorEmergencyContactName, #collectorEmergencyContactNumber, #collectorBio, #collectorNotes').val('');
        $('#collectorEmploymentStatus').val('Active');
        $('#collectorDateResigned').prop('disabled', true);
        $('#collectorReplaces').val('0').find('option').prop('disabled', false);
    }

    // Show/enable Date Resigned only when status is Resigned
    $(document).on('change', '#collectorEmploymentStatus', function() {
        var isResigned = ($(this).val() === 'Resigned');
        $('#collectorDateResigned').prop('disabled', !isResigned);
        if (!isResigned) {
            $('#collectorDateResigned').val('');
        }
    });

    $(document).on('click', '.btn_add_collector', function() {
        resetCollectorForm();
        if (window.lfrSlideOutPanel) { window.lfrSlideOutPanel.open(); }
    });

    $(document).on('click', '.btn_edit_collector', function() {
        var data = $(this).closest('tr').data('collector');

        $('#collectorPanelTitle').text('Edit Collector');
        $('#collectorId').val(data.id);
        $('#collectorOriginalName').val(data.full_name);
        $('#collectorFullName').val(data.full_name);
        $('#collectorNickname').val(data.nickname);
        $('#collectorBirthday').val(data.birthday);
        $('#collectorContactNumber').val(data.contact_number);
        $('#collectorEmail').val(data.email);
        $('#collectorAddress').val(data.address);
        $('#collectorDateHired').val(data.date_hired);
        $('#collectorEmploymentStatus').val(data.employment_status || 'Active');
        $('#collectorDateResigned').val(data.date_resigned).prop('disabled', data.employment_status !== 'Resigned');
        $('#collectorPhotoUrl').val(data.photo_url);
        $('#collectorEmergencyContactName').val(data.emergency_contact_name);
        $('#collectorEmergencyContactNumber').val(data.emergency_contact_number);
        $('#collectorBio').val(data.bio);
        $('#collectorNotes').val(data.notes);

        // A collector can't replace themselves - disable their own option
        $('#collectorReplaces').find('option').prop('disabled', false);
        $('#collectorReplaces').find('option[value="' + data.id + '"]').prop('disabled', true);
        $('#collectorReplaces').val(data.replaces_collector_id || '0');

        if (window.lfrSlideOutPanel) { window.lfrSlideOutPanel.open(); }
    });

    $(document).on('click', '#btnSaveCollector', function() {
        var $btn = $(this);
        var fullName = $.trim($('#collectorFullName').val());
        var originalName = $('#collectorOriginalName').val();
        var collectorId = $('#collectorId').val();

        if (!fullName) {
            alert('Full Name is required.');
            $('#collectorFullName').focus();
            return false;
        }

        if (collectorId !== '0' && originalName !== '' && originalName !== fullName) {
            if (!confirm('Renaming will update every loan and transaction currently linked to "' + originalName + '". Continue?')) {
                return false;
            }
        }

        var origBtnHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving...');

        $.ajax({
            url: '/wp-content/themes/lfr-lending/includes/api/save_collector.php',
            type: 'POST',
            dataType: 'json',
            data: {
                collector_id: collectorId,
                full_name: fullName,
                nickname: $('#collectorNickname').val(),
                birthday: $('#collectorBirthday').val(),
                contact_number: $('#collectorContactNumber').val(),
                email: $('#collectorEmail').val(),
                address: $('#collectorAddress').val(),
                date_hired: $('#collectorDateHired').val(),
                employment_status: $('#collectorEmploymentStatus').val(),
                date_resigned: $('#collectorDateResigned').val(),
                photo_url: $('#collectorPhotoUrl').val(),
                emergency_contact_name: $('#collectorEmergencyContactName').val(),
                emergency_contact_number: $('#collectorEmergencyContactNumber').val(),
                bio: $('#collectorBio').val(),
                notes: $('#collectorNotes').val(),
                replaces_collector_id: $('#collectorReplaces').val()
            },
            success: function(response) {
                $btn.prop('disabled', false).html(origBtnHtml);
                if (response && response.statusCode == 200) {
                    alert(response.message);
                    location.reload();
                } else {
                    alert('Error: ' + (response.error || 'Unknown error occurred.'));
                }
            },
            error: function(xhr, status, error) {
                console.error('Save Collector Error:', status, error, xhr.responseText);
                alert('AJAX error saving collector: ' + error);
                $btn.prop('disabled', false).html(origBtnHtml);
            }
        });
    });

    $(document).on('click', '.btn_delete_collector', function() {
        var collectorId = $(this).data('collector-id');
        var collectorName = $(this).data('collector-name');

        if (!confirm('Are you sure you want to delete "' + collectorName + '"? This cannot be undone.')) {
            return false;
        }

        $.ajax({
            url: '/wp-content/themes/lfr-lending/includes/api/delete_collector.php',
            type: 'POST',
            dataType: 'json',
            data: { collector_id: collectorId },
            success: function(response) {
                if (response && response.statusCode == 200) {
                    alert(response.message);
                    location.reload();
                } else {
                    alert('Error: ' + (response.error || 'Unknown error occurred.'));
                }
            },
            error: function(xhr, status, error) {
                console.error('Delete Collector Error:', status, error, xhr.responseText);
                alert('AJAX error deleting collector: ' + error);
            }
        });
    });

});
</script>

<?php
mysqli_close($conn);
get_footer();
