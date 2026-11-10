<link rel="stylesheet" href="/OnlinePaluwaganSystem/admin/sidebar/sidebar.css">
<ul class="menu">
<ul class="menu">
    <li><a href="/OnlinePaluwaganSystem/admin/dashboard_adm.php">📊 Dashboard</a></li>
    <li><a href="/OnlinePaluwaganSystem/admin/member-count.php">👥 Members</a></li>
    <li><a href="/OnlinePaluwaganSystem/admin/create-cycles/create-cycle.php">📦 Create Cycle</a></li>
<li class="menu-dropdown">
    <button class="dropdown-toggle" id="cycleToggle">
        <span>📦 My Cycles</span>
        <span class="arrow" id="cycleArrow">⌄</span>
    </button>

    <ul class="submenu" id="cycleSubmenu">
        <li>
            <a href="/OnlinePaluwaganSystem/admin/view-cycles/view-cycles.php">
                📋 View Cycles
            </a>
        </li>

        <li>
            <a href="/OnlinePaluwaganSystem/admin/view-cycles/archive-history.php">
                🗄️ Archived Cycles
            </a>
        </li>
    </ul>
    <li><a href="/OnlinePaluwaganSystem/admin/payments/pending-payments.php">💸 Payments</a></li>
    <li><a href="/OnlinePaluwaganSystem/admin/contribution-monitoring/monitoring-contribution.php">💰 All Contributions</a></li>
    <li><a href="/OnlinePaluwaganSystem/admin/payouts/payout-schedule.php">🏆 Payout Schedule</a></li>
</ul>
                    </ul>
<script>
const cycleToggle = document.getElementById("cycleToggle");
const cycleSubmenu = document.getElementById("cycleSubmenu");
const cycleArrow = document.getElementById("cycleArrow");

cycleToggle.addEventListener("click", function () {
    cycleSubmenu.classList.toggle("active");
    cycleArrow.classList.toggle("rotate");
});
</script>