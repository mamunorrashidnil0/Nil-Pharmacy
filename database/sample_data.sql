-- Nil Pharmacy: sample data for testing (v7 schema).
-- Run AFTER setup (you need the admin account first). Safe to run more than once: nothing is duplicated.
-- phpMyAdmin > nil_pharmacy > Import (or SQL tab) > Go.
-- Prices are examples only. Change them to your real prices.
USE nil_pharmacy;

-- Suppliers
INSERT INTO suppliers (name, contact_person, phone, email, address, note)
SELECT * FROM (
  SELECT 'Square Pharmaceuticals Ltd.' AS name, 'Rakib Hasan' AS cp, '01711000001' AS ph, 'orders@square.example' AS em, 'Tejgaon, Dhaka' AS ad, 'MPO visits every Sunday' AS nt UNION ALL
  SELECT 'Beximco Pharmaceuticals Ltd.', 'Sumon Ahmed', '01811000002', 'sales@beximco.example', 'Tongi, Gazipur', '7-day credit' UNION ALL
  SELECT 'Incepta Pharmaceuticals Ltd.', 'Tanvir Islam', '01911000003', NULL, 'Savar, Dhaka', NULL UNION ALL
  SELECT 'Renata Limited', 'Mahfuz Rahman', '01611000004', NULL, 'Mirpur, Dhaka', NULL UNION ALL
  SELECT 'ACME Laboratories Ltd.', 'Arif Hossain', '01511000005', NULL, 'Dhamrai, Dhaka', 'Delivery on Tuesday' UNION ALL
  SELECT 'Healthcare Pharmaceuticals Ltd.', 'Nayeem Khan', '01311000006', NULL, 'Gazipur', NULL UNION ALL
  SELECT 'Eskayef Pharmaceuticals Ltd.', 'Shahin Alam', '01411000007', NULL, 'Tongi, Gazipur', NULL
) s
WHERE NOT EXISTS (SELECT 1 FROM suppliers x WHERE x.name = s.name);

