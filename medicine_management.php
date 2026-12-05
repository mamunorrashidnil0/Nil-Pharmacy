<?php
// Database connection
$host = "localhost";
$username = "root";
$password = ""; // Replace with your database password
$dbname = "nil_pharmacy";

$conn = new mysqli($host, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Handle form submission for adding medicine
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_medicine'])) {
    // Ensure each POST key is set before using it
    $batch_number = isset($_POST['batch_number']) ? $_POST['batch_number'] : '';
    //$medicine_name = isset($_POST['medicine_name']) ? $_POST['medicine_name'] : '';
    $generic_name = isset($_POST['generic_name']) ? $_POST['generic_name'] : '';
    $brand_name = isset($_POST['brand_name']) ? $_POST['brand_name'] : '';
    $strength = isset($_POST['strength']) ? $_POST['strength'] : '';
    $dosage_form = isset($_POST['dosage_form']) ? $_POST['dosage_form'] : '';
    $company = isset($_POST['company']) ? $_POST['company'] : '';
    $price = isset($_POST['price']) ? $_POST['price'] : 0;
    $expiry_date = isset($_POST['expiry_date']) ? $_POST['expiry_date'] : '';
    $quantity = isset($_POST['quantity']) ? $_POST['quantity'] : 0;

    // Insert medicine details into the database
    $sql = "INSERT INTO medicines (batch_number, brand_name, generic_name,dosage_form, strength,  company, price, expiry_date, quantity) 
            VALUES ('$batch_number','$brand_name','$generic_name','$dosage_form',  '$strength',  '$company', '$price', '$expiry_date', $quantity)";

    if ($conn->query($sql) === TRUE) {
        echo "<script>alert('Medicine added successfully!');</script>";
    } else {
        echo "<script>alert('Error: " . $conn->error . "');</script>";
    }
}

// Handle delete action
if (isset($_GET['delete_batch_number'])) {
    $delete_batch_number = $_GET['delete_batch_number'];

    $sql = "DELETE FROM medicines WHERE batch_number = '$delete_batch_number'";

    if ($conn->query($sql) === TRUE) {
        echo "<script>alert('Medicine deleted successfully!');</script>";
    } else {
        echo "<script>alert('Error: " . $conn->error . "');</script>";
    }
}

// Handle sorting and filtering
$search = isset($_GET['search']) ? $_GET['search'] : '';
$filter_by_generic = isset($_GET['filter_by_generic']) ? $_GET['filter_by_generic'] : '';
$order_by = isset($_GET['order_by']) ? $_GET['order_by'] : 'brand_name';
$order = isset($_GET['order']) ? $_GET['order'] : 'ASC';

