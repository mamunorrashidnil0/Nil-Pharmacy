<?php
/**
 * Bangla / English screen language.
 * Pages are written in English. When a user picks বাংলা, the finished HTML is translated:
 * every text between tags (and placeholders) that exactly matches an entry below is replaced.
 * Data such as medicine and customer names is never changed because it does not match an entry.
 * To translate more text, add a line: 'English text' => 'বাংলা',
 */

const LANG_BN = [
    // extra
    'Amount' => 'পরিমাণ (টাকা)', 'Est. profit' => 'আনুমানিক লাভ', '(after discount)' => '(ডিসকাউন্টের পর)', 'This month ' => 'এই মাস',
    'Search medicine (brand / generic) or scan a barcode — a scanned barcode is added automatically' => 'ওষুধ খুঁজুন (ব্র্যান্ড / জেনেরিক) বা বারকোড স্ক্যান করুন — স্ক্যান করা ওষুধ সরাসরি যোগ হবে',
    'Full payment only. Leave "Received" empty if the exact amount was paid.' => 'শুধু পুরো পেমেন্ট। ঠিক টাকা দিলে "গৃহীত" খালি রাখুন।',
    'Customer phone (optional)' => 'কাস্টমারের ফোন (ঐচ্ছিক)', 'Customer name (optional)' => 'কাস্টমারের নাম (ঐচ্ছিক)', 'Invoice / customer / Trx ID' => 'ইনভয়েস / কাস্টমার / ট্রানজেকশন আইডি',
    'Expected cash:' => 'প্রত্যাশিত নগদ:', 'Gross profit' => 'মোট লাভ', 'Sales (invoices)' => 'বিক্রি (ইনভয়েস)', 'Total amount' => 'মোট টাকা', 'Total paid' => 'মোট পরিশোধ',
    'Last login' => 'শেষ লগইন', 'Account created' => 'অ্যাকাউন্ট তৈরি', 'Password changed' => 'পাসওয়ার্ড পরিবর্তন', 'My access' => 'আমার অ্যাক্সেস', 'NID' => 'এনআইডি',
    'Contact number' => 'যোগাযোগ নম্বর', 'Contact person' => 'যোগাযোগকারী', 'Reference' => 'রেফারেন্স', 'Credit' => 'ক্রেডিট', 'Taken off due' => 'বাকি থেকে কাটা',
    'Paid by' => 'পরিশোধ পদ্ধতি', 'Paid now' => 'এখন পরিশোধ', 'Net payable' => 'মোট প্রদেয়', 'Items total' => 'আইটেমের মোট', 'Due to supplier' => 'সাপ্লায়ারের বাকি',
    // menu & top bar
    'Dashboard' => 'ড্যাশবোর্ড', 'New Sale' => 'নতুন বিক্রি', 'Sales History' => 'বিক্রির ইতিহাস', 'Return History' => 'ফেরতের ইতিহাস',
    'Shift Closing' => 'শিফট ক্লোজিং', 'Medicines' => 'ওষুধ', 'Medicine Requests' => 'ওষুধের অনুরোধ', 'Stock & Expiry' => 'স্টক ও মেয়াদ',
    'Purchases' => 'ক্রয়', 'Purchase Order' => 'ক্রয় অর্ডার', 'Suppliers' => 'সাপ্লায়ার', 'Customers' => 'কাস্টমার', 'Reports' => 'রিপোর্ট',
    'Staff' => 'স্টাফ', 'Settings' => 'সেটিংস', 'SMS' => 'এসএমএস', 'Backup' => 'ব্যাকআপ', 'Activity Log' => 'কার্যক্রম লগ',
    'Profile' => 'প্রোফাইল', 'Logout' => 'লগআউট', 'My Profile' => 'আমার প্রোফাইল', 'Reset app' => 'অ্যাপ রিসেট',
    'Admin' => 'অ্যাডমিন', 'Pharmacist' => 'ফার্মাসিস্ট', 'Cashier' => 'ক্যাশিয়ার',
    // login
    'Login' => 'লগইন', 'Username' => 'ইউজারনেম', 'Password' => 'পাসওয়ার্ড', 'Sign in to continue' => 'চালিয়ে যেতে লগইন করুন',
    'Forgot password?' => 'পাসওয়ার্ড ভুলে গেছেন?', 'First time login? Set your password' => 'প্রথমবার লগইন? পাসওয়ার্ড সেট করুন',
    // common
    'Save' => 'সেভ', 'Cancel' => 'বাতিল', 'Edit' => 'এডিট', 'Delete' => 'মুছুন', 'Search' => 'খুঁজুন', 'Filter' => 'ফিল্টার', 'Show' => 'দেখান',
    'Details' => 'বিস্তারিত', 'History' => 'ইতিহাস', 'Close' => 'বন্ধ', 'Select' => 'বাছাই করুন', 'All' => 'সব', 'Yes' => 'হ্যাঁ', 'No' => 'না',
    'Date' => 'তারিখ', 'Time' => 'সময়', 'From' => 'থেকে', 'To' => 'পর্যন্ত', 'Today' => 'আজ', 'This month' => 'এই মাস', 'This year' => 'এই বছর',
    'Name' => 'নাম', 'Name *' => 'নাম *', 'Full name' => 'পূর্ণ নাম', 'Phone' => 'ফোন', 'Email' => 'ইমেইল', 'Address' => 'ঠিকানা', 'Note' => 'নোট', 'Note:' => 'নোট:',
    'Status' => 'অবস্থা', 'Action' => 'অ্যাকশন', 'Type' => 'ধরন', 'Reason' => 'কারণ', 'By' => 'দ্বারা', 'Role' => 'রোল', 'Contact' => 'যোগাযোগ',
    'Active' => 'সক্রিয়', 'Inactive' => 'নিষ্ক্রিয়', 'Disabled' => 'বন্ধ', 'Never' => 'কখনো না', 'Walk-in' => 'সাধারণ কাস্টমার',
    'Pending' => 'অপেক্ষমাণ', 'Ordered' => 'অর্ডার দেওয়া হয়েছে', 'Received' => 'গৃহীত', 'Rejected' => 'বাতিল', 'Cancelled' => 'বাতিল', 'Completed' => 'সম্পন্ন',
    'Urgent' => 'জরুরি', 'Normal' => 'সাধারণ', 'Paid' => 'পরিশোধিত', 'Partially paid' => 'আংশিক পরিশোধিত', 'Not fully paid' => 'পুরো পরিশোধ হয়নি',
    'Partially returned' => 'আংশিক ফেরত', 'Returned' => 'ফেরত', 'Deactivate' => 'নিষ্ক্রিয় করুন', 'Activate' => 'সক্রিয় করুন', 'Request' => 'অনুরোধ',
    'Reject' => 'বাতিল করুন', 'Purchase' => 'ক্রয়', 'Print' => 'প্রিন্ট', '🖨 Print' => '🖨 প্রিন্ট', 'Slip' => 'স্লিপ', 'Value' => 'মূল্য', 'Size' => 'সাইজ',
    'Download' => 'ডাউনলোড', 'Logins' => 'লগইন', 'Enable' => 'চালু', 'Disable' => 'বন্ধ', 'Unlock' => 'আনলক', 'Reset password' => 'পাসওয়ার্ড রিসেট',
    // medicine
    'Medicine' => 'ওষুধ', 'Brand' => 'ব্র্যান্ড', 'Brand name *' => 'ব্র্যান্ড নাম *', 'Generic' => 'জেনেরিক', 'Generic name' => 'জেনেরিক নাম', 'Category' => 'ক্যাটাগরি',
    'Strength' => 'শক্তি', 'Unit' => 'একক', 'Dosage form' => 'ডোজের ধরন', 'Manufacturer / Company' => 'প্রস্তুতকারক / কোম্পানি', 'Barcode' => 'বারকোড',
    'Rack' => 'র‍্যাক', 'Rack / shelf' => 'র‍্যাক / তাক', '📍 Rack' => '📍 র‍্যাক', '📍 Rack / shelf' => '📍 র‍্যাক / তাক', 'Stock' => 'স্টক', 'Expiry' => 'মেয়াদ',
    'Next expiry' => 'পরবর্তী মেয়াদ', 'Batch' => 'ব্যাচ', 'Batch *' => 'ব্যাচ *', 'Expiry *' => 'মেয়াদ *', 'Qty' => 'পরিমাণ', 'Qty *' => 'পরিমাণ *', 'Quantity' => 'পরিমাণ',
    'MRP' => 'এমআরপি', 'Buying' => 'ক্রয়মূল্য', 'Buying price' => 'ক্রয়মূল্য', 'Margin' => 'মার্জিন', 'Profit' => 'লাভ', 'Price' => 'দাম',
    'Add medicine' => 'ওষুধ যোগ করুন', '+ Add medicine' => '+ ওষুধ যোগ করুন', 'Edit medicine' => 'ওষুধ এডিট', 'Show inactive' => 'নিষ্ক্রিয়গুলো দেখান',
    '+ Add new category…' => '+ নতুন ক্যাটাগরি যোগ করুন…', 'Prescription required (Rx)' => 'প্রেসক্রিপশন লাগবে (Rx)', 'Reorder level (low stock alert)' => 'রি-অর্ডার লেভেল (কম স্টক সতর্কতা)',
    'Buying price (per unit)' => 'ক্রয়মূল্য (প্রতি একক)', 'MRP / Selling price (per unit)' => 'এমআরপি / বিক্রয়মূল্য (প্রতি একক)', 'Profit per unit' => 'প্রতি এককে লাভ',
    'Current stock' => 'বর্তমান স্টক', 'Expiring soon' => 'শীঘ্রই মেয়াদ শেষ', 'Expired (still in stock)' => 'মেয়াদোত্তীর্ণ (স্টকে আছে)', 'Low / out of stock' => 'কম / স্টক শেষ',
    'All batches' => 'সব ব্যাচ', 'Adjustment history' => 'সমন্বয়ের ইতিহাস', 'Sellable stock' => 'বিক্রয়যোগ্য স্টক', 'Stock value' => 'স্টকের মূল্য', 'Adjust / write-off' => 'সমন্বয় / বাদ দিন',
    '↩ Return to supplier' => '↩ সাপ্লায়ারকে ফেরত', 'Return to supplier' => 'সাপ্লায়ারকে ফেরত', 'Out of stock' => 'স্টক শেষ', 'Low stock' => 'কম স্টক',
    // sale
    'Customer' => 'কাস্টমার', 'Customer (optional)' => 'কাস্টমার (ঐচ্ছিক)', 'Discount' => 'ডিসকাউন্ট', 'Subtotal' => 'সাবটোটাল', 'Total' => 'মোট', 'Payment' => 'পেমেন্ট',
    'Cash' => 'ক্যাশ', 'Card' => 'কার্ড', 'bKash' => 'বিকাশ', 'Nagad' => 'নগদ', 'Bangla QR' => 'বাংলা কিউআর', 'Transaction ID' => 'ট্রানজেকশন আইডি',
    'Change to return:' => 'ফেরত দিতে হবে:', '✔ Complete sale (F9)' => '✔ বিক্রি সম্পন্ন (F9)', 'Points used' => 'ব্যবহৃত পয়েন্ট', 'Use points' => 'পয়েন্ট ব্যবহার',
    'Prescription ref / Doctor' => 'প্রেসক্রিপশন / ডাক্তার', 'Prescription photo' => 'প্রেসক্রিপশনের ছবি', 'Refill reminder SMS' => 'ওষুধ শেষ হওয়ার রিমাইন্ডার এসএমএস',
    'No reminder' => 'রিমাইন্ডার নেই', 'Invoice' => 'ইনভয়েস', 'Invoices' => 'ইনভয়েস', 'Sold by' => 'বিক্রেতা', 'Method' => 'পদ্ধতি', 'Item' => 'আইটেম', 'Items' => 'আইটেম',
    '🖨 Print A4 invoice' => '🖨 A4 ইনভয়েস প্রিন্ট', '🧾 Print 80mm receipt' => '🧾 ৮০মিমি রসিদ প্রিন্ট', '+ New sale' => '+ নতুন বিক্রি', '↩ Return' => '↩ ফেরত',
    'Return #' => 'ফেরত #', 'Cash refund' => 'নগদ ফেরত', 'Processed by' => 'প্রক্রিয়াকারী', 'Total sale' => 'মোট বিক্রি', 'Average invoice' => 'গড় ইনভয়েস',
    // dashboard
    "Today's sale" => 'আজকের বিক্রি', "Today's gross profit" => 'আজকের মোট লাভ', 'Expiring within' => 'মেয়াদ শেষ হবে',
    'Expired still in stock' => 'মেয়াদোত্তীর্ণ স্টকে আছে', 'Medicine requests pending' => 'অপেক্ষমাণ ওষুধের অনুরোধ', 'Supplier payment pending' => 'সাপ্লায়ার পেমেন্ট বাকি',
    'Top selling (30 days)' => 'সর্বাধিক বিক্রিত (৩০ দিন)', 'Recent sales' => 'সাম্প্রতিক বিক্রি', 'My sales today' => 'আমার আজকের বিক্রি',
    // purchases & suppliers
    'Supplier' => 'সাপ্লায়ার', 'Supplier *' => 'সাপ্লায়ার *', 'Add supplier' => 'সাপ্লায়ার যোগ করুন', 'Search supplier' => 'সাপ্লায়ার খুঁজুন', 'Due' => 'বাকি',
    'Last purchase' => 'শেষ ক্রয়', 'Units' => 'একক', 'Purchased' => 'ক্রয়কৃত', '+ New purchase' => '+ নতুন ক্রয়', 'New purchase (stock in)' => 'নতুন ক্রয় (স্টক ইন)',
    'Purchases (stock in)' => 'ক্রয় (স্টক ইন)', 'Payment status' => 'পেমেন্টের অবস্থা', 'Payment history' => 'পেমেন্টের ইতিহাস', 'Expiry returns' => 'মেয়াদ ফেরত',
    'Order qty' => 'অর্ডার পরিমাণ', 'Est. rate' => 'আনুমানিক দর', 'Est. amount' => 'আনুমানিক মূল্য', 'Estimated total' => 'আনুমানিক মোট', 'Why' => 'কারণ', 'In stock' => 'স্টকে আছে',
    '📲 Send on WhatsApp' => '📲 হোয়াটসঅ্যাপে পাঠান', '🖨 Print / Save as PDF' => '🖨 প্রিন্ট / PDF সেভ', 'All suppliers' => 'সব সাপ্লায়ার', 'Supplier not known yet' => 'সাপ্লায়ার এখনো জানা নেই',
    'Customer request' => 'কাস্টমারের অনুরোধ', 'Save purchase & add stock' => 'ক্রয় সেভ ও স্টক যোগ', '+ Add row' => '+ সারি যোগ',
    // customers
    'Add customer' => 'কাস্টমার যোগ করুন', 'Edit customer' => 'কাস্টমার এডিট', 'Visits' => 'ভিজিট', 'Total spent' => 'মোট খরচ', 'Last visit' => 'শেষ ভিজিট',
    'Points' => 'পয়েন্ট', 'Regular discount %' => 'নিয়মিত ডিসকাউন্ট %',
    // reports
    'Net sales (after discount & returns)' => 'নিট বিক্রি (ডিসকাউন্ট ও ফেরতের পর)', 'Cost of goods sold' => 'বিক্রিত পণ্যের খরচ', 'Gross profit (ex-VAT)' => 'মোট লাভ (ভ্যাট ছাড়া)',
    'Discount given' => 'দেওয়া ডিসকাউন্ট', 'VAT collected' => 'আদায়কৃত ভ্যাট', 'Write-off loss (expired/damaged)' => 'বাদ দেওয়া ক্ষতি (মেয়াদোত্তীর্ণ/নষ্ট)',
    'Payment method' => 'পেমেন্ট পদ্ধতি', 'Sales by staff' => 'স্টাফ অনুযায়ী বিক্রি', 'Best selling medicines' => 'সর্বাধিক বিক্রিত ওষুধ', 'Slow moving medicines' => 'কম বিক্রি হওয়া ওষুধ',
    'Daily breakdown' => 'দৈনিক হিসাব', 'Current stock value (sellable)' => 'বর্তমান স্টকের মূল্য (বিক্রয়যোগ্য)', '⬇ Export CSV (Excel)' => '⬇ CSV (এক্সেল) ডাউনলোড',
    'Last sold' => 'শেষ বিক্রি', 'Value (cost)' => 'মূল্য (ক্রয়)',
    // shift
    'Close my shift' => 'আমার শিফট বন্ধ করুন', 'Close shift' => 'শিফট বন্ধ করুন', 'Opening cash in drawer' => 'ড্রয়ারে শুরুর নগদ', 'Cash counted now *' => 'এখন গোনা নগদ *',
    'Cash refunds given' => 'দেওয়া নগদ ফেরত', 'Expected' => 'প্রত্যাশিত', 'Counted' => 'গোনা', 'Difference' => 'পার্থক্য', 'Closed' => 'বন্ধের সময়',
    'My shift closings' => 'আমার শিফট ক্লোজিং', 'Shift closings (all staff)' => 'শিফট ক্লোজিং (সব স্টাফ)', 'Shift closing slip' => 'শিফট ক্লোজিং স্লিপ',
    // staff & settings
    'Add new staff' => 'নতুন স্টাফ যোগ করুন', 'Add staff' => 'স্টাফ যোগ করুন', 'Last login / logout' => 'শেষ লগইন / লগআউট', '🔐 Menu access' => '🔐 মেনু অ্যাক্সেস',
    'Role default' => 'রোল অনুযায়ী', 'Custom' => 'কাস্টম', 'Pharmacy info (shown on invoices)' => 'ফার্মেসির তথ্য (ইনভয়েসে দেখাবে)', 'Pharmacy name' => 'ফার্মেসির নাম',
    'Save settings' => 'সেটিংস সেভ', 'Sale settings' => 'বিক্রির সেটিংস', 'Save sale settings' => 'বিক্রির সেটিংস সেভ', 'Email for OTP codes' => 'ওটিপি কোডের ইমেইল',
    'Save email settings' => 'ইমেইল সেটিংস সেভ', 'Favicon (browser tab icon)' => 'ফেভিকন (ব্রাউজার ট্যাব আইকন)', 'Save icon' => 'আইকন সেভ',
    'Default invoice print' => 'ডিফল্ট ইনভয়েস প্রিন্ট', 'Loyalty points for customers' => 'কাস্টমারদের লয়্যালটি পয়েন্ট',
    'SMS gateway' => 'এসএমএস গেটওয়ে', 'Enable SMS' => 'এসএমএস চালু', 'Save SMS settings' => 'এসএমএস সেটিংস সেভ', 'Send a test SMS' => 'টেস্ট এসএমএস পাঠান',
    'Send test' => 'টেস্ট পাঠান', 'Upcoming refill reminders' => 'আসন্ন রিমাইন্ডার', 'SMS log' => 'এসএমএস লগ', 'Send now' => 'এখন পাঠান', 'Message' => 'মেসেজ',
    'Google Drive Backup' => 'গুগল ড্রাইভ ব্যাকআপ', 'Backup Files' => 'ব্যাকআপ ফাইল', 'Back up now' => 'এখনই ব্যাকআপ', 'Automatic backup' => 'স্বয়ংক্রিয় ব্যাকআপ',
    'My recent logins' => 'আমার সাম্প্রতিক লগইন', '🔒 Change password' => '🔒 পাসওয়ার্ড পরিবর্তন', 'Current password' => 'বর্তমান পাসওয়ার্ড', 'New password' => 'নতুন পাসওয়ার্ড',
    'Retype new password' => 'নতুন পাসওয়ার্ড আবার লিখুন', 'Update password' => 'পাসওয়ার্ড আপডেট', 'Login time' => 'লগইনের সময়', 'Logout time' => 'লগআউটের সময়',
    // requests
    '➕ Request a medicine' => '➕ ওষুধের অনুরোধ', 'Quantity needed' => 'প্রয়োজনীয় পরিমাণ', 'Priority' => 'অগ্রাধিকার', 'Save request' => 'অনুরোধ সেভ', 'Requested by' => 'অনুরোধকারী',
    // placeholders
    'Type a name or scan a barcode...' => 'নাম লিখুন বা বারকোড স্ক্যান করুন...', 'Name or phone' => 'নাম বা ফোন', 'Search medicine...' => 'ওষুধ খুঁজুন...',
    'Brand, generic, barcode, company, rack' => 'ব্র্যান্ড, জেনেরিক, বারকোড, কোম্পানি, র‍্যাক', 'From the receipt / app SMS' => 'রসিদ / অ্যাপের এসএমএস থেকে',
    'For Rx medicine' => 'Rx ওষুধের জন্য', 'note (optional)' => 'নোট (ঐচ্ছিক)',
];

