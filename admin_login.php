<?php
session_start();

// Database connection
$servername = "localhost";
$username = "root"; // Replace with your database username
$password = ""; // Replace with your database password
$dbname = "nil_pharmacy"; // Updated database name

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Function to sanitize input data
function sanitize_input($data) {
    return htmlspecialchars(stripslashes(trim($data)));
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get form data
    $username = sanitize_input($_POST["username"]);
    $password = sanitize_input($_POST["password"]);

    // Check if the username exists
    $sql = "SELECT id, username, password FROM admins WHERE username = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        // Username exists, fetch the user data
        $stmt->bind_result($id, $db_username, $db_password);
        $stmt->fetch();

        // Verify the plain password with stored plain password
        if ($password === $db_password) {
            // Password is correct, start a session and redirect to admin menu
            $_SESSION['admin_id'] = $id;
            $_SESSION['username'] = $db_username;
            header("Location: admin_menu.html"); // Redirect to admin menu
            exit;
        } else {
            // Password is incorrect
            echo "<script>alert('Invalid username or password!'); window.location='index.html';</script>";
        }
    } else {
        // Username does not exist
        echo "<script>alert('Invalid username or password!'); window.location='index.html';</script>";
    }

    // Close the statement and connection
    $stmt->close();
    $conn->close();
}
?>
