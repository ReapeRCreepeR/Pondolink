<?php
$connection = mysqli_connect("localhost", "root", "", "paluwagan");

if (!$connection) {
    die("Connection failed: " . mysqli_connect_error());
}

session_start();

if (!isset($_GET['id'])) {
    echo "No member selected.<br>";
    exit();
}


$id = intval($_GET['id']); // sanitize input

// Fetch member by ID
$query = "SELECT * FROM member_log WHERE id = ?";
$stmt = mysqli_prepare($connection, $query);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$member = mysqli_fetch_assoc($result);

if (!$member) {
    echo "Member not found.";
    exit();
}

if (isset($_POST['update'])) {
    $fullname = $_POST['fullname'];
    $email = $_POST['email'];
    $mobile = $_POST['mobile'];
    $username = $_POST['username'];
    $password = $_POST['password'];

    // If password is provided, hash it; otherwise keep old one
    if (!empty($password)) {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    } else {
        $hashed_password = $member['password'];
    }

    $update_query = "UPDATE member_log SET fullname=?, email=?, mobile=?, username=?, password=? WHERE id=?";
    $stmt = mysqli_prepare($connection, $update_query);
    mysqli_stmt_bind_param($stmt, "sssssi", $fullname, $email, $mobile, $username, $hashed_password, $id);

    if (mysqli_stmt_execute($stmt)) {
        echo "<script>alert('Member updated successfully!');</script>";
        echo "<script>window.location.href='TEST.php';</script>";
    } else {
        echo "Error updating member.";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Edit Member</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
        }
        .form-container {
            background: #fff;
            padding: 30px;
            border-radius: 10px;
            width: 400px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        h2 {
            text-align: center;
            margin-bottom: 20px;
            color: #333;
        }
        label {
            font-weight: bold;
            display: block;
            margin-top: 10px;
        }
        input {
            width: 100%;
            padding: 8px;
            margin-top: 5px;
            border: 1px solid #ccc;
            border-radius: 5px;
        }
        .buttons {
            margin-top: 20px;
            display: flex;
            justify-content: space-between;
        }
        .btn-update {
            background: #28a745;
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 5px;
            cursor: pointer;
        }
        .btn-cancel {
            background: #dc3545;
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 5px;
            cursor: pointer;
        }
        .btn-update:hover { background: #218838; }
        .btn-cancel:hover { background: #c82333; }
    </style>
</head>
<body>

<div class="form-container">
    <h2>Edit Member Information</h2>
    <form method="POST">
        <label>Full Name:</label>
        <input type="text" name="fullname" value="<?php echo htmlspecialchars($member['fullname']); ?>" required>

        <label>Email:</label>
        <input type="email" name="email" value="<?php echo htmlspecialchars($member['email']); ?>" required>

        <label>Mobile:</label>
        <input type="text" name="mobile" value="<?php echo htmlspecialchars($member['mobile']); ?>" required>

        <label>Username:</label>
        <input type="text" name="username" value="<?php echo htmlspecialchars($member['username']); ?>" required>

        <label>Password:</label>
        <input type="password" name="password" placeholder="Leave blank to keep current">

        <div class="buttons">
            <button type="submit" name="update" class="btn-update">Update Member</button>
            <a href="TEST.php" class="btn-cancel">Cancel</a>
        </div>
    </form>
</div>

</body>
</html>
