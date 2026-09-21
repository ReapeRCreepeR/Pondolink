    <nav class="navbar">
         <div class="navbar-left">
                <div class="logo">PondoLink</div>
            </div>

            <!--<button class="nav-btn">🔔</button>-->

            <div class="admin-profile">

                <div class="navbar-right"><!--FOR PC-->
                    <div class="nameDate">
                        <p>Date: <span class="date" id="currentDate1"></span></p>

                        <div class="desktop-info">
                            <?php
                            echo "<span>Name: " . htmlspecialchars($fullname) . "</span>";
                            ?>
                        </div>
                    </div>
                </div>
            </div>

            <!--<button class="dropdown-btn">▼</button>-->

            <!-- Logout button -->
            <form action="/OnlinePaluwaganSystem/homepage.php" method="post" style="display:inline;">
                <button type="submit" class="logout-btn">Logout</button>
            </form>

</nav>
        <button class="menu-toggle-out" onclick="toggleSidebar()">☰</button>