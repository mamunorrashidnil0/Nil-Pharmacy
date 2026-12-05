<?php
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
    $name = sanitize_input($_POST["name"]);
    $username = sanitize_input($_POST["username"]);
    $contact_number = sanitize_input($_POST["contact_number"]);
    $email = sanitize_input($_POST["email"]);
    $nid = sanitize_input($_POST["nid"]);
    $password = sanitize_input($_POST["password"]);
    $retype_password = sanitize_input($_POST["retype_password"]);

    // Check if passwords match
    if ($password !== $retype_password) {
        echo "Passwords do not match. Please try again.";
        exit;
    }

    // Hash the password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

    // Check if username, email, or nid already exists
    $sql = "SELECT id FROM admins WHERE username = ? OR email = ? OR nid = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sss", $username, $email, $nid);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        echo "Username, Email, or NID already exists. Please choose a different one.";
        exit;
    }

    // Insert the new admin into the database
    $sql = "INSERT INTO admins (name, username, contact_number, email, nid, password) VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssssss", $name, $username, $contact_number, $email, $nid, $hashed_password);

    if ($stmt->execute()) {
        echo "Registration successful!";
    } else {
        echo "Error: " . $stmt->error;
    }

    // Close the statement and connection
    $stmt->close();
    $conn->close();
}
?>