function current_lang(): string
{
    if (isset($_SESSION['lang'])) return $_SESSION['lang'] === 'bn' ? 'bn' : 'en';
    $u = current_user();
    return ($u && ($u['lang'] ?? 'en') === 'bn') ? 'bn' : 'en';
}

/** Translate one English string for code that builds text itself (JS messages etc). */
function t(string $en): string
{
    return current_lang() === 'bn' ? (LANG_BN[$en] ?? $en) : $en;
}

/** Output-buffer callback: translates the finished page when Bangla is chosen. */
function translate_html(string $html): string
{
    if (current_lang() !== 'bn' || $html === '') return $html;
    // Keep <script>, <style>, <textarea> and form values untouched
    $parts = preg_split('#(<script\b.*?</script>|<style\b.*?</style>|<textarea\b.*?</textarea>)#si', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($parts as $i => &$p) {
        if ($i % 2 === 1) continue;
        $p = preg_replace_callback('/>([^<>]+)</u', function ($m) {
            $raw = $m[1];
            $key = html_entity_decode(trim(preg_replace('/\s+/u', ' ', $raw)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($key === '' || !isset(LANG_BN[$key])) return $m[0];
            preg_match('/^\s*/u', $raw, $lead); preg_match('/\s*$/u', $raw, $trail);
            return '>' . $lead[0] . htmlspecialchars(LANG_BN[$key], ENT_QUOTES, 'UTF-8') . $trail[0] . '<';
        }, $p);
        $p = preg_replace_callback('/placeholder="([^"]*)"/u', function ($m) {
            $key = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return isset(LANG_BN[$key]) ? 'placeholder="' . htmlspecialchars(LANG_BN[$key], ENT_QUOTES, 'UTF-8') . '"' : $m[0];
        }, $p);
        // <title>Page | Pharmacy</title>
        $p = preg_replace_callback('#<title>([^<|]+)\s\|#u', fn($m) => '<title>' . htmlspecialchars(LANG_BN[html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')] ?? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8') . ' |', $p);
    }
    return implode('', $parts);
}
