<?php
session_start();

require_once "db.php";

if (!isset($_SESSION['member_id'])) {
    header("Location: ../../homepage.php");
    exit();
}

if (!$conn) {
    die("Database connection failed.");
}

$member_id = (int) $_SESSION['member_id'];

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$search = trim($_GET['search'] ?? '');
$result = null;

/* ------------------------------------------------------------------
 | Is the member already in an organization?
 ------------------------------------------------------------------ */
$current_group_id = null;
$current_org = null;   // details of the organization the member already belongs to

$stmt = $conn->prepare("
    SELECT
        m.group_id,
        a.org_name,
        a.org_type,
        a.adm_fname
    FROM member_log m
    LEFT JOIN admin_log a ON a.id = m.group_id
    WHERE m.id = ?
    LIMIT 1
");
$stmt->bind_param("i", $member_id);
$stmt->execute();
$member_data = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($member_data && $member_data['group_id'] !== null) {
    $current_group_id = $member_data['group_id'];
    $current_org = $member_data;
}

/* ------------------------------------------------------------------
 | Does the member have a pending request?
 | Also load the organization's details so we can show it as a card.
 ------------------------------------------------------------------ */
$pending_request = null;   // full row: request id + org details
$pending_group_id = null;

$stmt = $conn->prepare("
    SELECT
        jr.id        AS request_id,
        jr.group_id  AS group_id,
        a.org_name,
        a.org_type,
        a.adm_fname
    FROM join_requests jr
    LEFT JOIN admin_log a ON a.id = jr.group_id
    WHERE jr.member_id = ?
      AND jr.status = 'pending'
    LIMIT 1
");
$stmt->bind_param("i", $member_id);
$stmt->execute();
$pending_request = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($pending_request) {
    $pending_group_id = (int) $pending_request['group_id'];
}

/* ------------------------------------------------------------------
 | Search organizations (by ID only) when the member searches
 ------------------------------------------------------------------ */
if ($search !== '') {

    $stmt = $conn->prepare("
        SELECT id, org_name, org_type, adm_fname
        FROM admin_log
        WHERE id = ?
        ORDER BY id ASC
    ");

    if (!$stmt) {
        die("Search preparation failed: " . $conn->error);
    }

    // Non-numeric searches use 0 so they never match an organization ID
    $id_search = is_numeric($search) ? (int) $search : 0;

    $stmt->bind_param("i", $id_search);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="find_org.css">
    <link rel="stylesheet" href="../dashboard_mem.css">
    <script src="../function.js"></script>
    <title>Find Organization</title>

    <style>
        /* Pending request section (shown below the search area) */
        .pending-request-section {
            margin-top: 32px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
        }

        .pending-request-section h3 {
            margin: 0 0 6px;
        }

        .pending-request-section .pending-note {
            margin: 0 0 14px;
            font-size: 0.9rem;
            color: #666;
        }

        .pending-request-section .organization-card {
            border-left: 4px solid #f0ad4e;
        }

        /* Current organization section */
        .current-org-section {
            margin-top: 32px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
        }

        .current-org-section h3 {
            margin: 0 0 6px;
        }

        .current-org-section .pending-note {
            margin: 0 0 14px;
            font-size: 0.9rem;
            color: #666;
        }

        .current-org-section .organization-card {
            border-left: 4px solid #28a745;
        }

        .joined-badge {
            display: inline-block;
            margin-bottom: 8px;
            padding: 3px 10px;
            border-radius: 999px;
            background: #d4edda;
            color: #256c3a;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.04em;
        }

        .pending-badge {
            display: inline-block;
            margin-bottom: 8px;
            padding: 3px 10px;
            border-radius: 999px;
            background: #fff3cd;
            color: #8a6d3b;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.04em;
        }
    </style>
</head>

<body>
<div class="dashboard-container">

    <!-- TOP NAVBAR -->
    <?php include '../navbar.php'; ?>

    <div class="main-wrapper">

        <!-- SIDEBAR MENU -->
        <aside class="sidebar">
            <ul class="menu">
                <br><br><br>
                <button class="menu-toggle-in" onclick="toggleSidebar()">☰</button>
                <?php include '../sidebar.php'; ?>
            </ul>
        </aside>

        <!-- MAIN CONTENT -->
        <br>
        <main class="content">
            <div class="container">
                <div class="find-org-container">

                    <!-- SEARCH -->
                    <div class="find-org-header">
                        <h2>Search Organizations</h2>
                        <p>Find an organization you want to join.</p>

                        <form method="GET" class="organization-search">
                            <input
                                type="text"
                                name="search"
                                placeholder="Enter Organization ID..."
                                value="<?= e($search) ?>"
                            >
                            <button type="submit">Search</button>
                        </form>
                    </div>

                    <!-- SEARCH RESULTS -->
                    <section class="summary-cards">
                        <div class="cards">
                            <div class="organization-list">

                                <?php if ($search === ''): ?>

                                    <p class="search-message">
                                        Search for an organization to see available groups.
                                    </p>

                                <?php elseif ($result && $result->num_rows > 0): ?>

                                    <?php while ($org = $result->fetch_assoc()): ?>
                                        <?php
                                        $group_id = (int) $org['id'];

                                        // Has this member requested THIS organization before?
                                        $request = null;
                                        $request_stmt = $conn->prepare("
                                            SELECT status
                                            FROM join_requests
                                            WHERE member_id = ?
                                              AND group_id = ?
                                            ORDER BY id DESC
                                            LIMIT 1
                                        ");

                                        if (!$request_stmt) {
                                            die("Request check failed: " . $conn->error);
                                        }

                                        $request_stmt->bind_param("ii", $member_id, $group_id);
                                        $request_stmt->execute();
                                        $request = $request_stmt->get_result()->fetch_assoc();
                                        $request_stmt->close();

                                        $joinClick = 'openJoinModal('
                                            . $group_id . ', '
                                            . e(json_encode($org['org_name']))
                                            . ')';
                                        ?>

                                        <div class="organization-card">

                                            <div class="organization-info">
                                                <h3><?= e($org['org_name']) ?></h3>
                                                <p><strong>Organization ID:</strong> <?= e($org['id']) ?></p>
                                                <p><strong>Type:</strong> <?= e($org['org_type']) ?></p>
                                                <p><strong>Organizer:</strong> <?= e($org['adm_fname']) ?></p>
                                            </div>

                                            <!-- JOIN ACTION -->
                                            <div class="organization-action">

                                                <?php if ($current_group_id !== null): ?>

                                                    <button class="join-btn approved-btn" disabled>
                                                        <?= (int) $current_group_id === $group_id
                                                            ? 'Already Joined'
                                                            : 'Already in Another Organization' ?>
                                                    </button>

                                                <?php elseif ($pending_group_id !== null): ?>

                                                    <button class="join-btn pending-btn" disabled>
                                                        <?= $pending_group_id === $group_id
                                                            ? 'Request Pending'
                                                            : 'Pending Another Organization' ?>
                                                    </button>

                                                <?php elseif ($request && $request['status'] === 'rejected'): ?>

                                                    <button type="button" class="join-btn" onclick="<?= $joinClick ?>">
                                                        Request Again
                                                    </button>

                                                <?php else: ?>

                                                    <button type="button" class="join-btn" onclick="<?= $joinClick ?>">
                                                        Request to Join
                                                    </button>

                                                <?php endif; ?>

                                            </div>

                                        </div>

                                    <?php endwhile; ?>

                                <?php else: ?>

                                    <p class="no-organizations">
                                        No organization found for
                                        "<strong><?= e($search) ?></strong>".
                                        <br>Organization ID only
                                    </p>

                                <?php endif; ?>

                            </div>
                        </div>
                    </section>

                    <!-- YOUR CURRENT ORGANIZATION (visible once the member has joined one) -->
                    <?php if ($current_org): ?>
                        <section class="current-org-section">

                            <h3>Your Current Organization</h3>
                            <p class="pending-note">
                                You are currently a member of this organization.
                            </p>

                            <div class="organization-card">

                                <div class="organization-info">
                                    <span class="joined-badge">JOINED</span>

                                    <h3><?= e($current_org['org_name'] ?? 'Unknown organization') ?></h3>
                                    <p><strong>Organization ID:</strong> <?= e($current_org['group_id']) ?></p>
                                    <p><strong>Type:</strong> <?= e($current_org['org_type'] ?? '—') ?></p>
                                    <p><strong>Organizer:</strong> <?= e($current_org['adm_fname'] ?? '—') ?></p>
                                </div>

                            </div>

                        </section>
                    <?php endif; ?>

                    <!-- YOUR PENDING REQUEST (always visible while a request is pending) -->
                    <?php if ($pending_request): ?>
                        <section class="pending-request-section">

                            <h3>Your Pending Request</h3>
                            <p class="pending-note">
                                You asked to join this organization. You can cancel the
                                request below while it is still waiting for approval.
                            </p>

                            <div class="organization-card">

                                <div class="organization-info">
                                    <span class="pending-badge">PENDING APPROVAL</span>

                                    <h3><?= e($pending_request['org_name'] ?? 'Unknown organization') ?></h3>
                                    <p><strong>Organization ID:</strong> <?= e($pending_request['group_id']) ?></p>
                                    <p><strong>Type:</strong> <?= e($pending_request['org_type'] ?? '—') ?></p>
                                    <p><strong>Organizer:</strong> <?= e($pending_request['adm_fname'] ?? '—') ?></p>
                                </div>

                                <div class="organization-action">
                                    <form
                                        method="POST"
                                        action="cancel_join_request.php"
                                        onsubmit="return confirm('Cancel your request to join this organization?');"
                                    >
                                        <input type="hidden" name="request_id" value="<?= (int) $pending_request['request_id'] ?>">
                                        <button type="submit" class="join-btn">Cancel Request</button>
                                    </form>
                                </div>

                            </div>

                        </section>
                    <?php endif; ?>

                </div>
            </div>
        </main>
    </div>

    <!-- JOIN CONFIRMATION MODAL -->
    <div id="joinModal" class="join-modal">
        <div class="join-modal-content">

            <h3>Request to Join?</h3>

            <p>
                Are you sure you want to request to join
                <strong id="modalOrgName"></strong>?
            </p>

            <div class="join-modal-actions">

                <button type="button" class="cancel-btn" onclick="closeJoinModal()">
                    Cancel
                </button>

                <form method="POST" action="request_join.php">
                    <input type="hidden" name="group_id" id="modalGroupId">
                    <button type="submit" class="confirm-join-btn">
                        Yes, Request to Join
                    </button>
                </form>

            </div>

        </div>
    </div>

</div>

<script>
    const currentDate = document.getElementById('currentDate');
    if (currentDate) {
        currentDate.textContent = new Date().toLocaleDateString();
    }

    function openJoinModal(groupId, orgName) {
        document.getElementById("modalGroupId").value = groupId;
        document.getElementById("modalOrgName").textContent = orgName;
        document.getElementById("joinModal").style.display = "flex";
    }

    function closeJoinModal() {
        document.getElementById("joinModal").style.display = "none";
    }
</script>

</body>
</html>
