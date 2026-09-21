<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../homepage.php');
    exit;
}

$host = 'localhost';
$username = 'root';
$password = '';
$database = 'paluwagan';
$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    die('Database connection failed: ' . $conn->connect_error);
}

$admin_id = $_SESSION['admin_id'];
$stmt = $conn->prepare('SELECT id, fullname, email, mobile, username FROM member_log WHERE group_id = ? ORDER BY fullname ASC');
$stmt->bind_param('i', $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$members = [];
while ($row = $result->fetch_assoc()) {
    $members[] = $row;
}
$stmt->close();
$conn->close();

$membersJson = json_encode($members, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Raffle Rolleta</title>
    <link rel="stylesheet" href="dashboard_adm.css">
    <style>
        .raffle-page {
            padding: 20px;
        }
        .raffle-page h1 {
            margin-bottom: 16px;
        }
        .raffle-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 12px 22px;
            margin-bottom: 24px;
            font-size: 16px;
            background: #007bff;
            color: #fff;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
        }
        .modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.45);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 2000;
        }
        .modal-backdrop.open {
            display: flex;
        }
        .raffle-modal {
            background: #fff;
            width: min(1000px, 95vw);
            max-height: 450px;
            overflow: auto;
            border-radius: 16px;
            box-shadow: 0 18px 50px rgba(0,0,0,0.18);
            display: grid;
            grid-template-columns: 1fr;
        }
        .modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 18px 24px;
            border-bottom: 1px solid #eee;
        }
        .tabs {
            display: flex;
            gap: 8px;
        }
        .tab-button {
            padding: 10px 18px;
            border: none;
            background: #f1f5f9;
            border-radius: 999px;
            cursor: pointer;
            color: #334155;
            font-weight: 600;
        }
        .tab-button.active {
            background: #0b74ff;
            color: #fff;
        }
        .modal-close {
            border: none;
            background: transparent;
            font-size: 20px;
            cursor: pointer;
        }
        .modal-body {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            padding: 20px;
            overflow-y : auto;
        }
        .tab-panel {
            display: none;
            gap: 16px;
        }
        .tab-panel.active {
            display: grid;
        }
        .member-card, .wheel-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 16px;
            display: grid;
            gap: 14px;
        }
        .search-row {
            display: flex;
            gap: 10px;
            align-items: center;
            margin-bottom: 12px;
        }
        .search-row input {
            flex: 1;
            padding: 10px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            outline: none;
        }
        .member-list, .wheel-list {
            display: grid;
            gap: 10px;
            
        }
        .member-item, .wheel-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 14px 16px;
            border-radius: 10px;
            background: #fff;
            border: 1px solid #e2e8f0;
        }
        .member-item .member-name, .wheel-item .member-name {
            font-weight: 600;
            color: #0f172a;
        }
        .member-item small {
            color: #475569;
        }
        .primary-btn, .secondary-btn, .danger-btn {
            padding: 8px 14px;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
        }
        .primary-btn {
            background: #0b74ff;
            color: #fff;
        }
        .secondary-btn {
            background: #f1f5f9;
            color: #0f172a;
        }
        .danger-btn {
            background: #ef4444;
            color: #fff;
        }
        .danger-btn:disabled,
        .secondary-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        .modal-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 16px 24px;
            border-top: 1px solid #eee;
        }
        .spinner-state {
            color: #334155;
        }
        .wheel-panel {
            padding: 20px;
            display: grid;
            gap: 16px;
        }
        .wheel-panel .wheel-info {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        .wheel-canvas-box {
            display: grid;
            gap: 16px;
            justify-items: center;
        }
        canvas#rouletteCanvas {
            border: 1px solid #334155;
            border-radius: 18px;
            background: #fff;
        }
        .wheel-placeholder {
            padding: 24px;
            border-radius: 14px;
            background: #f8fafc;
            text-align: center;
            color: #475569;
            border: 1px dashed #cbd5e1;
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <nav class="navbar">
            <div class="navbar-left"><div class="logo">PondoLink</div></div>
            <div class="navbar-right">
                <span class="date" id="currentDate"></span>
                <button class="nav-btn">🔔</button>
                <div class="admin-profile">
                    <?php
                        if(isset($_SESSION['admin_fullname'])){
                            echo "<span>" . htmlspecialchars($_SESSION['admin_fullname']) . "</span>";
                        } else {
                            echo '<span>Not logged in</span>';
                        }
                    ?>
                </div>
                <form action="logout.php" method="post" style="display:inline;">
                    <button type="submit" class="logout-btn">Logout</button>
                </form>
            </div>
        </nav>
        <div class="main-wrapper">
            <aside class="sidebar">
                <ul class="menu">
                                       <li><a href="dashboard_adm.php">📊 Dashboard</a></li>
                    <li><a href="member-count.php">👥 Members</a></li>
                    <li><a href="contributions/dashboard-con.php">💰 Contributions</a></li>
                    <li><a href="#payout">🏆 Payout Schedule</a></li>
                    <li><a href="#cycles">📦 Cycles / Groups</a></li>
                    <li><a href="#transactions">📅 Transactions</a></li>
                    <li><a href="#reports">📈 Reports</a></li>
                    <li><a href="#reminders">🔔 Reminders</a></li>
                    <li><a href="#settings">⚙️ Settings</a></li>
                    <li><a href="#admin">🛡 Admin Management</a></li>
                    <li><a href="#logs">📝 Activity Logs</a></li>
                </ul>
            </aside>
            <main class="content raffle-page">
                <h1>Raffle View Rolleta</h1>
                <p>Pick members into the wheel, finalize your selection, then spin to choose a winner.</p>
                <button class="raffle-action" id="openRaffleModal">Raffle View Rolleta</button>

                <section class="wheel-panel" id="finalWheelSection">
                    <div class="wheel-info">
                        <div><strong>Finalized members:</strong> <span id="finalCount">0</span></div>
                        <button class="primary-btn" id="openRaffleModal2">Edit Selection</button>
                    </div>
                    <div class="wheel-placeholder" id="wheelPlaceholder">
                        Finalize your selection in the popup to load the roulette wheel.
                    </div>
                    <div class="wheel-canvas-box" id="wheelCanvasBox" style="display:none;">
                        <canvas id="rouletteCanvas" width="400" height="400"></canvas>
                        <button class="primary-btn" id="spinBtn">Spin the Wheel</button>
                    </div>
                </section>
            </main>
        </div>
    </div>

    <div class="modal-backdrop" id="raffleModal">
        <div class="raffle-modal">
            <div class="modal-header">
                <div class="tabs">
                    <button class="tab-button active" data-tab="memberTab">Member</button>
                    <button class="tab-button" data-tab="wheelTab">Wheel</button>
                </div>
                <button class="modal-close" id="closeModalBtn">✕</button>
            </div>
            <div class="modal-body">
                <div class="tab-panel active" id="memberTab">
                    <div class="member-card">
                        <div class="search-row">
                            <input type="search" id="memberSearch" placeholder="Search members..." aria-label="Search members">
                            <button class="secondary-btn" id="clearSearch">Clear</button>
                        </div>
                        <div class="member-list" id="memberList"></div>
                    </div>
                </div>
                <div class="tab-panel" id="wheelTab">
                    <div class="wheel-card">
                        <div class="wheel-header">
                            <div><strong>Selected for wheel</strong></div>
                            <small>Remove members to return them to the Member tab.</small>
                        </div>
                        <div class="wheel-list" id="wheelList"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <div class="spinner-state" id="selectedCountText">0 member(s) selected</div>
                <div>
                    <button class="secondary-btn" id="cancelSelection">Cancel</button>
                    <button class="primary-btn" id="finalizeSelection">Finalize Selection</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        const allMembers = <?php echo $membersJson; ?>;
        const selectedIds = new Set();
        let finalizedMembers = [];

        const raffleModal = document.getElementById('raffleModal');
        const openModalButtons = [document.getElementById('openRaffleModal'), document.getElementById('openRaffleModal2')];
        const closeModalBtn = document.getElementById('closeModalBtn');
        const cancelSelection = document.getElementById('cancelSelection');
        const finalizeSelection = document.getElementById('finalizeSelection');

        const memberList = document.getElementById('memberList');
        const wheelList = document.getElementById('wheelList');
        const selectedCountText = document.getElementById('selectedCountText');
        const finalCount = document.getElementById('finalCount');
        const wheelPlaceholder = document.getElementById('wheelPlaceholder');
        const wheelCanvasBox = document.getElementById('wheelCanvasBox');
        const spinBtn = document.getElementById('spinBtn');
        const memberSearch = document.getElementById('memberSearch');
        const clearSearch = document.getElementById('clearSearch');
        const tabs = Array.from(document.querySelectorAll('.tab-button'));
        const panels = Array.from(document.querySelectorAll('.tab-panel'));

        let rotation = 0;
        let spinning = false;

        function openModal() {
            raffleModal.classList.add('open');
            renderMemberList();
            renderWheelList();
            updateSelectedCount();
            switchTab('memberTab');
        }

        function closeModal() {
            raffleModal.classList.remove('open');
        }

        function switchTab(tabId) {
            tabs.forEach(button => {
                button.classList.toggle('active', button.dataset.tab === tabId);
            });
            panels.forEach(panel => {
                panel.classList.toggle('active', panel.id === tabId);
            });
        }

        function updateSelectedCount() {
            selectedCountText.textContent = `${selectedIds.size} member(s) selected`;
            finalCount.textContent = finalizedMembers.length;
        }

        function renderMemberList() {
            const filter = memberSearch.value.trim().toLowerCase();
            memberList.innerHTML = '';
            const filtered = allMembers.filter(member => member.fullname.toLowerCase().includes(filter));
            if (!filtered.length) {
                memberList.innerHTML = '<div class="wheel-placeholder">No members match that search.</div>';
                return;
            }
            filtered.forEach(member => {
                const card = document.createElement('div');
                card.className = 'member-item';
                const name = document.createElement('div');
                name.innerHTML = `<div class="member-name">${escapeHtml(member.fullname)}</div><small>${escapeHtml(member.email)} | ${escapeHtml(member.username)}</small>`;
                const button = document.createElement('button');
                button.className = 'primary-btn';
                button.textContent = selectedIds.has(member.id) ? 'Added' : 'Add to Wheel';
                button.disabled = selectedIds.has(member.id);
                button.addEventListener('click', () => addMemberToWheel(member.id));
                card.append(name, button);
                memberList.append(card);
            });
        }

        function renderWheelList() {
            wheelList.innerHTML = '';
            const selected = allMembers.filter(member => selectedIds.has(member.id));
            if (!selected.length) {
                wheelList.innerHTML = '<div class="wheel-placeholder">No members selected yet.</div>';
                return;
            }
            selected.forEach(member => {
                const item = document.createElement('div');
                item.className = 'wheel-item';
                const name = document.createElement('div');
                name.className = 'member-name';
                name.textContent = member.fullname;
                const button = document.createElement('button');
                button.className = 'danger-btn';
                button.textContent = 'Remove';
                button.addEventListener('click', () => removeMemberFromWheel(member.id));
                item.append(name, button);
                wheelList.append(item);
            });
        }

        function addMemberToWheel(memberId) {
            if (selectedIds.has(memberId)) return;
            selectedIds.add(memberId);
            renderMemberList();
            renderWheelList();
            updateSelectedCount();
        }

        function removeMemberFromWheel(memberId) {
            const member = allMembers.find(m => m.id === memberId);
            if (!member) return;
            const confirmed = confirm(`Remove ${member.fullname} from the wheel?`);
            if (!confirmed) return;
            selectedIds.delete(memberId);
            renderMemberList();
            renderWheelList();
            updateSelectedCount();
        }

        function finalizeSelectionHandler() {
            finalizedMembers = allMembers.filter(member => selectedIds.has(member.id));
            closeModal();
            renderFinalWheel();
            updateSelectedCount();
        }

        function renderFinalWheel() {
            finalCount.textContent = finalizedMembers.length;
            if (!finalizedMembers.length) {
                wheelPlaceholder.style.display = 'block';
                wheelCanvasBox.style.display = 'none';
                return;
            }
            wheelPlaceholder.style.display = 'none';
            wheelCanvasBox.style.display = 'grid';
            drawWheel();
        }

        function drawWheel() {
            const canvas = document.getElementById('rouletteCanvas');
            const ctx = canvas.getContext('2d');
            const centerX = canvas.width / 2;
            const centerY = canvas.height / 2;
            const radius = 170;
            const n = finalizedMembers.length;
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            if (!n) return;
            const sliceAngle = (2 * Math.PI) / n;
            finalizedMembers.forEach((member, index) => {
                const startAngle = sliceAngle * index + rotation;
                const endAngle = startAngle + sliceAngle;
                ctx.beginPath();
                ctx.moveTo(centerX, centerY);
                ctx.arc(centerX, centerY, radius, startAngle, endAngle);
                ctx.closePath();
                ctx.fillStyle = `hsl(${(index * 360) / n}, 70%, 60%)`;
                ctx.fill();
                ctx.strokeStyle = '#334155';
                ctx.stroke();

                ctx.save();
                ctx.translate(centerX, centerY);
                const textAngle = startAngle + sliceAngle / 2;
                ctx.rotate(textAngle);
                ctx.textAlign = 'right';
                ctx.fillStyle = '#102a43';
                ctx.font = 'bold 14px Arial';
                const displayName = member.fullname.length > 18 ? member.fullname.slice(0, 18) + '…' : member.fullname;
                ctx.fillText(displayName, radius - 12, 6);
                ctx.restore();
            });
            ctx.beginPath();
            ctx.moveTo(centerX, centerY - radius - 14);
            ctx.lineTo(centerX - 16, centerY - radius + 10);
            ctx.lineTo(centerX + 16, centerY - radius + 10);
            ctx.closePath();
            ctx.fillStyle = '#102a43';
            ctx.fill();
        }

        function getWinnerIndex() {
            const n = finalizedMembers.length;
            if (!n) return 0;
            const sliceAngle = (2 * Math.PI) / n;
            const normalizedRotation = ((rotation % (2 * Math.PI)) + 2 * Math.PI) % (2 * Math.PI);
            const pointerAngle = ((3 * Math.PI) / 2 - normalizedRotation + 2 * Math.PI) % (2 * Math.PI);
            return Math.floor(pointerAngle / sliceAngle) % n;
        }

        function spinWheel() {
            if (spinning || !finalizedMembers.length) return;
            spinning = true;
            spinBtn.disabled = true;
            const spins = Math.random() * 5 + 6;
            const extra = Math.random() * 2 * Math.PI;
            const totalRotation = spins * 2 * Math.PI + extra;
            const duration = 3200;
            const start = performance.now();

            function animate(now) {
                const elapsed = now - start;
                const progress = Math.min(elapsed / duration, 1);
                rotation = totalRotation * (1 - Math.pow(1 - progress, 3));
                drawWheel();
                if (progress < 1) {
                    requestAnimationFrame(animate);
                } else {
                    spinning = false;
                    spinBtn.disabled = false;
                    const winnerIndex = getWinnerIndex();
                    alert('Winner: ' + finalizedMembers[winnerIndex].fullname);
                }
            }
            requestAnimationFrame(animate);
        }

        function escapeHtml(value) {
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        openModalButtons.forEach(btn => btn.addEventListener('click', openModal));
        closeModalBtn.addEventListener('click', closeModal);
        cancelSelection.addEventListener('click', closeModal);
        finalizeSelection.addEventListener('click', finalizeSelectionHandler);
        spinBtn.addEventListener('click', spinWheel);
        memberSearch.addEventListener('input', renderMemberList);
        clearSearch.addEventListener('click', () => {
            memberSearch.value = '';
            renderMemberList();
        });
        tabs.forEach(button => button.addEventListener('click', () => switchTab(button.dataset.tab)));

        document.getElementById('currentDate').textContent = new Date().toLocaleDateString();
        renderFinalWheel();
    </script>
</body>
</html>
