<?php
/*
 * Fills the donornest database with fake sample data.
 * Run it in a terminal:  C:\xampp\php\php.exe seed\seed.php
 *
 * WARNING: it deletes everything in the donornest database first.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/init.php';

// Safety check: this script may only reset the donornest database
if (appConfig()['db_name'] !== 'donornest') {
    exit("Stopped: this script only works with the database named donornest.\n");
}

/* ---------- Setup: empty the 3 collections and create the unique email index ---------- */
foreach (['users', 'donors', 'requests'] as $name) {
    collection($name)->drop();
}
collection('users')->createIndex(['email' => 1], ['unique' => true]);

/* ---------- Users and donors (all names and numbers are fake) ---------- */
$passwordHash = password_hash('Demo@1234', PASSWORD_DEFAULT);
$daysAgo = fn(int $days) => dateFromInput(date('Y-m-d', strtotime("-$days days")));

// name, email, blood group, area, days since last donation (null = never), available
$people = [
    ['Demo Donor',     'donor@example.com',    'O-',  'University Campus',    200,  true],
    ['Sample Ahmed',   'donor02@example.com',  'O-',  'Madina Town',          null, true],
    ['Test Ayesha',    'donor03@example.com',  'O+',  'Peoples Colony',       120,  true],
    ['Sample Bilal',   'donor04@example.com',  'O+',  'D Ground',             null, true],
    ['Test Fatima',    'donor05@example.com',  'A-',  'Jinnah Colony',        150,  true],
    ['Sample Hamza',   'donor06@example.com',  'A+',  'Susan Road',           95,   true],
    ['Test Hira',      'donor07@example.com',  'A+',  'Kohinoor City',        null, true],
    ['Sample Imran',   'donor08@example.com',  'B-',  'Ghulam Muhammad Abad', 300,  true],
    ['Test Kiran',     'donor09@example.com',  'B+',  'Samanabad',            null, true],
    ['Sample Nadia',   'donor10@example.com',  'B+',  'University Campus',    180,  true],
    ['Test Omar',      'donor11@example.com',  'AB-', 'Batala Colony',        null, true],
    ['Sample Rabia',   'donor12@example.com',  'AB+', 'Gulberg',              110,  true],
    ['Test Saad',      'donor13@example.com',  'AB+', 'Millat Town',          null, true],
    ['Sample Resting', 'donor14@example.com',  'O+',  'Satiana Road',         30,   true],   // donated recently
    ['Test Offline',   'donor15@example.com',  'A+',  'Abdullahpur',          null, false],  // switched off
];

$donorIds = [];
foreach ($people as $index => [$name, $email, $group, $area, $days, $available]) {
    $phone = sprintf('0300-%07d', $index + 1);
    $userId = createUser($name, $email, $passwordHash, $phone);
    $donorIds[$name] = createDonor($userId, $group, 'Faisalabad', $area, $days === null ? null : $daysAgo($days), $available);
}

// The second demo account only asks for blood
$requester = createUser('Demo Requester', 'requester@example.com', $passwordHash, '0300-0000099');
$other = createUser('Sample Visitor', 'visitor@example.com', $passwordHash, '0300-0000098');

/* ---------- Requests in every status ---------- */
$hospitals = ['Sample City Hospital', 'Demo Care Hospital', 'Example Teaching Hospital'];

createRequest($requester, $donorIds['Demo Donor'], 'A+', $hospitals[0], 'Urgent');
createRequest($other, $donorIds['Demo Donor'], 'O-', $hospitals[1], 'Normal');
createRequest($requester, $donorIds['Test Kiran'], 'B+', $hospitals[2], 'Normal');

$accepted = createRequest($requester, $donorIds['Test Ayesha'], 'A+', $hospitals[0], 'Urgent');
answerRequest($accepted, $donorIds['Test Ayesha'], 'Accepted');

$accepted = createRequest($other, $donorIds['Demo Donor'], 'AB+', $hospitals[2], 'Normal');
answerRequest($accepted, $donorIds['Demo Donor'], 'Accepted');

$rejected = createRequest($requester, $donorIds['Sample Hamza'], 'A+', $hospitals[1], 'Normal');
answerRequest($rejected, $donorIds['Sample Hamza'], 'Rejected');

echo "Done. Sample data is ready in the donornest database.\n";
echo "  users: 17, donors: 15, requests: 6\n\n";
echo "Demo accounts (password for both: Demo@1234)\n";
echo "  donor@example.com      has a donor profile and received requests\n";
echo "  requester@example.com  has sent requests\n";
