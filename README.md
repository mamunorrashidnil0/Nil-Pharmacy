# Nil Pharmacy

A complete pharmacy management system for a real retail pharmacy: sales (POS), batch-wise stock with expiry, purchases from suppliers, returns, staff with role-based access, reports, automatic Google Drive backup and more.

Built with **PHP 8 + MySQL/MariaDB**. Runs on **XAMPP** (Windows) or any Apache/Nginx + PHP + MySQL server. No framework and no Composer needed.

---

## Contents
1. [Requirements](#1-requirements)
2. [Installation (XAMPP)](#2-installation-xampp)
3. [First setup](#3-first-setup)
4. [Sample data (optional)](#4-sample-data-optional)
5. [Email for OTP codes (Gmail)](#5-email-for-otp-codes-gmail)
6. [Roles and menu access](#6-roles-and-menu-access)
7. [Features in detail](#7-features-in-detail)
8. [Daily workflow](#8-daily-workflow)
9. [Backup and restore](#9-backup-and-restore)
10. [Reset app](#10-reset-app)
11. [Going live (checklist)](#11-going-live-checklist)
12. [Folder structure](#12-folder-structure)
13. [Troubleshooting](#13-troubleshooting)
14. [SMS setup](#14-sms-setup)

---

## 1. Requirements
| Item | Version |
|---|---|
| PHP | 8.1 or newer (tested on 8.3). Extensions: `pdo_mysql`, `mbstring`, `fileinfo`, `openssl` (all on by default in XAMPP) |
| Database | MariaDB 10.4+ or MySQL 8+ |
| Web server | Apache (XAMPP) recommended. The `.htaccess` files protect private folders |
| Browser | Chrome, Edge or Firefox (latest) |

## 2. Installation (XAMPP)
1. Install **XAMPP** and start **Apache** and **MySQL** from the XAMPP Control Panel.
2. Copy the `Nil-Pharmacy` folder to `C:\xampp\htdocs\Nil-Pharmacy`.
3. Open `http://localhost/phpmyadmin` → **Import** → choose `database/schema.sql` → **Go**.
   This creates the `nil_pharmacy` database with all tables.
   > ⚠️ `schema.sql` **deletes and recreates** all Nil Pharmacy tables. If you already have data you want to keep, make a backup first (Backup page → Back up now → Download).
4. Database login is in `includes/config.php`. The XAMPP default (`root`, empty password) works without changes. If your MySQL has a password, put it in `DB_PASS`.
5. Open `http://localhost/Nil-Pharmacy/` in the browser.

## 3. First setup
The first time you open the app it shows the **Setup** page (it only appears while there are no users):
- **Pharmacy**: name and the favicon/logo icon (required; square PNG, ICO or JPG, max 3 MB, with a live preview). The icon is shown in the browser tab, the menu and the login page. It can be replaced later in Settings.
- **Admin account**: full name, username, 11-digit phone, email, password (a live meter checks strength).
- **Email (SMTP)**: required, because staff get their login codes by email. A test email is sent to the admin to make sure it works. See section 5.

After setup, log in with the admin username and password. Then open **Settings** to add the pharmacy address, phone, drug license number, VAT % and invoice footer.

## 4. Sample data (optional)
To try the app with realistic data, import `database/sample_data.sql` **after** finishing setup (phpMyAdmin → `nil_pharmacy` → Import → Go). It adds:
- 7 suppliers (Square, Beximco, Incepta, Renata, Eskayef, Healthcare, ACME)
- 20 common medicines with rack locations, buying price and MRP
- Opening stock batches (some expiring soon and one already expired, so you can see the alerts)
- 5 customers and 3 medicine requests

It is safe to run more than once (nothing is duplicated). When you are done testing, use **Settings → Reset app** (section 10) to clear it.

## 5. Email for OTP codes (Gmail)
The app sends 6-digit codes for staff first login and forgot password.
1. Use a Gmail account for the pharmacy. Turn on **2-Step Verification** (Google Account → Security).
2. Create an **App password** (Google Account → Security → App passwords). Copy the 16-character password.
3. In Setup (or **Settings → Email for OTP codes**): host `smtp.gmail.com`, port `587`, security `TLS`, username = the Gmail address, password = the app password.
4. Press **Send a test email**.

While `APP_DEBUG` is `true` and email fails, the code is shown on screen for testing. Set it to `false` for real use (section 11).

## 6. Roles and menu access
| Role | Default access |
|---|---|
| **Admin** | Everything, including Staff, Settings, Backup, Activity Log and Reset app (these are admin only and cannot be given to others) |
| **Pharmacist** | New Sale, all sales, returns, medicines (add/edit), medicine requests, stock & expiry, purchases, suppliers (sees payment status Pending/Paid), customers, buying price & profit. No supplier payments, no reports |
| **Cashier** | New Sale, own sales only, return history, medicine list, customer list (cannot add customers). Never sees buying price |

**Custom access per person:** Staff → Edit → **Menu access** → switch from *Role default* to *Custom*, then turn each feature on or off. Features you can give or take away:

New Sale · Sales History · All staff sales · Return History · Process returns · Medicines · Add/edit medicines · Handle medicine requests · Stock & Expiry · Purchases · Suppliers · Pay suppliers · Customers · Add/edit customers · Buying price & profit · Reports.

### Adding staff
1. Admin → **Staff** → fill name, username, role, contact number (11 digits) and email. NID (10 digits), address, photo and NID image are optional.
2. The admin **never** sets or sees staff passwords.
3. The staff member opens the login page, enters their username, receives a code by email and creates their own password.
4. The admin can edit details, change role/access, disable/enable, unlock, force a password reset and see login/logout history.

## 7. Features in detail

### Security & accounts
- Hashed passwords, CSRF protection on every form, account lock after 5 wrong passwords
- Strong password rules (8+ characters, upper, lower, number, symbol) with a live meter; press-and-hold eye icon to view the password
- Forgot password with an email code (10-minute expiry, limited attempts)
- Auto logout after 30 minutes without activity (change in Settings); every login and logout time is recorded
- Validation: phone 11 digits (01XXXXXXXXX), valid email, NID 10 digits, no duplicate username/email/NID
- **Profile** page: own details, access list, login history; staff can only change their password

### Medicines & stock
- Brand, generic, **category** (pick from the list, or choose **+ Add new category…** right in the medicine form), dosage form, strength, unit, company, **rack/shelf location**, barcode, reorder level, prescription-required (Rx) flag
- **Buying price, MRP and margin**; warning when buying price is above MRP
- **Batch-wise stock** with expiry; sales use **FEFO** (first expiry, first out); expired stock can never be sold
- **Stock & Expiry** page: current stock sorted by rack, expiring soon (any number of days), expired, low/out of stock, all batches, adjustment history; filters by category and rack
- Write-off / adjust stock (expired, damaged, lost, count correction) with reason
- **Return to supplier** (Stock & Expiry → ↩ Return to supplier): send expired or near-expiry batches back to the supplier. Stock goes down and the credit amount is taken off that supplier's due (shown as *Expiry returns* on the supplier page)
- **Medicine requests**: any staff can note a medicine a customer needs (from the list or a new item, with quantity, urgency and the customer's phone). Pharmacist/admin marks it Ordered, Received or Rejected. Pending count shows in the menu

### Sales (POS)
- Fast search by brand/generic/barcode, keyboard shortcuts (Enter, arrows, F9 to complete)
- **Barcode scanner**: scan into the search box and the item is added to the cart directly when the barcode matches exactly
- **Alternatives**: when a medicine is out of stock, other brands with the same generic and strength that are in stock are shown right under it
- **Member discount and loyalty points**: type the customer's phone and their regular discount % and point balance appear. Points are earned per Tk 100 spent and can be redeemed as Tk discount (rates in Settings → Sale settings). Returns reverse the points
- **Prescription photo**: attach a photo of the prescription to the sale (can be made required for Rx medicines in Settings)
- **Refill reminder**: choose 7/15/30 days and the customer gets an SMS reminder (needs SMS, section 14)
- Shows rack location and MRP; buying price and estimated profit only for people with that access
- Discount in Tk or %, VAT, payment by Cash / bKash / Nagad / **Bangla QR** / **Card**. **Full payment only** (no credit/due sales)
- **Transaction ID** for tracing payments later: required for Bangla QR and Card, optional for bKash/Nagad. The same ID cannot be used twice. It prints on the invoice, shows in Sales History (searchable) and is in the CSV export
- Printable **A4 invoice** or **80mm thermal receipt** (choose the default in Settings → Sale settings; both buttons are on every invoice)
- **Returns**, partial or full, put stock back and record the refund. **Return History** page with filters

### Purchases & suppliers
- New purchase: batch, expiry, quantity, buying price (auto-filled from the last purchase), MRP; option to update the selling price
- Supplier payment status: **Pending / Partially paid / Paid**. Recording payments (cash, bank, bKash, Nagad, cheque) needs the *Pay suppliers* access (admin by default); oldest purchase is paid first
- Suppliers page: search, active/inactive/due filters, details page with purchases, payments and medicines supplied
- **Deactivating a supplier** hides them from new purchases only. Their old purchases, stock, due and payment history stay, you can still pay their due, and you can activate them again any time

- **Purchase Order** page: low-stock medicines and pending requests grouped by their last supplier, with editable quantities. Print / save as PDF, or send it by WhatsApp in one click

### Customers
- Customer list with visits, total spent and full purchase history
- Regular discount % per customer and loyalty point balance

### Dashboard & reports
- Dashboard: today's sales and profit, this month, low stock, expiring (choose days), expired, pending medicine requests, pending supplier payments, sales chart for any date range (7D/14D/30D/90D/1Y presets), top sellers, recent sales. Cashiers see only their own sales today
- Reports (any date range): invoices, net sales, cost of goods, gross profit, discount, VAT, write-off loss, purchases, payment-method and staff breakdown, current stock value, **sales & profit chart** (by day or month), **best selling medicines**, **slow moving medicines** (in stock but not sold for 30/60/90/180 days). **CSV export** (opens in Excel) and print

### Shift closing
- **Shift Closing** page: at the end of a shift, see the totals since the last closing by method (Cash, bKash, Nagad, Bangla QR, Card) and refunds. Enter opening cash and counted cash; the difference (short/over) is calculated and saved, with a printable slip and history (admin sees everyone's)

### Other
- **বাংলা / English** switch at the top of every page (also on the login page). Each user's choice is remembered. Menus, headings, labels and buttons are translated
- **SMS**: invoice SMS after a sale and refill reminders (section 14)
- In-app message boxes in the middle of the screen (no browser popups)
- **Activity log** of who did what and when (admin only)
- Pharmacy favicon/logo set at first setup (replaceable in Settings)

## 8. Daily workflow
1. **Suppliers** → add your companies / distributors (once).
2. **Medicines** → add products (opening stock optional).
3. **Purchases → New purchase** whenever stock arrives.
4. **New Sale** to sell and print the invoice.
5. Check the **Dashboard** and **Stock & Expiry** every day; write off expired stock.
6. Open **Purchase Order** to see what to order, and send it to the supplier.
7. At the end of each shift, do **Shift Closing**.
8. Turn on automatic backup once (section 9).

## 9. Backup and restore
### Automatic Google Drive backup
The application backs up its database automatically to a folder inside Google Drive on the shop computer. Google Drive for desktop then synchronises the files to the cloud, so a copy is always available online.

**Initial setup (one time)**
1. Install **Google Drive for desktop** on the shop computer and sign in with the Google account to be used for backups.
2. In File Explorer, Google Drive appears as a separate drive (usually `G:`) containing **My Drive**.
3. Create a folder, for example `G:\My Drive\Nil Pharmacy Backup`.
4. In the application, open **Backup**, enter the full folder path, select **Enable automatic backup**, choose the backup frequency and retention, then select **Save settings**. The first backup is created immediately.

**How it works**
- A backup is created only when data has changed, at the selected frequency (every minute to once a day).
- Each backup is saved in the application's `backups/` folder and copied to the Google Drive folder. Staff photos and NID images are included.
- Only the latest *N* backups are kept (retention setting); older files are removed automatically.
- If the Google Drive folder is temporarily unavailable, the backup is kept in the application and copied again automatically.
- **Back up now** and **Download** are available on the Backup page at any time.

### Restoring a backup
1. Open **phpMyAdmin** → **Import**.
2. Select the backup `.sql` file and click **Go**.
3. To restore staff photos and NID images, copy the `uploads` folder from the backup folder into the application folder.

> **Note:** Restoring replaces all current data with the data in the selected backup.

## 10. Reset app
Admin only: **Settings → Reset app**. Three choices:
| Option | Deletes | Keeps |
|---|---|---|
| Clear transactions only | Sales, returns, purchases, supplier payments, stock batches, stock adjustments, medicine requests | Medicines, suppliers, customers, categories, staff, settings |
| Clear all business data | All of the above + medicines, suppliers, customers, activity log | Staff accounts, categories, settings |
| Factory reset | Everything (all data, all staff including the admin, photos, settings) and returns to the Setup page | Backup files |

To confirm you must type **RESET** and enter the admin password. A full backup is **always made automatically first**, so a mistake can be undone (section 9, Restore).

## 11. Going live (checklist)
- [ ] In `includes/config.php`, set `APP_DEBUG` to `false`
- [ ] Set a MySQL password and put it in `DB_PASS`
- [ ] Email (SMTP) works: Settings → Send a test email
- [ ] Automatic Google Drive backup enabled (Backup page)
- [ ] Test data cleared with Settings → Reset app
- [ ] Pharmacy info, VAT and invoice footer filled in Settings

## 12. Folder structure
```
Nil-Pharmacy/
├── index.php, login.php, setup.php, ...   pages (one file per screen)
├── api/              search endpoints used by New Sale / Purchases / Staff form
├── assets/           style.css, app.js
├── includes/         config.php (DB settings), bootstrap.php (helpers, permissions),
│                     backup.php, header.php, footer.php
├── database/         schema.sql (full database), sample_data.sql (test data)
├── backups/          backup .sql files (web access blocked)
└── uploads/          private/ (photos, NID images, web access blocked) and public/ (favicon)
```

## 13. Troubleshooting
| Problem | Fix |
|---|---|
| "Database connection failed" | Start MySQL in XAMPP; check `includes/config.php`; make sure `schema.sql` was imported |
| Page opens an old `index.html` | Delete old `.html` files from the folder; the app starts at `index.php` |
| Email/OTP not arriving | Use a Gmail **App password** (not the normal password), port 587 + TLS; check spam |
| Backup folder is not available | Make sure Google Drive for desktop is running and the folder path (e.g. `G:\My Drive\...`) exists |
| Staff can't log in | Staff page: check they are Active, not Locked, and have finished first-login email verification |
| Logged out suddenly | Auto logout after inactivity; change the minutes in Settings |

## 14. SMS setup
SMS is optional. Any Bangladeshi SMS provider that gives you an HTTP API (for example BulkSMSBD, SSL Wireless, Alpha SMS, GreenWeb) will work.

1. Buy an SMS package from a provider and get your **API key** and **sender ID**.
2. Open **SMS** in the menu and turn it on.
3. Paste the provider's API URL. Put `{to}` where the phone number goes and `{message}` where the text goes, for example:
   `https://provider.example/api?api_key=YOUR_KEY&senderid=YOUR_ID&number={to}&message={message}`
   If the provider needs POST, choose POST and put the body (with `{to}` and `{message}`) in the POST body box.
4. Edit the invoice and reminder templates if you like, then press **Send test SMS**.
5. Every SMS (sent or failed) appears in the SMS log. Upcoming refill reminders can be sent now or cancelled from the same page.

Numbers are sent in the `8801XXXXXXXXX` format.

---
© 2026 Mamun Or Rashid. All rights reserved.
