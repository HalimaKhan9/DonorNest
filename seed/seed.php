<?php
/*
 * Creates the indexes and fills an empty database with made-up people.
 *
 *   php seed/seed.php            stops if there is already data
 *   php seed/seed.php --reset    deletes everything first
 *   php seed/seed.php --indexes  only creates the indexes, data is not touched
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/init.php';

$option = $argv[1] ?? '';

if ($option === '--indexes') {
    createIndexes();
    exit("Indexes are ready.\n");
}

if ($option === '--reset') {
    foreach (['users', 'donors', 'requests', 'loginAttempts'] as $name) {
        collection($name)->drop();
    }
} elseif (collection('users')->countDocuments() > 0) {
    fwrite(STDERR, "The database already has data. Use --reset to delete it and start again.\n");
    exit(1);
}

createIndexes();

$passwordHash = password_hash('Demo@1234', PASSWORD_DEFAULT);
$day = fn(int $offset) => dateFromInput(today()->modify("$offset days")->format('Y-m-d'));

// name, email, blood group, gender, city, area, days since last donation (null = never), available
$people = [
    ['Bilal Akram',   'donor@example.com',   'O-',  'Male',   'Faisalabad', 'University Campus',    200,  true],
    ['Ahmed Raza',    'ahmed@example.com',   'O-',  'Male',   'Lahore',     'Johar Town',           null, true],
    ['Ayesha Siddiq', 'ayesha@example.com',  'O+',  'Female', 'Islamabad',  'F-8',                  130,  true],
    ['Usman Tariq',   'usman@example.com',   'O+',  'Male',   'Faisalabad', 'D Ground',             null, true],
    ['Fatima Noor',   'fatima@example.com',  'A-',  'Female', 'Lahore',     'Model Town',           150,  true],
    ['Hamza Iqbal',   'hamza@example.com',   'A+',  'Male',   'Islamabad',  'H-12',                 95,   true],
    ['Hira Aslam',    'hira@example.com',    'A+',  'Female', 'Lahore',     'Garden Town',          null, true],
    ['Imran Saeed',   'imran@example.com',   'B-',  'Male',   'Faisalabad', 'Ghulam Muhammad Abad', 300,  true],
    ['Kiran Shahid',  'kiran@example.com',   'B+',  'Female', 'Faisalabad', 'Samanabad',            null, true],
    ['Nadia Yousaf',  'nadia@example.com',   'B+',  'Female', 'Lahore',     'Gulberg',              180,  true],
    ['Omar Farooq',   'omar@example.com',    'AB-', 'Male',   'Islamabad',  'G-10',                 null, true],
    ['Rabia Khalid',  'rabia@example.com',   'AB+', 'Female', 'Islamabad',  'I-8',                  125,  true],
    ['Saad Mehmood',  'saad@example.com',    'AB+', 'Male',   'Lahore',     'Defence',              null, true],
    ['Zain Abbas',    'zain@example.com',    'O+',  'Male',   'Faisalabad', 'Satiana Road',         30,   true],
    ['Maryam Javed',  'maryam@example.com',  'A+',  'Female', 'Islamabad',  'Blue Area',            null, false],
];

$donors = [];
foreach ($people as $index => [$name, $email, $group, $gender, $city, $area, $days, $available]) {
    $userId = createUser($name, $email, $passwordHash, sprintf('0300-%07d', $index + 1));
    $donors[$name] = createDonor($userId, $group, $gender, $city, $area, $days === null ? null : $day(-$days), $available);
}

$sana = createUser('Sana Riaz', 'requester@example.com', $passwordHash, '0300-0000099');
$ali = createUser('Ali Hassan', 'ali@example.com', $passwordHash, '0300-0000098');

createRequest($sana, $donors['Bilal Akram'], 'A+', 2, 'City Care Hospital', $day(1), 'Urgent', 'Surgery is at 10 am. Ward 4, second floor.');
createRequest($ali, $donors['Bilal Akram'], 'O-', 1, 'Green Valley Hospital', $day(6), 'Normal');
createRequest($sana, $donors['Kiran Shahid'], 'B+', 1, 'Hope Teaching Hospital', $day(4), 'Normal');
createRequest($sana, $donors['Nadia Yousaf'], 'B+', 1, 'Hope Teaching Hospital', $day(-3), 'Normal');

$accepted = createRequest($sana, $donors['Ayesha Siddiq'], 'A+', 2, 'City Care Hospital', $day(1), 'Urgent');
answerRequest($accepted, $donors['Ayesha Siddiq'], 'Accepted');

$accepted = createRequest($ali, $donors['Bilal Akram'], 'AB+', 1, 'Hope Teaching Hospital', $day(3), 'Normal');
answerRequest($accepted, $donors['Bilal Akram'], 'Accepted');

$rejected = createRequest($sana, $donors['Hamza Iqbal'], 'A+', 1, 'Green Valley Hospital', $day(2), 'Normal');
answerRequest($rejected, $donors['Hamza Iqbal'], 'Rejected');

echo "Sample data is ready. Log in with one of these accounts (password: Demo@1234)\n";
echo "  donor@example.com      has a donor profile and received requests\n";
echo "  requester@example.com  has sent requests\n";
