    <nav class="navbar">
         <div class="navbar-left">
                <div class="logo">PondoLink</div>
            </div>

            <!--<button class="nav-btn">🔔</button>-->

            <div class="admin-profile">

                <div class="navbar-right"><!--FOR PC-->
                    <div class="nameDate">
                        <?php echo "<span>My ID: " . htmlspecialchars($_SESSION['member_id']) . "</span>"; ?>
<p>|</p>
                        <p>Date: <span class="date" id="currentDate1"></span></p>
<p>|</p>

                        <div class="desktop-info">
                            <?php
                            echo "<span>Name: " . htmlspecialchars($fullname) . "</span>";
                            ?>
                        </div>
                        
                    </div>
                </div>
            </div>

            <!--<button class="dropdown-btn">▼</button>-->

 <form action="/OnlinePaluwaganSystem/member/logout.php" method="POST">
    <input type="hidden" name="csrf_token"
           value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

    <button type="submit" class="logout-btn">Logout</button>
</form>

</nav>
        <button class="menu-toggle-out" onclick="toggleSidebar()">☰</button>