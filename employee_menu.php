<?php
// Database connection details
$hostname = "localhost";
$username = "root"; // Replace with your username if different
$password = ""; // Replace with your password if necessary
$database = "nil_pharmacy";

// Connect to the database
$conn = new mysqli($hostname, $username, $password, $database);
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// Handle AJAX requests for searching medicines
if (isset($_GET['medicineName'])) {
    $medicineName = $conn->real_escape_string($_GET['medicineName']);
    $sql = "SELECT batch_number, brand_name, generic_name, price, dosage_form 
            FROM medicines WHERE brand_name LIKE '%$medicineName%'";
    $result = $conn->query($sql);

    $medicines = [];
    while ($row = $result->fetch_assoc()) {
        $medicines[] = $row;
    }

    header('Content-Type: application/json');
    echo json_encode($medicines);
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Menu</title>
    <style>
        /* Resetting margin, padding, and box-sizing */
        body, h1, h2, h3, p, ul, ol {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Arial', sans-serif;
            background-color: #f4f5f7;
            color: #333;
            line-height: 1.6;
            margin: 0;
        }

        /* Header Section */
        header {
            background-color: #007bff;
            color: #fff;
            padding: 15px;
            text-align: center;
            font-size: 1.8em;
            font-weight: bold;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
        }

        /* Main Section */
        main {
            max-width: 1000px;
            margin: 30px auto;
            padding: 20px;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        /* Section Headers */
        main h2 {
            color: #007bff;
            margin-bottom: 15px;
            font-size: 1.5em;
            border-bottom: 2px solid #007bff;
            display: inline-block;
            padding-bottom: 5px;
        }

        /* Search Bar */
        .search-bar {
            display: flex;
            margin-bottom: 20px;
        }

        .search-bar input {
            flex: 1;
            padding: 10px;
            font-size: 16px;
            border: 1px solid #ddd;
            border-radius: 5px 0 0 5px;
        }

        .search-bar button {
            padding: 10px 20px;
            font-size: 16px;
            background-color: #007bff;
            color: white;
            border: none;
            border-radius: 0 5px 5px 0;
            cursor: pointer;
            transition: background-color 0.3s;
        }

        .search-bar button:hover {
            background-color: #0056b3;
        }

        /* Table Styling */
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        table th, table td {
            padding: 10px;
            text-align: center;
            border: 1px solid #ddd;
        }

        table th {
            background-color: #007bff;
            color: white;
            font-weight: bold;
        }

        table tbody tr:nth-child(even) {
            background-color: #f9f9f9;
        }

        table tbody tr:hover {
            background-color: #f1f1f1;
        }

        /* Editable Input Styling */
        .editable-input {
            width: 60px;
            text-align: center;
            padding: 5px;
            border: 1px solid #ddd;
            border-radius: 3px;
        }

        /* Button Styling */
        button {
            padding: 8px 12px;
            font-size: 14px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            transition: background-color 0.3s;
        }

        button:hover {
            background-color: #0069d9;
            color: #fff;
        }

        .btn-delete {
            background-color: #dc3545;
            color: white;
        }

        .btn-delete:hover {
            background-color: #c82333;
        }

        .btn-print {
            background-color: #28a745;
            color: white;
        }

        .btn-print:hover {
            background-color: #218838;
        }

        /* Total Price Styling */
        .total-price {
            font-size: 1.2em;
            font-weight: bold;
            text-align: right;
            margin-top: 10px;
            color: #007bff;
        }

        /* Form Inputs for Customer Details */
        input[type="text"] {
            padding: 10px;
            width: calc(50% - 10px);
            margin-right: 10px;
            margin-bottom: 10px;
            font-size: 16px;
            border: 1px solid #ddd;
            border-radius: 5px;
        }

        input[type="text"]:focus {
            border-color: #007bff;
            outline: none;
        }
    </style>
</head>
<body>
    <header>
        <h1>Employee Menu</h1>
    </header>
    <main>
        <section>
            <h2>Search by Brand Name</h2>
            <div class="search-bar">
                <input type="text" id="medicineName" placeholder="Search by Brand Name">
                <button onclick="searchMedicine()">Search</button>
            </div>
            <div id="searchResults" class="table-container"></div>
        </section>
        
        <section class="billing-section billing-table-container">
            <h2>Billing</h2>
            <table id="billingTable">
                <thead>
                    <tr>
                        <th>Brand Name</th>
                        <th>Generic Name</th>
                        <th>Price per Unit</th>
                        <th>Dosage Form</th>
                        <th>Quantity</th>
                        <th>Total Price</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
            <div class="total-price" id="totalPrice">Total: 0.00 Tk</div>
        </section>

        <section>
            <h2>Print Bill</h2>
            <input type="text" id="customerName" placeholder="Customer Name">
            <input type="text" id="contactNumber" placeholder="Contact Number">
            <button class="btn-print" onclick="saveAndPrintBill()">Print Bill</button>
        </section>
    </main>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.4.0/jspdf.umd.min.js"></script>
    <script>
        const { jsPDF } = window.jspdf;
        const billingItems = [];

        function searchMedicine() {
            const medicineName = document.getElementById("medicineName").value;
            const searchResults = document.getElementById("searchResults");

            if (medicineName) {
                fetch(`employee_menu.php?medicineName=${medicineName}`)
                    .then(response => response.json())
                    .then(data => {
                        let tableHTML = `<table>
                            <thead>
                                <tr>
                                    <th>Brand Name</th>
                                    <th>Generic Name</th>
                                    <th>Price</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>`;

                        data.forEach(med => {
                            tableHTML += `
                                <tr>
                                    <td>${med.brand_name}</td>
                                    <td>${med.generic_name}</td>
                                    <td>${med.price}</td>
                                    <td>
                                        <input type="number" id="quantity-${med.batch_number}" placeholder="Qty" min="1" style="width: 60px;">
                                        <button onclick="addToBill('${med.brand_name}', '${med.generic_name}', ${med.price}, '${med.dosage_form}', ${med.batch_number})">Add to Bill</button>
                                    </td>
                                </tr>`;
                        });

                        tableHTML += `</tbody></table>`;
                        searchResults.innerHTML = tableHTML;
                    })
                    .catch(error => console.error('Error:', error));
            }
        }

        function addToBill(brandName, genericName, pricePerUnit, dosageForm, batchNumber) {
            const quantity = document.getElementById(`quantity-${batchNumber}`).value;
            if (quantity <= 0) return alert("Quantity must be greater than 0.");

            billingItems.push({
                brandName, genericName, pricePerUnit, dosageForm, quantity,
                totalPrice: quantity * pricePerUnit
            });
            updateBillingTable();
        }

        function updateBillingTable() {
            const billingTableBody = document.getElementById("billingTable").querySelector("tbody");
            billingTableBody.innerHTML = "";

            billingItems.forEach((item, index) => {
                billingTableBody.innerHTML += `
                    <tr>
                        <td>${item.brandName}</td>
                        <td>${item.genericName}</td>
                        <td>${item.pricePerUnit.toFixed(2)}</td>
                        <td>${item.dosageForm}</td>
                        <td>${item.quantity}</td>
                        <td>${item.totalPrice.toFixed(2)}</td>
                        <td><button class="btn-delete" onclick="removeFromBill(${index})">Remove</button></td>
                    </tr>`;
            });

            const totalPrice = billingItems.reduce((acc, item) => acc + item.totalPrice, 0);
            document.getElementById("totalPrice").innerText = `Total: $${totalPrice.toFixed(2)}`;
        }

        function removeFromBill(index) {
            billingItems.splice(index, 1);
            updateBillingTable();
        }

        function saveAndPrintBill() {
            const customerName = document.getElementById("customerName").value;
            const contactNumber = document.getElementById("contactNumber").value;

            if (!customerName || !contactNumber) {
                return alert("Please fill in customer details.");
            }

            const doc = new jsPDF();
            doc.text("Nil Pharmacy", 20, 20);
            doc.text("Pharmacy Bill", 10, 10);
            doc.text(`Customer Name: ${customerName}`, 10, 20);
            doc.text(`Contact Number: ${contactNumber}`, 10, 30);

            let yPosition = 40;
            doc.text("Brand Name | Generic Name | Qty | Price | Total", 10, yPosition);

            billingItems.forEach(item => {
                yPosition += 10;
                doc.text(`${item.brandName} | ${item.genericName} | ${item.quantity} | ${item.pricePerUnit} | ${item.totalPrice.toFixed(2)}`, 10, yPosition);
            });

            yPosition += 10;
            const totalPrice = billingItems.reduce((acc, item) => acc + item.totalPrice, 0);
            doc.text(`Total: $${totalPrice.toFixed(2)}`, 10, yPosition);

            doc.save("bill.pdf");
        }
    </script>
</body>
</html>
