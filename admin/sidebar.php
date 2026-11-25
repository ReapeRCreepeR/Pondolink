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
            <li>
    <a href="/OnlinePaluwaganSystem/admin/contribution-monitoring/manage-cycle-members.php">
        <svg xmlns="http://www.w3.org/2000/svg"
             width="20"
             height="20"
             viewBox="0 0 24 24"
             fill="none"
             stroke="currentColor"
             stroke-width="2"
             stroke-linecap="round"
             stroke-linejoin="round"
             class="lucide lucide-users-round">
            <path d="M18 21a8 8 0 0 0-16 0" />
            <circle cx="10" cy="8" r="5" />
            <path d="M22 20c0-3.37-2-6.5-4-8a5 5 0 0 0-.45-8.3" />
        </svg>
        Manage Cycle Members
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