-- Medicines (barcode is unique, so INSERT IGNORE skips ones already added)
INSERT IGNORE INTO medicines (barcode, brand_name, generic_name, category_id, dosage_form, strength, manufacturer, unit, purchase_price, selling_price, reorder_level, rack_location, prescription_required) VALUES
 ('SMP0001', 'Napa',         'Paracetamol',                 (SELECT id FROM categories WHERE name = 'Tablet'),  'Tablet',  '500 mg',      'Beximco',    'pcs',    0.90,   1.20, 200, 'A-1', 0),
 ('SMP0002', 'Napa Extra',   'Paracetamol + Caffeine',      (SELECT id FROM categories WHERE name = 'Tablet'),  'Tablet',  '500+65 mg',   'Beximco',    'pcs',    1.90,   2.50, 150, 'A-1', 0),
 ('SMP0003', 'Ace',          'Paracetamol',                 (SELECT id FROM categories WHERE name = 'Tablet'),  'Tablet',  '500 mg',      'Square',     'pcs',    0.90,   1.20, 200, 'A-2', 0),
 ('SMP0004', 'Seclo',        'Omeprazole',                  (SELECT id FROM categories WHERE name = 'Capsule'), 'Capsule', '20 mg',       'Square',     'pcs',    4.50,   6.00, 100, 'B-1', 1),
 ('SMP0005', 'Maxpro',       'Esomeprazole',                (SELECT id FROM categories WHERE name = 'Tablet'),  'Tablet',  '20 mg',       'Renata',     'pcs',    5.20,   7.00, 100, 'B-1', 1),
 ('SMP0006', 'Sergel',       'Esomeprazole',                (SELECT id FROM categories WHERE name = 'Capsule'), 'Capsule', '20 mg',       'Healthcare', 'pcs',    5.20,   7.00,  80, 'B-2', 1),
 ('SMP0007', 'Losectil',     'Omeprazole',                  (SELECT id FROM categories WHERE name = 'Capsule'), 'Capsule', '20 mg',       'Eskayef',    'pcs',    4.50,   6.00,  80, 'B-2', 1),
 ('SMP0008', 'Fexo',         'Fexofenadine',                (SELECT id FROM categories WHERE name = 'Tablet'),  'Tablet',  '120 mg',      'Square',     'pcs',    6.80,   9.00,  60, 'C-1', 0),
 ('SMP0009', 'Alatrol',      'Cetirizine',                  (SELECT id FROM categories WHERE name = 'Tablet'),  'Tablet',  '10 mg',       'Square',     'pcs',    2.30,   3.00, 100, 'C-1', 0),
 ('SMP0010', 'Monas',        'Montelukast',                 (SELECT id FROM categories WHERE name = 'Tablet'),  'Tablet',  '10 mg',       'ACME',       'pcs',   12.00,  16.00,  50, 'C-2', 1),
 ('SMP0011', 'Azithrocin',   'Azithromycin',                (SELECT id FROM categories WHERE name = 'Tablet'),  'Tablet',  '500 mg',      'Beximco',    'pcs',   30.00,  40.00,  30, 'D-1', 1),
 ('SMP0012', 'Zimax',        'Azithromycin',                (SELECT id FROM categories WHERE name = 'Tablet'),  'Tablet',  '500 mg',      'Square',     'pcs',   30.00,  40.00,  30, 'D-1', 1),
 ('SMP0013', 'Ciprocin',     'Ciprofloxacin',               (SELECT id FROM categories WHERE name = 'Tablet'),  'Tablet',  '500 mg',      'Square',     'pcs',   11.00,  15.00,  40, 'D-2', 1),
 ('SMP0014', 'Amdocal',      'Amlodipine',                  (SELECT id FROM categories WHERE name = 'Tablet'),  'Tablet',  '5 mg',        'Beximco',    'pcs',    5.50,   7.50,  60, 'E-1', 1),
 ('SMP0015', 'Napa Syrup',   'Paracetamol',                 (SELECT id FROM categories WHERE name = 'Syrup'),   'Syrup',   '120 mg/5 ml', 'Beximco',    'bottle', 26.00,  35.00, 20, 'F-1', 0),
 ('SMP0016', 'Tusca',        'Dextromethorphan + others',   (SELECT id FROM categories WHERE name = 'Syrup'),   'Syrup',   '100 ml',      'Beximco',    'bottle', 60.00,  80.00, 15, 'F-1', 0),
 ('SMP0017', 'Orsaline-N',   'Oral rehydration salts',      (SELECT id FROM categories WHERE name = 'Others'),  'Powder',  '1 sachet',    'SMC',        'pcs',    4.50,   6.00, 100, 'F-2', 0),
 ('SMP0018', 'Betnovate',    'Betamethasone',               (SELECT id FROM categories WHERE name = 'Ointment / Cream'), 'Cream', '20 g', 'GSK',        'tube',   90.00, 120.00, 10, 'G-1', 1),
 ('SMP0019', 'Insulin Mixtard 30', 'Human insulin',         (SELECT id FROM categories WHERE name = 'Injection'), 'Injection', '100 IU/ml', 'Novo Nordisk', 'vial', 420.00, 520.00, 5, 'Fridge', 1),
 ('SMP0020', 'Surgical Mask', 'Face mask 3-ply',            (SELECT id FROM categories WHERE name = 'Surgical'), NULL,     NULL,          'Local',      'pcs',    2.00,   5.00, 100, 'H-1', 0);

-- Stock batches (opening stock). Expiry is set from today, so you also get
-- "expiring soon" and "expired" examples on the Stock & Expiry page.
INSERT IGNORE INTO medicine_batches (medicine_id, batch_number, expiry_date, purchase_price, mrp, quantity, supplier_id)
SELECT m.id, b.batch, DATE_ADD(CURDATE(), INTERVAL b.months MONTH), m.purchase_price, m.selling_price, b.qty,
       (SELECT id FROM suppliers s WHERE s.name LIKE CONCAT(b.sup, '%') ORDER BY id LIMIT 1)
