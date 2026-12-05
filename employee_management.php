<?php
// Database connection
$servername = "localhost";
$username = "root"; // your DB username
$password = ""; // your DB password
$dbname = "nil_pharmacy"; // your DB name

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Add new employee
// Add new employee
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_employee'])) {
    $name = $_POST['name'];
    $username = $_POST['username'];
    $contact_number = $_POST['contact_number'];
    $email = $_POST['email'];
    $nid = $_POST['nid'];
    $password = $_POST['password']; // Store password in plain text

    // Check if username exists in admins table
    $check_username_sql = "SELECT id FROM admins WHERE username = '$username'";
    $check_result = $conn->query($check_username_sql);

    if ($check_result->num_rows > 0) {
        echo "<script>alert('Username already exists in admins table. Please choose a different username.');</script>";
    } else {
        // If username doesn't exist, insert the new employee
        $sql = "INSERT INTO employees (name, username, contact_number, email, nid, password)
                VALUES ('$name', '$username', '$contact_number', '$email', '$nid', '$password')";
        
        if ($conn->query($sql) === TRUE) {
            echo "<script>alert('Employee added successfully');</script>";
        } else {
            echo "Error: " . $sql . "<br>" . $conn->error;
        }
    }
}


// Delete employee
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $delete_sql = "DELETE FROM employees WHERE id = $id";
    
    if ($conn->query($delete_sql) === TRUE) {
        echo "<script>alert('Employee deleted successfully');</script>";
    } else {
        echo "Error: " . $conn->error;
    }
}

// Fetch employee details
$sql = "SELECT id, name, username, contact_number, email, nid, created_at FROM employees";
$result = $conn->query($sql);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Management</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            margin: 0;
            padding: 0;
        }

        .container {
            width: 80%;
            margin: 0 auto;
            padding: 20px;
        }

        h1 {
            text-align: center;
            color: #333;
        }

        .form-container {
            background: #fff;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }

        .form-container input {
            width: 100%;
            padding: 10px;
            margin: 10px 0;
            border: 1px solid #ccc;
            border-radius: 5px;
        }

        .form-container button {
            width: 100%;
            padding: 10px;
            background-color: #007bff;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        .form-container button:hover {
            background-color: #0056b3;
        }

        .table-container {
            background: #fff;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }

        table, th, td {
            border: 1px solid #ddd;
        }

        th, td {
            padding: 10px;
            text-align: left;
        }

        th {
            background-color: #007bff;
            color: white;
        }

        td {
            background-color: #f9f9f9;
        }

        .delete-btn {
            padding: 5px 10px;
            background-color: #dc3545;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        .delete-btn:hover {
            background-color: #c82333;
        }
    </style>
</head>
<body>

<div class="container">

    <!-- Add New Employee Form -->
    <div class="form-container">
        <h2>Add New Employee</h2>
        <form action="employee_management.php" method="POST">
            <input type="text" name="name" placeholder="Employee Name" required>
            <input type="text" name="username" placeholder="Username" required>
            <input type="text" name="contact_number" placeholder="Contact Number" required>
            <input type="email" name="email" placeholder="Email Address" required>
            <input type="text" name="nid" placeholder="NID Number" required>
            <input type="password" name="password" placeholder="Password" required>
            <button type="submit" name="add_employee">Add Employee</button>
        </form>
    </div>

    <!-- Show Employee Details -->
    <div class="table-container">
        <h2>Employee Details</h2>
        <table>
            <tr>
                <th>Name</th>
                <th>Username</th>
                <th>Contact Number</th>
                <th>Email</th>
                <th>NID</th>
                <th>Created At</th>
                <th>Actions</th>
            </tr>

            <?php
            if ($result->num_rows > 0) {
                while($row = $result->fetch_assoc()) {
                    echo "<tr>
                            <td>" . $row['name'] . "</td>
                            <td>" . $row['username'] . "</td>
                            <td>" . $row['contact_number'] . "</td>
                            <td>" . $row['email'] . "</td>
                            <td>" . $row['nid'] . "</td>
                            <td>" . $row['created_at'] . "</td>
                            <td><a href='employee_management.php?delete=" . $row['id'] . "'><button class='delete-btn'>Delete</button></a></td>
                          </tr>";
                }
            } else {
                echo "<tr><td colspan='7'>No employees found.</td></tr>";
            }
            ?>

        </table>
    </div>

</div>

</body>
</html>

<?php
// Close connection
$conn->close();
?>