// Query based on filters
if ($filter_by_generic) {
    $sql = "SELECT * FROM medicines WHERE generic_name = '$filter_by_generic' ORDER BY $order_by $order";
} else {
    $sql = "SELECT * FROM medicines WHERE brand_name LIKE '%$search%' ORDER BY $order_by $order";
}
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Medicine Management</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        h1 { text-align: center; }
        form { margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        table, th, td { border: 1px solid #ccc; }
        th, td { padding: 10px; text-align: center; }
        .btn { padding: 5px 10px; text-decoration: none; background-color: #007bff; color: white; border-radius: 5px; }
        .btn-delete { background-color: #dc3545; }
        .btn-sort { text-decoration: none; color: #007bff; font-weight: bold; }
        .search-box { margin-bottom: 20px; }
        .expired { color: red; font-weight: bold; }
        .low-stock { background-color: #ffdddd; }
    </style>
</head>
<body>
    <h1>Medicine Management</h1>

    <form method="POST" action="">
    <fieldset style="border: 1px solid #ccc; padding: 15px; margin-bottom: 20px;">
        <legend><strong>Add Medicine</strong></legend>
        <div style="display: flex; flex-wrap: wrap; gap: 15px;">
            <div style="flex: 1; min-width: 200px;">
                <label for="batch_number">Batch Number:</label><br>
                <input type="text" id="batch_number" name="batch_number" required>
            </div>
            <div style="flex: 1; min-width: 200px;">
                <label for="brand_name">Brand Name:</label><br>
                <input type="text" id="brand_name" name="brand_name" required>
            </div>
            <div style="flex: 1; min-width: 200px;">
                <label for="generic_name">Generic Name:</label><br>
                <input type="text" id="generic_name" name="generic_name" required>
            </div>
            <div style="flex: 1; min-width: 200px;">
                <label for="dosage_form">Dosage Form:</label><br>
                <input type="text" id="dosage_form" name="dosage_form" required>
            </div>
            <div style="flex: 1; min-width: 200px;">
                <label for="strength">Strength:</label><br>
                <input type="text" id="strength" name="strength">
            </div>
            <div style="flex: 1; min-width: 200px;">
                <label for="company">Company:</label><br>
                <input type="text" id="company" name="company">
            </div>
            <div style="flex: 1; min-width: 200px;">
                <label for="price">Price:</label><br>
                <input type="number" step="0.01" id="price" name="price" required>
            </div>
            <div style="flex: 1; min-width: 200px;">
                <label for="expiry_date">Expiry Date:</label><br>
                <input type="date" id="expiry_date" name="expiry_date" required>
            </div>
            <div style="flex: 1; min-width: 200px;">
                <label for="quantity">Quantity:</label><br>
                <input type="number" id="quantity" name="quantity" min="0" required>
            </div>
        </div>
        <div style="margin-top: 15px; text-align: center;">
            <button type="submit" name="add_medicine" class="btn">Add Medicine</button>
        </div>
    </fieldset>
</form>

<div class="search-box" style="position: absolute; top: 20px; left: 20px;">
    <form method="GET" action="">
        <input type="text" name="search" placeholder="Search by brand name" value="<?php echo htmlspecialchars($search); ?>" style="padding: 5px; width: 200px;">
        <button type="submit" class="btn" style="padding: 5px;">Search</button>
    </form>
</div>



<h2>Medicines List</h2>
<table>
    <thead>
        <tr>
            <th><a href="?search=<?php echo $search; ?>&order_by=batch_number&order=<?php echo $order === 'ASC' ? 'DESC' : 'ASC'; ?>" class="btn-sort">Batch Number</a></th>
            <th><a href="?search=<?php echo $search; ?>&order_by=brand_name&order=<?php echo $order === 'ASC' ? 'DESC' : 'ASC'; ?>" class="btn-sort">Brand Name</a></th>
            <th><a href="?search=<?php echo $search; ?>&order_by=generic_name&order=<?php echo $order === 'ASC' ? 'DESC' : 'ASC'; ?>" class="btn-sort">Generic Name</a></th>
            <th><a href="?search=<?php echo $search; ?>&order_by=strength&order=<?php echo $order === 'ASC' ? 'DESC' : 'ASC'; ?>" class="btn-sort">Strength</a></th>
            <th>Dosage Form</th>
            <th>Company</th>
            <th><a href="?search=<?php echo $search; ?>&order_by=price&order=<?php echo $order === 'ASC' ? 'DESC' : 'ASC'; ?>" class="btn-sort">Price</a></th>
            <th><a href="?search=<?php echo $search; ?>&order_by=expiry_date&order=<?php echo $order === 'ASC' ? 'DESC' : 'ASC'; ?>" class="btn-sort">Expiry Date</a></th>
            <th><a href="?search=<?php echo $search; ?>&order_by=quantity&order=<?php echo $order === 'ASC' ? 'DESC' : 'ASC'; ?>" class="btn-sort">Quantity</a></th>
            <th>Action</th>
        </tr>
    </thead>
    <tbody>
        <?php
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $is_expired = strtotime($row['expiry_date']) < time();
                $low_stock = $row['quantity'] < 10 ? "low-stock" : "";
                echo "<tr class='$low_stock'>
                        <td>{$row['batch_number']}</td>
                        <td>{$row['brand_name']}</td>
                        <td><a href='?filter_by_generic={$row['generic_name']}'>{$row['generic_name']}</a></td>
                        <td>{$row['strength']}</td>
                        <td>{$row['dosage_form']}</td>
                        <td>{$row['company']}</td>
                        <td>{$row['price']}</td>
                        <td class='" . ($is_expired ? "expired" : "") . "'>{$row['expiry_date']}</td>
                        <td>{$row['quantity']}</td>
                        <td>
                            <a href='?delete_batch_number={$row['batch_number']}' class='btn btn-delete' onclick='return confirm(\"Are you sure?\")'>Delete</a>
                        </td>
                      </tr>";
            }
        } else {
            echo "<tr><td colspan='10'>No medicines found</td></tr>";
        }
        ?>
    </tbody>
</table>


<?php
// Close the database connection
$conn->close();
?>