FROM (
  SELECT 'SMP0001' bc, 'NP2401' batch, 18 months, 1500 qty, 'Beximco' sup UNION ALL
  SELECT 'SMP0001', 'NP2312',  2,  300, 'Beximco' UNION ALL
  SELECT 'SMP0002', 'NE2402', 20,  600, 'Beximco' UNION ALL
  SELECT 'SMP0003', 'AC2403', 24,  800, 'Square' UNION ALL
  SELECT 'SMP0004', 'SC2401', 15,  400, 'Square' UNION ALL
  SELECT 'SMP0005', 'MX2402', 22,   60, 'Renata' UNION ALL
  SELECT 'SMP0006', 'SG2311',  1,   40, 'Healthcare' UNION ALL
  SELECT 'SMP0007', 'LS2405', 30,  200, 'Eskayef' UNION ALL
  SELECT 'SMP0008', 'FX2401', 16,  150, 'Square' UNION ALL
  SELECT 'SMP0009', 'AL2402', 18,  300, 'Square' UNION ALL
  SELECT 'SMP0010', 'MN2310', -1,   20, 'ACME' UNION ALL
  SELECT 'SMP0010', 'MN2404', 14,   30, 'ACME' UNION ALL
  SELECT 'SMP0011', 'AZ2403', 12,   20, 'Beximco' UNION ALL
  SELECT 'SMP0012', 'ZM2402', 10,   60, 'Square' UNION ALL
  SELECT 'SMP0013', 'CP2401',  3,   80, 'Square' UNION ALL
  SELECT 'SMP0014', 'AM2404', 26,  240, 'Beximco' UNION ALL
  SELECT 'SMP0015', 'NS2402', 12,   25, 'Beximco' UNION ALL
  SELECT 'SMP0016', 'TS2312',  2,   12, 'Beximco' UNION ALL
  SELECT 'SMP0017', 'OR2403', 24,  500, 'Square' UNION ALL
  SELECT 'SMP0018', 'BT2401', 18,    8, 'Square' UNION ALL
  SELECT 'SMP0019', 'IN2405',  6,    6, 'Square' UNION ALL
  SELECT 'SMP0020', 'SM2401', 36, 1000, 'Square'
) b
JOIN medicines m ON m.barcode = b.bc;

-- Customers (phone is unique)
INSERT IGNORE INTO customers (name, phone, address) VALUES
 ('Rahim Uddin',    '01712345601', 'Dhanmondi, Dhaka'),
 ('Karima Begum',   '01812345602', 'Mohammadpur, Dhaka'),
 ('Jamal Hossain',  '01912345603', 'Mirpur 10, Dhaka'),
 ('Shirin Akter',   '01612345604', 'Uttara, Dhaka'),
 ('Abdul Karim',    '01512345605', 'Gulshan 1, Dhaka');

-- Medicine requests (made by the first admin)
INSERT INTO medicine_requests (medicine_id, medicine_name, quantity, priority, customer_name, customer_phone, note, requested_by)
SELECT r.mid, r.mname, r.qty, r.pri, r.cname, r.cphone, r.note, (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1)
FROM (
  SELECT (SELECT id FROM medicines WHERE barcode = 'SMP0010') mid, 'Monas 10 mg' mname, 30 qty, 'urgent' pri, 'Rahim Uddin' cname, '01712345601' cphone, 'Asthma patient, needs today' note UNION ALL
  SELECT (SELECT id FROM medicines WHERE barcode = 'SMP0019'), 'Insulin Mixtard 30 100 IU/ml', 2, 'normal', 'Abdul Karim', '01512345605', NULL UNION ALL
  SELECT NULL, 'Rivotril 0.5 mg (Roche)', 10, 'normal', 'Shirin Akter', '01612345604', 'Not in our list yet'
) r
WHERE (SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1) IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM medicine_requests x WHERE x.medicine_name = r.mname AND x.customer_phone = r.cphone);
