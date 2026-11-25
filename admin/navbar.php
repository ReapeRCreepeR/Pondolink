    <nav class="navbar">
         <div class="navbar-left">
                <div class="logo" >PondoLink</div>
            </div>

            <!--<button class="nav-btn">🔔</button>-->

            <div class="admin-profile">

                <div class="navbar-right"><!--FOR PC-->
                    <div class="nameDate">
                        <?php echo "<span>My ID: " . htmlspecialchars($_SESSION['admin_id']) . "</span>"; ?>
<p>|</p>
                        <p>Date: <span class="date" id="currentDate1"></span></p>
<p>|</p>

                        <div class="desktop-info">
                            <?php
                            if (isset($_SESSION['admin_fullname'])) {
                                echo "<span> Name: " . $_SESSION['admin_fullname'] . "</span>";
                            } elseif (isset($_SESSION['member_fullname'])) {
                                echo "<span>Logged in as " . $_SESSION['member_fullname'] . "</span>";
                            } else {
                                echo "<span>Not logged in</span>";
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>

            <!--<button class="dropdown-btn">▼</button>-->

            <!-- Logout button -->
            <form action="/OnlinePaluwaganSystem/admin/logout.php" method="post" style="display:inline;">
                <button type="submit" class="logout-btn">Logout</button>
            </form>

</nav>
    <script src="../function.js"></script>
