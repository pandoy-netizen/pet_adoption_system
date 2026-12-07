<?php

ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}



if (isset($_GET['logout'])) {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?? '/',
            'domain' => $params['domain'] ?? '',
            'secure' => $params['secure'] ?? false,
            'httponly' => $params['httponly'] ?? true,
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }

    session_destroy();
    header('Location: /index.php', true, 302);
    exit;
}

if (isset($_GET['reset_match'])) {
    header('Location: client_dashboard.php#ai_match', true, 302);
    exit;
}


require_once __DIR__ . '/config/db.php';


if (isset($_POST['mark_tutorial_seen'])) {
    if (empty($_SESSION['user_id'])) {
        http_response_code(401);
        exit;
    }
    if (!hash_equals((string)($_SESSION['tour_csrf'] ?? ''), (string)($_POST['tour_csrf'] ?? ''))) {
        http_response_code(403);
        exit;
    }
    try {
        $stmt = $conn->prepare('UPDATE users SET tutorial_seen = 1 WHERE id = ?');
        $uid = (int)$_SESSION['user_id'];
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $stmt->close();
        http_response_code(204);
    } catch (Throwable $e) {
        error_log('Tutorial update failed: ' . $e->getMessage());
        http_response_code(500);
    }
    exit;
}

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
if (empty($_SESSION['tour_csrf'])) {
    $_SESSION['tour_csrf'] = bin2hex(random_bytes(16));
}
try {
    $checkTutorial = $conn->query("SHOW COLUMNS FROM users LIKE 'tutorial_seen'");
    if ($checkTutorial && $checkTutorial->num_rows === 0) {
        $conn->query('ALTER TABLE users ADD COLUMN tutorial_seen TINYINT(1) NOT NULL DEFAULT 1');
    }
} catch (Throwable $e) {
    error_log('Tutorial column setup failed: ' . $e->getMessage());
}


foreach (['profile_photo' => 'VARCHAR(255) DEFAULT NULL', 'phone' => 'VARCHAR(30) DEFAULT NULL', 'address' => 'VARCHAR(255) DEFAULT NULL', 'bio' => 'TEXT NULL'] as $column => $definition) {
    try {
        $safeColumn = str_replace('`', '', $column);
        $check = $conn->query("SHOW COLUMNS FROM users LIKE '$safeColumn'");
        if ($check && $check->num_rows === 0) {
            $conn->query("ALTER TABLE users ADD COLUMN `$safeColumn` $definition");
        }
    } catch (Throwable $e) {
        error_log('Profile field setup: ' . $e->getMessage());
    }
}

$user_id = (int)$_SESSION['user_id']; 


$full_name = "User"; 
$contact_info = "Registered User";
$tutorial_seen = 1;
$profile_photo = '';
$profile_phone = '';
$profile_address = '';
$profile_bio = '';

try {
    $user_query = @mysqli_query($conn, "SELECT * FROM users WHERE id = '$user_id'");
    if ($user_query && mysqli_num_rows($user_query) > 0) {
        $user_data = mysqli_fetch_assoc($user_query);
        if (!empty($user_data['name'])) { $full_name = $user_data['name']; } 
        elseif (!empty($user_data['full_name'])) { $full_name = $user_data['full_name']; } 
        elseif (!empty($user_data['username'])) { $full_name = $user_data['username']; } 
        elseif (!empty($user_data['first_name'])) { $full_name = $user_data['first_name'] . (!empty($user_data['last_name']) ? ' ' . $user_data['last_name'] : ''); }
        if (!empty($user_data['email'])) { $contact_info = $user_data['email']; }
        $profile_photo = $user_data['profile_photo'] ?? '';
        $profile_phone = $user_data['phone'] ?? '';
        $profile_address = $user_data['address'] ?? '';
        $profile_bio = $user_data['bio'] ?? '';
        

        if (isset($user_data['tutorial_seen'])) {
            $tutorial_seen = (int)$user_data['tutorial_seen'];
        } else {
            $tutorial_seen = 0;
        }
    }
} catch (Exception $e) {}

$first_name = explode(' ', trim($full_name))[0]; 
$initials = strtoupper(substr($first_name, 0, 1) . (strpos($full_name, ' ') !== false ? substr($full_name, strpos($full_name, ' ') + 1, 1) : ''));


$scroll_target = ""; 
$client_feature_msg = "";
$profile_msg = "";
$app_success = "";
$stray_success = "";
$lost_success = "";
$sponsor_success = "";


if (!is_dir('uploads')) {
    @mkdir('uploads', 0777, true);
}





mysqli_query($conn, "CREATE TABLE IF NOT EXISTS adoption_applications (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, pet_id INT, living_space VARCHAR(255),
    experience_level VARCHAR(255), activity_level VARCHAR(255), with_children VARCHAR(50),
    status VARCHAR(50) DEFAULT 'Pending', application_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS rescue_reports (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, reporter_name VARCHAR(100), contact_info VARCHAR(100),
    location VARCHAR(255), latitude VARCHAR(50), longitude VARCHAR(50), description TEXT, image VARCHAR(255), status VARCHAR(50) DEFAULT 'Action Needed',
    reported_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS client_notifications (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL, type VARCHAR(50) DEFAULT 'info', is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS adoption_appointments (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, pet_id INT NOT NULL,
    appointment_date DATE NOT NULL, appointment_time TIME NOT NULL, purpose VARCHAR(100) DEFAULT 'Meet & Greet',
    notes TEXT, status VARCHAR(50) DEFAULT 'Pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS community_posts (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, user_display_name VARCHAR(100), content TEXT, location VARCHAR(255), image VARCHAR(255), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS pet_favorites (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, pet_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY unique_user_pet (user_id, pet_id)
)");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS client_donations (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, pet_name VARCHAR(150), amount DECIMAL(10,2) NOT NULL,
    status VARCHAR(50) DEFAULT 'Completed', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS lost_pets (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, user_display_name VARCHAR(100), contact_info VARCHAR(100),
    pet_name VARCHAR(100), description TEXT, location VARCHAR(255), image VARCHAR(255), status VARCHAR(50) DEFAULT 'Lost',
    reported_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");


try { @mysqli_query($conn, "ALTER TABLE adoption_applications ADD COLUMN living_space VARCHAR(255) AFTER pet_id"); } catch (Exception $e) {}
try { @mysqli_query($conn, "ALTER TABLE adoption_applications ADD COLUMN experience_level VARCHAR(255) AFTER living_space"); } catch (Exception $e) {}
try { @mysqli_query($conn, "ALTER TABLE adoption_applications ADD COLUMN activity_level VARCHAR(255) AFTER experience_level"); } catch (Exception $e) {}
try { @mysqli_query($conn, "ALTER TABLE adoption_applications ADD COLUMN with_children VARCHAR(50) AFTER activity_level"); } catch (Exception $e) {}
try { @mysqli_query($conn, "ALTER TABLE adoption_applications ADD COLUMN application_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER status"); } catch (Exception $e) {}
try { @mysqli_query($conn, "ALTER TABLE pets ADD COLUMN size VARCHAR(50) DEFAULT 'Medium'"); } catch (Exception $e) {}
try { @mysqli_query($conn, "ALTER TABLE pets ADD COLUMN temperament VARCHAR(100) DEFAULT 'Friendly'"); } catch (Exception $e) {}
try { @mysqli_query($conn, "ALTER TABLE rescue_reports ADD COLUMN reported_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP"); } catch (Exception $e) {}
try { @mysqli_query($conn, "ALTER TABLE lost_pets ADD COLUMN latitude DECIMAL(10,7) DEFAULT NULL"); } catch (Exception $e) {}
try { @mysqli_query($conn, "ALTER TABLE lost_pets ADD COLUMN longitude DECIMAL(10,7) DEFAULT NULL"); } catch (Exception $e) {}






if (empty($_SESSION['shelter_client_csrf'])) $_SESSION['shelter_client_csrf'] = bin2hex(random_bytes(32));
$shelterClientNotice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_shelter_rating'])) {
    if (!hash_equals($_SESSION['shelter_client_csrf'], (string)($_POST['shelter_csrf'] ?? ''))) {
        $shelterClientNotice = 'Session expired. Refresh and try again.';
    } else {
        $sid = (int)($_POST['shelter_id'] ?? 0);
        $rating = (int)($_POST['rating'] ?? 0);
        $review = trim((string)($_POST['review'] ?? ''));
        if ($sid<=0 || $rating<1 || $rating>5 || mb_strlen($review)>1500) {
            $shelterClientNotice = 'Choose a valid shelter and rating (1-5).';
        } else {
            try {
                $stmt=$conn->prepare("SELECT id FROM shelters WHERE id=? AND verification_status='Approved' LIMIT 1");
                $stmt->bind_param('i',$sid); $stmt->execute(); $found=$stmt->get_result()->fetch_assoc(); $stmt->close();
                if (!$found) throw new RuntimeException('Shelter is not verified.');
                $stmt=$conn->prepare('INSERT INTO shelter_ratings (shelter_id,user_id,rating,review) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE rating=VALUES(rating), review=VALUES(review)');
                $stmt->bind_param('iiis',$sid,$user_id,$rating,$review);$stmt->execute();$stmt->close();
                $shelterClientNotice='Your shelter review was saved!';
            } catch (Throwable $e) { error_log('Shelter review: '.$e->getMessage()); $shelterClientNotice='Unable to save review.'; }
        }
    }
    $scroll_target = 'shelter_finder';
}
$shelterClientRows=[];
try {
    $result=$conn->query("SELECT s.*, (SELECT ROUND(AVG(r.rating),1) FROM shelter_ratings r WHERE r.shelter_id=s.id) AS average_rating, (SELECT COUNT(*) FROM shelter_ratings r WHERE r.shelter_id=s.id) AS rating_count FROM shelters s WHERE s.verification_status='Approved' ORDER BY s.shelter_name");
    while($srow=$result->fetch_assoc()) $shelterClientRows[]=$srow;
} catch(Throwable $e){error_log('Shelter client list: '.$e->getMessage());$shelterClientNotice='Shelter directory is temporarily unavailable.';}
$shelterClientJson=json_encode($shelterClientRows,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE);

if(isset($_POST['submit_sponsorship'])) {
    $sponsor_amount = (float)$_POST['sponsor_amount'];
    $sponsor_pet = mysqli_real_escape_string($conn, $_POST['sponsor_pet_name']);
    
    if($sponsor_amount > 0) {
        $sponsor_sql = "INSERT INTO client_donations (user_id, pet_name, amount, status) VALUES ('$user_id', '$sponsor_pet', '$sponsor_amount', 'Completed')";
        if(mysqli_query($conn, $sponsor_sql)) {
            $sponsor_success = "Thank you! Your sponsorship of $$sponsor_amount for $sponsor_pet has been successfully processed.";
            $scroll_target = "donations";
        }
    }
}



/** Validate and store a report photo; return a filename or throw an exception. */
function saveAnimalReportPhoto($field, $suffix = '') {
    if (!isset($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Please choose an animal photo and try again.');
    }
    $file = $_FILES[$field];
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new RuntimeException('Photo is too large. Maximum size is 5 MB.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Please upload a JPG, PNG, or WebP image.');
    }
    $directory = __DIR__ . '/uploads';
    if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
        throw new RuntimeException('Image storage is unavailable. Contact the administrator.');
    }
    $filename = bin2hex(random_bytes(12)) . $suffix . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $filename)) {
        throw new RuntimeException('Photo upload failed. Please try again.');
    }
    return $filename;
}

if(isset($_POST['submit_lost_pet'])){
    $l_pet_name = mysqli_real_escape_string($conn, $_POST['l_pet_name']);
    $l_desc = mysqli_real_escape_string($conn, $_POST['l_description']);
    $l_loc = mysqli_real_escape_string($conn, $_POST['l_location']);
    $lostLat = filter_var($_POST['l_lat'] ?? '', FILTER_VALIDATE_FLOAT);
    $lostLon = filter_var($_POST['l_lon'] ?? '', FILTER_VALIDATE_FLOAT);
    $lostLatSql = ($lostLat !== false && abs($lostLat) <= 90) ? (string)$lostLat : 'NULL';
    $lostLonSql = ($lostLon !== false && abs($lostLon) <= 180) ? (string)$lostLon : 'NULL';
    
    try {
        $imageName = saveAnimalReportPhoto('l_image', '_lost');
    } catch (RuntimeException $e) {
        $lost_error = $e->getMessage();
    }
    if (empty($lost_error)) {
    $sql = "INSERT INTO lost_pets (user_id, user_display_name, contact_info, pet_name, description, location, latitude, longitude, image, status) 
            VALUES ('$user_id', '$full_name', '$contact_info', '$l_pet_name', '$l_desc', '$l_loc', $lostLatSql, $lostLonSql, '$imageName', 'Lost')";
    if(mysqli_query($conn, $sql)){
        $lost_success = "Lost pet alert posted successfully. The community will keep an eye out!";
        $scroll_target = "lost_found";
    }
    }
}


if (isset($_POST['schedule_appointment'])) {
    $appointment_pet = (int)($_POST['appointment_pet_id'] ?? 0);
    $appointment_date = mysqli_real_escape_string($conn, $_POST['appointment_date'] ?? '');
    $appointment_time = mysqli_real_escape_string($conn, $_POST['appointment_time'] ?? '');
    $appointment_purpose = mysqli_real_escape_string($conn, $_POST['appointment_purpose'] ?? 'Meet & Greet');
    $appointment_notes = mysqli_real_escape_string($conn, $_POST['appointment_notes'] ?? '');

    if ($appointment_pet > 0 && $appointment_date !== '' && $appointment_time !== '') {
        $appt_sql = "INSERT INTO adoption_appointments
            (user_id, pet_id, appointment_date, appointment_time, purpose, notes, status)
            VALUES ('$user_id', '$appointment_pet', '$appointment_date', '$appointment_time',
                    '$appointment_purpose', '$appointment_notes', 'Pending')";
        if (mysqli_query($conn, $appt_sql)) {
            $client_feature_msg = "Appointment request submitted successfully!";
            mysqli_query($conn, "INSERT INTO client_notifications (user_id,title,message,type)
                VALUES ('$user_id','Appointment Request Sent',
                'Your appointment request has been submitted and is waiting for shelter confirmation.','appointment')");
            $scroll_target = "appointments";
        }
    }
}


if (!isset($_POST['mark_notifications_read'])) {
    $notif_check = mysqli_query($conn, "SELECT a.id, a.status, p.name AS pet_name
        FROM adoption_applications a JOIN pets p ON a.pet_id=p.id
        WHERE a.user_id='$user_id' ORDER BY a.id DESC LIMIT 10");
    if ($notif_check) {
        while ($n = mysqli_fetch_assoc($notif_check)) {
            $title = "Adoption Application Update";
            $message = "Your application for ".mysqli_real_escape_string($conn, $n['pet_name'])." is currently ".mysqli_real_escape_string($conn, $n['status']).".";
            $safe_message = mysqli_real_escape_string($conn, $message);
            $dup = mysqli_query($conn, "SELECT id FROM client_notifications
                WHERE user_id='$user_id' AND title='$title' AND message='$safe_message' LIMIT 1");
            if (!$dup || mysqli_num_rows($dup) === 0) {
                mysqli_query($conn, "INSERT INTO client_notifications (user_id,title,message,type)
                    VALUES ('$user_id','$title','$safe_message','application')");
            }
        }
    }
}


if (empty($_SESSION['adoption_client_csrf'])) $_SESSION['adoption_client_csrf'] = bin2hex(random_bytes(32));
if (isset($_POST['open_client_notification'])) {
    $notificationId = (int)($_POST['notification_id'] ?? 0);
    $token = (string)($_POST['notification_csrf'] ?? '');
    if (!hash_equals((string)$_SESSION['adoption_client_csrf'], $token)) {
        http_response_code(403);
        exit('Invalid notification request.');
    }
    $stmt = $conn->prepare('SELECT type, message FROM client_notifications WHERE id=? AND user_id=? LIMIT 1');
    $stmt->bind_param('ii', $notificationId, $user_id);
    $stmt->execute();
    $noticeToOpen = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$noticeToOpen) {
        header('Location: client_dashboard.php');
        exit;
    }
    $stmt = $conn->prepare('UPDATE client_notifications SET is_read=1 WHERE id=? AND user_id=?');
    $stmt->bind_param('ii', $notificationId, $user_id);
    $stmt->execute();
    $stmt->close();
    $type = strtolower((string)$noticeToOpen['type']);
    $destination = 'client_dashboard.php?view=account#profile';
    if ($type === 'appointment') $destination = 'client_dashboard.php#appointments';
    elseif ($type === 'rescue') $destination = 'client_dashboard.php?view=account#my-rescue-reports';
    elseif ($type === 'donation') $destination = 'client_dashboard.php?view=account#profile';
    elseif ($type === 'community') $destination = 'client_dashboard.php#community_feed';
    elseif ($type === 'lost') $destination = 'client_dashboard.php?view=lost#lost_found';
    elseif ($type === 'application' || $type === 'adoption' || $type === 'return') {
        $destination = 'client_dashboard.php?view=account#adoption-history';
        if ($type === 'application' && preg_match('/application for (.*?) is currently /i', (string)$noticeToOpen['message'], $matches)) {
            $petName = trim($matches[1]);
            $stmt = $conn->prepare('SELECT a.id FROM adoption_applications a JOIN pets p ON p.id=a.pet_id WHERE a.user_id=? AND p.name=? ORDER BY a.id DESC LIMIT 1');
            $stmt->bind_param('is', $user_id, $petName);
            $stmt->execute();
            $matched = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($matched) $destination = 'client_dashboard.php?view=account#application-' . (int)$matched['id'];
        }
    }
    header('Location: ' . $destination, true, 303);
    exit;
}

if (isset($_POST['mark_notifications_read'])) {
    mysqli_query($conn, "UPDATE client_notifications SET is_read=1 WHERE user_id='$user_id'");
    header("Location: client_dashboard.php");
    exit();
}


$unread_notifications = 0;
$notif_rows = [];
$notif_res = mysqli_query($conn, "SELECT * FROM client_notifications WHERE user_id='$user_id' ORDER BY id DESC LIMIT 8");
if ($notif_res) {
    while ($nr = mysqli_fetch_assoc($notif_res)) {
        $notif_rows[] = $nr;
        if ((int)$nr['is_read'] === 0) $unread_notifications++;
    }
}

$appointment_rows = [];
$appt_res = mysqli_query($conn, "SELECT aa.*, p.name AS pet_name, p.breed, p.image
    FROM adoption_appointments aa LEFT JOIN pets p ON aa.pet_id=p.id
    WHERE aa.user_id='$user_id' ORDER BY aa.appointment_date DESC, aa.appointment_time DESC");
if ($appt_res) { while ($ar = mysqli_fetch_assoc($appt_res)) $appointment_rows[] = $ar; }


if (isset($_POST['favorite_action'])) {
    $favorite_pet_id = (int)($_POST['favorite_pet_id'] ?? 0);
    $favorite_action = $_POST['favorite_action'];

    if ($favorite_pet_id > 0 && in_array($favorite_action, ['add', 'remove'], true)) {
        if ($favorite_action === 'add') {
            $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO pet_favorites (user_id, pet_id) VALUES (?, ?)");
            if ($stmt) { mysqli_stmt_bind_param($stmt, "ii", $user_id, $favorite_pet_id); mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt); }
        } else {
            $stmt = mysqli_prepare($conn, "DELETE FROM pet_favorites WHERE user_id = ? AND pet_id = ?");
            if ($stmt) { mysqli_stmt_bind_param($stmt, "ii", $user_id, $favorite_pet_id); mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt); }
        }
    }
    header("Location: " . $_SERVER['PHP_SELF'] . "?#pets"); exit();
}

$favorite_pet_ids = [];
$favorite_res = mysqli_query($conn, "SELECT pet_id FROM pet_favorites WHERE user_id = '$user_id'");
if ($favorite_res) { while ($fav = mysqli_fetch_assoc($favorite_res)) { $favorite_pet_ids[] = (int)$fav['pet_id']; } }
$favorite_count = count($favorite_pet_ids);


if(isset($_POST['submit_community_post'])){
    $content = mysqli_real_escape_string($conn, $_POST['post_content']);
    $location = mysqli_real_escape_string($conn, $_POST['post_location']);
    $imageName = "";
    if(!empty($_FILES["post_image"]["name"])){
        $imageName = time() . "_post_" . basename($_FILES["post_image"]["name"]);
        move_uploaded_file($_FILES["post_image"]["tmp_name"], "uploads/" . $imageName);
    }
    $sql = "INSERT INTO community_posts (user_id, user_display_name, content, location, image) VALUES ('$user_id', '$full_name', '$content', '$location', '$imageName')";
    mysqli_query($conn, $sql);
    $scroll_target = "community_feed";
}


if (isset($_POST['update_profile'])) {
    $scroll_target = 'profile';
    $new_name = trim($_POST['user_name'] ?? '');
    $new_phone = trim($_POST['user_phone'] ?? '');
    $new_address = trim($_POST['user_address'] ?? '');
    $new_bio = trim($_POST['user_bio'] ?? '');
    $new_email = trim($_POST['user_email'] ?? '');
    if ($new_name === '' || !filter_var($new_email, FILTER_VALIDATE_EMAIL) || strlen($new_phone) > 30 || strlen($new_address) > 255 || strlen($new_bio) > 2000) {
        $profile_msg = 'Please check your profile information.';
    } else {
        $new_photo = $profile_photo;
        $upload_ok = true;
        if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['profile_photo']['error'] !== UPLOAD_ERR_OK || $_FILES['profile_photo']['size'] > 3 * 1024 * 1024) {
                $upload_ok = false;
            } else {
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['profile_photo']['tmp_name']);
                $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                if (!isset($types[$mime])) {
                    $upload_ok = false;
                } else {
                    $dir = __DIR__ . '/uploads/profiles/';
                    if (!is_dir($dir) && !mkdir($dir, 0755, true)) $upload_ok = false;
                    if ($upload_ok) {
                        $filename = 'client_' . (int)$user_id . '_' . bin2hex(random_bytes(8)) . '.' . $types[$mime];
                        if (move_uploaded_file($_FILES['profile_photo']['tmp_name'], $dir . $filename)) {
                            $new_photo = 'uploads/profiles/' . $filename;
                        } else $upload_ok = false;
                    }
                }
            }
        }
        if (!$upload_ok) {
            $profile_msg = 'Photo upload failed. Use JPG, PNG or WEBP up to 3 MB.';
        } else {
            try {
                $nameColumn = isset($user_data['name']) ? 'name' : (isset($user_data['username']) ? 'username' : 'full_name');
                $stmt = $conn->prepare("UPDATE users SET `$nameColumn` = ?, email = ?, phone = ?, address = ?, bio = ?, profile_photo = ? WHERE id = ?");
                $stmt->bind_param('ssssssi', $new_name, $new_email, $new_phone, $new_address, $new_bio, $new_photo, $user_id);
                $stmt->execute();
                $stmt->close();
                $full_name = $new_name;
                $contact_info = $new_email;
                $profile_phone = $new_phone;
                $profile_address = $new_address;
                $profile_bio = $new_bio;
                $profile_photo = $new_photo;
                $profile_msg = 'Profile saved successfully!';
            } catch (Throwable $e) {
                error_log('Profile update: ' . $e->getMessage());
                $profile_msg = 'Unable to save profile. Check whether your email is already registered.';
            }
        }
    }
}



$adoptionPolicyVersion = '2026-12-07';
$adoptionPolicyText = 'I agree to provide proper food, clean water, safe shelter, exercise and veterinary care; never abandon, abuse or transfer the pet without notifying the shelter; provide accurate application information; cooperate with shelter screening and follow-up; and contact the shelter if I can no longer care for the pet. An adoption or return request is subject to shelter review. Approval of a return does not mean the animal has been received.';
if (empty($_SESSION['adoption_client_csrf'])) $_SESSION['adoption_client_csrf'] = bin2hex(random_bytes(32));
$conn->query("CREATE TABLE IF NOT EXISTS adoption_policy_acceptances (id INT AUTO_INCREMENT PRIMARY KEY, application_id INT NOT NULL, user_id INT NOT NULL, policy_version VARCHAR(30) NOT NULL, accepted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY unique_policy_application (application_id))");
$conn->query("CREATE TABLE IF NOT EXISTS pet_returns (id INT AUTO_INCREMENT PRIMARY KEY, application_id INT NOT NULL, pet_id INT NOT NULL, user_id INT NOT NULL, reason TEXT NOT NULL, status VARCHAR(40) NOT NULL DEFAULT 'Pending', admin_notes TEXT NULL, requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, reviewed_at DATETIME NULL, received_at DATETIME NULL, INDEX (application_id), INDEX (pet_id))");
$return_message = '';
if (isset($_POST['request_pet_return'])) {
    $scroll_target = 'adoption-history';
    try {
        if (!hash_equals($_SESSION['adoption_client_csrf'], (string)($_POST['adoption_client_csrf'] ?? ''))) throw new RuntimeException('Session expired. Refresh and try again.');
        $applicationId = (int)($_POST['return_application_id'] ?? 0);
        $reason = trim((string)($_POST['return_reason'] ?? ''));
        if ($applicationId < 1 || mb_strlen($reason) < 10 || mb_strlen($reason) > 2000) throw new RuntimeException('Please provide a return reason of 10–2000 characters.');
        $stmt = $conn->prepare("SELECT a.pet_id FROM adoption_applications a JOIN pets p ON p.id=a.pet_id WHERE a.id=? AND a.user_id=? AND a.status IN ('Approved','Adopted') AND p.status='Adopted' LIMIT 1");
        $stmt->bind_param('ii', $applicationId, $user_id); $stmt->execute(); $owned = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$owned) throw new RuntimeException('This adoption is not eligible for a return request.');
        $stmt = $conn->prepare("SELECT id FROM pet_returns WHERE application_id=? AND status IN ('Pending','Approved','Received') LIMIT 1");
        $stmt->bind_param('i', $applicationId); $stmt->execute(); $existing = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if ($existing) throw new RuntimeException('A return request already exists for this adoption.');
        $petId = (int)$owned['pet_id'];
        $stmt = $conn->prepare("INSERT INTO pet_returns (application_id,pet_id,user_id,reason) VALUES (?,?,?,?)");
        $stmt->bind_param('iiis', $applicationId,$petId,$user_id,$reason); $stmt->execute(); $stmt->close();
        $return_message = 'Return request submitted. The shelter must review it before any handover.';
    } catch (Throwable $e) { $return_message = $e instanceof RuntimeException ? $e->getMessage() : 'Could not submit return request.'; error_log('Pet return: '.$e->getMessage()); }
}
$returnStatuses = [];
$stmt = $conn->prepare('SELECT application_id,status FROM pet_returns WHERE user_id=? ORDER BY id DESC');
$stmt->bind_param('i',$user_id); $stmt->execute(); $res=$stmt->get_result();
while ($rr=$res->fetch_assoc()) if (!isset($returnStatuses[(int)$rr['application_id']])) $returnStatuses[(int)$rr['application_id']]=$rr['status'];
$stmt->close();

if (isset($_POST['submit_application'])) {
    $scroll_target = 'profile';
    try {
        if (!hash_equals($_SESSION['adoption_client_csrf'], (string)($_POST['adoption_client_csrf'] ?? ''))) throw new RuntimeException('Session expired. Refresh and try again.');
        if (($_POST['accept_adoption_policy'] ?? '') !== '1') throw new RuntimeException('Please read and accept the adoption policy.');
        $petId = (int)($_POST['pet_id'] ?? 0);
        $living = (string)($_POST['app_home'] ?? ''); $experience = (string)($_POST['app_exp'] ?? '');
        $activity = (string)($_POST['app_act'] ?? 'Moderate'); $children = (string)($_POST['app_kids'] ?? 'No');
        if ($petId < 1 || !in_array($living,['Apartment','House'],true) || !in_array($experience,['Beginner','Experienced'],true) || !in_array($activity,['Low','Moderate','High'],true) || !in_array($children,['Yes','No'],true)) throw new RuntimeException('Please complete the adoption screening questions.');
        $conn->begin_transaction();
        $stmt=$conn->prepare('SELECT status FROM pets WHERE id=? FOR UPDATE'); $stmt->bind_param('i',$petId); $stmt->execute(); $pet=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$pet || strcasecmp($pet['status'],'Available') !== 0) throw new RuntimeException('This pet is no longer available.');
        $stmt=$conn->prepare("SELECT id FROM adoption_applications WHERE user_id=? AND pet_id=? AND status IN ('Pending','Approved','Adopted') LIMIT 1"); $stmt->bind_param('ii',$user_id,$petId); $stmt->execute(); $duplicate=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if ($duplicate) throw new RuntimeException('You already have an active application for this pet.');
        $stmt=$conn->prepare("INSERT INTO adoption_applications (user_id,pet_id,living_space,experience_level,activity_level,with_children,status,application_date) VALUES (?,?,?,?,?,?,'Pending',NOW())");
        $stmt->bind_param('iissss',$user_id,$petId,$living,$experience,$activity,$children); $stmt->execute(); $appId=$conn->insert_id; $stmt->close();
        $stmt=$conn->prepare('INSERT INTO adoption_policy_acceptances (application_id,user_id,policy_version) VALUES (?,?,?)'); $stmt->bind_param('iis',$appId,$user_id,$adoptionPolicyVersion); $stmt->execute(); $stmt->close();
        $conn->commit();
        $app_success='Application submitted! Your policy acceptance was recorded and screening is pending.';
    } catch (Throwable $e) { try { $conn->rollback(); } catch(Throwable $ignored) {} $app_success=$e->getMessage(); error_log('Adoption application: '.$e->getMessage()); }
}

if(isset($_POST['submit_stray'])){
    $address = mysqli_real_escape_string($conn, $_POST['address']);
    $lat = mysqli_real_escape_string($conn, $_POST['lat']);
    $lon = mysqli_real_escape_string($conn, $_POST['lon']);
    $desc = mysqli_real_escape_string($conn, $_POST['description']);
    try {
        $imageName = saveAnimalReportPhoto('stray_photo', '_rescue');
    } catch (RuntimeException $e) {
        $stray_error = $e->getMessage();
    }
    if (empty($stray_error)) {
    $sql = "INSERT INTO rescue_reports (user_id, reporter_name, contact_info, location, latitude, longitude, description, image, status) 
            VALUES ('$user_id', '$full_name', '$contact_info', '$address', '$lat', '$lon', '$desc', '$imageName', 'Action Needed')";
    if (mysqli_query($conn, $sql)) {
        $stray_success = "Stray reported successfully with its photo.";
        $scroll_target = "report_stray";
    } else {
        $stray_error = 'Report could not be saved. Please try again.';
    }
    }
}


$all_pets_for_ai = [];
$ai_sql = "SELECT * FROM pets WHERE status='Available' OR status='available'";
$ai_res = mysqli_query($conn, $ai_sql);
if($ai_res && mysqli_num_rows($ai_res) > 0){
    while($pet = mysqli_fetch_assoc($ai_res)){
        $image = filter_var($pet['image'], FILTER_VALIDATE_URL) ? $pet['image'] : "uploads/".$pet['image'];
        if(empty($pet['image'])) $image = "uploads/default.jpg";
        
        $pet['display_image'] = $image;
        $pet['safe_traits'] = isset($pet['characteristics']) ? $pet['characteristics'] : ($pet['description'] ?? 'No specific traits provided.');
        $pet['safe_gender'] = $pet['gender'] ?? 'Unknown';
        
        $pet['ai_text_document'] = "Breed: " . $pet['breed'] . ". " . 
                                   "Size: " . ($pet['size'] ?? 'Medium') . ". " .
                                   "Temperament: " . ($pet['temperament'] ?? 'Friendly') . ". " .
                                   "Description: " . $pet['safe_traits'];
        $all_pets_for_ai[] = $pet;
    }
}
$pets_json_data = json_encode($all_pets_for_ai);




$sql_pets = "SELECT * FROM pets ORDER BY id DESC";

$check_approval = mysqli_query($conn, "SELECT a.*, p.name as pet_name, p.image, p.breed FROM adoption_applications a JOIN pets p ON a.pet_id = p.id WHERE a.user_id='$user_id' AND (a.status='Approved' OR a.status='Adopted')");
$has_approved_application = ($check_approval && mysqli_num_rows($check_approval) > 0); 
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pet Rescue - Client Dashboard</title>


<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">


<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<link rel="stylesheet" href="https://unpkg.com/leaflet-routing-machine@latest/dist/leaflet-routing-machine.css" />


<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intro.js@7.2.0/minified/introjs.min.css">


<script>
    const storedTheme = localStorage.getItem('theme') || 'light';
    document.documentElement.setAttribute('data-theme', storedTheme);
</script>

<style>

:root {
    --primary: #F59E0B; 
    --primary-hover: #D97706; 
    --primary-light: #FEF3C7;
    --secondary: #3B82F6; 
    --secondary-hover: #2563EB;
    
    --bg-main: #F8FAFC; 
    --bg-surface: #FFFFFF;
    --header-bg: rgba(255, 255, 255, 0.9);
    
    --hero-bg-top: #FFFBEB;
    --hero-bg-bottom: var(--bg-surface);
    
    --text-dark: #0F172A; 
    --text-muted: #64748B; 
    --text-light: #94A3B8; 
    
    --success: #10B981;
    --success-light: #D1FAE5;
    --danger: #EF4444;
    --danger-light: #FEE2E2;
    --warning: #F59E0B;
    
    --badge-success-bg: #D1FAE5;
    --badge-success-text: #065F46;
    --badge-pending-bg: #FEF3C7;
    --badge-pending-text: #92400E;
    --badge-danger-bg: #FEE2E2;
    --badge-danger-text: #991B1B;
    
    --border-color: #E2E8F0;
    
    --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
    --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
    --shadow-lg: 0 10px 25px -3px rgba(0, 0, 0, 0.05), 0 4px 6px -2px rgba(0, 0, 0, 0.025);
    --shadow-hover: 0 20px 25px -5px rgba(0, 0, 0, 0.05), 0 10px 10px -5px rgba(0, 0, 0, 0.02);
    
    --radius-sm: 8px;
    --radius-md: 12px;
    --radius-lg: 20px;
    --radius-full: 9999px;
}

[data-theme="dark"] {
    --bg-main: #0F172A; 
    --bg-surface: #1E293B; 
    --header-bg: rgba(30, 41, 59, 0.9);
    
    --hero-bg-top: #020617;
    --hero-bg-bottom: var(--bg-surface);
    
    --text-dark: #F8FAFC; 
    --text-muted: #94A3B8; 
    --text-light: #64748B; 
    
    --primary-light: #332305;
    --success-light: #064E3B;
    --danger-light: #7F1D1D;
    
    --badge-success-bg: rgba(16, 185, 129, 0.2);
    --badge-success-text: #34D399;
    --badge-pending-bg: rgba(245, 158, 11, 0.2);
    --badge-pending-text: #FBBF24;
    --badge-danger-bg: rgba(239, 68, 68, 0.2);
    --badge-danger-text: #F87171;

    --border-color: #334155; 
    
    --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.3);
    --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.3), 0 2px 4px -1px rgba(0, 0, 0, 0.2);
    --shadow-lg: 0 10px 25px -3px rgba(0, 0, 0, 0.4);
    --shadow-hover: 0 20px 25px -5px rgba(0, 0, 0, 0.5);
}

body { margin: 0; font-family: 'Nunito', sans-serif; background: var(--bg-main); color: var(--text-dark); scroll-behavior: smooth; overflow-x: hidden; -webkit-font-smoothing: antialiased; transition: background 0.3s ease, color 0.3s ease; }
a { text-decoration: none; transition: 0.2s ease; }
section { padding: 90px 0; }
.container { width: 92%; max-width: 1280px; margin: auto; }
.text-center { text-align: center; }
.section-title { font-size: clamp(2rem, 4vw, 2.5rem); font-weight: 800; color: var(--text-dark); margin-bottom: 15px; }
.section-subtitle { color: var(--text-muted); font-size: 1.1rem; max-width: 600px; margin: 0 auto 40px auto; line-height: 1.6; }


.bg-white { background-color: var(--bg-surface); }
.bg-light { background-color: var(--bg-main); }
.badge { display: inline-flex; align-items: center; padding: 4px 10px; border-radius: var(--radius-full); font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
.badge-success { background: var(--badge-success-bg); color: var(--badge-success-text); }
.badge-pending { background: var(--badge-pending-bg); color: var(--badge-pending-text); }
.badge-danger { background: var(--badge-danger-bg); color: var(--badge-danger-text); }


.alert { padding: 16px 20px; border-radius: var(--radius-md); font-weight: 600; margin-bottom: 30px; display: flex; align-items: center; gap: 10px; box-shadow: var(--shadow-sm); }
.alert-success { background-color: var(--badge-success-bg); color: var(--badge-success-text); border: 1px solid var(--success); }


.btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; font-family: inherit; font-weight: 700; border: none; cursor: pointer; transition: all 0.25s ease; padding: 12px 24px; border-radius: var(--radius-full); font-size: 0.95rem; }
.btn-primary { background: var(--primary); color: #fff; box-shadow: 0 4px 10px rgba(245, 158, 11, 0.2); }
.btn-primary:hover { background: var(--primary-hover); transform: translateY(-2px); box-shadow: 0 6px 15px rgba(245, 158, 11, 0.3); }
.btn-secondary { background: var(--secondary); color: #fff; box-shadow: 0 4px 10px rgba(59, 130, 246, 0.2); }
.btn-secondary:hover { background: var(--secondary-hover); transform: translateY(-2px); box-shadow: 0 6px 15px rgba(59, 130, 246, 0.3); }
.btn-outline { background: transparent; border: 2px solid var(--border-color); color: var(--text-dark); }
.btn-outline:hover { border-color: var(--primary); color: var(--primary); background: var(--primary-light); }


input, select, textarea { width: 100%; padding: 14px 18px; margin: 8px 0 20px; border-radius: var(--radius-md); border: 1px solid var(--border-color); font-family: inherit; font-size: 0.95rem; background-color: var(--bg-main); color: var(--text-dark); box-sizing: border-box; transition: all 0.2s ease; outline: none; }
input:focus, select:focus, textarea:focus { border-color: var(--primary); box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.15); background-color: var(--bg-surface); }
label { font-weight: 700; font-size: 0.85rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; }


.topbar { background: #0F172A; color: #F8FAFC; text-align: center; padding: 10px; font-size: 13px; font-weight: 600; letter-spacing: 0.5px; }
.topbar span { color: var(--primary); margin-right: 5px; }

.header { display: flex; justify-content: space-between; align-items: center; padding: 15px 40px; background: var(--header-bg); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); box-shadow: var(--shadow-sm); position: sticky; top: 0; z-index: 1000; border-bottom: 1px solid rgba(0,0,0,0.02); transition: background 0.3s; }
.logo { font-size: 1.4rem; font-weight: 900; color: var(--text-dark); display: flex; align-items: center; gap: 12px; letter-spacing: -0.5px; }
.logo .logo-icon { background: linear-gradient(135deg, var(--primary), var(--primary-hover)); color: white; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; border-radius: var(--radius-md); font-size: 18px; box-shadow: 0 4px 10px rgba(245, 158, 11, 0.3); }

.nav-links { display: flex; align-items: center; gap: 4px; background: var(--bg-main); padding: 4px; border-radius: var(--radius-full); border: 1px solid var(--border-color); }
.nav-link { color: var(--text-muted); font-weight: 600; font-size: 0.9rem; padding: 8px 18px; border-radius: var(--radius-full); transition: 0.3s; cursor: pointer; }
.nav-link:hover { color: var(--primary); background: var(--bg-surface); box-shadow: var(--shadow-sm); }

.nav-utils { display: flex; align-items: center; gap: 15px; }
.icon-btn { position: relative; color: var(--text-muted); font-size: 1.1rem; width: 42px; height: 42px; display: flex; align-items: center; justify-content: center; border-radius: 50%; background: var(--bg-surface); border: 1px solid var(--border-color); transition: 0.3s; cursor: pointer; }
.icon-btn:hover { color: var(--primary); border-color: var(--primary); background: var(--primary-light); transform: translateY(-2px); }
.icon-btn.logout-btn:hover { color: var(--danger); border-color: var(--danger); background: var(--danger-light); }
.nav-badge { position: absolute; background: var(--danger); color: white; font-size: 10px; font-weight: 800; min-width: 18px; height: 18px; border-radius: 50%; display: flex; align-items: center; justify-content: center; border: 2px solid var(--bg-surface); }

.user-profile-btn { position: relative; display: flex; align-items: center; gap: 10px; padding: 4px 16px 4px 4px; background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-full); color: var(--text-dark); font-weight: 700; font-size: 0.9rem; transition: 0.3s; }
.user-profile-btn:hover { background: var(--bg-surface); border-color: var(--primary); box-shadow: var(--shadow-sm); }
.avatar-small { width: 34px; height: 34px; background: var(--primary); color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 0.8rem; }


.mobile-toggle { display: none; background: none; border: none; font-size: 24px; color: var(--text-dark); cursor: pointer; transition: 0.2s; }
.mobile-only-links { display: none; }

@media (max-width: 992px) {
    .nav-links, .nav-utils { display: none; }
    .mobile-toggle { display: block; }
    .header { padding: 15px 20px; }
    
    .nav-links.active {
        display: flex; flex-direction: column; position: absolute; top: 100%; left: 0; 
        width: 100%; background: var(--bg-surface); box-shadow: var(--shadow-lg); 
        padding: 20px 0; border: none; border-radius: 0; z-index: 1000;
        animation: slideDown 0.3s ease;
    }
    .nav-links.active .nav-link { width: 90%; text-align: left; padding: 15px 25px; margin: 2px auto; background: var(--bg-main); border-radius: var(--radius-md); box-shadow: none;}
    .nav-links.active .mobile-only-links { display: flex; flex-direction: column; width: 100%; border-top: 1px solid var(--border-color); margin-top: 15px; padding-top: 15px; }
}
@keyframes slideDown { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }


.hero { background: linear-gradient(to bottom, var(--hero-bg-top), var(--hero-bg-bottom)); text-align: center; padding: 120px 20px; position: relative; overflow: hidden; transition: background 0.3s; }
.hero::before { content: ''; position: absolute; top: -50px; right: -50px; width: 300px; height: 300px; background: rgba(245, 158, 11, 0.2); border-radius: 50%; filter: blur(60px); z-index: 0; }
.hero::after { content: ''; position: absolute; bottom: 0; left: -100px; width: 400px; height: 400px; background: rgba(59, 130, 246, 0.15); border-radius: 50%; filter: blur(80px); z-index: 0; }
.hero .container { position: relative; z-index: 1; }
.hero h1 { font-size: clamp(2.8rem, 6vw, 4rem); font-weight: 900; color: var(--text-dark); margin-bottom: 25px; letter-spacing: -1px; line-height: 1.1; }
.hero h1 span { background: linear-gradient(135deg, var(--primary), #F97316); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
.hero p { max-width: 650px; margin: 0 auto 40px; font-size: 1.15rem; color: var(--text-muted); line-height: 1.7; }
.hero-btn-group { display: flex; justify-content: center; gap: 15px; flex-wrap: wrap; margin-top: 20px; }


.monitor-panel { background: var(--bg-surface); border-radius: var(--radius-lg); padding: clamp(25px, 4vw, 40px); box-shadow: var(--shadow-lg); margin-bottom: 50px; position: relative; overflow: hidden; border: 1px solid var(--border-color); }
.monitor-grid { display: grid; grid-template-columns: 1fr 2fr; gap: 40px; align-items: center; }
.pet-vital-card { background: var(--bg-main); padding: 25px; border-radius: var(--radius-lg); border: 1px solid var(--border-color); display: flex; flex-direction: column; gap: 15px; transition: 0.3s; }
.pet-vital-card:hover { border-color: var(--primary); box-shadow: var(--shadow); }
.vital-row { display: flex; justify-content: space-between; align-items: center; font-weight: 700; font-size: 0.95rem; color: var(--text-dark); }
.pulse-dot { height: 12px; width: 12px; background-color: var(--success); border-radius: 50%; display: inline-block; animation: pulse 2s infinite; margin-right: 8px; box-shadow: 0 0 0 rgba(16, 185, 129, 0.4); }


.feed-container { max-width: 650px; margin: 0 auto; }
.feed-input-card { background: var(--bg-surface); border-radius: var(--radius-lg); padding: 25px; box-shadow: var(--shadow); margin-bottom: 30px; border: 1px solid var(--border-color); }
.feed-input-top { display: flex; align-items: center; gap: 15px; border-bottom: 1px solid var(--border-color); padding-bottom: 20px; }
.user-avatar-circle { width: 45px; height: 45px; border-radius: 50%; background: linear-gradient(135deg, var(--secondary), #6366F1); color: white; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 1.1rem; flex-shrink: 0; box-shadow: var(--shadow-sm); }
.fake-input-bar { background: var(--bg-main); border-radius: var(--radius-full); border: 1px solid var(--border-color); padding: 12px 25px; flex-grow: 1; color: var(--text-dark); font-size: 0.95rem; font-family: inherit; font-weight: 600; outline: none; transition: 0.3s; }
.fake-input-bar:focus { background: var(--bg-surface); border-color: var(--primary); box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.1); }
.feed-action-row { display: flex; justify-content: space-between; padding-top: 15px; }
.action-btn { display: flex; align-items: center; gap: 8px; color: var(--text-muted); font-weight: 700; font-size: 0.9rem; cursor: pointer; padding: 8px 16px; border-radius: var(--radius-md); transition: background 0.2s; }
.action-btn:hover { background: var(--bg-main); color: var(--text-dark); }
.post-card { background: var(--bg-surface); border-radius: var(--radius-lg); box-shadow: var(--shadow); margin-bottom: 25px; padding: 25px; border: 1px solid var(--border-color); transition: 0.3s; }
.post-card:hover { box-shadow: var(--shadow-lg); }
.post-author { font-weight: 800; color: var(--text-dark); margin: 0 0 2px 0; font-size: 1.05rem; }
.post-meta { font-size: 0.8rem; color: var(--text-light); font-weight: 600; }
.img-remove-btn { position: absolute; top: -10px; right: -10px; background: var(--danger); color: white; border: none; border-radius: 50%; width: 28px; height: 28px; font-weight: bold; cursor: pointer; display: flex; align-items: center; justify-content: center; box-shadow: var(--shadow); transition: 0.2s; }
.img-remove-btn:hover { background: #DC2626; transform: scale(1.1); }


.filter-bar { background: var(--bg-surface); padding: 15px 25px; border-radius: var(--radius-full); display: flex; gap: 15px; align-items: center; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 40px; justify-content: center; flex-wrap: wrap; }
.filter-bar input, .filter-bar select { padding: 12px 20px; border: 1px solid transparent; border-radius: var(--radius-full); background: var(--bg-main); font-family: inherit; color: var(--text-dark); font-weight: 600; outline: none; min-width: 180px; margin: 0; box-shadow: inset 0 1px 2px rgba(0,0,0,0.02); }
.filter-bar input:focus, .filter-bar select:focus { border-color: var(--primary); background: var(--bg-surface); }
.reset-link { color: var(--text-muted); font-size: 0.9rem; cursor: pointer; font-weight: 700; transition: 0.2s; margin-left: 10px; }
.reset-link:hover { color: var(--danger); }


.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 30px; }
.pet-card { background: var(--bg-surface); border-radius: var(--radius-lg); overflow: hidden; box-shadow: var(--shadow); display: flex; flex-direction: column; transition: all 0.3s ease; position: relative; border: 1px solid var(--border-color); }
.pet-card:hover { transform: translateY(-8px); box-shadow: var(--shadow-hover); border-color: rgba(245, 158, 11, 0.3); }
.pet-card-img-wrap { position: relative; width: 100%; height: 240px; overflow: hidden; }
.pet-card-img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.5s ease; }
.pet-card:hover .pet-card-img { transform: scale(1.05); }
.pet-card-content { padding: 25px; display: flex; flex-direction: column; flex-grow: 1; }
.pet-card-title { margin: 0 0 15px; font-size: 1.4rem; font-weight: 900; color: var(--text-dark); }
.pet-tags { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; }
.pet-tag { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: var(--bg-main); border-radius: var(--radius-md); font-size: 0.8rem; font-weight: 700; color: var(--text-muted); border: 1px solid var(--border-color); }
.pet-tag i { color: var(--primary); }

.favorite-btn { position: absolute; top: 15px; right: 15px; width: 42px; height: 42px; border-radius: 50%; border: none; background: rgba(255,255,255,0.9); color: #94A3B8; display: flex; align-items: center; justify-content: center; cursor: pointer; z-index: 20; box-shadow: var(--shadow); transition: all 0.25s cubic-bezier(0.175, 0.885, 0.32, 1.275); backdrop-filter: blur(4px); font-size: 1.1rem; }
.favorite-btn:hover { transform: scale(1.1); color: var(--danger); background: white; }
.favorite-btn.active { color: var(--danger); background: var(--danger-light); border: 1px solid #FECACA; }
.favorite-btn.active i { animation: favoritePop 0.4s ease; }


.match-badge { position: absolute; top: 15px; right: 15px; padding: 6px 14px; border-radius: var(--radius-full); font-weight: 800; color: white; font-size: 0.75rem; box-shadow: var(--shadow); z-index: 10; letter-spacing: 0.5px; text-transform: uppercase; }
.match-score { position: absolute; top: 15px; left: 15px; padding: 6px 14px; border-radius: var(--radius-full); background: rgba(255,255,255,0.95); font-weight: 900; color: #0F172A; font-size: 0.85rem; box-shadow: var(--shadow); z-index: 10; backdrop-filter: blur(4px); }


.favorite-remove-btn { width: 100%; border: 1px dashed #FECACA; background: var(--danger-light); color: #B91C1C; padding: 12px; border-radius: var(--radius-md); font-family: inherit; font-weight: 800; cursor: pointer; transition: 0.2s; display: flex; align-items: center; justify-content: center; gap: 8px; margin-top: 15px; }
.favorite-remove-btn:hover { background: #FEE2E2; border-style: solid; }
.favorite-empty { text-align: center; padding: 60px 20px; color: var(--text-muted); background: var(--bg-surface); border-radius: var(--radius-lg); border: 1px dashed var(--border-color); }
.favorite-empty i { font-size: 50px; color: #FDA4AF; margin-bottom: 20px; }


.ai-section { background: linear-gradient(135deg, #0F172A, #1E293B); color: white; position: relative; overflow: hidden; padding: 100px 0; }
.ai-section::before { content:''; position:absolute; width: 500px; height: 500px; background: rgba(59, 130, 246, 0.15); border-radius: 50%; filter: blur(80px); top: -100px; left: -100px; }
.ai-box { background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.1); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); padding: 40px; border-radius: var(--radius-lg); max-width: 900px; margin: 0 auto; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5); }
.ai-box label { color: #E2E8F0; font-size: 0.95rem; letter-spacing: 0; }
.ai-box p { color: #94A3B8; }
.ai-box select, .ai-box input { background: rgba(15, 23, 42, 0.6); border: 1px solid rgba(255,255,255,0.1); color: white; padding: 16px; border-radius: var(--radius-md); font-size: 1rem; box-shadow: inset 0 2px 4px rgba(0,0,0,0.2); }
.ai-box select:focus, .ai-box input:focus { border-color: var(--secondary); box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.3); }


.process-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 30px; margin-top: 50px; }
.process-card { background: var(--bg-surface); padding: 40px 30px; border-radius: var(--radius-lg); text-align: center; box-shadow: var(--shadow); border: 1px solid var(--border-color); transition: 0.3s; }
.process-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-hover); border-color: var(--primary-light); }
.process-icon { font-size: 40px; color: var(--primary); margin-bottom: 20px; background: rgba(245, 158, 11, 0.1); width: 80px; height: 80px; line-height: 80px; border-radius: 50%; display: inline-block; }


.profile-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 450px), 1fr)); gap: 40px; margin-top: 40px; }
.form-container { background: var(--bg-surface); padding: clamp(30px, 4vw, 40px); border-radius: var(--radius-lg); box-shadow: var(--shadow); border: 1px solid var(--border-color); }
.form-container h3 { font-size: 1.4rem; color: var(--text-dark); margin-top: 0; margin-bottom: 25px; padding-bottom: 15px; border-bottom: 2px dashed var(--border-color); display: flex; align-items: center; gap: 10px; }
.form-group { margin-bottom: 20px; }


.history-table { width: 100%; border-collapse: separate; border-spacing: 0; border-radius: var(--radius-md); overflow: hidden; border: 1px solid var(--border-color); }
.history-table th, .history-table td { padding: 16px 20px; text-align: left; font-size: 0.95rem; }
.history-table th { background: var(--bg-main); font-weight: 800; color: var(--text-muted); text-transform: uppercase; font-size: 0.8rem; letter-spacing: 0.5px; border-bottom: 1px solid var(--border-color); }
.history-table td { background: var(--bg-surface); border-bottom: 1px solid var(--border-color); color: var(--text-dark); font-weight: 600; }
.history-table tr:last-child td { border-bottom: none; }


.map-container-stray { background: var(--bg-surface); padding: 30px; border-radius: var(--radius-lg); box-shadow: var(--shadow); border: 1px solid var(--border-color); }
#strayMapLive { height: 500px; width: 100%; border-radius: var(--radius-md); margin-top: 20px; border: 1px solid var(--border-color); z-index: 1; }
#strayMapLive:fullscreen { width: 100vw !important; height: 100vh !important; border-radius: 0 !important; }


.sf-modal-overlay { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(15, 23, 42, 0.8); backdrop-filter: blur(5px); overflow-y: auto; padding: 40px 0; opacity: 0; transition: opacity 0.3s ease; }
.sf-modal-overlay.show { opacity: 1; }
.sf-modal-container { background: var(--bg-surface); width: clamp(300px, 92%, 1000px); margin: auto; border-radius: var(--radius-lg); position: relative; box-shadow: 0 30px 60px rgba(0,0,0,0.5); transform: scale(0.95) translateY(20px); opacity: 0; transition: all 0.3s ease; overflow: hidden; border: 1px solid var(--border-color); }
.sf-modal-overlay.show .sf-modal-container { transform: scale(1) translateY(0); opacity: 1; }
.sf-modal-close { position: absolute; right: 25px; top: 25px; font-size: 24px; color: var(--text-muted); cursor: pointer; z-index: 10; transition: 0.3s; background: var(--bg-main); width: 45px; height: 45px; border-radius: 50%; display: flex; align-items: center; justify-content: center; border: 1px solid var(--border-color); }
.sf-modal-close:hover { color: var(--danger); background: var(--danger-light); border-color: #FECACA; transform: rotate(90deg); }

.sponsor-amt.active { background: var(--primary); color: white; border-color: var(--primary); }


.introjs-tooltip, .petrescue-guided-tooltip {
    font-family: 'Nunito', sans-serif !important;
    background: var(--bg-surface) !important;
    color: var(--text-dark) !important;
    border-radius: var(--radius-md) !important;
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2) !important;
    border: 1px solid var(--border-color) !important;
}
.introjs-tooltip-title {
    font-weight: 900 !important;
    font-size: 1.2rem !important;
    color: var(--text-dark) !important;
}
.introjs-tooltiptext {
    font-size: 0.95rem !important;
    color: var(--text-muted) !important;
    line-height: 1.6 !important;
}
.introjs-button {
    font-family: 'Nunito', sans-serif !important;
    font-weight: 700 !important;
    border-radius: var(--radius-full) !important;
    padding: 8px 16px !important;
    text-shadow: none !important;
    transition: 0.3s !important;
}
.introjs-nextbutton {
    background-color: var(--primary) !important;
    color: white !important;
    border: none !important;
    box-shadow: 0 4px 10px rgba(245, 158, 11, 0.2) !important;
}
.introjs-nextbutton:hover {
    background-color: var(--primary-hover) !important;
}
.introjs-prevbutton, .introjs-skipbutton, .petrescue-skip-tour {
    background-color: var(--bg-main) !important;
    color: var(--text-dark) !important;
    border: 1px solid var(--border-color) !important;
}
.introjs-bullets ul li a.active {
    background: var(--primary) !important;
}
.introjs-arrow.top { border-bottom-color: var(--bg-surface) !important; }
.introjs-arrow.bottom { border-top-color: var(--bg-surface) !important; }
.introjs-arrow.left { border-right-color: var(--bg-surface) !important; }
.introjs-arrow.right { border-left-color: var(--bg-surface) !important; }
.introjs-helperLayer { background-color: rgba(255, 255, 255, 0.1) !important; border-radius: var(--radius-md) !important;}


/* Keep the tutorial close (X) button visible inside its header. */
.introjs-tooltip.petrescue-guided-tooltip .introjs-tooltip-header {
    position: relative !important;
    display: flex !important;
    align-items: center !important;
    min-height: 62px !important;
    padding-right: 60px !important;
    box-sizing: border-box !important;
}
.introjs-tooltip.petrescue-guided-tooltip .introjs-skipbutton {
    position: absolute !important;
    top: 13px !important;
    right: 14px !important;
    left: auto !important;
    width: 34px !important;
    height: 34px !important;
    min-width: 34px !important;
    padding: 0 !important;
    margin: 0 !important;
    display: flex !important;
    justify-content: center !important;
    align-items: center !important;
    font-size: 25px !important;
    font-weight: 700 !important;
    line-height: 1 !important;
    color: var(--text-dark) !important;
    background: var(--bg-main) !important;
    border: 1px solid var(--border-color) !important;
    border-radius: 50% !important;
    z-index: 20 !important;
    text-decoration: none !important;
    box-sizing: border-box !important;
    white-space: nowrap !important;
}
.introjs-tooltip.petrescue-guided-tooltip .introjs-skipbutton:hover {
    background: var(--danger-light) !important;
    color: var(--danger) !important;
}
@media (max-width: 600px) {
    .introjs-tooltip.petrescue-guided-tooltip .introjs-tooltip-header {
        padding-right: 58px !important;
    }
}

/* Floating guided-tour card stays beside the currently highlighted feature. */
.introjs-tooltip.petrescue-guided-tooltip {
    width: min(390px, calc(100vw - 28px)) !important;
    min-width: 0 !important;
    max-width: calc(100vw - 28px) !important;
    max-height: min(530px, calc(100dvh - 32px)) !important;
    overflow-y: auto !important;
    padding: 0 !important;
    border-radius: 20px !important;
    border: 1px solid var(--border-color) !important;
    background: var(--bg-surface) !important;
    box-shadow: 0 20px 55px rgba(2, 6, 23, .30) !important;
}
.petrescue-guided-tooltip .introjs-tooltip-header {
    padding: 20px 48px 10px 21px !important;
    background: linear-gradient(115deg, rgba(245,158,11,.13), transparent 80%);
}
.petrescue-guided-tooltip .introjs-tooltip-title {
    font-size: 1.07rem !important;
    line-height: 1.4 !important;
    margin: 0 !important;
}
.petrescue-guided-tooltip .introjs-tooltiptext {
    padding: 10px 21px 16px !important;
    font-size: .93rem !important;
    line-height: 1.65 !important;
}
.petrescue-guided-tooltip .introjs-progress {
    height: 5px !important;
    margin: 0 21px 12px !important;
    background: var(--border-color) !important;
    border-radius: 20px !important;
    overflow: hidden !important;
}
.petrescue-guided-tooltip .introjs-progressbar { background: linear-gradient(90deg, #f59e0b, #f97316) !important; }
.petrescue-guided-tooltip .introjs-tooltipbuttons {
    display: flex !important;
    align-items: center !important;
    flex-wrap: wrap !important;
    gap: 7px !important;
    padding: 13px 17px 16px !important;
    border-top: 1px solid var(--border-color) !important;
    background: var(--bg-surface) !important;
    text-align: left !important;
}
.petrescue-guided-tooltip .introjs-button {
    float: none !important;
    margin: 0 !important;
    padding: 9px 13px !important;
    font-size: .82rem !important;
    line-height: 1.35 !important;
    box-shadow: none !important;
}
.petrescue-guided-tooltip .introjs-nextbutton { margin-left: auto !important; color: #111827 !important; }
.petrescue-guided-tooltip .petrescue-skip-tour { color: var(--text-muted) !important; }
.petrescue-guided-tooltip .introjs-skipbutton {
    color: var(--text-muted) !important;
    font-weight: 800 !important;
}
.petrescue-guided-tooltip .introjs-tooltip-header .introjs-skipbutton {
    position: absolute !important;
    top: 12px !important;
    right: 12px !important;
    background: var(--bg-main) !important;
    border-radius: 50% !important;
    width: 30px !important;
    height: 30px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    padding: 0 !important;
}
.introjs-helperLayer { border: 2px solid var(--primary) !important; }
@media(max-width: 600px) {
    .introjs-tooltip.petrescue-guided-tooltip { width: min(350px, calc(100vw - 20px)) !important; }
    .petrescue-guided-tooltip .introjs-tooltip-header { padding: 15px 40px 6px 16px !important; }
    .petrescue-guided-tooltip .introjs-tooltiptext { padding: 8px 16px 13px !important; }
    .petrescue-guided-tooltip .introjs-tooltipbuttons { padding: 10px 12px 13px !important; gap: 5px !important; }
    .petrescue-guided-tooltip .introjs-button { padding: 8px 10px !important; }
}


.ai-thinking { margin-top: 25px; padding: 25px; border-radius: var(--radius-lg); background: rgba(15,23,42,0.6); border: 1px solid rgba(96,165,250,0.35); box-shadow: 0 0 30px rgba(99,102,241,0.15) inset; animation: thinkIn .4s ease; }
.ai-thinking.fade-out { opacity: 0; transform: translateY(-6px); transition: .4s ease; }
.ai-thinking-head { display: flex; align-items: center; gap: 18px; margin-bottom: 18px; }
.ai-orb { width: 56px; height: 56px; border-radius: 50%; flex-shrink: 0; display: flex; align-items: center; justify-content: center; font-size: 24px; color: #fff; background: linear-gradient(135deg,#3B82F6,#8B5CF6); animation: orbPulse 1.6s ease-in-out infinite; }
.ai-thinking-title { font-weight: 900; font-size: 1.15rem; color: #E2E8F0; }
.ai-thinking-sub { font-size: .9rem; color: #94A3B8; font-weight: 600; margin-top: 3px; min-height: 1.3em; }
.ai-dots span { animation: dotBlink 1.4s infinite both; }
.ai-dots span:nth-child(2) { animation-delay: .2s; }
.ai-dots span:nth-child(3) { animation-delay: .4s; }
.ai-progress { height: 8px; background: rgba(255,255,255,0.08); border-radius: 99px; overflow: hidden; margin-bottom: 18px; }
#ai-progress-bar { height: 100%; width: 0%; border-radius: 99px; background: linear-gradient(90deg,#3B82F6,#8B5CF6,#EC4899); background-size: 200% 100%; animation: barShift 2s linear infinite; transition: width .4s ease; }
.ai-steps { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; }
.ai-steps li { display: flex; align-items: center; gap: 10px; font-size: .92rem; font-weight: 700; color: #475569; transition: .3s; }
.ai-steps li i { width: 18px; text-align: center; }
.ai-steps li.active { color: #93C5FD; }
.ai-steps li.done { color: #34D399; }
@keyframes orbPulse { 0%,100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(139,92,246,.6); } 50% { transform: scale(1.08); box-shadow: 0 0 0 16px rgba(139,92,246,0); } }
@keyframes dotBlink { 0%,80%,100% { opacity: .2; } 40% { opacity: 1; } }
@keyframes barShift { 0% { background-position: 0% 0; } 100% { background-position: 200% 0; } }
@keyframes thinkIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }

@keyframes pulse { 0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.6); } 70% { box-shadow: 0 0 0 12px rgba(16, 185, 129, 0); } 100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); } }
@keyframes favoritePop { 0% { transform: scale(0.7); } 50% { transform: scale(1.3); } 100% { transform: scale(1); } }

@media (max-width: 768px) { 
    .monitor-grid, .profile-grid { grid-template-columns: 1fr; } 
    .map-container-stray { padding: 20px; }
}

.lost-alert-card{display:grid;grid-template-columns:132px minmax(0,1fr);gap:16px;padding:15px;margin:0 0 16px;border:1px solid var(--border-color);border-radius:20px;background:var(--bg-card,#1e293b);box-shadow:0 8px 24px rgba(0,0,0,.08);transition:transform .2s,box-shadow .2s,border-color .2s;min-width:0}
.lost-alert-card:hover{transform:translateY(-3px);box-shadow:0 16px 35px rgba(0,0,0,.15);border-color:var(--secondary)}
.lost-photo-button{position:relative;width:132px;height:165px;border:0;border-radius:14px;overflow:hidden;background:#29344b;cursor:pointer;padding:0;color:#cbd5e1}
.lost-photo-button img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .25s}
.lost-photo-button:hover img{transform:scale(1.08)}
.lost-photo-button.lost-no-photo{display:flex;align-items:center;justify-content:center;font-size:40px}
.lost-photo-zoom{position:absolute;right:8px;bottom:8px;padding:6px 8px;border-radius:8px;background:rgba(0,0,0,.65);color:white;font-size:12px}
.lost-alert-content{min-width:0;display:flex;flex-direction:column;align-items:flex-start;gap:8px}
.lost-alert-status{display:inline-flex;gap:6px;align-items:center;background:rgba(239,68,68,.14);color:#f87171;padding:5px 10px;border-radius:999px;font-size:11px;font-weight:800;letter-spacing:.07em}
.lost-alert-content h4{margin:0;color:var(--text-dark);font-size:1.2rem;overflow-wrap:anywhere}
.lost-alert-description{margin:0;color:var(--text-muted);font-size:.88rem;line-height:1.5;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;overflow-wrap:anywhere}
.lost-alert-location{display:flex;gap:7px;align-items:flex-start;color:var(--secondary);font-size:.83rem;font-weight:700;overflow-wrap:anywhere}
.lost-alert-actions{display:flex;gap:7px;flex-wrap:wrap;margin-top:auto;width:100%}
.lost-alert-actions button{border-radius:9px;padding:9px 11px;cursor:pointer;font-size:12px;font-weight:700;transition:filter .2s}
.lost-action-primary{border:0;background:var(--secondary);color:white}
.lost-action-secondary{border:1px solid var(--border-color);background:transparent;color:var(--text-dark)}
.lost-alert-actions button:hover{filter:brightness(1.12)}
.lost-modal-overlay{position:fixed;inset:0;z-index:99999;background:rgba(3,9,24,.82);display:none;align-items:center;justify-content:center;padding:18px;backdrop-filter:blur(6px)}
.lost-modal-overlay.open{display:flex}
.lost-modal-panel{position:relative;background:var(--bg-card,#1e293b);color:var(--text-dark);width:min(750px,100%);max-height:90vh;overflow-y:auto;border:1px solid var(--border-color);border-radius:22px;box-shadow:0 24px 70px rgba(0,0,0,.35)}
.lost-modal-image{width:100%;height:min(42vh,340px);object-fit:contain;background:#111827;display:block}
.lost-modal-body{padding:24px}
.lost-modal-body h3{font-size:1.65rem;margin:12px 0;color:var(--text-dark)}
.lost-modal-body p{line-height:1.7;color:var(--text-muted);white-space:pre-wrap;overflow-wrap:anywhere}
.lost-modal-info{display:flex;align-items:flex-start;gap:10px;margin:12px 0;color:var(--secondary);font-weight:700;overflow-wrap:anywhere}
.lost-modal-close{position:absolute;right:14px;top:14px;z-index:2;border:0;background:rgba(0,0,0,.7);color:white;border-radius:50%;height:38px;width:38px;cursor:pointer}
.lost-modal-buttons{display:flex;gap:10px;flex-wrap:wrap;margin-top:22px}
.lost-modal-buttons button{padding:12px 16px;border-radius:11px;cursor:pointer;font-weight:700}
@media(max-width:550px){.lost-alert-card{grid-template-columns:100px minmax(0,1fr);gap:12px;padding:11px}.lost-photo-button{width:100px;height:145px}.lost-alert-content h4{font-size:1.05rem}.lost-alert-actions button{font-size:11px;padding:8px}.lost-modal-body{padding:18px}}

[hidden]{display:none!important}
:root{--dashboard-ease:cubic-bezier(.2,.8,.2,1)}
html{scroll-behavior:smooth;scroll-padding-top:94px}
body{line-height:1.55}
body::selection{background:var(--primary-light);color:var(--text-dark)}
.header{box-shadow:0 8px 35px rgba(15,23,42,.055);gap:14px}
.nav-links{max-width:100%;flex-wrap:wrap;justify-content:center}
.nav-link{padding:9px 12px;font-size:.82rem;white-space:nowrap}
.nav-link.is-current{background:var(--bg-surface);color:var(--primary-hover);box-shadow:var(--shadow-sm)}
.nav-link:focus-visible,.btn:focus-visible,.icon-btn:focus-visible,.dashboard-filter:focus-visible,.dashboard-search:focus-visible{outline:3px solid var(--secondary);outline-offset:3px}
.hero{position:relative;overflow:hidden}
.hero::after{content:'';position:absolute;width:390px;height:390px;right:-145px;top:-155px;background:radial-gradient(circle,rgba(245,158,11,.12),transparent 70%);pointer-events:none}
.hero .container{position:relative;z-index:1}
.hero h1{letter-spacing:-.045em;line-height:1.13}
.hero-btn-group{flex-wrap:wrap}
section{scroll-margin-top:90px}
.section-title{letter-spacing:-.035em}
.section-subtitle{max-width:720px}
.pet-card,.post-card,.monitor-panel,.lost-alert-card{transition:transform .28s var(--dashboard-ease),box-shadow .28s var(--dashboard-ease),border-color .28s ease}
.pet-card:hover,.post-card:hover,.lost-alert-card:hover{transform:translateY(-5px);box-shadow:0 18px 40px rgba(15,23,42,.12)}
.pet-card{overflow:hidden;border:1px solid var(--border-color)}
.pet-card-img{transition:transform .45s var(--dashboard-ease)}
.pet-card:hover .pet-card-img{transform:scale(1.045)}
.pet-card-content{gap:9px}
.pet-card .btn{min-height:44px}
.btn{transition:transform .2s var(--dashboard-ease),background .2s,box-shadow .2s}
.btn:active{transform:scale(.97)}
.dashboard-tools{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:0 0 26px;padding:16px;background:var(--bg-main);border:1px solid var(--border-color);border-radius:20px}
.dashboard-search-wrap{position:relative;flex:1 1 240px}
.dashboard-search-wrap i{position:absolute;left:17px;top:50%;transform:translateY(-50%);color:var(--text-muted);pointer-events:none}
.dashboard-search,.dashboard-filter{margin:0!important;min-height:46px;background:var(--bg-surface)!important;border-radius:12px!important}
.dashboard-search{padding-left:43px!important}
.dashboard-filter{width:auto!important;min-width:155px;flex:0 1 180px}
.dashboard-result-count{font-size:.83rem;color:var(--text-muted);font-weight:800;white-space:nowrap}
.dashboard-empty{grid-column:1/-1;padding:40px 20px;text-align:center;border:1px dashed var(--border-color);border-radius:20px;color:var(--text-muted);background:var(--bg-main)}
.dashboard-quick{display:flex;gap:12px;flex-wrap:wrap;margin:26px auto 0;justify-content:center}
.dashboard-quick a{display:inline-flex;align-items:center;gap:9px;padding:10px 16px;border:1px solid var(--border-color);border-radius:999px;background:var(--bg-surface);color:var(--text-dark);font-weight:800;font-size:.85rem;transition:.2s}
.dashboard-quick a:hover{transform:translateY(-2px);border-color:var(--primary);color:var(--primary-hover)}
.dashboard-toast{position:fixed;bottom:25px;left:50%;transform:translate(-50%,30px);background:var(--text-dark);color:var(--bg-surface);padding:13px 20px;border-radius:14px;z-index:99999;opacity:0;pointer-events:none;transition:.25s;box-shadow:var(--shadow-lg);max-width:90vw;text-align:center;font-weight:700}
.dashboard-toast.show{opacity:1;transform:translate(-50%,0)}
.dashboard-to-top{position:fixed;bottom:22px;right:22px;width:46px;height:46px;border-radius:15px;border:1px solid var(--border-color);background:var(--bg-surface);color:var(--text-dark);box-shadow:var(--shadow-lg);z-index:900;cursor:pointer;opacity:0;visibility:hidden;transform:translateY(15px);transition:.25s}
.dashboard-to-top.show{opacity:1;visibility:visible;transform:translateY(0)}
.dashboard-to-top:hover{background:var(--primary);color:white}
@media(max-width:1100px){.header{padding:12px 18px}.nav-link{padding:8px 9px;font-size:.78rem}}
@media(max-width:760px){section{padding:60px 0}.dashboard-tools{padding:12px}.dashboard-filter{flex:1 1 130px}.dashboard-result-count{width:100%;text-align:right}.dashboard-quick a{flex:1 1 130px;justify-content:center}.dashboard-to-top{right:14px;bottom:14px}.hero-btn-group .btn{flex:1 1 180px}}
@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}*,*::before,*::after{animation-duration:.01ms!important;transition-duration:.01ms!important}}
@media (max-width: 600px) {
    .introjs-tooltip { max-width: calc(100vw - 24px) !important; min-width: 0 !important; }
    .introjs-tooltipbuttons { display: flex; flex-wrap: wrap; gap: 5px; }
}

/* Exact section navigation with the sticky dashboard header. */
html { scroll-behavior: smooth; scroll-padding-top: 94px; }
main section[id], #lost_found, #donations { scroll-margin-top: 94px; }
@media (max-width: 992px) {
    html { scroll-padding-top: 82px; }
    main section[id], #lost_found, #donations { scroll-margin-top: 82px; }
}
/* Keep the community and donation sections visually distinct in either theme. */
#community_feed { background: var(--bg-main); }
#donation-section { margin: 0; border-radius: 0; box-shadow: none; border-left: 0; border-right: 0; border-top: 1px solid var(--border-color); border-bottom: 1px solid var(--border-color); padding: 72px 20px; }
#donation-section > div:nth-of-type(2) { box-shadow: var(--shadow); }


/* Section links follow the physical top-to-bottom order of the dashboard. */
@media (min-width: 993px) {
    .header { gap: 12px; padding-left: 20px; padding-right: 20px; }
    .nav-links { flex: 1 1 auto; min-width: 0; flex-wrap: nowrap; overflow-x: auto; scrollbar-width: thin; justify-content: flex-start; }
    .nav-links > .nav-link { white-space: nowrap; flex-shrink: 0; padding: 8px 12px; font-size: .82rem; }
    .nav-utils { flex-shrink: 0; gap: 8px; }
}
html { scroll-padding-top: 100px; }
#lost_found, #donations { scroll-margin-top: 110px; }

/* Compact navigation: five primary sections and a secondary services menu. */
.compact-nav { gap: 5px; overflow: visible !important; flex-wrap: nowrap !important; justify-content: center; }
.compact-nav > .nav-link, .nav-more-trigger { white-space: nowrap; }
.nav-more { position: relative; flex-shrink: 0; }
.nav-more-trigger { font-family: inherit; border: 0; background: transparent; cursor: pointer; display: flex; align-items: center; gap: 8px; }
.nav-more-trigger i { font-size: .7em; transition: transform .2s ease; }
.nav-more.open .nav-more-trigger i { transform: rotate(180deg); }
.nav-more-menu { display: none; position: absolute; top: calc(100% + 12px); right: 0; min-width: 235px; max-height: min(70vh, 560px); overflow-y: auto; padding: 9px; background: var(--bg-surface); color: var(--text-dark); border: 1px solid var(--border-color); border-radius: 16px; box-shadow: var(--shadow-lg); z-index: 1200; }
.nav-more.open .nav-more-menu { display: flex; flex-direction: column; }
.nav-more-menu a, .nav-more-menu button { box-sizing: border-box; display: flex; width: 100%; gap: 11px; align-items: center; padding: 12px 13px; text-align: left; border: 0; border-radius: 10px; background: transparent; color: var(--text-dark); font: 700 .88rem 'Nunito',sans-serif; cursor: pointer; }
.nav-more-menu a:hover, .nav-more-menu button:hover { background: var(--bg-main); color: var(--primary); }
.nav-more-menu a i, .nav-more-menu button i { width: 20px; text-align: center; color: var(--primary); }
.nav-more-mobile-tools { display: none; }
@media (min-width: 993px) {
  .header { gap: 15px; }
  .compact-nav { flex: 0 1 auto; min-width: 0; }
  .compact-nav > .nav-link { padding: 9px 14px; font-size: .88rem; }
}
@media (max-width: 992px) {
  .compact-nav.active { align-items: stretch; max-height: calc(100dvh - 85px); overflow-y: auto !important; padding: 15px 0; }
  .compact-nav.active > .nav-link { box-sizing: border-box; }
  .compact-nav.active .nav-more { width: 90%; margin: 2px auto; }
  .compact-nav.active .nav-more-trigger { width: 100%; padding: 15px 25px; background: var(--bg-main); border-radius: var(--radius-md); text-align: left; justify-content: space-between; }
  .compact-nav.active .nav-more-menu { position: static; min-width: 0; max-height: none; box-shadow: none; margin-top: 8px; border-radius: 12px; }
  .compact-nav.active .nav-more-mobile-tools { display: block; border-top: 1px solid var(--border-color); margin-top: 6px; padding-top: 6px; }
  .compact-nav.active .nav-more-logout { color: var(--danger); }
}
.shelter-client-hours{display:inline-block;font-weight:800;border-radius:999px;padding:5px 10px}.shelter-client-hours.is-open{background:var(--badge-success-bg);color:var(--badge-success-text)}.shelter-client-hours.is-closed{background:var(--badge-danger-bg);color:var(--badge-danger-text)}.shelter-week-details{margin:8px 0;color:var(--text-muted);font-size:.87rem}.shelter-week-details summary{cursor:pointer;font-weight:800;color:var(--secondary)}.shelter-week-details>div{padding:8px 12px;background:var(--bg-main);border-radius:10px;margin-top:6px}

/* Compact, Facebook-style navbar notification dropdown. */
.notification-menu{position:relative;display:flex;align-items:center}
.notification-trigger{position:relative}
.notification-count{top:-6px;right:-6px;pointer-events:none}
.notification-panel{position:absolute;top:calc(100% + 15px);right:-70px;width:min(390px,calc(100vw - 28px));max-height:min(570px,calc(100dvh - 105px));overflow:hidden;background:var(--bg-surface);border:1px solid var(--border-color);border-radius:20px;box-shadow:0 20px 60px rgba(15,23,42,.20);z-index:1800;color:var(--text-dark)}
.notification-panel[hidden]{display:none!important}
.notification-panel-header{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:20px 18px 14px;border-bottom:1px solid var(--border-color)}
.notification-panel-header h3{margin:0;font-size:1.25rem;font-weight:900}
.notification-panel-header p{margin:3px 0 0;font-size:.78rem;color:var(--text-muted)}
.notification-read-form{margin:0;flex-shrink:0}
.notification-read-form button{border:0;background:var(--bg-main);color:var(--secondary);font:800 .72rem 'Nunito',sans-serif;border-radius:999px;padding:9px 10px;cursor:pointer}
.notification-read-form button:hover{background:var(--primary-light)}
.notification-panel-list{max-height:min(480px,calc(100dvh - 185px));overflow-y:auto;overscroll-behavior:contain}
.notification-entry{display:flex;align-items:flex-start;gap:12px;padding:15px 16px;border-bottom:1px solid var(--border-color)}
.notification-entry:last-child{border-bottom:0}
.notification-entry.unread{background:color-mix(in srgb,var(--primary-light) 35%,var(--bg-surface))}
.notification-entry-icon{flex:0 0 38px;width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;color:var(--primary);background:var(--primary-light)}
.notification-entry-body{min-width:0;flex:1}
.notification-entry-body strong{display:block;font-size:.87rem;line-height:1.35;font-weight:900;overflow-wrap:anywhere}
.notification-entry-body p{margin:4px 0 6px;font-size:.83rem;line-height:1.45;color:var(--text-muted);overflow-wrap:anywhere}
.notification-entry-body time{font-size:.72rem;color:var(--text-light);font-weight:700}
.notification-unread-dot{width:8px;height:8px;flex:0 0 8px;margin-top:12px;background:var(--secondary);border-radius:50%}
.notification-panel-empty{text-align:center;padding:38px 20px;color:var(--text-muted)}
.notification-panel-empty i{display:block;font-size:32px;color:var(--primary);margin-bottom:12px}
.notification-panel-empty strong{display:block;color:var(--text-dark)}
.notification-panel-empty p{margin:6px 0 0;font-size:.85rem}
@media(max-width:992px){.compact-nav.active .nav-more-menu{overflow:visible}.notification-panel{right:0}}
@media(max-width:480px){.notification-panel{position:fixed;top:75px;right:12px;left:12px;width:auto;max-height:calc(100dvh - 90px)}}
.notification-entry-click{display:flex;align-items:flex-start;gap:12px;width:100%;padding:14px 16px;border:0;background:transparent;color:inherit;text-align:left;font:inherit;cursor:pointer;}
.notification-entry-click:hover,.notification-entry-click:focus-visible{background:var(--bg-main);outline:2px solid transparent;}
.notification-entry-click .notification-entry-body{flex:1;min-width:0;}
#adoption-history, tr[id^="application-"]{scroll-margin-top:110px;}
tr[id^="application-"]:target{outline:3px solid var(--primary);background:var(--primary-light);}
.return-request-form{margin-top:8px;min-width:190px;}
.return-request-form textarea{min-width:180px;margin:5px 0;}
</style>
<style>
.shelter-finder-controls{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:12px}.shelter-finder-controls input,.shelter-finder-controls select,.shelter-review-panel select,.shelter-review-panel textarea{padding:13px 15px;border-radius:12px;border:1px solid var(--border-color);background:var(--bg-surface);color:var(--text-dark);font:inherit}.shelter-finder-controls input{flex:2;min-width:200px}.shelter-finder-controls select{flex:1;min-width:175px}.shelter-hint{color:var(--text-muted);font-size:.9rem}.shelter-finder-layout{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(310px,1fr);gap:20px}.shelter-finder-layout #shelterFinderMap{height:550px;border-radius:20px;border:1px solid var(--border-color);z-index:1}.shelter-finder-list{max-height:550px;overflow-y:auto;display:flex;flex-direction:column;gap:12px}.shelter-finder-card,.shelter-review-panel{background:var(--bg-surface);border:1px solid var(--border-color);padding:18px;border-radius:16px;box-shadow:var(--shadow-sm)}.shelter-finder-card h3{margin:0 0 6px;font-size:1.08rem}.shelter-finder-card p{margin:5px 0;color:var(--text-muted);font-size:.88rem}.shelter-card-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}.shelter-card-actions button,.shelter-card-actions a{font:700 .8rem Nunito,sans-serif;padding:9px 12px;border-radius:9px;background:var(--primary-light);color:var(--text-dark);border:0;cursor:pointer}.shelter-client-notice{padding:14px;border-radius:12px;background:var(--primary-light);margin:14px 0}.shelter-review-panel{margin-top:22px}.shelter-review-panel[hidden]{display:none}.shelter-review-panel form{display:grid;gap:12px}.shelter-review-panel label{display:grid;gap:7px;font-weight:700}@media(max-width:850px){.shelter-finder-layout{grid-template-columns:1fr}.shelter-finder-layout #shelterFinderMap{height:370px}.shelter-finder-list{max-height:none}}
</style>
<style>
.shelter-service-tags{margin:12px 0 10px}.shelter-service-tags>strong{display:block;font-size:.82rem;color:var(--text-dark);margin-bottom:8px}.shelter-service-tags>div{display:flex;gap:7px;flex-wrap:wrap}.shelter-service-tag{display:inline-flex;align-items:center;gap:6px;background:var(--primary-light);border:1px solid var(--border-color);color:var(--text-dark);font-size:.76rem;font-weight:800;border-radius:999px;padding:7px 10px;line-height:1.4}.shelter-service-tag i{color:var(--success)}
</style>
<style>

/* Adaptive layout enhancement: viewport, orientation and container-safe sizing */
*, *::before, *::after { box-sizing: border-box; }
html { max-width: 100%; }
body { min-width: 0; max-width: 100%; }
.container { width: min(92%, 1280px); min-width: 0; }
.container > *, .grid > *, .monitor-grid > *, .profile-grid > *,
.responsive-split > *, .shelter-finder-layout > *, .rescue-workspace > * { min-width: 0; }
img, video, canvas, svg { max-width: 100%; }
img, video { height: auto; }
iframe { max-width: 100%; }
pre, code, p, h1, h2, h3, h4, .post-card, .form-container { overflow-wrap: anywhere; }
.grid { grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: clamp(12px, 2.5vw, 30px); }
.responsive-split { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); }
.process-grid { grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); }
.profile-grid { grid-template-columns: repeat(auto-fit, minmax(min(100%, 450px), 1fr)); }
.monitor-grid { grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); }
.btn, .action-btn { max-width: 100%; white-space: normal; text-align: center; }
input, select, textarea { min-width: 0; max-width: 100%; }
input[type="checkbox"], input[type="radio"] { width: auto; }
.filter-bar input, .filter-bar select { min-width: min(180px, 100%); flex: 1 1 180px; }
.history-table { width: 100%; }
.form-container:has(> .history-table), .form-container:has(.history-table) { overflow-x: auto; }
.sf-modal-container { width: min(92%, 1000px); max-width: calc(100vw - 24px); }
.sf-modal-overlay { padding: 16px 0; }
#strayMapLive, #shelterFinderMap { max-width: 100%; }
.shelter-finder-controls input, .shelter-finder-controls select { min-width: min(175px, 100%); }
@media (max-width: 1100px) {
  .header { gap: 10px; }
  .monitor-grid { gap: 22px; }
}
@media (max-width: 992px) {
  .responsive-split, .monitor-grid { grid-template-columns: minmax(0, 1fr); }
  .header { padding: 12px 16px; }
  .nav-links.active { max-height: calc(100dvh - 72px); overflow-y: auto !important; }
}
@media (max-width: 768px) {
  section { padding-block: clamp(36px, 7vw, 60px); }
  .container { width: calc(100% - 28px); }
  .hero { padding: 64px 14px; }
  .hero h1 { font-size: clamp(2rem, 8vw, 3.2rem); }
  .hero p { font-size: 1rem; }
  .hero-btn-group { gap: 10px; }
  .hero-btn-group .btn { flex: 1 1 160px; }
  .grid, .responsive-split, .monitor-grid, .profile-grid { grid-template-columns: minmax(0, 1fr); }
  .form-container, .monitor-panel, .feed-input-card, .post-card, .ai-box, .map-container-stray { padding: clamp(14px, 4vw, 24px); }
  .filter-bar { border-radius: 18px; padding: 14px; }
  .feed-action-row { flex-wrap: wrap; gap: 6px; }
  .action-btn { flex: 1 1 auto; justify-content: center; }
  .sf-modal-container { width: calc(100% - 20px); }
  .sf-modal-close { right: 10px; top: 10px; }
  #strayMapLive { height: min(55dvh, 420px); min-height: 260px; }
  .shelter-finder-layout { grid-template-columns: minmax(0, 1fr); }
  .shelter-finder-layout #shelterFinderMap { height: min(55dvh, 370px); min-height: 250px; }
  .shelter-finder-list { max-height: none; }
  .history-table { min-width: 520px; }
}
@media (max-width: 480px) {
  .container { width: calc(100% - 24px); }
  .header { padding: 10px 12px; }
  .logo { font-size: 1.05rem; gap: 8px; }
  .logo .logo-icon { width: 34px; height: 34px; flex-shrink: 0; }
  .hero { padding: 48px 10px; }
  .hero h1 { font-size: clamp(1.8rem, 9vw, 2.6rem); }
  .section-title { font-size: clamp(1.5rem, 7vw, 2rem); }
  .section-subtitle { font-size: .95rem; }
  .pet-card-img-wrap { height: clamp(180px, 55vw, 260px); }
  .pet-card-content { padding: 18px; }
  .topbar { font-size: 11px; line-height: 1.5; }
  .sf-modal-overlay { padding: 8px 0; }
  .sf-modal-container { width: calc(100% - 12px); }
  .notification-panel { max-width: calc(100vw - 24px); }
}
@media (orientation: landscape) and (max-height: 500px) {
  .hero { padding-block: 32px; }
  .nav-links.active { max-height: calc(100dvh - 58px); }
  .sf-modal-container { max-height: none; }
}
</style>

<style>
/* Compact mobile layout: real device viewport, never a scaled desktop canvas. */
html { width:100%; overflow-x:clip; }
body { width:100%; overflow-x:clip; }
*, *::before, *::after { box-sizing:border-box; }
.container { width:min(100% - 28px,1280px); }
.grid > *, .process-grid > *, .profile-grid > *, .monitor-grid > *,
.responsive-split > *, .shelter-finder-layout > * { min-width:0; }
img, video, iframe { max-width:100%; }
input, textarea, select { max-width:100%; min-width:0; }
@media (min-width: 600px) and (max-width: 992px) {
  .grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
  .process-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
  .monitor-grid { grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px; }
  .responsive-split { grid-template-columns:minmax(0,1.4fr) minmax(0,1fr); gap:16px; }
}
@media (max-width: 599px) {
  section { padding-block:32px; }
  .container { width:calc(100% - 24px); }
  .hero { padding:36px 10px; }
  .hero h1 { font-size:clamp(1.75rem,6.8vw,2.4rem); line-height:1.15; margin-bottom:14px; }
  .hero p { font-size:.95rem; margin-bottom:18px; line-height:1.5; }
  .hero-btn-group { gap:8px; }
  .hero-btn-group .btn { flex:0 1 auto; padding:10px 13px; font-size:.84rem; }
  .section-title { font-size:clamp(1.4rem,5.5vw,1.85rem); }
  .section-subtitle { font-size:.9rem; margin-bottom:22px; }
  .grid { grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; }
  .pet-card-img-wrap { height:clamp(110px,36vw,185px); }
  .pet-card-content { padding:11px; }
  .pet-card-title { font-size:1rem; margin-bottom:8px; }
  .pet-tags { gap:4px; margin-bottom:10px; }
  .pet-tag { font-size:.68rem; padding:4px 6px; }
  .pet-card .btn { padding:9px 7px; font-size:.76rem; }
  .favorite-btn { width:34px; height:34px; top:7px; right:7px; }
  .process-grid { grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; margin-top:22px; }
  .process-card { padding:18px 10px; }
  .process-icon { width:55px; height:55px; line-height:55px; font-size:26px; margin-bottom:10px; }
  .process-card h3 { font-size:.95rem; }
  .process-card p { font-size:.82rem; }
  .profile-grid, .monitor-grid, .responsive-split, .shelter-finder-layout { grid-template-columns:minmax(0,1fr); gap:14px; }
  .form-container, .monitor-panel, .feed-input-card, .post-card, .ai-box, .map-container-stray { padding:14px; }
  .filter-bar { gap:8px; padding:10px; margin-bottom:20px; border-radius:14px; }
  .filter-bar input, .filter-bar select { flex:1 1 130px; min-width:0; width:auto; padding:10px; font-size:.85rem; }
  .header { padding:10px 12px; }
  .topbar { padding:6px 10px; font-size:11px; }
  .feed-action-row { flex-wrap:wrap; gap:5px; }
  .action-btn { padding:8px; font-size:.8rem; }
  .sf-modal-container { width:calc(100% - 16px); }
  .sf-modal-overlay { padding:8px 0; }
  .history-table { min-width:520px; }
  .form-container:has(.history-table) { overflow-x:auto; }
}
@media (max-width: 355px) {
  /* Very narrow phones need one readable card per row. */
  .grid { grid-template-columns:minmax(0,1fr); }
  .pet-card-img-wrap { height:190px; }
  .process-grid { grid-template-columns:minmax(0,1fr); }
}
</style>

<style>
/* Mobile refinement: compact, readable, edge-to-edge social feed. */
@media (max-width: 599px) {
  .container { width: calc(100% - 20px); }
  section { padding-block: 25px; }
  .hero { padding: 27px 8px 30px; }
  .hero h1 { font-size: clamp(1.65rem, 6.3vw, 2.15rem); }
  .hero p { font-size: .91rem; line-height: 1.45; }
  .hero-btn-group .btn { padding: 9px 11px; font-size: .8rem; }
  .dashboard-quick { gap: 8px; }
  .dashboard-quick a { padding: 9px 8px; font-size: .84rem; }
  .section-subtitle { margin-bottom: 15px; }

  /* Community board becomes a full-width social feed, not a squeezed column. */
  #community_feed { padding-top: 24px; }
  #community_feed > .container { width: 100%; max-width: 100%; }
  #community_feed .section-title,
  #community_feed .section-subtitle { padding-inline: 14px; }
  #community_feed .responsive-split {
    display: grid;
    grid-template-columns: minmax(0, 1fr) !important;
    gap: 24px !important;
    width: 100%;
    min-width: 0;
  }
  #community_feed .responsive-split > div { min-width: 0; width: 100%; }
  #community_feed .responsive-split > div > h3 {
    margin: 0 12px 10px !important;
    font-size: 1.15rem;
    gap: 8px !important;
  }
  #community_feed .feed-container { max-width: 100%; }
  #community_feed .feed-input-card,
  #community_feed .post-card {
    width: 100%;
    max-width: 100%;
    margin: 0 0 9px !important;
    padding: 13px 12px !important;
    border-radius: 0;
    box-shadow: none;
    overflow-wrap: anywhere;
  }
  #community_feed .feed-input-top {
    display: flex;
    flex-wrap: nowrap;
    gap: 9px;
    padding-bottom: 12px;
    min-width: 0;
  }
  #community_feed .user-avatar-circle {
    width: 38px;
    height: 38px;
    min-width: 38px;
    font-size: .95rem;
  }
  #community_feed .fake-input-bar {
    flex: 1 1 0;
    width: 0;
    min-width: 0;
    margin: 0;
    padding: 10px 13px;
    font-size: .87rem;
    line-height: 1.25;
  }
  #community_feed .feed-action-row {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 4px;
    padding-top: 9px;
  }
  #community_feed .feed-action-row .action-btn {
    display: flex;
    justify-content: center;
    gap: 5px;
    min-width: 0;
    padding: 9px 3px;
    font-size: clamp(.68rem, 2.7vw, .82rem);
    white-space: nowrap;
    border-radius: 8px;
  }
  #community_feed .feed-action-row .action-btn i { font-size: 1rem; }
  #community_feed .post-card > div:first-child {
    gap: 9px !important;
    margin-bottom: 10px !important;
    min-width: 0;
  }
  #community_feed .post-author { font-size: .95rem; }
  #community_feed .post-meta { font-size: .73rem; }
  #community_feed .post-card > div:nth-child(2) {
    font-size: .94rem !important;
    line-height: 1.45 !important;
    margin-bottom: 10px !important;
    overflow-wrap: anywhere;
  }
  #community_feed .post-card > img {
    display: block;
    max-height: 320px !important;
    object-fit: contain !important;
    border-radius: 8px !important;
    margin-top: 6px;
  }
  #community_feed #attachment-notif,
  #community_feed #location-notif { padding-left: 45px !important; }
  /* Keep the lost-pet report comfortably inset while feed remains edge-to-edge. */
  #community_feed .responsive-split > div:nth-child(2) { padding-inline: 12px; }
  #community_feed .responsive-split > div:nth-child(2) > h3 { margin-inline: 0 !important; }
  #community_feed .responsive-split > div:nth-child(2) .form-container {
    padding: 15px !important;
    margin-top: 12px !important;
  }
}
@media (max-width: 365px) {
  #community_feed .feed-action-row .action-btn { font-size: .65rem; gap: 3px; }
  #community_feed .feed-action-row .action-btn i { font-size: .88rem; }
}
</style>

<style id="mobile-responsive-v4">
/* Mobile v4: real viewport, denser pet gallery, no desktop scaling */
.pet-view-short { display:none; }
@media (max-width: 599px) {
  html, body { max-width:100%; overflow-x:clip; }
  #pets .container { width:calc(100% - 16px); }
  #dashboardPetGrid {
    display:grid !important;
    grid-template-columns:repeat(3,minmax(0,1fr)) !important;
    gap:7px !important;
  }
  #dashboardPetGrid .pet-card { min-width:0; border-radius:10px; }
  #dashboardPetGrid .pet-card-img-wrap { height:auto !important; aspect-ratio:1/1; }
  #dashboardPetGrid .pet-card-img { width:100%;height:100%;object-fit:cover; }
  #dashboardPetGrid .pet-card-content { padding:7px 6px !important; gap:3px; }
  #dashboardPetGrid .pet-card-title { font-size:clamp(.76rem,2.8vw,.92rem); margin:0 0 3px; overflow-wrap:anywhere; }
  #dashboardPetGrid .pet-card-content > div[style*="margin:-5px"] { margin:0 0 4px !important; }
  #dashboardPetGrid .badge { font-size:.56rem; letter-spacing:0; padding:3px 5px; }
  #dashboardPetGrid .pet-tags { margin-bottom:5px; gap:3px; }
  #dashboardPetGrid .pet-tag { padding:2px 4px; font-size:.61rem; line-height:1.15; max-width:100%; overflow-wrap:anywhere; }
  #dashboardPetGrid .pet-tag:nth-child(n+3) { display:none; }
  #dashboardPetGrid .pet-card-content > div[style*="display:flex"] { gap:3px !important; }
  #dashboardPetGrid .pet-card-content .btn { min-width:0; padding:7px 2px !important; font-size:.71rem; border-radius:7px; line-height:1.1; }
  #dashboardPetGrid .pet-card-content .btn-outline { flex:0 0 25px !important; }
  #dashboardPetGrid .favorite-btn { width:25px; height:25px; top:5px; right:5px; font-size:.76rem; }
  #dashboardPetGrid .pet-view-full { display:none; }
  #dashboardPetGrid .pet-view-short { display:inline; }
  #pets .dashboard-tools { gap:7px; }
  #pets .dashboard-tools input, #pets .dashboard-tools select { font-size:.82rem; }
  /* Activity feed: full phone width, Facebook-like compact cards */
  #community_feed .container { width:100% !important; max-width:100% !important; }
  #community_feed #lost_found {
    display:grid !important;
    grid-template-columns:minmax(0,1fr) !important;
    gap:18px !important;
    margin:0 !important;
  }
  #community_feed #lost_found > div { min-width:0; max-width:100%; }
  #community_feed #lost_found > div:first-child > h3 { padding:0 12px; margin:0 0 10px !important; font-size:1.05rem; }
  #community_feed .feed-input-card, #community_feed .post-card {
    margin:0 0 7px !important;
    padding:11px 12px !important;
    border-radius:0 !important;
    box-shadow:none !important;
    width:100% !important;
  }
  #community_feed .feed-input-card { margin-top:0 !important; }
  #community_feed .feed-input-top { padding-bottom:8px; }
  #community_feed .feed-action-row { padding-top:7px; }
  #community_feed .feed-action-row .action-btn { font-size:clamp(.66rem,2.7vw,.78rem); padding:8px 2px; }
  #community_feed .post-card > div:first-child { margin-bottom:8px !important; }
  #community_feed .post-card > div:nth-child(2) { margin-bottom:8px !important; }
  #community_feed #lost_found > div:nth-child(2) { padding:0 10px; }
  #community_feed .section-title { margin-bottom:7px; }
  #community_feed .section-subtitle { margin-bottom:16px; }
}
@media (min-width: 600px) and (max-width: 799px) {
  #dashboardPetGrid { grid-template-columns:repeat(4,minmax(0,1fr)) !important; gap:10px !important; }
  #dashboardPetGrid .pet-card-content { padding:10px; }
}
@media (min-width: 800px) and (max-width: 1100px) {
  #dashboardPetGrid { grid-template-columns:repeat(4,minmax(0,1fr)) !important; }
}
</style>

<style id="mobile-balanced-v5">
/* Balanced mobile layout. This intentionally overrides the old 3-column phone rules. */
@media (max-width: 599px) {
  #dashboardPetGrid {
    grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    gap: 11px !important;
  }
  #dashboardPetGrid .pet-card { border-radius: 13px; }
  #dashboardPetGrid .pet-card-img-wrap { aspect-ratio: 4 / 3; }
  #dashboardPetGrid .pet-card-content { padding: 10px !important; gap: 5px; }
  #dashboardPetGrid .pet-card-title { font-size: clamp(.88rem, 3.4vw, 1.05rem); line-height: 1.2; }
  #dashboardPetGrid .badge { font-size: .65rem; padding: 4px 7px; }
  #dashboardPetGrid .pet-tag { font-size: .7rem; padding: 3px 6px; }
  #dashboardPetGrid .pet-tags { gap: 5px; }
  #dashboardPetGrid .pet-card-content .btn { font-size: .82rem; padding: 9px 5px !important; }
  #dashboardPetGrid .pet-card-content .btn-outline { flex: 0 0 34px !important; }
  #dashboardPetGrid .favorite-btn { width: 32px; height: 32px; font-size: .88rem; }
  #donation-section {
    padding: 22px 14px !important;
    margin: 0 !important;
    border-radius: 0 !important;
  }
  #donation-section > div:first-child { font-size: 25px !important; line-height: 1.1; }
  #donation-section > h2 {
    font-size: clamp(1.2rem, 5vw, 1.5rem) !important;
    line-height: 1.25 !important;
    margin: 8px auto 10px !important;
    max-width: 340px;
  }
  #donation-section > p {
    font-size: .85rem !important;
    line-height: 1.5 !important;
    margin: 0 auto 14px !important;
    max-width: 380px;
  }
  #donation-section > div:nth-of-type(2) {
    display: block !important;
    width: 100%;
    max-width: 390px !important;
    margin: 0 auto;
    padding: 13px 12px !important;
    border-radius: 12px !important;
  }
  #donation-section > div:nth-of-type(2) > h3 {
    font-size: 1rem !important;
    line-height: 1.3 !important;
    margin: 0 0 10px !important;
  }
  #donation-section > div:nth-of-type(2) > img {
    width: min(190px, 70%) !important;
    padding: 5px !important;
    margin-bottom: 8px !important;
  }
  #donation-section > div:nth-of-type(2) > p {
    font-size: .78rem !important;
    line-height: 1.4 !important;
    margin: 8px 0 !important;
  }
  #donation-section #donationQrError { font-size: .82rem !important; }
  #donation-section > p:last-child { font-size: .77rem !important; line-height: 1.4 !important; }
}
@media (min-width: 600px) and (max-width: 899px) {
  #dashboardPetGrid { grid-template-columns: repeat(3, minmax(0,1fr)) !important; }
  #donation-section > h2 { font-size: 1.7rem !important; }
}
@media (min-width: 900px) {
  #dashboardPetGrid { grid-template-columns: repeat(4, minmax(0,1fr)) !important; }
}
</style>

<style id="responsive-history-and-shelter-v5">
.shelter-journey-status {background:var(--bg-main);color:var(--text-dark);border:1px solid var(--border-color);padding:12px;border-radius:12px;font-size:.88rem;line-height:1.5;overflow-wrap:anywhere}
.shelter-journey-status .btn {margin-top:8px;max-width:100%;white-space:normal;text-align:center}
@media(max-width:767px){
 .mobile-history-panel,.mobile-rescue-panel,.mobile-donation-history{overflow:visible!important;min-width:0;padding:14px!important}
 .mobile-history-panel h3,.mobile-rescue-panel h3,.mobile-donation-history h3{font-size:1.12rem;flex-wrap:wrap}
 .mobile-history-panel .history-table,.mobile-rescue-panel .history-table,.mobile-donation-history .history-table{display:block;width:100%;border:0;background:transparent;overflow:visible}
 .mobile-history-panel .history-table thead,.mobile-rescue-panel .history-table thead,.mobile-donation-history .history-table thead{display:none}
 .mobile-history-panel .history-table tbody,.mobile-rescue-panel .history-table tbody,.mobile-donation-history .history-table tbody{display:grid;grid-template-columns:minmax(0,1fr);gap:10px;width:100%}
 .mobile-history-panel .history-table tr,.mobile-rescue-panel .history-table tr,.mobile-donation-history .history-table tr{display:grid;grid-template-columns:minmax(0,1fr);gap:0;padding:8px 12px;border:1px solid var(--border-color);border-radius:12px;background:var(--bg-main);min-width:0}
 .mobile-history-panel .history-table td,.mobile-rescue-panel .history-table td,.mobile-donation-history .history-table td{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;width:100%;max-width:none!important;min-width:0;padding:9px 0!important;border-bottom:1px solid var(--border-color);background:transparent!important;white-space:normal!important;text-overflow:clip!important;overflow:visible!important;overflow-wrap:anywhere;font-size:.86rem!important;text-align:right}
 .mobile-history-panel .history-table td:last-child,.mobile-rescue-panel .history-table td:last-child,.mobile-donation-history .history-table td:last-child{border-bottom:0}
 .mobile-history-panel .history-table td::before,.mobile-rescue-panel .history-table td::before,.mobile-donation-history .history-table td::before{content:attr(data-label);flex:0 0 39%;text-align:left;font-weight:800;color:var(--text-muted);font-size:.76rem;line-height:1.6}
 .mobile-history-panel .history-table td[colspan],.mobile-rescue-panel .history-table td[colspan],.mobile-donation-history .history-table td[colspan]{display:block;text-align:center!important}
 .mobile-history-panel .history-table td[colspan]::before,.mobile-rescue-panel .history-table td[colspan]::before,.mobile-donation-history .history-table td[colspan]::before{display:none}
 .mobile-history-panel .history-table td .badge,.mobile-rescue-panel .history-table td .badge{white-space:normal;text-align:center}
 #report_stray .rescue-workspace{grid-template-columns:minmax(0,1fr)!important}
 #report_stray .rescue-form-card,#report_stray .rescue-assist-card{min-width:0;padding:15px!important;border-radius:14px}
 #report_stray .rescue-assist-card{position:static!important}
 #report_stray #shelterFinderMap{height:340px!important;min-height:260px!important}
 #report_stray .shelter-finder-list{max-height:none!important;overflow:visible!important;grid-template-columns:minmax(0,1fr)!important}
 #report_stray .shelter-finder-card{padding:12px;border-radius:12px}
 #report_stray .shelter-card-actions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px}
 #report_stray .shelter-card-actions a,#report_stray .shelter-card-actions button{min-width:0;padding:9px 6px;text-align:center;white-space:normal}
 .leaflet-routing-container{max-width:min(270px,75vw);max-height:180px;overflow:auto;font-size:.75rem}
}
</style>

<style id="mobile-overflow-repair-v6">
@media (max-width:767px) {
  html, body { width:100%; max-width:100%; overflow-x:clip!important; }
  .container, .form-grid, .form-container, .mobile-history-panel, .mobile-rescue-panel,
  .mobile-donation-history { box-sizing:border-box!important; min-width:0!important; max-width:100%!important; }
  .form-grid { display:grid!important; grid-template-columns:minmax(0,1fr)!important; gap:14px!important; }
  .mobile-history-panel, .mobile-rescue-panel, .mobile-donation-history { width:100%!important; padding:14px 12px!important; overflow:hidden!important; }
  .mobile-history-panel h3, .mobile-rescue-panel h3, .mobile-donation-history h3 {font-size:clamp(1rem,4.5vw,1.22rem)!important;line-height:1.3;}
  .mobile-history-panel table.history-table, .mobile-rescue-panel table.history-table,
  .mobile-donation-history table.history-table { display:block!important; width:100%!important; min-width:0!important; max-width:100%!important; border:0!important; overflow:visible!important; table-layout:fixed!important; }
  .mobile-history-panel .history-table tbody, .mobile-rescue-panel .history-table tbody,
  .mobile-donation-history .history-table tbody {display:grid!important;grid-template-columns:minmax(0,1fr)!important;width:100%!important;min-width:0!important;gap:9px!important;}
  .mobile-history-panel .history-table tr, .mobile-rescue-panel .history-table tr,
  .mobile-donation-history .history-table tr {display:block!important;width:100%!important;max-width:100%!important;min-width:0!important;box-sizing:border-box!important;padding:8px 10px!important;margin:0!important;}
  .mobile-history-panel .history-table td, .mobile-rescue-panel .history-table td,
  .mobile-donation-history .history-table td {display:grid!important;grid-template-columns:minmax(0,38%) minmax(0,1fr)!important;gap:8px!important;align-items:start!important;text-align:left!important;width:100%!important;min-width:0!important;max-width:100%!important;box-sizing:border-box!important;padding:9px 0!important;overflow-wrap:anywhere!important;word-break:break-word!important;white-space:normal!important;overflow:visible!important;line-height:1.4!important;}
  .mobile-history-panel .history-table td::before, .mobile-rescue-panel .history-table td::before,
  .mobile-donation-history .history-table td::before {flex:none!important;width:auto!important;max-width:100%!important;min-width:0!important;overflow-wrap:anywhere!important;line-height:1.4!important;}
  .mobile-history-panel .history-table td > *, .mobile-rescue-panel .history-table td > *,
  .mobile-donation-history .history-table td > * {max-width:100%!important;min-width:0!important;white-space:normal!important;overflow-wrap:anywhere!important;}
  .mobile-history-panel .history-table td[colspan], .mobile-rescue-panel .history-table td[colspan],
  .mobile-donation-history .history-table td[colspan] {display:block!important;max-width:100%!important;text-align:center!important;}
  .mobile-history-panel .history-table td .badge, .mobile-rescue-panel .history-table td .badge,
  .mobile-donation-history .history-table td .badge {display:inline-block;max-width:100%;white-space:normal!important;}
  /* The Leaflet itinerary overlay is not readable on a narrow map: use route line and status below. */
  .leaflet-routing-container {display:none!important;}
  #strayMapLive, #shelterFinderMap {max-width:100%!important;min-width:0!important;overflow:hidden!important;}
  .rescue-assist-card, .rescue-form-card {max-width:100%!important;min-width:0!important;}
  .leaflet-container .leaflet-control-container {font-size:12px;}
}
</style>
<style id="shelter-in-app-navigation-styles">
#shelterJourneyStatus{min-width:0;max-width:100%;overflow-wrap:anywhere}
#shelterJourneyStatus h4{font-size:1.05rem;margin:0 0 8px;color:inherit}
#shelterJourneyStatus h5{font-size:.94rem;margin:16px 0 8px}
#shelterJourneyStatus .journey-route-summary{font-weight:700;color:#60a5fa}
.journey-buttons{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0}
.journey-buttons .btn{font-size:.84rem;padding:9px 12px;white-space:normal}
.journey-steps{margin:8px 0;padding-left:24px;max-height:290px;overflow-y:auto}
.journey-steps li{padding:8px 6px;border-bottom:1px solid rgba(148,163,184,.22);font-size:.87rem;line-height:1.45}
.journey-steps li.journey-current-step{background:rgba(59,130,246,.16);border-left:3px solid #3b82f6}
#shelterFinderMap{height:clamp(300px,58vh,560px);min-width:0;width:100%;overflow:hidden}
#shelterFinderMap .leaflet-routing-container{display:none!important}
@media(max-width:600px){#shelterFinderMap{height:340px}.journey-buttons .btn{flex:1 1 130px}}
</style>
<style id="petrescue-voice-navigation-css">
.journey-next-turn{background:#123259;border:1px solid #3b82f6;border-radius:12px;padding:12px 14px;margin:12px 0;color:#fff;font-size:1rem;font-weight:700;line-height:1.4;overflow-wrap:anywhere}
.journey-corner-preview{width:100%;height:230px;min-height:230px;border-radius:12px;overflow:hidden;border:1px solid rgba(148,163,184,.35);margin:10px 0}
.journey-corner-preview[hidden]{display:none!important}
#journeySteps li{cursor:pointer}
@media(max-width:600px){.journey-corner-preview{height:190px;min-height:190px}.journey-next-turn{font-size:.9rem;padding:10px}}
</style>
<style id="shelter-transport-modes-css">
.journey-mode-selector{min-width:0;border:1px solid rgba(148,163,184,.35);border-radius:12px;padding:12px;margin:12px 0;display:flex;flex-wrap:wrap;gap:8px}
.journey-mode-selector legend{font-weight:700;font-size:.92rem;padding:0 6px}
.journey-mode-btn{background:#172337;color:#e2e8f0;border:1px solid #475569;border-radius:9px;padding:10px 12px;font-size:.87rem;cursor:pointer;min-height:42px}
.journey-mode-btn[aria-pressed="true"]{background:#2563eb;border-color:#93c5fd;color:white;font-weight:700}
.journey-mode-selector .shelter-hint{width:100%;margin:4px 0 0}
@media(max-width:600px){.journey-mode-btn{flex:1 1 calc(50% - 8px);padding:9px 5px;font-size:.8rem}}
</style>

<style id="rescue-shelter-clean-layout-v8">
/* Shelter controls + route instructions in the left panel, map alone on the right. */
#report_stray .rescue-workspace {
  grid-template-columns:minmax(0,1fr) minmax(0,1.08fr);
  max-width:1350px;
  gap:20px;
  align-items:start;
}
#report_stray .rescue-form-card,
#report_stray .rescue-assist-card {min-width:0;padding:clamp(16px,2vw,26px)}
#report_stray .rescue-form-card h3 {margin-bottom:14px}
#report_stray .rescue-assist-card {
  position:sticky;
  top:92px;
  align-self:start;
  gap:12px;
}
#report_stray .shelter-integrated-panel {
  margin-top:24px;
  padding-top:20px;
  border-top:1px solid var(--border-color);
}
#report_stray .shelter-integrated-panel > h3 {margin-bottom:12px;font-size:1.12rem}
#report_stray .shelter-finder-controls {
  display:grid;
  grid-template-columns:minmax(0,1fr) minmax(140px,.8fr);
  gap:8px;
  margin:10px 0;
}
#report_stray .shelter-finder-controls input,
#report_stray .shelter-finder-controls select {width:100%;min-width:0;min-height:43px;font-size:.87rem}
#report_stray #locateShelterBtn {grid-column:1/-1;width:100%;padding:11px}
#report_stray .shelter-journey-status {
  padding:12px;
  border-radius:12px;
  background:var(--bg-main);
  border:1px solid var(--border-color);
  max-width:100%;
  overflow-wrap:anywhere;
}
#report_stray .shelter-journey-status p {margin:5px 0}
#report_stray .shelter-finder-list {max-height:390px;overflow-y:auto;gap:9px}
#report_stray .shelter-finder-card {padding:12px;border-radius:12px}
#report_stray .shelter-finder-card p {margin:3px 0}
#report_stray #shelterFinderMap {
  width:100%;
  height:min(68vh,680px);
  min-height:420px;
  border-radius:14px;
}
#report_stray .rescue-assist-heading h3 {font-size:1.15rem}
#report_stray .rescue-assist-icon {width:40px;height:40px;font-size:18px;border-radius:12px}
#report_stray .rescue-assist-footer {margin-top:0;padding:9px 11px;font-size:.78rem}
#report_stray #rescueRouteStatus:empty {display:none}
#report_stray #shelterJourneyStatus .journey-steps {max-height:220px}
#report_stray #journeyCornerPreview {max-width:100%}
@media(max-width:850px) {
  #report_stray .rescue-workspace {grid-template-columns:minmax(0,1fr);gap:16px}
  #report_stray .rescue-assist-card {position:static}
  #report_stray #shelterFinderMap {height:360px;min-height:300px}
  #report_stray .shelter-finder-controls {grid-template-columns:minmax(0,1fr) minmax(0,1fr)}
}
@media(max-width:450px) {
  #report_stray .rescue-form-card,#report_stray .rescue-assist-card {padding:14px}
  #report_stray .shelter-finder-controls {grid-template-columns:minmax(0,1fr)}
  #report_stray .shelter-finder-controls button {grid-column:1}
  #report_stray #shelterFinderMap {height:320px;min-height:280px}
}
</style>

<style id="shelter-card-polish-v9">
/* Compact verified shelter cards with progressive disclosure. */
#report_stray .shelter-finder-list{max-height:none!important;overflow:visible!important;gap:12px!important;display:flex!important;flex-direction:column!important}
#report_stray .shelter-finder-card{padding:16px!important;border-radius:16px!important;background:var(--bg-surface);border:1px solid var(--border-color);box-shadow:0 5px 18px rgba(0,0,0,.08);min-width:0}
#report_stray .shelter-card-top{display:flex;align-items:center;gap:12px;margin-bottom:12px}
#report_stray .shelter-card-symbol{width:46px;height:46px;flex:0 0 46px;display:grid;place-items:center;background:rgba(245,158,11,.13);border:1px solid rgba(245,158,11,.35);border-radius:13px;color:#f59e0b;font-size:1.35rem}
#report_stray .shelter-card-identity{min-width:0;flex:1}
#report_stray .shelter-verified-label{display:inline-flex;align-items:center;gap:5px;color:#34d399;font-weight:800;font-size:.69rem;letter-spacing:.06em;margin-bottom:3px}
#report_stray .shelter-card-identity h3{font-size:1.08rem!important;line-height:1.28;margin:0!important;overflow-wrap:anywhere}
#report_stray .shelter-card-quick{display:flex;flex-wrap:wrap;gap:6px;margin:9px 0}
#report_stray .shelter-quick-pill{font-size:.73rem;line-height:1.25;padding:5px 8px;border-radius:8px;background:rgba(148,163,184,.12);color:var(--text-dark);font-weight:700}
#report_stray .shelter-open,#report_stray .shelter-ready{background:rgba(16,185,129,.13);color:#34d399}
#report_stray .shelter-closed,#report_stray .shelter-full{background:rgba(239,68,68,.12);color:#fb7185}
#report_stray .shelter-distance{color:#60a5fa}
#report_stray .shelter-card-address{display:flex;align-items:flex-start;gap:7px;font-size:.8rem!important;line-height:1.45;margin:8px 0 12px!important;color:var(--text-muted)}
#report_stray .shelter-card-address i{margin-top:3px;color:var(--primary);flex:0 0 13px}
#report_stray .shelter-card-primary-actions{display:grid;grid-template-columns:1fr 1fr;gap:8px}
#report_stray .shelter-card-primary-actions button{border:1px solid var(--border-color);border-radius:10px;padding:11px 8px;font:800 .81rem Nunito,sans-serif;cursor:pointer;min-width:0}
#report_stray .shelter-navigate-main{background:#f59e0b;color:#111827;border-color:#f59e0b!important}
#report_stray .shelter-detail-toggle{background:var(--bg-main);color:var(--text-dark)}
#report_stray .shelter-detail-chevron{margin-left:3px;font-size:.7rem}
#report_stray .shelter-card-extra[hidden]{display:none!important}
#report_stray .shelter-card-extra{border-top:1px solid var(--border-color);margin-top:14px;padding-top:13px}
#report_stray .shelter-extra-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-bottom:12px}
#report_stray .shelter-extra-grid>div{display:grid;gap:3px;min-width:0;overflow-wrap:anywhere}
#report_stray .shelter-extra-label{font-size:.7rem;text-transform:uppercase;letter-spacing:.04em;color:var(--text-muted);font-weight:800}
#report_stray .shelter-extra-grid strong{font-size:.82rem;line-height:1.35}
#report_stray .shelter-week-details{margin:9px 0;padding:8px 0;border-block:1px solid var(--border-color)}
#report_stray .shelter-week-details summary{font-size:.8rem;font-weight:700;color:#60a5fa;cursor:pointer}
#report_stray .shelter-week-details p{font-size:.77rem;margin:5px 0}
#report_stray .shelter-extra-services{margin:12px 0}
#report_stray .shelter-extra-services .shelter-service-tags{margin-top:7px}
#report_stray .shelter-service-tag{font-size:.71rem;padding:6px 9px;line-height:1.3}
#report_stray .shelter-extra-contact{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0;font-size:.8rem}
#report_stray .shelter-extra-contact .shelter-extra-label{width:100%}
#report_stray .shelter-extra-contact a{color:#60a5fa;overflow-wrap:anywhere}
#report_stray .shelter-card-actions{display:flex;flex-wrap:wrap;gap:7px;margin-top:12px}
#report_stray .shelter-card-actions button{padding:9px 11px;font-size:.76rem;background:var(--bg-main);border:1px solid var(--border-color);color:var(--text-dark)}
#report_stray .shelter-integrated-panel>h3{font-size:1.07rem;margin-bottom:12px}
#report_stray #shelterLocationStatus{font-size:.78rem;margin:8px 0}
@media(max-width:440px){#report_stray .shelter-card-primary-actions{grid-template-columns:1fr 1fr}#report_stray .shelter-card-primary-actions button{font-size:.74rem;padding:10px 4px}#report_stray .shelter-extra-grid{gap:9px}}
</style>
<style id="shelter-auto-focus-map-v10">
.shelter-card-identity[role="button"]{cursor:pointer;border-radius:8px}
.shelter-card-identity[role="button"]:focus-visible{outline:2px solid #f59e0b;outline-offset:4px}
.shelter-card-identity[role="button"]:hover h3{text-decoration:underline;text-decoration-color:#f59e0b}
#shelterFinderMap .leaflet-popup-content-wrapper{border-radius:12px}
</style>

<style id="client-clean-header-navigation">
/* Compact account and lost-pet shortcuts in the dashboard toolbar. */
.header-lost-pets{position:relative;display:inline-flex;align-items:center;justify-content:center;color:var(--danger)!important;text-decoration:none;flex-shrink:0}
.header-lost-pets:hover,.header-lost-pets:focus-visible{background:rgba(239,68,68,.12)}
.header-lost-pets-dot{position:absolute;right:6px;top:5px;width:6px;height:6px;border-radius:50%;background:var(--danger)}
.user-profile-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;white-space:nowrap}
.user-profile-btn>i{font-size:1.45rem;color:var(--primary)}
.community-only-layout{grid-template-columns:minmax(0,1fr)!important;max-width:900px;margin-inline:auto}
.community-only-layout>div{min-width:0}
.lost-pets-dedicated-section{scroll-margin-top:90px}
.lost-section-header{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:20px}
.lost-section-header h2{font-size:clamp(1.4rem,3vw,2rem);color:var(--text-dark);margin:5px 0}
.lost-section-header h2 i{color:var(--danger)}
.lost-section-header p{color:var(--text-muted);margin:0}
.lost-section-eyebrow{font-size:.7rem;font-weight:800;letter-spacing:.09em;color:var(--danger)}
.lost-back-feed{color:var(--secondary);font-size:.85rem;font-weight:700;text-decoration:none}
.lost-alerts-content{max-width:1000px;margin-inline:auto;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;align-items:start}
.lost-alerts-content>.form-container{grid-column:1/-1;max-width:720px;width:100%;margin-inline:auto}
.lost-alerts-content>.alert{grid-column:1/-1}
.lost-alerts-content>.lost-alert-card{margin:0;min-width:0}
@media(max-width:760px){.lost-alerts-content{grid-template-columns:minmax(0,1fr)}.header-lost-pets{min-width:38px}.user-profile-btn{gap:4px}.user-profile-btn>i{font-size:1.25rem}.user-profile-btn span{font-size:.78rem}}
@media(max-width:400px){.user-profile-btn span{display:none}.header-lost-pets{min-width:34px}}
</style>

<style id="adoption-history-card-layout-v8">
#adoption-history {min-width:0;max-width:100%;box-sizing:border-box}
#adoption-history .adoption-history-cards {display:grid;grid-template-columns:minmax(0,1fr);gap:16px;width:100%;min-width:0}
#adoption-history .adoption-history-card {display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.45fr);gap:12px 20px;align-items:start;min-width:0;padding:20px;border:1px solid var(--border-color);border-radius:16px;background:var(--bg-main);box-sizing:border-box;scroll-margin-top:110px}
#adoption-history .adoption-card-pet {grid-column:1;min-width:0;font-size:1.05rem;line-height:1.5;overflow-wrap:anywhere}
#adoption-history .adoption-card-pet strong {font-size:1.12rem}
#adoption-history .adoption-card-meta {grid-column:1;display:flex;align-items:center;flex-wrap:wrap;gap:8px 12px;min-width:0;overflow-wrap:anywhere}
#adoption-history .adoption-card-label {font-size:.75rem;font-weight:800;color:var(--text-muted);text-transform:uppercase;letter-spacing:.035em}
#adoption-history .adoption-card-meta .badge {white-space:normal;max-width:100%;overflow-wrap:normal;word-break:normal;line-height:1.3;text-align:center}
#adoption-history .adoption-card-actions {grid-column:2;grid-row:1 / span 3;min-width:0;display:flex;flex-direction:column;align-items:stretch;gap:12px;border-left:1px solid var(--border-color);padding-left:20px}
#adoption-history .return-request-form {display:flex;flex-direction:column;gap:10px;width:100%;min-width:0;margin:0}
#adoption-history .adoption-return-label {display:block;font-size:.8rem;color:var(--text-muted);font-weight:800;letter-spacing:.03em}
#adoption-history .return-request-form textarea {display:block;box-sizing:border-box;width:100%;max-width:100%;min-width:0;min-height:110px;resize:vertical;margin:0;padding:12px 14px;line-height:1.5;font-size:.92rem}
#adoption-history .adoption-return-submit {width:100%;max-width:100%;box-sizing:border-box;padding:11px 14px;white-space:normal;text-align:center;line-height:1.35}
#adoption-history .adoption-card-actions > a {align-self:flex-start}
#adoption-history .adoption-history-empty {padding:24px;text-align:center;color:var(--text-muted)}
@media(max-width:1050px) {
 #adoption-history .adoption-history-card {grid-template-columns:minmax(0,1fr);gap:12px;padding:16px}
 #adoption-history .adoption-card-pet,#adoption-history .adoption-card-meta,#adoption-history .adoption-card-actions {grid-column:1;grid-row:auto}
 #adoption-history .adoption-card-actions {border-left:0;border-top:1px solid var(--border-color);padding-left:0;padding-top:14px;margin-top:4px}
}
@media(max-width:480px) {
 #adoption-history {padding:16px 12px!important}
 #adoption-history .adoption-history-card {padding:14px 12px;gap:10px}
 #adoption-history .adoption-card-meta {justify-content:space-between}
 #adoption-history .adoption-return-submit {font-size:.86rem}
}
</style>
</head>

<body>

<div class="topbar"><span><i class="fas fa-heart"></i></span> Make a difference today. Help us save abandoned paws and find them a home.</div>
<header class="header" id="navbar">
    
    <a href="client_dashboard.php#home" class="logo">
        <div class="logo-icon"><i class="fas fa-paw"></i></div> PetRescue
    </a>

    
    <button class="mobile-toggle" onclick="toggleMenu()">
        <i class="fas fa-bars"></i>
    </button>

    
    <nav class="nav-links compact-nav" id="navLinks" aria-label="Dashboard sections">
        <a href="client_dashboard.php#home" class="nav-link" onclick="closeDashboardMenu()">Home</a>
        <a href="client_dashboard.php#community_feed" class="nav-link" onclick="closeDashboardMenu()">Community</a>
        <a href="client_dashboard.php#donation-section" class="nav-link" onclick="closeDashboardMenu()">Donate</a>
        <a href="client_dashboard.php#pets" class="nav-link" onclick="closeDashboardMenu()">Adopt</a>
        <a href="client_dashboard.php#ai_match" class="nav-link" onclick="closeDashboardMenu()">AI Match</a>
        <a href="client_dashboard.php#shelter_finder" class="nav-link" onclick="closeDashboardMenu()">Shelters</a>
        
        <div class="nav-more" id="navMore">
            <button type="button" class="nav-link nav-more-trigger" id="navMoreTrigger" aria-haspopup="true" aria-expanded="false" aria-controls="navMoreMenu" onclick="toggleServicesMenu(event)">
                Services <i class="fas fa-chevron-down" aria-hidden="true"></i>
            </button>
            <div class="nav-more-menu" id="navMoreMenu">

                <?php if($has_approved_application): ?><a href="client_dashboard.php#smart_monitor" onclick="closeDashboardMenu()"><i class="fas fa-heart-pulse"></i> My Pets</a><?php endif; ?>
                <button type="button" onclick="closeDashboardMenu();openNotificationPanel()"><i class="fas fa-bell"></i> Alerts</button>
                <a href="client_dashboard.php#appointments" onclick="closeDashboardMenu()"><i class="fas fa-calendar-check"></i> Visits</a>
                <a href="client_dashboard.php#pet_care" onclick="closeDashboardMenu()"><i class="fas fa-hand-holding-heart"></i> Pet Care</a>
                <a href="client_dashboard.php#report_stray" onclick="closeDashboardMenu()"><i class="fas fa-paw"></i> Report Stray</a>
                <a href="client_dashboard.php?view=account#donations" onclick="closeDashboardMenu()"><i class="fas fa-receipt"></i> Donation History</a>
                <div class="nav-more-mobile-tools">
                    <a href="client_dashboard.php?view=account#profile" onclick="closeDashboardMenu()"><i class="fas fa-user"></i> My Profile</a>
                    <button type="button" onclick="startTutorial();closeDashboardMenu()"><i class="fas fa-circle-question"></i> Help / Tour</button>
                    <button type="button" id="theme-toggle-mobile"><i class="fas fa-moon"></i> Toggle Dark Mode</button>
                    <a href="?logout=true" class="nav-more-logout"><i class="fas fa-right-from-bracket"></i> Logout</a>
                </div>
            </div>
        </div>
    </nav>

    
    <div class="nav-utils">
        <button type="button" class="icon-btn" onclick="startTutorial()" title="Replay Dashboard Guide" aria-label="Replay Dashboard Guide"><i class="fas fa-circle-question"></i></button>
        <button id="theme-toggle" class="icon-btn" title="Toggle Dark/Light Mode">
            <i class="fas fa-moon"></i>
        </button>
        
        <div class="notification-menu" id="notificationMenu">
            <button type="button" class="icon-btn notification-trigger" id="notificationTrigger" onclick="toggleNotificationPanel(event)" aria-label="Notifications" title="Notifications" aria-haspopup="true" aria-expanded="false" aria-controls="notificationPanel">
                <i class="fas fa-bell"></i>
                <?php if ($unread_notifications > 0): ?>
                    <span class="nav-badge notification-count"><?php echo $unread_notifications > 9 ? '9+' : $unread_notifications; ?></span>
                <?php endif; ?>
            </button>
            <div class="notification-panel" id="notificationPanel" role="region" aria-label="Recent notifications" hidden>
                <div class="notification-panel-header">
                    <div><h3>Notifications</h3><p>Your latest updates</p></div>
                    <?php if ($unread_notifications > 0): ?>
                    <form method="POST" class="notification-read-form">
                        <button type="submit" name="mark_notifications_read" value="1" title="Mark all as read"><i class="fas fa-check-double"></i> Mark all read</button>
                    </form>
                    <?php endif; ?>
                </div>
                <div class="notification-panel-list">
                    <?php if (count($notif_rows) > 0): ?>
                        <?php foreach ($notif_rows as $notice): ?>
                        <form method="POST" action="client_dashboard.php" class="notification-entry <?php echo ((int)$notice['is_read'] === 0) ? 'unread' : ''; ?>" style="margin:0;padding:0;display:block;">
                            <input type="hidden" name="open_client_notification" value="1">
                            <input type="hidden" name="notification_id" value="<?php echo (int)$notice['id']; ?>">
                            <input type="hidden" name="notification_csrf" value="<?php echo htmlspecialchars($_SESSION['adoption_client_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="submit" class="notification-entry-click" title="Open related update">
                            <div class="notification-entry-icon"><i class="fas fa-<?php echo ($notice['type'] === 'appointment') ? 'calendar-check' : 'bell'; ?>"></i></div>
                            <div class="notification-entry-body">
                                <strong><?php echo htmlspecialchars($notice['title'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <p><?php echo htmlspecialchars($notice['message'], ENT_QUOTES, 'UTF-8'); ?></p>
                                <time><?php echo date('M d, Y · g:i A', strtotime($notice['created_at'])); ?></time>
                            </div>
                            <?php if ((int)$notice['is_read'] === 0): ?><span class="notification-unread-dot" aria-label="Unread"></span><?php endif; ?>
                            </button>
                        </form>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="notification-panel-empty"><i class="far fa-bell"></i><strong>You're all caught up!</strong><p>No notifications yet.</p></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <a href="client_dashboard.php?view=lost#lost_found" class="icon-btn header-lost-pets" title="Lost Pet Alerts" aria-label="Lost Pet Alerts"><i class="fas fa-paw"></i><span class="header-lost-pets-dot" aria-hidden="true"></span></a>

        <a href="client_dashboard.php?view=account#profile" class="user-profile-btn" id="tour-profile-btn" title="My Account, History & Donations">
            <i class="fas fa-user-circle" aria-hidden="true"></i>
            <span>My Account</span>

        </a>
        
        <a href="?logout=true" class="icon-btn logout-btn" title="Logout">
            <i class="fas fa-sign-out-alt"></i>
        </a>
    </div>
</header>

<?php
$dashboard_view = isset($_POST['request_pet_return']) ? 'account' : ($_GET['view'] ?? 'home');
if (!in_array($dashboard_view, ['home', 'account', 'lost'], true)) $dashboard_view = 'home';
?>
<style id="petrescue-dedicated-views">
/* Each URL presents a dedicated page, rather than stacking account and lost alerts in the feed. */
body[data-dashboard-view="home"] #profile,
body[data-dashboard-view="home"] #lost_found { display:none !important; }
body[data-dashboard-view="account"] main > section:not(#profile),
body[data-dashboard-view="lost"] main > section:not(#lost_found) { display:none !important; }
body[data-dashboard-view="account"] main > style,
body[data-dashboard-view="lost"] main > style { display:none; }
body[data-dashboard-view="account"] #profile,
body[data-dashboard-view="lost"] #lost_found { display:block !important; min-height:calc(100vh - 110px); padding-top:34px; }
body[data-dashboard-view="account"] .topbar,
body[data-dashboard-view="lost"] .topbar { display:none; }
.petrescue-page-back {display:inline-flex;align-items:center;gap:8px;margin:0 0 18px;color:var(--secondary);font-weight:700;text-decoration:none}
.petrescue-page-back:hover{text-decoration:underline}
</style>
<script>document.body.dataset.dashboardView = <?php echo json_encode($dashboard_view); ?>;</script>
<main>
    
    <section class="hero" id="home">
        <div class="container">
            <h1>Adopt Your <span>Perfect Friend</span> Today</h1>
            <p>Welcome to Pet Rescue! We are dedicated to rescuing abandoned pets and finding them loving homes. Browse through our current residents and start your adoption journey.</p>
            
            <div class="hero-btn-group">
                <a href="client_dashboard.php#ai_match" class="btn btn-primary"><i class="fas fa-magic"></i> AI Pet Matcher</a>
                <a href="client_dashboard.php#pets" class="btn btn-secondary"><i class="fas fa-search"></i> Browse All Pets</a>
                <a href="client_dashboard.php#favorites" class="btn btn-outline"><i class="fas fa-heart"></i> My Favorites (<?php echo $favorite_count; ?>)</a>
            </div>
            <div class="dashboard-quick" aria-label="Quick dashboard navigation">
                <a href="client_dashboard.php#pets"><i class="fas fa-paw"></i> Find a pet</a>
                <a href="client_dashboard.php#ai_match"><i class="fas fa-brain"></i> AI matching</a>
                <a href="client_dashboard.php#appointments"><i class="fas fa-calendar-check"></i> My visits</a>
                <a href="client_dashboard.php?view=lost#lost_found"><i class="fas fa-search-location"></i> Missing pets</a>
            </div>
        </div>
    </section>

    <section id="community_feed" class="bg-light">
        <div class="container">
            <h2 class="section-title text-center">Community Board</h2>
            <p class="section-subtitle text-center">Share your adoption journey, report missing pets, and connect with other pet lovers.</p>
            
            <div class="grid community-only-layout" style="gap: 20px;">
                
                
                <div>
                    <h3 style="margin-top:0; color:var(--text-dark); display:flex; align-items:center; gap:10px;"><i class="fas fa-comments" style="color:var(--secondary);"></i> Activity Feed</h3>
                    
                    <div class="feed-input-card" style="margin-top: 20px;">
                        <div class="feed-input-top">
                            <div class="user-avatar-circle"><?php echo $initials; ?></div>
                            <form action="" method="POST" enctype="multipart/form-data" style="display:contents;" id="community-post-form">
                                <input type="text" name="post_content" class="fake-input-bar" placeholder="What's on your mind, <?php echo $first_name; ?>?" required>
                                <input type="hidden" name="post_location" id="post_loc_val" value="">
                                <input type="file" name="post_image" id="post_img_val" accept="image/*" style="display:none;" onchange="showImagePreview(this)">
                                <input type="submit" name="submit_community_post" id="hidden_post_btn" style="display:none;">
                            </form>
                        </div>
                        
                        
                        <div id="attachment-notif" style="padding: 20px 0 0 60px; display: none;">
                            <div style="position: relative; display: inline-block;">
                                <img id="image-preview" src="" style="max-width: 250px; max-height: 250px; border-radius: var(--radius-md); box-shadow: var(--shadow-sm); object-fit: cover; border: 1px solid var(--border-color);">
                                <button type="button" onclick="removeAttachment()" class="img-remove-btn" title="Remove Photo"><i class="fas fa-times" style="font-size:12px;"></i></button>
                            </div>
                        </div>
                        
                        <div id="location-notif" style="font-size: 0.85rem; color: var(--secondary); font-weight: 700; padding: 15px 0 0 60px; display: none;">
                            <i class="fas fa-map-marker-alt"></i> Location Tagged: <span id="location-name-text"></span>
                        </div>

                        <div class="feed-action-row">
                            <div class="action-btn" onclick="document.getElementById('post_img_val').click()"><i class="fas fa-image" style="color:var(--success);"></i> Photo/video</div>
                            <div class="action-btn" onclick="getCommunityLocation()"><i class="fas fa-map-marker-alt" style="color:var(--danger);"></i> Location</div>
                            <div class="action-btn" style="color:var(--secondary); background: rgba(59, 130, 246, 0.1);" onclick="document.getElementById('hidden_post_btn').click()"><i class="fas fa-paper-plane"></i> Share Post</div>
                        </div>
                    </div>

                    
                    <?php 
                    $fetch_sql = "SELECT * FROM community_posts ORDER BY id DESC";
                    $fetch_res = mysqli_query($conn, $fetch_sql);
                    if($fetch_res && mysqli_num_rows($fetch_res) > 0){
                        while($post = mysqli_fetch_assoc($fetch_res)){
                            $post_initials = strtoupper(substr($post['user_display_name'], 0, 1));
                            $formatted_date = date("F j, g:i a", strtotime($post['created_at']));
                    ?>
                    <div class="post-card">
                        <div style="display:flex; align-items:center; gap:12px; margin-bottom:20px;">
                            <div class="user-avatar-circle" style="background:var(--text-muted);"><?php echo $post_initials; ?></div>
                            <div>
                                <p class="post-author"><?php echo htmlspecialchars($post['user_display_name']); ?></p>
                                <div class="post-meta"><?php echo $formatted_date; ?></div>
                            </div>
                        </div>
                        <div style="font-size:1rem; color:var(--text-dark); line-height:1.6; margin-bottom:20px;"><?php echo htmlspecialchars($post['content']); ?></div>
                        
                        <?php if(!empty($post['location'])): ?>
                            <div style="color: var(--secondary); font-weight: 700; font-size: 0.85rem; margin-bottom: 15px; display: flex; align-items: center; gap: 6px;"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($post['location']); ?></div>
                        <?php endif; ?>
                        
                        <?php if(!empty($post['image'])): ?>
                            <img src="uploads/<?php echo $post['image']; ?>" style="width:100%; border-radius:var(--radius-md); max-height: 400px; object-fit: cover; border: 1px solid var(--border-color);">
                        <?php endif; ?>
                    </div>
                    <?php } } else { echo "<div class='text-center' style='color:var(--text-muted); font-size:1rem; padding:40px; border:1px dashed var(--border-color); border-radius:var(--radius-lg);'>No posts yet. Start the conversation!</div>"; } ?>
                </div>

                


            </div>
        </div>
    </section>

    
    <section id="lost_found" class="bg-light lost-pets-dedicated-section">
      <div class="container">
        <a href="client_dashboard.php#community_feed" class="petrescue-page-back"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
        <div class="lost-section-header">
          <div><span class="lost-section-eyebrow"><i class="fas fa-shield-alt"></i> COMMUNITY SAFETY</span><h2><i class="fas fa-search-location"></i> Lost Pet Alerts</h2><p>Report a missing pet or help reunite one with its family.</p></div>
          
        </div>
        <div class="lost-alerts-content">
                <div>
                    
                    
                    <?php if($lost_success) echo "<div class='alert alert-success' style='font-size:0.85rem;'><i class='fas fa-check-circle'></i> $lost_success</div>"; ?>
                    <?php if(!empty($lost_error)) echo '<div class="alert alert-danger">' . htmlspecialchars($lost_error, ENT_QUOTES, 'UTF-8') . '</div>'; ?>
                    
                    <div class="form-container" style="padding: 20px; margin-top: 20px; margin-bottom: 30px; border-left: 4px solid var(--danger);">
                        <h4 style="margin: 0 0 15px; font-size: 1.1rem; color: var(--text-dark);">Report a Lost Pet</h4>
                        <form action="" method="POST" enctype="multipart/form-data">
                            <input type="text" name="l_pet_name" placeholder="Pet's Name" required style="padding: 10px; margin-bottom:10px;">
                            <input type="text" id="lost-last-seen" name="l_location" placeholder="Last seen location (choose on Smart Map or type manually)" required style="padding: 10px; margin-bottom:10px;"><input type="hidden" id="lost-lat" name="l_lat"><input type="hidden" id="lost-lon" name="l_lon"><button type="button" class="btn btn-secondary" onclick="openSmartMap('lost')" style="margin-bottom:12px;width:100%"><i class="fas fa-map-pin"></i> Select Last-Seen Location on Map</button>
                            <textarea name="l_description" rows="2" placeholder="Describe the pet (color, collar, etc.)" required style="padding: 10px; margin-bottom:10px;"></textarea>
                            <label style="font-size:0.75rem; display:block; margin-bottom:5px;">Upload Photo</label>
                            <input type="file" name="l_image" accept="image/jpeg,image/png,image/webp" required style="font-size:0.85rem; padding:5px; margin-bottom:15px;">
                            <button type="submit" name="submit_lost_pet" class="btn btn-outline" style="width: 100%; font-size: 0.9rem; padding: 10px; color: var(--danger); border-color: var(--danger);">Alert Community</button>
                        </form>
                    </div>

                    <?php
                    $lost_sql = "SELECT * FROM lost_pets WHERE status='Lost' ORDER BY id DESC LIMIT 5";
                    $lost_res = mysqli_query($conn, $lost_sql);
                    if ($lost_res && mysqli_num_rows($lost_res) > 0) {
                        while ($lpet = mysqli_fetch_assoc($lost_res)) {
                            $stored_image = trim((string)($lpet['image'] ?? ''));
                            $l_img = $stored_image !== '' ? (preg_match('~^(https?://|uploads/)~i', $stored_image) ? $stored_image : 'uploads/' . ltrim($stored_image, '/')) : 'uploads/default_lost.jpg';
                            $pet_payload = [
                                'id' => (int)$lpet['id'],
                                'name' => $lpet['pet_name'] ?? '',
                                'description' => $lpet['description'] ?? '',
                                'location' => $lpet['location'] ?? '',
                                'image' => $l_img,
                                'reported' => !empty($lpet['reported_at']) ? date('M j, Y · g:i A', strtotime($lpet['reported_at'])) : '',
                                'contact' => $lpet['contact_info'] ?? '',
                                'reporter' => $lpet['user_display_name'] ?? ''
                            ];
                            $json_payload = htmlspecialchars(json_encode($pet_payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8');
                    ?>
                    <article class="lost-alert-card">
                        <button type="button" class="lost-photo-button" data-lost-pet="<?php echo $json_payload; ?>" onclick="showLostPet(this)" aria-label="View photo and details of <?php echo htmlspecialchars($lpet['pet_name'] ?? 'lost pet', ENT_QUOTES, 'UTF-8'); ?>">
                            <img src="<?php echo htmlspecialchars($l_img, ENT_QUOTES, 'UTF-8'); ?>" loading="lazy" alt="Missing pet <?php echo htmlspecialchars($lpet['pet_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" onerror="this.onerror=null;this.style.display='none';this.parentElement.classList.add('lost-no-photo');this.parentElement.insertAdjacentHTML('beforeend','<i class=&quot;fas fa-paw&quot;></i>')">
                            <span class="lost-photo-zoom"><i class="fas fa-expand"></i></span>
                        </button>
                        <div class="lost-alert-content">
                            <span class="lost-alert-status"><i class="fas fa-exclamation-circle"></i> MISSING</span>
                            <h4><?php echo htmlspecialchars($lpet['pet_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?></h4>
                            <p class="lost-alert-description"><?php echo htmlspecialchars($lpet['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
                            <div class="lost-alert-location"><i class="fas fa-map-marker-alt"></i><span><?php echo htmlspecialchars($lpet['location'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span></div>
                            <div class="lost-alert-actions">
                                <button type="button" class="lost-action-primary" data-lost-pet="<?php echo $json_payload; ?>" onclick="showLostPet(this)"><i class="fas fa-eye"></i> View Details</button>
                                <button type="button" class="lost-action-secondary" data-lost-pet="<?php echo $json_payload; ?>" onclick="reportLostSighting(this)"><i class="fas fa-map-pin"></i> I Saw This Pet</button>
                            </div>
                        </div>
                    </article>
                    <?php } } else { echo "<div class='text-center' style='padding:20px; font-size:0.9rem; color:var(--text-muted); border:1px dashed var(--border-color); border-radius:var(--radius-md);'>No lost pets reported locally.</div>"; } ?>
                </div>
        </div>
      </div>
    </section>

<section id="donation-section" class="donation-theme-section" style="
    background:var(--bg-surface);
    padding:28px;
    margin:25px 0;
    border-radius:18px;
    box-shadow:var(--shadow-lg);
    border:1px solid var(--border-color);
    color:var(--text-dark);
    text-align:center;
">
    <div style="font-size:40px;">🐾</div>

    <h2 style="color:#ff9f43;margin:10px 0;">
        Support Our Rescue Animals
    </h2>

    <p style="
        max-width:620px;
        margin:0 auto 22px;
        color:var(--text-muted);
        line-height:1.8;
    ">
        Your donation helps provide food, medicine, shelter,
        and veterinary care for rescued dogs and cats.
        Every contribution makes a difference.
    </p>

    <div style="
        display:inline-block;
        max-width:100%;
        background:var(--primary-light);
        border:1px solid var(--border-color);
        border-radius:16px;
        padding:22px;
    ">
        <h3 style="margin:0 0 16px;color:var(--text-dark);">
            Scan to Donate via GCash or Maya
        </h3>

        <img
             src="uploads/Donation_proofs/donation_qr.jpg"
             alt="GCash or Maya Donation QR Code"
             style="width:100%;max-width:280px;height:auto;display:block;margin:15px auto;"
    >
        <p id="donationQrError" style="display:none;color:#c0392b;font-weight:700;">
            QR image could not be loaded from uploads/donation_qr.jpg. Check the exact filename and Railway deployment.
        </p>

        <p style="color:var(--text-muted);font-size:14px;">
            Verify the recipient name before paying.
        </p>
    </div>

   
    <p style="font-size:12px;color:#888;">
        Donations remain pending until reviewed by the admin.
    </p>
</section>
    



    
    <?php if($has_approved_application): ?>
    <section id="smart_monitor" class="bg-white">
        <div class="container">
            <div class="text-center">
                <h2 class="section-title"><i class="fas fa-heartbeat" style="color:var(--success);"></i> Post-Adoption Monitor</h2>
                <p class="section-subtitle">Assuring your pet's safety and well-being. Our automated system syncs with your pet's Smart Collar and analyzes your feed activities to update the shelter automatically.</p>
            </div>
            
            <?php 
            mysqli_data_seek($check_approval, 0);
            while($adopted = mysqli_fetch_assoc($check_approval)): 
                $seed = crc32($adopted['pet_name']);
                $activity_hrs = number_format(($seed % 30) / 10 + 1.5, 1);
                $sleep_hrs = number_format(($seed % 50) / 10 + 10, 1);
                $img = !empty($adopted['image']) ? (filter_var($adopted['image'], FILTER_VALIDATE_URL) ? $adopted['image'] : "uploads/".$adopted['image']) : "uploads/default.jpg";
            ?>
            <div class="monitor-panel">
                <div class="monitor-grid">
                    <div class="text-center">
                        <img src="<?php echo $img; ?>" style="width:160px; height:160px; border-radius:50%; object-fit:cover; border:6px solid var(--success-light); margin-bottom:20px; box-shadow:var(--shadow);">
                        <h3 style="font-size:1.8rem; font-weight:900; margin:0 0 5px; color:var(--text-dark);"><?php echo htmlspecialchars($adopted['pet_name']); ?></h3>
                        <p style="color:var(--text-muted); margin:0 0 20px; font-weight:700;"><?php echo htmlspecialchars($adopted['breed']); ?></p>
                        <div class="badge badge-success" style="padding: 8px 16px; font-size: 0.85rem;">
                            <span class="pulse-dot"></span> IoT Collar Sync Active
                        </div>
                    </div>

                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:25px;">
                        <div class="pet-vital-card">
                            <div style="color:var(--text-muted); font-size:0.85rem; font-weight:800; text-transform:uppercase;"><i class="fas fa-running" style="color:var(--secondary);"></i> Daily Activity</div>
                            <div style="font-size:2rem; font-weight:900; color:var(--text-dark);"><?php echo $activity_hrs; ?> <span style="font-size:1rem; color:var(--text-light);">Hours</span></div>
                            <div class="vital-row">Status: <span class="badge badge-success">Optimal</span></div>
                        </div>
                        <div class="pet-vital-card">
                            <div style="color:var(--text-muted); font-size:0.85rem; font-weight:800; text-transform:uppercase;"><i class="fas fa-moon" style="color:var(--primary);"></i> Rest Pattern</div>
                            <div style="font-size:2rem; font-weight:900; color:var(--text-dark);"><?php echo $sleep_hrs; ?> <span style="font-size:1rem; color:var(--text-light);">Hours</span></div>
                            <div class="vital-row">Status: <span class="badge badge-success">Very Low Stress</span></div>
                        </div>
                        <div class="pet-vital-card" style="grid-column: 1 / -1; flex-direction:row; justify-content:space-between; align-items:center; background:rgba(245, 158, 11, 0.1); border-color:var(--primary);">
                            <div>
                                <div style="color:var(--primary-hover); font-size:1rem; font-weight:900; margin-bottom:5px;"><i class="fas fa-brain"></i> Wellness Assessment</div>
                                <div style="color:var(--text-muted); font-size:0.9rem; font-weight:600;">Analyzed from Feed Posts & Smart Vitals</div>
                            </div>
                            <div class="badge" style="background:var(--primary); color:white; padding:12px 24px; font-size: 0.95rem;">Thriving / Safe</div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
        </div>
    </section>
    <?php endif; ?>


    <section id="pets" class="bg-white">
        <div class="container">
            <h2 class="section-title text-center">Our Pets</h2>
            <p class="section-subtitle text-center">Explore all registered pets and check their current adoption status.</p>

            <?php if($app_success) echo "<div class='alert alert-success'><i class='fas fa-check-circle'></i> $app_success</div>"; ?>

            <div class="dashboard-tools" role="search" aria-label="Find available pets">
                <div class="dashboard-search-wrap"><i class="fas fa-search"></i><input id="dashboardPetSearch" class="dashboard-search" type="search" placeholder="Search by pet name or breed..." aria-label="Search available pets"></div>
                <select id="dashboardPetSpecies" class="dashboard-filter" aria-label="Filter by species"><option value="">All species</option><option value="dog">Dogs</option><option value="cat">Cats</option></select>
                <select id="dashboardPetSize" class="dashboard-filter" aria-label="Filter by size"><option value="">All sizes</option><option value="small">Small</option><option value="medium">Medium</option><option value="large">Large</option></select>
                <span id="dashboardPetCount" class="dashboard-result-count" aria-live="polite"></span>
            </div>
            <div class="grid" id="dashboardPetGrid">
                <?php 
                $result_pets = @mysqli_query($conn, $sql_pets); 
                if($result_pets && mysqli_num_rows($result_pets) > 0) {
                    while($row = mysqli_fetch_assoc($result_pets)){ 
                        $image = filter_var($row['image'], FILTER_VALIDATE_URL) ? $row['image'] : "uploads/".$row['image'];
                        if(empty($row['image'])){ $image = "uploads/default.jpg"; }
                        
                        $safe_name = addslashes(htmlspecialchars($row['name']));
                        $safe_breed = addslashes(htmlspecialchars($row['breed']));
                        $safe_gender = addslashes(htmlspecialchars($row['gender'] ?? 'Unknown'));
                        $safe_size = addslashes(htmlspecialchars($row['size'] ?? 'Medium'));
                        $safe_temp = addslashes(htmlspecialchars($row['temperament'] ?? 'Friendly'));
                        $safe_act = addslashes(htmlspecialchars($row['activity_level'] ?? 'Moderate'));
                        $safe_traits = addslashes(htmlspecialchars($row['characteristics'] ?? ($row['description'] ?? 'No specific traits provided.')));
                ?>
                <div class="pet-card" data-pet-search="<?php echo htmlspecialchars(strtolower(($row['name'] ?? '').' '.($row['breed'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>" data-pet-species="<?php echo htmlspecialchars(strtolower($row['species'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" data-pet-size="<?php echo htmlspecialchars(strtolower($row['size'] ?? 'medium'), ENT_QUOTES, 'UTF-8'); ?>">
                    <form method="POST" action="" class="favorite-form">
                        <input type="hidden" name="favorite_pet_id" value="<?php echo (int)$row['id']; ?>">
                        <input type="hidden" name="favorite_action" value="<?php echo in_array((int)$row['id'], $favorite_pet_ids, true) ? 'remove' : 'add'; ?>">
                        <button type="submit" class="favorite-btn <?php echo in_array((int)$row['id'], $favorite_pet_ids, true) ? 'active' : ''; ?>" title="<?php echo in_array((int)$row['id'], $favorite_pet_ids, true) ? 'Remove from favorites' : 'Add to favorites'; ?>">
                            <i class="<?php echo in_array((int)$row['id'], $favorite_pet_ids, true) ? 'fas' : 'far'; ?> fa-heart"></i>
                        </button>
                    </form>
                    <div class="pet-card-img-wrap">
                        <img src="<?php echo htmlspecialchars($image); ?>" class="pet-card-img" alt="Pet">
                    </div>
                    <div class="pet-card-content">
                        <h3 class="pet-card-title"><?php echo htmlspecialchars($row['name']); ?></h3>
                        <?php
                            $petStatus = trim((string)($row['status'] ?? 'Unknown'));
                            $petAvailable = strcasecmp($petStatus, 'Available') === 0;
                        ?>
                        <div style="margin:-5px 0 14px;"><span class="badge <?php echo $petAvailable ? 'badge-success' : 'badge-pending'; ?>"><?php echo htmlspecialchars($petStatus, ENT_QUOTES, 'UTF-8'); ?></span></div>
                        <div class="pet-tags">
                            <span class="pet-tag"><i class="fas fa-paw"></i> <?php echo htmlspecialchars($row['breed']); ?></span>
                            <span class="pet-tag"><i class="fas fa-birthday-cake"></i> <?php echo htmlspecialchars((string)$row['age'], ENT_QUOTES, 'UTF-8'); ?> <?php echo in_array(strtolower((string)($row['age_unit'] ?? 'Years')), ['month', 'months', 'mos'], true) ? 'mos' : 'yrs'; ?></span>
                            <span class="pet-tag"><i class="fas fa-ruler"></i> <?php echo htmlspecialchars($row['size'] ?? 'Medium'); ?></span>
                            <span class="pet-tag"><i class="fas fa-smile"></i> <?php echo htmlspecialchars($row['temperament'] ?? 'Friendly'); ?></span>
                        </div>
                        <div style="display:flex; gap:10px; margin-top: auto;">
                            <button class="btn btn-primary" style="flex:2;" onclick="openSFModal('<?php echo $row['id']; ?>', '<?php echo $safe_name; ?>', '<?php echo $safe_breed; ?>', '<?php echo $row['age']; ?>', '<?php echo $safe_gender; ?>', '<?php echo $safe_size; ?>', '<?php echo $safe_temp; ?>', '<?php echo $safe_act; ?>', '<?php echo $safe_traits; ?>', '<?php echo $image; ?>')">
                                <span class="pet-view-full">View Full Profile</span><span class="pet-view-short">View</span>
                            </button>
                            <button class="btn btn-outline" style="flex:1; padding:12px 10px;" onclick="openSponsorModal('<?php echo $safe_name; ?>')" title="Sponsor this pet">
                                <i class="fas fa-hand-holding-heart" style="color:var(--danger);"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <?php } } else { echo "<div style='grid-column: 1 / -1; text-align:center; padding: 60px; background:var(--bg-main); border-radius:var(--radius-lg); border:1px dashed var(--border-color);'><p style='font-size: 1.1rem; color: var(--text-muted); font-weight:700;'>No available pets right now. Please check back later.</p></div>"; } ?>
                <div id="dashboardPetEmpty" class="dashboard-empty" hidden><i class="fas fa-search" style="font-size:1.7rem;margin-bottom:10px"></i><p>No pets match these filters. Try a different search.</p><button type="button" class="btn btn-outline" id="dashboardResetFilters">Clear filters</button></div>
            </div>
        </div>
    </section>

    
    <section id="success_stories" class="bg-light">
        <div class="container">
            <h2 class="section-title text-center"><i class="fas fa-award" style="color:var(--primary);"></i> Happy Tails</h2>
            <p class="section-subtitle text-center">Heartwarming success stories from pets that found their forever homes.</p>
            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); margin-top:30px;">
                <div class="post-card text-center" style="padding: 35px 25px;">
                    <img src="https://images.unsplash.com/photo-1543466835-00a7907e9de1?ixlib=rb-4.0.3&auto=format&fit=crop&w=300&q=80" style="width:120px; height:120px; border-radius:50%; object-fit:cover; margin:0 auto 20px; border:4px solid var(--badge-success-bg); box-shadow: var(--shadow);">
                    <h3 style="margin:0 0 10px; color:var(--text-dark);">Max & The Johnsons</h3>
                    <div style="color:var(--primary); margin-bottom:15px;"><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i></div>
                    <p style="color:var(--text-muted); font-size:0.95rem; line-height:1.6; font-style: italic;">"Adopting Max was the best decision we ever made. He brings so much joy and energy to our home!"</p>
                </div>
                <div class="post-card text-center" style="padding: 35px 25px;">
                    <img src="https://images.unsplash.com/photo-1514888286974-6c03e2ca1dba?ixlib=rb-4.0.3&auto=format&fit=crop&w=300&q=80" style="width:120px; height:120px; border-radius:50%; object-fit:cover; margin:0 auto 20px; border:4px solid var(--badge-success-bg); box-shadow: var(--shadow);">
                    <h3 style="margin:0 0 10px; color:var(--text-dark);">Luna's Journey</h3>
                    <div style="color:var(--primary); margin-bottom:15px;"><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i></div>
                    <p style="color:var(--text-muted); font-size:0.95rem; line-height:1.6; font-style: italic;">"Luna was very shy at first, but with a little love and patience, she has blossomed into the sweetest cat."</p>
                </div>
                <div class="post-card text-center" style="padding: 35px 25px;">
                    <img src="https://images.unsplash.com/photo-1552053831-71594a27632d?auto=format&fit=crop&w=300&q=80" onerror="this.onerror=null;this.src='data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%22300%22%20height%3D%22300%22%20viewBox%3D%220%200%20300%20300%22%3E%3Crect%20width%3D%22300%22%20height%3D%22300%22%20fill%3D%22%23dbeafe%22%2F%3E%3Ccircle%20cx%3D%22150%22%20cy%3D%22150%22%20r%3D%22110%22%20fill%3D%22%23fbbf24%22%2F%3E%3Cellipse%20cx%3D%2288%22%20cy%3D%22120%22%20rx%3D%2232%22%20ry%3D%2268%22%20fill%3D%22%2392400e%22%2F%3E%3Cellipse%20cx%3D%22212%22%20cy%3D%22120%22%20rx%3D%2232%22%20ry%3D%2268%22%20fill%3D%22%2392400e%22%2F%3E%3Cellipse%20cx%3D%22150%22%20cy%3D%22170%22%20rx%3D%2262%22%20ry%3D%2253%22%20fill%3D%22%23fef3c7%22%2F%3E%3Ccircle%20cx%3D%22123%22%20cy%3D%22137%22%20r%3D%229%22%20fill%3D%22%231e293b%22%2F%3E%3Ccircle%20cx%3D%22177%22%20cy%3D%22137%22%20r%3D%229%22%20fill%3D%22%231e293b%22%2F%3E%3Cellipse%20cx%3D%22150%22%20cy%3D%22174%22%20rx%3D%2218%22%20ry%3D%2213%22%20fill%3D%22%231e293b%22%2F%3E%3Cpath%20d%3D%22M137%20196%20Q150%20211%20163%20196%22%20stroke%3D%22%231e293b%22%20stroke-width%3D%227%22%20fill%3D%22none%22%20stroke-linecap%3D%22round%22%2F%3E%3C%2Fsvg%3E'" style="width:120px; height:120px; border-radius:50%; object-fit:cover; margin:0 auto 20px; border:4px solid var(--badge-success-bg); box-shadow: var(--shadow);">
                    <h3 style="margin:0 0 10px; color:var(--text-dark);">Buddy's New Start</h3>
                    <div style="color:var(--primary); margin-bottom:15px;"><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i></div>
                    <p style="color:var(--text-muted); font-size:0.95rem; line-height:1.6; font-style: italic;">"Our morning runs are never lonely anymore. Buddy is the perfect companion for our active lifestyle."</p>
                </div>
            </div>
        </div>
    </section>

    
    <section id="favorites" class="bg-white">
        <div class="container">
            <h2 class="section-title text-center">
                <i class="fas fa-heart" style="color:var(--danger);"></i> My Favorite Pets
            </h2>
            <p class="section-subtitle text-center">
                Save pets you're interested in and come back to them anytime.
                <strong><?php echo $favorite_count; ?></strong> saved pet(s).
            </p>

            <div style="margin-top: 35px;">
                <?php
                $favorite_pets = [];
                if ($favorite_count > 0) {
                    $fav_ids_sql = implode(',', array_map('intval', $favorite_pet_ids));
                    $favorite_sql = "SELECT * FROM pets WHERE id IN ($fav_ids_sql) AND (status='Available' OR status='available') ORDER BY FIELD(id, $fav_ids_sql)";
                    $favorite_result = mysqli_query($conn, $favorite_sql);
                    if ($favorite_result) { while ($fav_pet = mysqli_fetch_assoc($favorite_result)) { $favorite_pets[] = $fav_pet; } }
                }
                ?>

                <?php if (count($favorite_pets) > 0): ?>
                    <div class="grid">
                        <?php foreach ($favorite_pets as $fav_pet): ?>
                            <?php
                            $fav_image = !empty($fav_pet['image']) ? (filter_var($fav_pet['image'], FILTER_VALIDATE_URL) ? $fav_pet['image'] : "uploads/".$fav_pet['image']) : "uploads/default.jpg";
                            $fav_name = htmlspecialchars($fav_pet['name'] ?? 'Unnamed Pet');
                            $fav_breed = htmlspecialchars($fav_pet['breed'] ?? 'Unknown');
                            $fav_age = htmlspecialchars($fav_pet['age'] ?? 'Unknown');
                            $fav_gender = htmlspecialchars($fav_pet['gender'] ?? 'Unknown');
                            $fav_size = htmlspecialchars($fav_pet['size'] ?? 'Medium');
                            $fav_temp = htmlspecialchars($fav_pet['temperament'] ?? 'Friendly');
                            $fav_act = htmlspecialchars($fav_pet['activity_level'] ?? 'Moderate');
                            $fav_traits = htmlspecialchars($fav_pet['characteristics'] ?? ($fav_pet['description'] ?? 'No specific traits provided.'));

                            $js_fav_name = addslashes($fav_name);
                            $js_fav_breed = addslashes($fav_breed);
                            $js_fav_gender = addslashes($fav_gender);
                            $js_fav_size = addslashes($fav_size);
                            $js_fav_temp = addslashes($fav_temp);
                            $js_fav_act = addslashes($fav_act);
                            $js_fav_traits = addslashes($fav_traits);
                            ?>
                            <div class="pet-card">
                                <div class="pet-card-img-wrap">
                                    <img src="<?php echo htmlspecialchars($fav_image); ?>" class="pet-card-img" alt="<?php echo $fav_name; ?>">
                                </div>
                                <div class="pet-card-content">
                                    <h3 class="pet-card-title"><?php echo $fav_name; ?></h3>
                                    <div class="pet-tags">
                                        <span class="pet-tag"><i class="fas fa-paw"></i> <?php echo $fav_breed; ?></span>
                                        <span class="pet-tag"><i class="fas fa-birthday-cake"></i> <?php echo $fav_age; ?> yrs</span>
                                        <span class="pet-tag"><i class="fas fa-ruler"></i> <?php echo $fav_size; ?></span>
                                    </div>

                                    <button type="button" class="btn btn-secondary" style="width: 100%;"
                                        onclick="openSFModal(
                                            '<?php echo (int)$fav_pet['id']; ?>',
                                            '<?php echo $js_fav_name; ?>',
                                            '<?php echo $js_fav_breed; ?>',
                                            '<?php echo addslashes($fav_age); ?>',
                                            '<?php echo $js_fav_gender; ?>',
                                            '<?php echo $js_fav_size; ?>',
                                            '<?php echo $js_fav_temp; ?>',
                                            '<?php echo $js_fav_act; ?>',
                                            '<?php echo $js_fav_traits; ?>',
                                            '<?php echo addslashes(htmlspecialchars($fav_image)); ?>'
                                        )">
                                        <i class="fas fa-eye"></i> View Full Profile
                                    </button>

                                    <form method="POST" action="">
                                        <input type="hidden" name="favorite_pet_id" value="<?php echo (int)$fav_pet['id']; ?>">
                                        <input type="hidden" name="favorite_action" value="remove">
                                        <button type="submit" class="favorite-remove-btn">
                                            <i class="fas fa-heart-broken"></i> Remove
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="favorite-empty">
                        <i class="far fa-heart"></i>
                        <h3 style="font-size: 1.5rem; color: var(--text-dark); margin-bottom: 10px;">You don't have any favorite pets yet.</h3>
                        <p style="margin-bottom: 25px;">Click the heart <i class="far fa-heart" style="color:var(--danger);"></i> on any available pet to save it here.</p>
                        <a href="client_dashboard.php#pets" class="btn btn-primary"><i class="fas fa-search"></i> Browse Available Pets</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    


<style>
.rescue-map-dialog[hidden]{display:none!important}.rescue-map-dialog{position:fixed;inset:0;background:rgba(2,6,23,.82);z-index:20000;display:grid;place-items:center;padding:14px;overflow:auto}
.rescue-map-window{background:var(--bg-surface);color:var(--text-dark);border:1px solid var(--border-color);border-radius:22px;width:min(1250px,98vw);max-height:95dvh;overflow:auto;padding:clamp(15px,2vw,25px);box-shadow:0 28px 80px rgba(0,0,0,.35)}
.rescue-map-head{display:flex;justify-content:space-between;align-items:start;gap:16px;margin-bottom:15px}.rescue-map-head h3{margin:0 0 5px}.rescue-map-head p{margin:0;color:var(--text-muted);font-size:.9rem}.rescue-map-close{background:var(--bg-main);border:1px solid var(--border-color);border-radius:12px;padding:7px 14px;font-size:25px;color:var(--text-dark);cursor:pointer}
.rescue-map-actions{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-top:16px}.rescue-map-actions span{color:var(--text-muted);font-size:.9rem}
#rescueMapModalSlot .shelter-finder-layout{grid-template-columns:minmax(0,1.45fr) minmax(260px,.8fr)}#rescueMapModalSlot #shelterFinderMap{height:min(62vh,620px)}#rescueMapModalSlot .shelter-finder-list{max-height:min(62vh,620px)}
#rescueMapModalSlot .leaflet-routing-container{max-height:240px;overflow:auto;max-width:310px;font-size:12px}
@media(max-width:850px){#rescueMapModalSlot .shelter-finder-layout{grid-template-columns:1fr}#rescueMapModalSlot #shelterFinderMap{height:48vh}#rescueMapModalSlot .shelter-finder-list{max-height:200px}}
</style>

    <section id="ai_match" class="ai-section">
        <div class="container" style="position: relative; z-index: 2;">
            <div class="text-center">
                <h2 style="font-size:clamp(2rem, 4vw, 2.8rem); font-weight:900; margin-bottom:15px; background: linear-gradient(135deg, #60A5FA, #A78BFA); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">
                    <i class="fas fa-brain"></i> Neural Pet Matcher
                </h2>
                <p class="section-subtitle" style="color: #94A3B8;">Select your lifestyle preferences below. Our embedded AI dynamically builds a profile and semantically matches you with the absolute best shelter pets for your situation.</p>
            </div>
            
            <div class="ai-box">
                <div id="ai-init-status" class="alert" style="background:rgba(59,130,246,0.1); color:#60A5FA; border:1px solid #2563EB; display:none;">
                    <i class="fas fa-spinner fa-spin"></i> Downloading AI Engine (first time only, please wait...)
                </div>

                <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
                    
                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Species Preference</label>
                        <select id="ai-species">
                            <option value="Any">No Preference (Any)</option>
                            <option value="Dog">Dog</option>
                            <option value="Cat">Cat</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Living Space</label>
                        <select id="ai-living">
                            <option value="House">House (With Yard)</option>
                            <option value="Apartment">Apartment / Condo</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Activity Level</label>
                        <select id="ai-activity">
                            <option value="Calm">Calm & Relaxed</option>
                            <option value="Moderate">Moderate Energy</option>
                            <option value="Active">Highly Active</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Children in Home?</label>
                        <select id="ai-kids">
                            <option value="No">No Children</option>
                            <option value="Yes">Yes, I have children</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Pet Experience</label>
                        <select id="ai-experience">
                            <option value="Beginner">Beginner / First-time Owner</option>
                            <option value="Experienced">Experienced Owner</option>
                        </select>
                    </div>

                    
                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Other Pets in Home?</label>
                        <select id="ai-other-pets">
                            <option value="None">No other pets</option>
                            <option value="Dogs">Yes, I have dogs</option>
                            <option value="Cats">Yes, I have cats</option>
                            <option value="Both">Yes, both</option>
                        </select>
                    </div>
                    
                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Time Away From Home</label>
                        <select id="ai-time-away">
                            <option value="Minimal">0-4 hours (Work from home)</option>
                            <option value="Moderate">4-8 hours (Part-time)</option>
                            <option value="High">8+ hours (Full-time)</option>
                        </select>
                    </div>

                </div>

                <div style="margin-top: 25px;">
                    <label>Additional Specifics (Optional)</label>
                    <input type="text" id="ai-extra-notes" placeholder="E.g., I specifically want a small size pet that doesn't bark much...">
                </div>
                
                <button type="button" id="btn-run-ai" class="btn" style="background: linear-gradient(135deg, #3B82F6, #8B5CF6); color: white; margin-top:20px; width:100%; font-size: 1.1rem; box-shadow: 0 10px 20px rgba(99, 102, 241, 0.3); border: none;">
                    <i class="fas fa-magic"></i> Find My Perfect Match via AI
                </button>

                
                <div id="ai-thinking" class="ai-thinking" style="display:none;">
                    <div class="ai-thinking-head">
                        <div class="ai-orb"><i class="fas fa-brain"></i></div>
                        <div>
                            <div class="ai-thinking-title">Neural Matcher is thinking<span class="ai-dots"><span>.</span><span>.</span><span>.</span></span></div>
                            <div class="ai-thinking-sub" id="ai-thinking-sub">Warming up…</div>
                        </div>
                    </div>
                    <div class="ai-progress"><div id="ai-progress-bar"></div></div>
                    <ul class="ai-steps" id="ai-steps"></ul>
                </div>
            </div>

            
            <div id="ai-results-container" class="grid" style="margin-top: 50px; display: none;"></div>
        </div>
    </section>

    
    <section id="appointments" class="bg-light">
        <div class="container">
            <div class="text-center">
                <h2 class="section-title"><i class="fas fa-calendar-check" style="color:var(--primary);"></i> Shelter Visit</h2>
                <p class="section-subtitle">Request a meet-and-greet, interview, or adoption visit with a pet.</p>
            </div>

            <div class="profile-grid">
                <div class="form-container">
                    <h3><i class="fas fa-calendar-plus" style="color:var(--primary);"></i> Request a Visit</h3>
                    <form method="POST">
                        <div class="form-group">
                            <label>Pet</label>
                            <select name="appointment_pet_id" required>
                                <option value="">Select a pet</option>
                                <?php
                                $appt_pets = mysqli_query($conn, "SELECT id,name,breed FROM pets WHERE status='Available' OR status='available' ORDER BY name");
                                if($appt_pets){
                                    while($ap = mysqli_fetch_assoc($appt_pets)){
                                        echo '<option value="'.(int)$ap['id'].'">'.htmlspecialchars($ap['name'].' - '.$ap['breed']).'</option>';
                                    }
                                }
                                ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Purpose</label>
                            <select name="appointment_purpose" required>
                                <option>Meet & Greet</option>
                                <option>Adoption Interview</option>
                                <option>Home Visit Discussion</option>
                                <option>Follow-up Visit</option>
                            </select>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                            <div class="form-group">
                                <label>Preferred Date</label>
                                <input type="date" name="appointment_date" min="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Preferred Time</label>
                                <input type="time" name="appointment_time" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Notes</label>
                            <textarea name="appointment_notes" rows="3" placeholder="Add questions or special requests..."></textarea>
                        </div>

                        <button type="submit" name="schedule_appointment" class="btn btn-primary" style="width:100%;">
                            <i class="fas fa-paper-plane"></i> Send Appointment Request
                        </button>
                    </form>
                </div>

                <div class="form-container" style="overflow-x:auto;">
                    <h3><i class="fas fa-history" style="color:var(--secondary);"></i> My Appointments</h3>
                    <?php if(count($appointment_rows)>0): ?>
                        <table class="history-table">
                            <thead><tr><th>Pet</th><th>Date</th><th>Purpose</th><th>Status</th></tr></thead>
                            <tbody>
                            <?php foreach($appointment_rows as $ap): ?>
                                <?php
                                    $as = strtolower($ap['status']);
                                    $ab = $as==='approved' || $as==='confirmed' ? 'badge-success' : ($as==='rejected' || $as==='cancelled' ? 'badge-danger' : 'badge-pending');
                                ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($ap['pet_name'] ?? 'Pet'); ?></strong><br><span style="font-size:0.75rem; color:var(--text-light);"><?php echo htmlspecialchars($ap['breed'] ?? ''); ?></span></td>
                                    <td><?php echo date('M d, Y',strtotime($ap['appointment_date'])); ?><br><span style="font-size:0.75rem; color:var(--text-light);"><?php echo date('g:i A',strtotime($ap['appointment_time'])); ?></span></td>
                                    <td><?php echo htmlspecialchars($ap['purpose']); ?></td>
                                    <td><span class="badge <?php echo $ab; ?>"><?php echo htmlspecialchars($ap['status']); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div style="padding:50px 20px; text-align:center; color:var(--text-muted); border: 1px dashed var(--border-color); border-radius: var(--radius-md);">
                            <i class="far fa-calendar" style="font-size:45px; margin-bottom:15px; color:var(--border-color);"></i>
                            <p>No appointment requests yet.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    
    <section id="pet_care" class="bg-white">
        <div class="container">
            <h2 class="section-title text-center"><i class="fas fa-book-medical" style="color:var(--success);"></i> Pet Care Center</h2>
            <p class="section-subtitle text-center">Resources and fun tools for responsible pet ownership.</p>
            
            <div class="grid responsive-split" style="gap: 40px; margin-bottom: 50px;" id="name_generator">
                
                <div class="form-container" style="background: linear-gradient(135deg, var(--primary-light), #FFFFFF);">
                    <h3 style="border-bottom:none; margin-bottom: 10px;"><i class="fas fa-dice" style="color:var(--primary);"></i> Pet Name Generator</h3>
                    <p style="color:var(--text-muted); margin-bottom: 25px;">Need inspiration for your new friend's name? Click below to generate a cute and popular pet name!</p>
                    
                    <div style="text-align: center; padding: 40px 20px; background: var(--bg-surface); border-radius: var(--radius-md); box-shadow: var(--shadow-sm); border: 1px solid var(--border-color);">
                        <h2 id="generated-name" style="font-size: 2.5rem; color: var(--text-dark); margin: 0 0 20px; font-weight: 900; letter-spacing: 1px;">Ready?</h2>
                        <button class="btn btn-primary" onclick="generatePetName()" style="font-size: 1.1rem; padding: 12px 30px;"><i class="fas fa-magic"></i> Generate Name</button>
                    </div>
                </div>

                
                <div style="display:flex; flex-direction:column; gap: 20px;">
                    <div style="background: rgba(139, 92, 246, 0.1); padding: 20px; border-radius: var(--radius-md); border-left: 4px solid #8B5CF6;">
                        <h4 style="margin:0 0 5px; color:var(--text-dark);"><i class="fas fa-syringe" style="color:#8B5CF6;"></i> Vaccinations</h4>
                        <p style="margin:0; font-size: 0.9rem; color:var(--text-muted);">Keep your pet's vaccination records updated.</p>
                    </div>
                    <div style="background: rgba(245, 158, 11, 0.1); padding: 20px; border-radius: var(--radius-md); border-left: 4px solid #F59E0B;">
                        <h4 style="margin:0 0 5px; color:var(--text-dark);"><i class="fas fa-bone" style="color:#F59E0B;"></i> Nutrition</h4>
                        <p style="margin:0; font-size: 0.9rem; color:var(--text-muted);">Provide fresh water and age-appropriate food.</p>
                    </div>
                    <div style="background: rgba(59, 130, 246, 0.1); padding: 20px; border-radius: var(--radius-md); border-left: 4px solid #3B82F6;">
                        <h4 style="margin:0 0 5px; color:var(--text-dark);"><i class="fas fa-walking" style="color:#3B82F6;"></i> Exercise</h4>
                        <p style="margin:0; font-size: 0.9rem; color:var(--text-muted);">Give your pet safe daily activity and play.</p>
                    </div>
                </div>
            </div>

        </div>
    </section>

    
    <section id="profile" class="bg-light">
        <div class="container">
            <a href="client_dashboard.php#community_feed" class="petrescue-page-back"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
            <h2 class="section-title text-center"><i class="fas fa-user-circle"></i> My Account</h2>
            <p class="section-subtitle text-center">Profile details, adoption history, rescue reports, sponsorships and donations.</p>

            <?php if($profile_msg) echo "<div class='alert alert-success'><i class='fas fa-check'></i> $profile_msg</div>"; ?>
            <?php if($sponsor_success) echo "<div class='alert alert-success'><i class='fas fa-heart' style='color:var(--danger);'></i> $sponsor_success</div>"; ?>
            
            <div class="profile-grid">
                
                
                <div class="form-container">
                    <h3><i class="fas fa-user-edit" style="color:var(--primary);"></i> Account Details</h3>
                    <form method="POST" action="#profile" enctype="multipart/form-data">
                        <div style="text-align:center;margin-bottom:20px;">
                            <?php if ($profile_photo): ?>
                                <img src="<?php echo htmlspecialchars($profile_photo, ENT_QUOTES); ?>" alt="My profile" style="width:110px;height:110px;object-fit:cover;border-radius:50%;border:4px solid var(--primary);" onerror="this.style.display='none'">
                            <?php else: ?>
                                <div style="width:110px;height:110px;border-radius:50%;background:var(--primary-light);display:grid;place-items:center;margin:auto;font-size:44px;color:var(--primary);"><i class="fas fa-user"></i></div>
                            <?php endif; ?>
                            <label for="client_profile_photo" style="display:block;margin-top:12px;">Profile Photo (JPG, PNG, WEBP · max 3 MB)</label>
                            <input id="client_profile_photo" type="file" name="profile_photo" accept="image/jpeg,image/png,image/webp">
                        </div>
                        <div class="form-group"><label>Full Name</label><input type="text" name="user_name" maxlength="100" value="<?php echo htmlspecialchars($full_name, ENT_QUOTES); ?>" required></div>
                        <div class="form-group"><label>Email Address</label><input type="email" name="user_email" maxlength="100" value="<?php echo htmlspecialchars($contact_info, ENT_QUOTES); ?>" required></div>
                        <div class="form-group"><label>Phone Number</label><input type="tel" name="user_phone" maxlength="30" value="<?php echo htmlspecialchars($profile_phone, ENT_QUOTES); ?>" placeholder="e.g. 09123456789"></div>
                        <div class="form-group"><label>Home Address</label><input type="text" name="user_address" maxlength="255" value="<?php echo htmlspecialchars($profile_address, ENT_QUOTES); ?>" placeholder="City / Municipality / Barangay"></div>
                        <div class="form-group"><label>About Me / Pet Care Experience</label><textarea name="user_bio" maxlength="2000" rows="4" placeholder="Tell the shelter about your experience with pets..."><?php echo htmlspecialchars($profile_bio, ENT_QUOTES); ?></textarea></div>
                        <button type="submit" name="update_profile" class="btn btn-primary" style="width:100%;margin-top:10px;"><i class="fas fa-save"></i> Save Profile</button>
                    </form>
                </div>

                
                <div class="form-container mobile-history-panel" id="adoption-history">
                    <h3><i class="fas fa-file-alt" style="color:var(--secondary);"></i> Adoption History</h3>
                    <?php if ($return_message !== ''): ?><p class="alert" style="background:var(--bg-main);color:var(--text-dark);"><?php echo htmlspecialchars($return_message,ENT_QUOTES,'UTF-8'); ?></p><?php endif; ?>
                    <?php if ($app_success !== ''): ?><p class="alert" style="background:var(--bg-main);color:var(--text-dark);"><?php echo htmlspecialchars($app_success,ENT_QUOTES,'UTF-8'); ?></p><?php endif; ?>
                    <div class="adoption-history-cards">
                        
                        
                            <?php 
                            $history_sql = "SELECT a.*, p.name as pet_name, p.breed FROM adoption_applications a JOIN pets p ON a.pet_id = p.id WHERE a.user_id = '$user_id' ORDER BY a.id DESC";
                            $history_res = mysqli_query($conn, $history_sql);
                            if($history_res && mysqli_num_rows($history_res) > 0){
                                while($app = mysqli_fetch_assoc($history_res)){
                                    $status = strtolower($app['status']);
                                    $badge_class = "badge-pending";
                                    if($status == 'approved' || $status == 'adopted') $badge_class = "badge-success";
                                    if($status == 'rejected') $badge_class = "badge-danger";
                                    ?>
                                    <article class="adoption-history-card" id="application-<?php echo (int)$app['id']; ?>">
                                        <div class="adoption-card-pet"><strong><?php echo htmlspecialchars($app['pet_name']); ?></strong><br><span style="font-size:0.75rem; color:var(--text-light);"><?php echo htmlspecialchars($app['breed']); ?></span></div>
                                        <div class="adoption-card-meta"><span class="adoption-card-label">Date Applied</span><?php echo isset($app['application_date']) ? date('M d, Y', strtotime($app['application_date'])) : 'Unknown'; ?></div>
                                        <div class="adoption-card-meta"><span class="adoption-card-label">Status</span><span class="badge <?php echo $badge_class; ?>"><?php echo htmlspecialchars($app['status']); ?></span></div>
                                        <div class="adoption-card-actions">
                                            <?php if($status == 'approved' || $status == 'adopted'): ?>
                                                <?php if (isset($returnStatuses[(int)$app['id']]) && $returnStatuses[(int)$app['id']] !== 'Rejected'): ?>
                                                    <span style="display:block;font-size:.8rem;">Return: <?php echo htmlspecialchars($returnStatuses[(int)$app['id']],ENT_QUOTES,'UTF-8'); ?></span>
                                                <?php else: ?>
                                                    <form method="POST" action="client_dashboard.php?view=account#adoption-history" class="return-request-form">
                                                        <input type="hidden" name="request_pet_return" value="1">
                                                        <input type="hidden" name="return_application_id" value="<?php echo (int)$app['id']; ?>">
                                                        <input type="hidden" name="adoption_client_csrf" value="<?php echo htmlspecialchars($_SESSION['adoption_client_csrf'],ENT_QUOTES,'UTF-8'); ?>">
                                                        <label for="return-reason-<?php echo (int)$app['id']; ?>" class="adoption-return-label">Pet Return Request</label>
                                                        <textarea id="return-reason-<?php echo (int)$app['id']; ?>" name="return_reason" minlength="10" maxlength="2000" required rows="3" placeholder="Explain why you need to return this pet (minimum 10 characters)"></textarea>
                                                        <button type="submit" class="btn btn-outline adoption-return-submit"><i class="fas fa-undo-alt"></i> Request Pet Return</button>
                                                    </form>
                                                <?php endif; ?>
                                                <a href="client_dashboard.php#smart_monitor" style="color:var(--success); font-weight:800; font-size: 0.85rem;"><i class="fas fa-heartbeat"></i> Vitals</a>
                                            <?php elseif($status == 'pending'): ?>
                                                <a href="#" style="color:var(--danger); font-size:0.85rem; font-weight: 700;"><i class="fas fa-times"></i> Withdraw</a>
                                            <?php else: ?>
                                                <span style="color:var(--text-light); font-size:0.85rem; font-weight:700;">Closed</span>
                                            <?php endif; ?>
                                        </div>
                                    </article>
                                    <?php
                                }
                            } else {
                                echo "<tr><td colspan='4' style='text-align:center; padding:30px; color:var(--text-muted);'>No applications found. Start your journey today!</div></article>";
                            }
                            ?>
                        
                    </div>
                </div>

                
                <div class="form-container mobile-donation-history" id="donations">
                    <h3><i class="fas fa-hand-holding-heart" style="color:var(--danger);"></i> My Sponsorships & Donations</h3>
                    <table class="history-table">
                        <thead><tr><th>Supported Pet</th><th>Amount</th><th>Date</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php 
                            $don_sql = "SELECT * FROM client_donations WHERE user_id = '$user_id' ORDER BY id DESC";
                            $don_res = mysqli_query($conn, $don_sql);
                            if($don_res && mysqli_num_rows($don_res) > 0){
                                while($don = mysqli_fetch_assoc($don_res)){
                                    ?>
                                    <tr>
                                        <td data-label="Supported Pet"><strong><?php echo htmlspecialchars($don['pet_name']); ?></strong></td>
                                        <td data-label="Amount" style="color: var(--success); font-weight: 900;">$<?php echo number_format($don['amount'], 2); ?></td>
                                        <td data-label="Date" style="font-size: 0.9rem;"><?php echo date('M d, Y', strtotime($don['created_at'])); ?></td>
                                        <td data-label="Status"><span class="badge badge-success"><?php echo htmlspecialchars($don['status']); ?></span></td>
                                    </tr>
                                    <?php
                                }
                            } else {
                                echo "<tr><td colspan='4' style='text-align:center; padding:30px; color:var(--text-muted);'>You haven't sponsored any pets yet. Help a pet today!</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>

                
                <div class="form-container mobile-rescue-panel">
                    <h3><i class="fas fa-ambulance" style="color:var(--primary);"></i> My Rescue Reports</h3>
                    <table class="history-table">
                        <thead><tr><th>Location / Address</th><th>Description</th><th>Date Reported</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php 
                            $rescue_sql = "SELECT * FROM rescue_reports WHERE user_id = '$user_id' ORDER BY id DESC";
                            $rescue_res = mysqli_query($conn, $rescue_sql);
                            if($rescue_res && mysqli_num_rows($rescue_res) > 0){
                                while($req = mysqli_fetch_assoc($rescue_res)){
                                    $r_status = strtolower($req['status']);
                                    $r_badge = "badge-pending"; 
                                    if($r_status == 'rescued') $r_badge = "badge-success"; 
                                    
                                    $loc_text = trim($req['location'] ?? '');
                                    if(empty($loc_text)) {
                                        if(!empty($req['latitude']) && !empty($req['longitude'])) {
                                            $loc_text = "Lat: " . $req['latitude'] . ", Lng: " . $req['longitude'];
                                        } else {
                                            $loc_text = "Address not captured";
                                        }
                                    }
                                    ?>
                                    <tr>
                                        <td data-label="Location / Address"><i class="fas fa-map-marker-alt" style="color:var(--secondary); margin-right:5px;"></i> <strong style="line-height: 1.5; font-size: 0.9rem;"><?php echo htmlspecialchars($loc_text); ?></strong></td>
                                        <td data-label="Description" style="max-width: 200px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-size: 0.9rem;"><?php echo htmlspecialchars($req['description']); ?></td>
                                        <td data-label="Date Reported" style="font-size: 0.9rem;"><?php echo !empty($req['reported_at']) ? date('M d, Y - g:i A', strtotime($req['reported_at'])) : 'Just now'; ?></td>
                                        <td data-label="Status"><span class="badge <?php echo $r_badge; ?>"><?php echo htmlspecialchars($req['status']); ?></span></td>
                                    </tr>
                                    <?php
                                }
                            } else {
                                echo "<tr><td colspan='4' style='text-align:center; padding:30px; color:var(--text-muted);'>You haven't reported any strays yet.</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>

            </div>
        </div>
    </section>

    
    <style>
    #report_stray .rescue-workspace{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(320px,.85fr);gap:24px;align-items:stretch;max-width:1180px;margin:0 auto}
    #report_stray .rescue-form-card,#report_stray .rescue-assist-card{border:1px solid var(--border-color);border-radius:22px;background:var(--bg-surface);box-shadow:var(--shadow);padding:clamp(22px,3vw,34px)}
    #report_stray .rescue-form-card h3{margin:0 0 24px;padding-bottom:16px;border-bottom:1px solid var(--border-color)}
    #report_stray .rescue-step{display:flex;align-items:center;gap:12px;margin:20px 0 12px;font-weight:900;color:var(--text-dark)}
    #report_stray .rescue-step:first-of-type{margin-top:0}
    #report_stray .rescue-step-number{display:inline-grid;place-items:center;width:29px;height:29px;border-radius:10px;background:var(--primary-light);color:var(--primary-hover);font-size:.84rem;flex-shrink:0}
    #report_stray .rescue-help{font-size:.87rem;line-height:1.55;color:var(--text-muted);margin:-7px 0 15px}
    #report_stray .rescue-assist-card{display:flex;flex-direction:column;gap:20px;background:linear-gradient(155deg,var(--bg-surface),var(--bg-main))}
    #report_stray .rescue-assist-heading{display:flex;align-items:center;gap:14px}
    #report_stray .rescue-assist-icon{display:grid;place-items:center;width:54px;height:54px;flex-shrink:0;border-radius:16px;background:var(--primary-light);color:var(--primary-hover);font-size:23px}
    #report_stray .rescue-assist-heading h3{margin:0 0 4px;font-size:1.25rem}
    #report_stray .rescue-assist-heading p{margin:0;color:var(--text-muted);font-size:.88rem}
    #report_stray .rescue-guide{display:grid;gap:12px}
    #report_stray .rescue-guide-item{display:flex;align-items:flex-start;gap:12px;padding:15px;border:1px solid var(--border-color);border-radius:14px;background:var(--bg-surface)}
    #report_stray .rescue-guide-item>i{margin-top:3px;color:var(--primary);width:19px;text-align:center}
    #report_stray .rescue-guide-item strong{display:block;margin-bottom:3px;font-size:.94rem}
    #report_stray .rescue-guide-item span{display:block;color:var(--text-muted);font-size:.85rem;line-height:1.5}
    #report_stray .rescue-assist-footer{margin-top:auto;padding:15px;border-radius:14px;background:var(--primary-light);color:var(--text-dark);font-size:.86rem;line-height:1.55}
    #report_stray .rescue-assist-card .btn{width:100%;box-sizing:border-box}
    #report_stray #shelterFinderMap{width:100%;height:520px;min-height:380px;border-radius:16px;border:1px solid var(--border-color);z-index:1}
    #report_stray .rescue-assist-card{align-self:start;position:sticky;top:95px}
    #shelter_finder .shelter-finder-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));gap:16px;max-height:none}
    @media(max-width:850px){#report_stray .rescue-assist-card{position:static}#report_stray #shelterFinderMap{height:420px}}
    #report_stray .shelter-integrated-panel{border-top:1px solid var(--border-color);padding-top:18px;min-width:0}
    #report_stray .shelter-integrated-panel>h3{font-size:1.1rem;margin:0 0 8px}
    #report_stray .shelter-finder-controls{display:flex;flex-wrap:wrap;gap:9px;margin:14px 0}
    #report_stray .shelter-finder-controls input,#report_stray .shelter-finder-controls select{flex:1 1 180px;min-width:0;width:auto;margin:0}
    #report_stray .shelter-finder-controls button{flex:1 1 150px}
    #report_stray .shelter-finder-list{display:grid;grid-template-columns:1fr;gap:12px;max-height:390px;overflow-y:auto;padding:2px}
    #report_stray .shelter-finder-card{min-width:0;overflow-wrap:anywhere}
    #report_stray .shelter-review-panel{margin-top:14px}
    #report_stray #shelter_finder{scroll-margin-top:105px}
    #report_stray .rescue-photo-input{padding:14px;background:var(--bg-main);border:2px dashed var(--border-color);margin-top:8px}
    @media(max-width:850px){#report_stray .rescue-workspace{grid-template-columns:1fr}#report_stray .rescue-assist-card{gap:16px}}
    </style>
    <section id="report_stray" class="bg-white">
        <div class="container">
            <h2 class="section-title text-center"><i class="fas fa-camera" style="color:var(--primary);"></i> Report an Emergency Stray</h2>
            <p class="section-subtitle text-center">Report a stray, find a verified shelter, and navigate using the map.</p>
            
            <?php if($stray_success) echo "<div class='alert alert-success'><i class='fas fa-check-circle'></i> $stray_success</div>"; ?>
            <?php if(!empty($stray_error)) echo '<div class="alert alert-danger">' . htmlspecialchars($stray_error, ENT_QUOTES, 'UTF-8') . '</div>'; ?>
            
            <div class="rescue-workspace">
                <div class="rescue-form-card">
                    <h3><i class="fas fa-clipboard-list" style="color:var(--primary)"></i> Rescue Report Details</h3>
                    <form method="POST" enctype="multipart/form-data" action="">
                        <div class="rescue-step"><span class="rescue-step-number">01</span> Add a clear photo</div>
                        <p class="rescue-help">Include the animal and nearby landmarks.</p>
                        <div class="form-group">
                            <label for="stray-report-photo">Visual Evidence (Photo)</label>
                            <input id="stray-report-photo" class="rescue-photo-input" type="file" name="stray_photo" accept="image/*" required>
                        </div>
                        <div class="rescue-step"><span class="rescue-step-number">02</span> Confirm the rescue location</div>
                        <p class="rescue-help">Use GPS or pin the location on the map.</p>
                        <button type="button" class="btn btn-secondary" style="width:100%;margin-bottom:14px" onclick="getDetailedLocation(this)"><i class="fas fa-crosshairs"></i> Use My Current Location</button>
                        <div class="form-group">
                            <label for="detected-address">Rescue Location / Address</label>
                            <textarea name="address" id="detected-address" rows="2" placeholder="Confirm the address or select the location on the map..." required style="background:var(--bg-main);border:1px dashed var(--border-color)"></textarea>
                        </div>
                        <input type="hidden" name="lat" id="lat"><input type="hidden" name="lon" id="lon">
                        <div class="rescue-step"><span class="rescue-step-number">03</span> Describe the situation</div>
                        <p class="rescue-help">Describe the animal’s condition and any danger.</p>
                        <div class="form-group">
                            <label for="stray-report-description">Condition Notes</label>
                            <textarea id="stray-report-description" name="description" rows="4" placeholder="Example: Injured dog near the corner store, unable to walk..." required></textarea>
                        </div>
                        <button type="submit" name="submit_stray" class="btn btn-primary" style="width:100%">Submit Rescue Request <i class="fas fa-paper-plane"></i></button>
                    </form>
                    <div class="shelter-integrated-panel"><h3><i class="fas fa-shield-heart" style="color:var(--primary)"></i> Verified Shelter Finder</h3><?php if ($shelterClientNotice !== ''): ?><div class="shelter-client-notice"><?php echo htmlspecialchars($shelterClientNotice,ENT_QUOTES,'UTF-8'); ?></div><?php endif; ?>
  <div class="shelter-finder-controls"><input type="search" id="shelterSearch" placeholder="Search shelter, city, province or animal type..." aria-label="Search shelters"><select id="shelterFilter" aria-label="Shelter filter"><option value="all">All verified shelters</option><option value="rescue">Rescue available</option><option value="slots">With available slots</option><option value="open">Open now</option></select><button type="button" class="btn btn-primary" id="locateShelterBtn"><i class="fas fa-location-crosshairs"></i> Find Near Me</button></div>
  <div id="shelterJourneyStatus" class="shelter-journey-status" role="status" aria-live="polite">Select a shelter and tap <strong>Navigate Here</strong> to start.</div>
  <p id="shelterLocationStatus" class="shelter-hint">Enable location to see nearby shelters.</p>
  <div class="shelter-finder-list" id="shelterFinderList" aria-live="polite"></div>
  <div class="shelter-review-panel" id="shelterReviewPanel" hidden><h3 id="shelterReviewTitle">Rate Shelter</h3><form method="post" action="client_dashboard.php#shelter_finder"><input type="hidden" name="submit_shelter_rating" value="1"><input type="hidden" name="shelter_csrf" value="<?php echo htmlspecialchars($_SESSION['shelter_client_csrf'],ENT_QUOTES,'UTF-8'); ?>"><input type="hidden" name="shelter_id" id="reviewShelterId"><label>Rating <select name="rating" required><option value="5">★★★★★ — 5</option><option value="4">★★★★ — 4</option><option value="3">★★★ — 3</option><option value="2">★★ — 2</option><option value="1">★ — 1</option></select></label><label>Review (optional)<textarea name="review" maxlength="1500" rows="3" placeholder="Share your experience with this shelter"></textarea></label><div style="display:flex;gap:12px"><button type="submit" class="btn btn-primary">Save Rating</button><button type="button" class="btn" onclick="document.getElementById('shelterReviewPanel').hidden=true">Cancel</button></div></form></div>
</div>
                </div>
                <aside id="shelter_finder" class="rescue-assist-card" aria-label="Rescue report assistance and verified shelters">
                    <div class="rescue-assist-heading">
                        <div class="rescue-assist-icon"><i class="fas fa-map-marked-alt"></i></div>
                        <div><h3>Location &amp; Rescue Guide</h3></div>
                    </div>
                    <div id="shelterFinderMap" role="region" aria-label="Rescue location and verified shelter map"></div>
                    <div id="smartMapModeInfo" class="shelter-hint" role="status" aria-live="polite">Tap the map to mark a rescue location.</div>
                    <div id="rescueRouteStatus" role="status" aria-live="polite" class="shelter-hint"></div>
                    <div id="rescuePinNavigation" class="rescue-pin-navigation" hidden style="margin-top:10px"></div>

                    <div class="rescue-assist-footer"><i class="fas fa-circle-info" style="margin-right:7px"></i>Map routes are estimates; verify road conditions.</div>
                </aside>
            </div>
        </div>
    </section>

</main>


<div class="footer" style="background: #0F172A; color: #94A3B8; padding: clamp(60px, 8vw, 100px) 20px 40px;">
    <div class="container" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 40px;">
        <div>
            <div class="logo" style="color: white; margin-bottom: 20px;"><div class="logo-icon"><i class="fas fa-paw"></i></div> PetRescue</div>
            <p style="line-height:1.6; font-size: 0.95rem;">Dedicated to solving the stray crisis and ensuring successful, lifelong adoptions in our community.</p>
        </div>
        <div>
            <h4 style="color:white; margin-top:0; margin-bottom:20px; font-size:1.2rem; font-weight: 800;">Quick Links</h4>
            <a style="display:block; color:#94A3B8; margin-bottom:12px; font-size: 0.95rem;" href="client_dashboard.php#home">Home Dashboard</a>
            <a style="display:block; color:#94A3B8; margin-bottom:12px; font-size: 0.95rem;" href="client_dashboard.php#pets">Available Pets</a>
            <a style="display:block; color:#94A3B8; margin-bottom:12px; font-size: 0.95rem;" href="client_dashboard.php#ai_match">AI Pet Matcher</a>
            <a style="display:block; color:#94A3B8; margin-bottom:12px; font-size: 0.95rem;" href="client_dashboard.php#report_stray">Emergency Stray Report</a>
            <a style="display:block; color:#94A3B8; margin-bottom:12px; font-size: 0.95rem;" href="client_dashboard.php#appointments">Schedule a Visit</a>
        </div>
        <div>
            <h4 style="color:white; margin-top:0; margin-bottom:20px; font-size:1.2rem; font-weight: 800;">Contact</h4>
            <p style="margin-bottom:12px; font-size: 0.95rem;">
                <a href="https://www.facebook.com/sanpedrominianimelshelter" target="_blank" onclick="return confirm('Paalala: Siguraduhing naka-login ka sa iyong sariling Facebook account para makita ang page na ito.\n\nGusto mo bang magpatuloy?');" style="color:#94A3B8; display:flex; align-items:center;" onmouseover="this.style.color='var(--secondary)'" onmouseout="this.style.color='#94A3B8'">
                    <i class="fab fa-facebook" style="margin-right:10px; font-size: 1.2rem;"></i> Facebook Page
                </a>
            </p>
            <p style="font-size: 0.95rem;"><i class="fas fa-phone" style="margin-right:10px; font-size: 1.2rem;"></i> +63 912 345 6789</p>
        </div>
    </div>
    <div style="text-align:center; margin-top:80px; padding-top:30px; border-top:1px solid rgba(255,255,255,0.1); font-size: 0.9rem;">© <?php echo date("Y"); ?> Pet Rescue Platform. All rights reserved.</div>
</div>


<div id="sfModal" class="sf-modal-overlay">
    <div class="sf-modal-container">
        <span class="sf-modal-close" onclick="closeSFModal()">&times;</span>
        <div style="padding: clamp(20px, 4vw, 40px);">
            <h2 id="sf-name-title" style="font-size: 2.2rem; font-weight: 900; margin-top: 0; margin-bottom: 25px; color: var(--text-dark);">Pet Name</h2>
            
            <div style="display:flex; gap:35px; align-items: flex-start; flex-wrap:wrap;">
                <img id="sf-image" src="" style="width: 280px; height: 280px; border-radius: var(--radius-lg); object-fit: cover; box-shadow: var(--shadow); border: 1px solid var(--border-color);">
                
                <div style="flex:1; min-width:280px;">
                    
                    
                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap:15px; margin-bottom: 20px;">
                        <div style="background:var(--bg-main); padding:15px; border-radius:var(--radius-md); border:1px solid var(--border-color);">
                            <label style="font-size:0.75rem; color:var(--text-muted); font-weight:800; text-transform:uppercase; letter-spacing: 0.5px;">Breed</label>
                            <div id="sf-breed" style="font-weight:900; font-size:1.1rem; color: var(--text-dark); margin-top: 5px;">Breed</div>
                        </div>
                        <div style="background:var(--bg-main); padding:15px; border-radius:var(--radius-md); border:1px solid var(--border-color);">
                            <label style="font-size:0.75rem; color:var(--text-muted); font-weight:800; text-transform:uppercase; letter-spacing: 0.5px;">Age</label>
                            <div id="sf-age-top" style="font-weight:900; font-size:1.1rem; color: var(--text-dark); margin-top: 5px;">Age</div>
                        </div>
                        <div style="background:var(--bg-main); padding:15px; border-radius:var(--radius-md); border:1px solid var(--border-color);">
                            <label style="font-size:0.75rem; color:var(--text-muted); font-weight:800; text-transform:uppercase; letter-spacing: 0.5px;">Gender</label>
                            <div id="sf-gender" style="font-weight:900; font-size:1.1rem; color: var(--text-dark); margin-top: 5px;">Gender</div>
                        </div>
                        <div style="background:var(--bg-main); padding:15px; border-radius:var(--radius-md); border:1px solid var(--border-color);">
                            <label style="font-size:0.75rem; color:var(--text-muted); font-weight:800; text-transform:uppercase; letter-spacing: 0.5px;">Size</label>
                            <div id="sf-size" style="font-weight:900; font-size:1.1rem; color: var(--text-dark); margin-top: 5px;">Size</div>
                        </div>
                        <div style="background:var(--bg-main); padding:15px; border-radius:var(--radius-md); border:1px solid var(--border-color);">
                            <label style="font-size:0.75rem; color:var(--text-muted); font-weight:800; text-transform:uppercase; letter-spacing: 0.5px;">Temperament</label>
                            <div id="sf-temp" style="font-weight:900; font-size:1.1rem; color: var(--text-dark); margin-top: 5px;">Temp</div>
                        </div>
                        <div style="background:var(--bg-main); padding:15px; border-radius:var(--radius-md); border:1px solid var(--border-color);">
                            <label style="font-size:0.75rem; color:var(--text-muted); font-weight:800; text-transform:uppercase; letter-spacing: 0.5px;">Activity</label>
                            <div id="sf-activity" style="font-weight:900; font-size:1.1rem; color: var(--text-dark); margin-top: 5px;">Activity</div>
                        </div>
                    </div>
                    
                    
                    <div style="display:flex; gap:10px; margin-bottom: 25px; flex-wrap:wrap;">
                        <span class="badge badge-success"><i class="fas fa-syringe"></i> Vaccinated</span>
                        <span class="badge badge-success"><i class="fas fa-heartbeat"></i> Vet Checked</span>
                        <span class="badge badge-success"><i class="fas fa-microchip"></i> Microchipped</span>
                    </div>

                    <div style="background:rgba(245, 158, 11, 0.1); padding:25px; border-radius:var(--radius-md); border:1px solid var(--primary);">
                        <div style="color:var(--primary); font-size:0.95rem; font-weight:800; margin-bottom:12px; text-transform: uppercase; letter-spacing: 0.5px;"><i class="fas fa-info-circle"></i> Behavioral Analysis</div>
                        <div id="sf-traits" style="font-weight:600; line-height:1.7; color: var(--text-dark); font-size: 1.05rem;">Traits text.</div>
                    </div>
                </div>
            </div>

            
            <div style="margin-top: 40px; border-top: 2px dashed var(--border-color); padding-top: 40px;">
                <h3 style="font-size: 1.6rem; font-weight: 900; margin-top: 0; margin-bottom: 25px; color: var(--text-dark);"><i class="fas fa-clipboard-check" style="color: var(--primary);"></i> Finalize Adoption Request</h3>
                <form method="POST" action="">
                    <input type="hidden" name="pet_id" id="sf-pet-id">
                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 25px;">
                        <div class="form-group">
                            <label>Confirm Living Space</label>
                            <select name="app_home" required>
                                <option value="Apartment">Apartment</option>
                                <option value="House">House</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Confirm Experience</label>
                            <select name="app_exp" required>
                                <option value="Beginner">Beginner</option>
                                <option value="Experienced">Experienced</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group"><label>Activity Level</label><select name="app_act" required><option value="Low">Low</option><option value="Moderate" selected>Moderate</option><option value="High">High</option></select></div>
                    <div class="form-group"><label>Children in Household</label><select name="app_kids" required><option value="No">No</option><option value="Yes">Yes</option></select></div>
                    <div style="background:var(--bg-main);padding:18px;border-radius:12px;border:1px solid var(--border-color);margin:16px 0;">
                        <strong>Adoption Policy (<?php echo htmlspecialchars($adoptionPolicyVersion); ?>)</strong>
                        <p style="line-height:1.7;color:var(--text-muted);"><?php echo htmlspecialchars($adoptionPolicyText,ENT_QUOTES,'UTF-8'); ?></p>
                        <label style="display:flex;align-items:flex-start;gap:10px;text-transform:none;letter-spacing:normal;"><input type="checkbox" name="accept_adoption_policy" value="1" required style="width:auto;margin:4px 0;"> I have read and agree to the adoption policy.</label>
                    </div>
                    <input type="hidden" name="adoption_client_csrf" value="<?php echo htmlspecialchars($_SESSION['adoption_client_csrf'],ENT_QUOTES,'UTF-8'); ?>">
                    <button type="submit" name="submit_application" class="btn btn-primary" style="margin-top:10px; width:100%; font-size: 1.1rem; padding: 16px;">Submit Application to Review</button>
                </form>
            </div>
        </div>
    </div>
</div>


<div id="sponsorModal" class="sf-modal-overlay">
    <div class="sf-modal-container" style="max-width: 500px;">
        <span class="sf-modal-close" onclick="closeSponsorModal()">&times;</span>
        <div style="padding: 40px 30px; text-align:center;">
            <i class="fas fa-hand-holding-heart" style="font-size: 50px; color: var(--danger); margin-bottom: 20px;"></i>
            <h2 style="margin-top:0; color:var(--text-dark); font-size: 1.8rem; font-weight: 900;">Sponsor <span id="sponsor-pet-display">this pet</span></h2>
            <p style="color:var(--text-muted); margin-bottom: 30px; line-height: 1.6;">Your sponsorship helps provide food, critical medical care, and toys for this pet while they wait for their forever home.</p>
            
            <form method="POST" action="">
                <input type="hidden" name="sponsor_pet_name" id="sponsor-pet-name">
                <input type="hidden" name="sponsor_amount" id="final-sponsor-amt" value="10">

                <div style="display:flex; justify-content:center; gap:15px; margin-bottom: 25px;">
                    <button type="button" class="btn btn-outline sponsor-amt active" onclick="selectSponsorAmt(this, 10)">$10</button>
                    <button type="button" class="btn btn-outline sponsor-amt" onclick="selectSponsorAmt(this, 25)">$25</button>
                    <button type="button" class="btn btn-outline sponsor-amt" onclick="selectSponsorAmt(this, 50)">$50</button>
                </div>
                
                <input type="number" id="custom-sponsor-amt" placeholder="Custom Amount ($)" min="1" style="text-align:center; margin-bottom:20px;" oninput="updateCustomAmt()">
                
                <button type="submit" name="submit_sponsorship" class="btn btn-primary" style="width:100%; padding: 16px; font-size: 1.1rem;"><i class="fas fa-heart"></i> Process Sponsorship</button>
            </form>
        </div>
    </div>
</div>


<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet-routing-machine@latest/dist/leaflet-routing-machine.js"></script>

<script src="https://cdn.jsdelivr.net/npm/intro.js@7.2.0/intro.min.js"></script>

<script>

    const themeBtn = document.getElementById('theme-toggle');
    const themeBtnMobile = document.getElementById('theme-toggle-mobile');
    
    function updateThemeUI(theme) {
        if (theme === 'dark') {
            themeBtn.innerHTML = '<i class="fas fa-sun"></i>';
            themeBtnMobile.innerHTML = '<i class="fas fa-sun"></i> Switch to Light Mode';
        } else {
            themeBtn.innerHTML = '<i class="fas fa-moon"></i>';
            themeBtnMobile.innerHTML = '<i class="fas fa-moon"></i> Switch to Dark Mode';
        }
    }
    

    updateThemeUI(document.documentElement.getAttribute('data-theme'));

    function toggleTheme() {
        let currentTheme = document.documentElement.getAttribute('data-theme');
        let newTheme = currentTheme === 'dark' ? 'light' : 'dark';
        
        document.documentElement.setAttribute('data-theme', newTheme);
        localStorage.setItem('theme', newTheme);
        updateThemeUI(newTheme);
    }
    
    themeBtn.addEventListener('click', toggleTheme);
    themeBtnMobile.addEventListener('click', toggleTheme);


    function closeDashboardMenu() {
        document.getElementById('navLinks')?.classList.remove('active');
        document.getElementById('navMore')?.classList.remove('open');
        document.getElementById('navMoreTrigger')?.setAttribute('aria-expanded', 'false');
    }
    function toggleServicesMenu(event) {
        event.stopPropagation();
        const more = document.getElementById('navMore');
        const open = more.classList.toggle('open');
        document.getElementById('navMoreTrigger').setAttribute('aria-expanded', String(open));
    }
    document.addEventListener('click', function(event) {
        if (!event.target.closest('#navMore')) {
            document.getElementById('navMore')?.classList.remove('open');
            document.getElementById('navMoreTrigger')?.setAttribute('aria-expanded', 'false');
        }
    });
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') closeDashboardMenu();
    });

    function toggleMenu() {
        const nav = document.getElementById('navLinks');
        nav.classList.toggle('active');
    }

    <?php if(!empty($scroll_target)): ?>
        window.addEventListener('load', () => { document.getElementById('<?php echo $scroll_target; ?>').scrollIntoView({behavior: 'smooth', block: 'start'}); });
    <?php elseif(isset($_GET['search_pet']) || isset($_GET['filter_size']) || isset($_GET['filter_temp'])): ?>
        window.addEventListener('load', () => { document.getElementById('pets').scrollIntoView({behavior: 'smooth', block: 'start'}); });
    <?php endif; ?>


    const tourStorageKey = 'petrescue_tour_seen_<?php echo (int)$user_id; ?>';
    const tourCsrf = <?php echo json_encode($_SESSION['tour_csrf']); ?>;
    let tourRunning = false;
    let tourAcknowledged = false;

    window.addEventListener('load', () => {
        const databaseSeen = <?php echo (int)$tutorial_seen; ?>;
        if (databaseSeen === 0 && localStorage.getItem(tourStorageKey) !== '1') {
            setTimeout(() => startTutorial(true), 1100);
        }
    });

    function startTutorial(automatic = false) {
        if (tourRunning || typeof introJs !== 'function') return;
        if (automatic && (document.querySelector('.sf-modal-overlay.show') || document.hidden)) return;
        const tourSteps = [
            {element: '#home', title: '👋 Welcome to Pet Rescue!', intro: 'Welcome! This quick tour explains how to use your client dashboard. Follow the highlighted areas and arrows to explore the system.'},
            {element: '#navbar', title: '🧭 Navigation Menu', intro: 'Use the navigation bar to move between Adoption, Community, Lost & Found, AI Match, Donations, and Stray Reports. On a phone, open the menu icon.'},
            {element: '#pets', title: '🐾 Browse Available Pets', intro: 'Explore the pets available for adoption. Open a pet profile to read its details and start an adoption application.'},
            {element: '#favorites', title: '❤️ Saved Favorites', intro: 'Tap the heart on a pet card to save it. Come back here to compare the pets you like.'},
            {element: '#ai_match', title: '✨ AI Pet Matcher', intro: 'Answer the lifestyle questions to get suggested pets based on your preferences. Review the recommendations before applying.'},
            {element: '#community_feed', title: '💬 Community Feed', intro: 'Share updates, photos, or community posts. You can also see posts from other members.'},
            {element: '#lost_found', title: '🔎 Lost & Found', intro: 'Report a missing pet and read community alerts. Include a clear photo, description, and last known location when possible.'},
            {element: '#appointments', title: '📅 Schedule a Visit', intro: 'Request a shelter visit or meet-and-greet for a pet. Your appointment remains pending until the shelter confirms it.'},
            {element: '#notificationTrigger', title: '🔔 Notifications', intro: 'Tap the bell to view your latest adoption, appointment, and rescue updates.'},
            {element: '#profile', title: '👤 Your Profile', intro: 'Add your profile photo and contact information, then review your application history and account details.'},
            {element: '#donation-section', title: '🤝 Donations & Support', intro: 'Learn how to support shelter animals and explore the donation or sponsorship options available.'},
            {element: '#report_stray', title: '🚑 Report a Stray', intro: 'Submit the animal’s location, description, and a photo so the shelter can review your report. If location sharing is allowed, you can use the map or GPS tools.'},
            {element: '#tour-profile-btn', title: '🎉 You’re Ready!', intro: 'That is your dashboard tour! You can reopen it anytime using the Tour button. Start by updating your profile or browsing available pets.'}
        ];
        const availableSteps = tourSteps.flatMap(step => {
            const el = document.querySelector(step.element);
            if (!el || el.getClientRects().length === 0) return [];
            const target = el.matches('section, main, article')
                ? (el.querySelector('.section-title, h1, h2, h3') || el)
                : el;
            return [{element: target, title: step.title, intro: step.intro, position: 'auto'}];
        });
        if (!availableSteps.length) return;
        tourRunning = true;
        const intro = introJs();
        intro.setOptions({
            steps: availableSteps,
            showProgress: true,
            showStepNumbers: true,
            showBullets: false,
            exitOnOverlayClick: false,
            exitOnEsc: true,
            disableInteraction: true,
            scrollToElement: true,
            scrollPadding: 145,
            tooltipPosition: 'auto',
            nextLabel: 'Next →',
            prevLabel: '← Back',
            skipLabel: '×',
            showButtons: true,
            doneLabel: 'Finish Tour',
            tooltipClass: 'petrescue-guided-tooltip'
        });
        intro.onafterchange((targetElement) => {
            if (targetElement) {
                const rect = targetElement.getBoundingClientRect();
                const topLimit = 105;
                const bottomLimit = window.innerHeight - 125;
                if (rect.top < topLimit || rect.top > bottomLimit) {
                    const targetY = window.scrollY + rect.top - Math.min(170, window.innerHeight * .24);
                    window.scrollTo({top: Math.max(0, targetY), behavior: 'instant'});
                }
                requestAnimationFrame(() => {
                    intro.refresh();
                    requestAnimationFrame(() => intro.refresh());
                });
            }
            const controls = document.querySelector('.introjs-tooltipbuttons');
            if (controls && !controls.querySelector('.petrescue-skip-tour')) {
                const skip = document.createElement('button');
                skip.type = 'button';
                skip.className = 'introjs-button petrescue-skip-tour';
                skip.textContent = 'Skip Tour';
                skip.title = 'Close this guide and remember my choice';
                skip.addEventListener('click', (event) => {
                    event.preventDefault();
                    event.stopPropagation();
                    intro.exit(true);
                });
                controls.prepend(skip);
            }
        });
        intro.oncomplete(() => { tourRunning = false; markTutorialDone(); });
        intro.onexit(() => { tourRunning = false; markTutorialDone(); });
        intro.start();
    }

    function markTutorialDone() {
        if (tourAcknowledged) return;
        tourAcknowledged = true;
        localStorage.setItem(tourStorageKey, '1');
        const formData = new FormData();
        formData.append('mark_tutorial_seen', '1');
        formData.append('tour_csrf', tourCsrf);
        fetch('client_dashboard.php', {method: 'POST', body: formData, credentials: 'same-origin'})
            .catch(err => console.warn('Tutorial status could not be saved:', err));
    }

    const sfModal = document.getElementById("sfModal");
    function openSFModal(id, name, breed, age, gender, size, temp, activity, traits, image) {
        document.getElementById("sf-pet-id").value = id; 
        document.getElementById("sf-name-title").innerText = name; 
        document.getElementById("sf-breed").innerText = breed; 
        
        let ageStr = age;
        if (!isNaN(age) && age !== "") { ageStr = age + " Yrs"; }
        document.getElementById("sf-age-top").innerText = ageStr; 
        
        document.getElementById("sf-gender").innerText = gender; 
        document.getElementById("sf-size").innerText = size; 
        document.getElementById("sf-temp").innerText = temp; 
        document.getElementById("sf-activity").innerText = activity; 
        
        document.getElementById("sf-traits").innerText = traits; 
        document.getElementById("sf-image").src = image;
        
        sfModal.style.display = "block"; 
        document.body.style.overflow = "hidden"; 
        setTimeout(() => sfModal.classList.add("show"), 10);
    }
    function closeSFModal() { 
        sfModal.classList.remove("show"); 
        document.body.style.overflow = "auto"; 
        setTimeout(() => sfModal.style.display = "none", 300); 
    }


    const sponsorModal = document.getElementById("sponsorModal");
    function openSponsorModal(petName) {
        document.getElementById("sponsor-pet-display").innerText = petName;
        document.getElementById("sponsor-pet-name").value = petName;
        sponsorModal.style.display = "block";
        document.body.style.overflow = "hidden"; 
        setTimeout(() => sponsorModal.classList.add("show"), 10);
    }
    function closeSponsorModal() {
        sponsorModal.classList.remove("show"); 
        document.body.style.overflow = "auto"; 
        setTimeout(() => sponsorModal.style.display = "none", 300);
    }
    function selectSponsorAmt(btn, amt) {
        document.querySelectorAll('.sponsor-amt').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        document.getElementById('custom-sponsor-amt').value = '';
        document.getElementById('final-sponsor-amt').value = amt;
    }
    function updateCustomAmt() {
        let custom = document.getElementById('custom-sponsor-amt').value;
        if(custom > 0){
            document.querySelectorAll('.sponsor-amt').forEach(b => b.classList.remove('active'));
            document.getElementById('final-sponsor-amt').value = custom;
        }
    }


    function generatePetName() {
        const names = [
            "Bella", "Luna", "Charlie", "Lucy", "Cooper", "Max", "Bailey", "Daisy", 
            "Sadie", "Maggie", "Rocky", "Oreo", "Milo", "Oliver", "Leo", "Loki", 
            "Cleo", "Chloe", "Simba", "Nala", "Zeus", "Apollo", "Buster", "Duke"
        ];
        const randomName = names[Math.floor(Math.random() * names.length)];
        document.getElementById("generated-name").innerText = randomName;
        document.getElementById("generated-name").style.color = "var(--primary)";
        document.getElementById("generated-name").style.transform = "scale(1.1)";
        setTimeout(() => { document.getElementById("generated-name").style.transform = "scale(1)"; }, 200);
    }


    function showImagePreview(input) {
        if (input.files && input.files[0]) {
            var reader = new FileReader();
            reader.onload = function(e) {
                document.getElementById('image-preview').src = e.target.result;
                document.getElementById('attachment-notif').style.display = 'block';
            }
            reader.readAsDataURL(input.files[0]);
        }
    }
    
    function removeAttachment() {
        document.getElementById('post_img_val').value = ""; 
        document.getElementById('image-preview').src = ""; 
        document.getElementById('attachment-notif').style.display = 'none'; 
    }


    function getCommunityLocation() {
        if (navigator.geolocation) {
            document.getElementById('location-name-text').innerHTML = '<i class="fas fa-spinner fa-spin"></i> Tagging...';
            document.getElementById('location-notif').style.display = 'block';
            
            navigator.geolocation.getCurrentPosition(pos => {
                fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${pos.coords.latitude}&lon=${pos.coords.longitude}`)
                .then(res => res.json()).then(data => { 
                    let loc = data.address.suburb || data.address.city || data.address.town || data.display_name.split(',')[0];
                    document.getElementById('post_loc_val').value = loc;
                    document.getElementById('location-name-text').innerText = loc;
                });
            }, err => {
                document.getElementById('location-name-text').innerText = "Location access denied.";
            });
        } else {
            alert("Geolocation is not supported by this browser.");
        }
    }


    function getDetailedLocation(btn) {
        if (!navigator.geolocation) { alert('Location is not supported by this browser. Use the Smart Map to select the location.'); return; }
        const old = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Detecting location...';
        navigator.geolocation.getCurrentPosition(async pos => {
            try {
                await window.smartMapSetLocation('stray', pos.coords.latitude, pos.coords.longitude, true);
                btn.innerHTML = '<i class="fas fa-check"></i> Location detected — review on map';
            } catch (e) { btn.innerHTML = old; alert('Could not resolve the address. Select a pin on the Smart Map.'); }
            btn.disabled = false;
        }, () => { btn.disabled = false; btn.innerHTML = old; alert('Location unavailable or permission denied. Select the location manually on the Smart Map.'); }, {enableHighAccuracy:true,timeout:15000,maximumAge:0});
    }
</script>

<script>
const petsData = <?php echo isset($pets_json_data) ? $pets_json_data : '[]'; ?>;
const AI_API_URL = "https://python-ai-production-0d406cb6.up.railway.app/predict";

function escapeHTML(value) {
    if (value === null || value === undefined) { return ""; }
    return String(value).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
}


function determinePetSpecies(pet) {
    const dogWords = ["dog","puppy","canine","aspin","retriever","husky","beagle","poodle","bulldog","chihuahua","pug","corgi","terrier","labrador","shepherd","rottweiler","shih tzu","dachshund","dalmatian","pomeranian","maltese","samoyed","akita","doberman","boxer","collie","golden"];
    const catWords = ["cat","kitten","feline","puspin","tabby","siamese","persian","ragdoll","sphynx","shorthair","longhair","maine coon","bengal","munchkin","scottish fold","russian blue","birman","burmese","calico"];

    const hasWord = (text, words) => words.some(w => new RegExp("\\b" + w + "s?\\b", "i").test(text));

    const detect = (text) => {
        text = String(text || "").toLowerCase();
        const hasDog = hasWord(text, dogWords);
        const hasCat = hasWord(text, catWords);
        if (hasDog && !hasCat) return "dog";
        if (hasCat && !hasDog) return "cat";
        return null;
    };


    let result = detect(pet.breed);
    if (result) return result;


    const dbSpecies = String(pet.species || "").trim().toLowerCase();
    if (/^(dog|dogs|puppy|puppies|canine)$/.test(dbSpecies)) return "dog";
    if (/^(cat|cats|kitten|kittens|feline)$/.test(dbSpecies)) return "cat";


    return detect([pet.name, pet.safe_traits, pet.characteristics, pet.description].join(" ")) || "unknown";
}

function analyzeUserPrompt(prompt) {
    const p = prompt.toLowerCase();
    let species = "any";

    const wantsDog = /\b(dog|dogs|puppy|puppies|canine|aspin|retriever|husky|beagle|poodle|bulldog|pug|corgi|labrador)\b/i.test(p);
    const wantsCat = /\b(cat|cats|kitten|kittens|feline|puspin|tabby|siamese|persian|ragdoll|calico)\b/i.test(p);
    const noCat = /\b(no|not|never|without|don't want|dont want|hate)\s+(a\s+)?(cat|cats|kitten|feline)/i.test(p);
    const noDog = /\b(no|not|never|without|don't want|dont want|hate)\s+(a\s+)?(dog|dogs|puppy|canine)/i.test(p);

    if (noCat && !noDog) { species = "dog"; }
    else if (noDog && !noCat) { species = "cat"; }
    else if (wantsDog && !wantsCat) { species = "dog"; }
    else if (wantsCat && !wantsDog) { species = "cat"; }

    let living_space = /\b(apartment|condo|studio|flat|small space|no yard)\b/i.test(p) ? "Apartment" : "House";
    let children = /\b(kid|kids|child|children|baby|toddler|family)\b/i.test(p) ? "Yes" : "No";
    let experience = /\b(experienced|experience|owned pets before|had pets|pet owner|previously owned)\b/i.test(p) ? "Experienced" : "Beginner";

    let activity = "Medium";
    if (/\b(calm|quiet|low energy|relaxed|chill|doesn't need much exercise|low activity)\b/i.test(p)) activity = "Low";
    else if (/\b(active|energetic|playful|running|hiking|athletic|high energy|high activity)\b/i.test(p)) activity = "High";

    let temperament = "Friendly";
    if (/\b(calm|quiet|peaceful|relaxed|chill)\b/i.test(p)) temperament = "Calm";
    else if (/\b(active|energetic|playful|athletic)\b/i.test(p)) temperament = "Active";
    else if (/\b(aggressive|guard|protective)\b/i.test(p)) temperament = "Aggressive";

    return { species, living_space, children, experience, activity, temperament };
}


async function askTrainedAI(adopterData, pet) {
    const payload = {
        adopter_living_space: adopterData.living_space,
        adopter_children: adopterData.children,
        adopter_experience: adopterData.experience,
        adopter_activity: adopterData.activity,
        adopter_temperament: adopterData.temperament,

        pet_activity: pet.activity_level || "Medium",
        pet_temperament: pet.temperament || "Friendly",
        pet_species: determinePetSpecies(pet),
        pet_size: pet.size || "Medium"
    };

    const response = await fetch(AI_API_URL, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload)
    });
    if (!response.ok) { throw new Error("AI server returned HTTP " + response.status); }
    return await response.json();
}

function getMatchStyle(score) {
    if (score >= 85) { return { color: "#10B981", label: "Highly Recommended" }; }
    if (score >= 72) { return { color: "#F59E0B", label: "Strong Match" }; }
    return { color: "#3B82F6", label: "Good Match" };
}


const AI_STEPS = [
    "Reading your lifestyle profile",
    "Understanding your living space & schedule",
    "Scanning shelter pets",
    "Running compatibility model on each pet",
    "Weighing size, energy & temperament",
    "Ranking the best matches"
];
let aiStepTimer = null, aiStepIndex = 0;
const sleep = ms => new Promise(r => setTimeout(r, ms));

function renderAiSteps() {
    document.getElementById("ai-steps").innerHTML = AI_STEPS.map((s, i) =>
        `<li data-i="${i}" class="${i === 0 ? 'active' : ''}"><i class="${i === 0 ? 'fas fa-circle-notch fa-spin' : 'far fa-circle'}"></i> ${s}</li>`
    ).join("");
}

function setAiStep(index) {
    document.querySelectorAll("#ai-steps li").forEach((li, i) => {
        const icon = li.querySelector("i");
        li.classList.remove("active", "done");
        if (i < index) { li.classList.add("done"); icon.className = "fas fa-check-circle"; }
        else if (i === index) { li.classList.add("active"); icon.className = "fas fa-circle-notch fa-spin"; }
        else { icon.className = "far fa-circle"; }
    });
}

function startThinking() {
    const box = document.getElementById("ai-thinking");
    box.classList.remove("fade-out");
    box.style.display = "block";
    document.getElementById("ai-progress-bar").style.width = "5%";
    document.getElementById("ai-thinking-sub").innerText = "Warming up…";
    renderAiSteps();
    aiStepIndex = 0;
    clearInterval(aiStepTimer);

    aiStepTimer = setInterval(() => {
        if (aiStepIndex < 2) { aiStepIndex++; setAiStep(aiStepIndex); }
    }, 1200);
}

function setThinkingProgress(done, total, petName) {
    if (aiStepIndex < 3) { aiStepIndex = 3; setAiStep(3); }
    if (total > 0 && done >= Math.ceil(total / 2) && aiStepIndex < 4) { aiStepIndex = 4; setAiStep(4); }
    const pct = 15 + Math.round((done / Math.max(total, 1)) * 75);
    document.getElementById("ai-progress-bar").style.width = pct + "%";
    document.getElementById("ai-thinking-sub").innerText = `Analyzing ${petName} (${done + 1} of ${total})…`;
}

async function finishThinking() {
    clearInterval(aiStepTimer);
    document.getElementById("ai-thinking-sub").innerText = "Ranking the best matches…";
    setAiStep(5);
    await sleep(700);
    setAiStep(AI_STEPS.length);
    document.getElementById("ai-progress-bar").style.width = "100%";
    document.getElementById("ai-thinking-sub").innerText = "Done!";
    await sleep(600);
    stopThinking(true);
}

function stopThinking(animate) {
    clearInterval(aiStepTimer);
    const box = document.getElementById("ai-thinking");
    if (animate) {
        box.classList.add("fade-out");
        setTimeout(() => { box.style.display = "none"; }, 400);
    } else {
        box.style.display = "none";
    }
}


document.getElementById("btn-run-ai").addEventListener("click", async function() {


    const uiSpecies = document.getElementById("ai-species").value;
    const uiLiving = document.getElementById("ai-living").value;
    const uiActivity = document.getElementById("ai-activity").value;
    const uiKids = document.getElementById("ai-kids").value;
    const uiExp = document.getElementById("ai-experience").value;

    const uiOtherPets = document.getElementById("ai-other-pets").value;
    const uiTimeAway = document.getElementById("ai-time-away").value;

    const uiExtra = document.getElementById("ai-extra-notes").value;

    let generatedPrompt = (uiSpecies === "Any" ? "I am looking for a pet. " : `I am looking for a ${uiSpecies}. `) + `I live in an ${uiLiving}. `;
    if(uiKids === "Yes") generatedPrompt += "I have children. ";
    if(uiExp === "Experienced") generatedPrompt += "I am experienced with pets. ";
    if(uiActivity === "Calm") generatedPrompt += "I want a calm and relaxed pet. ";
    if(uiActivity === "Active") generatedPrompt += "I want a highly active and energetic pet. ";

    if(uiOtherPets !== "None") generatedPrompt += `I have other ${uiOtherPets.toLowerCase()} at home. `;
    if(uiTimeAway === "High") generatedPrompt += "I am away from home 8+ hours a day. ";
    else if(uiTimeAway === "Minimal") generatedPrompt += "I am mostly at home. ";

    if(uiExtra) generatedPrompt += " " + uiExtra;

    const prompt = generatedPrompt.trim();

    const btn = document.getElementById("btn-run-ai");
    const status = document.getElementById("ai-init-status");
    const results = document.getElementById("ai-results-container");

    btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> AI is analyzing...'; btn.style.opacity = "0.7";
    status.style.display = "none";
    results.style.display = "none"; results.innerHTML = "";
    const thinkStart = Date.now();
    startThinking();

    try {
        const healthCheck = await fetch("https://python-ai-production-0d406cb6.up.railway.app/");
        if (!healthCheck.ok) { throw new Error("AI server is not responding."); }


        const activityMap = { Calm: "Low", Moderate: "Medium", Active: "High" };
        const tempMap = { Calm: "Calm", Moderate: "Friendly", Active: "Active" };

        const adopter = {
            species: uiSpecies.toLowerCase(),
            living_space: uiLiving,
            children: uiKids,
            experience: uiExp,
            activity: activityMap[uiActivity],
            temperament: tempMap[uiActivity]
        };

        let candidatePets = petsData.filter(function(pet) {
            const petSpecies = determinePetSpecies(pet);
            if (uiSpecies !== "Any" && petSpecies !== uiSpecies.toLowerCase()) { return false; }
            return true;
        });

        const matches = [];
        for (const [idx, pet] of candidatePets.entries()) {
            setThinkingProgress(idx, candidatePets.length, pet.name);
            await sleep(250);
            try {
                const aiResult = await askTrainedAI(adopter, pet);
                if (!aiResult.success) { continue; }

                let score = Number(aiResult.probabilities?.Compatible || 0);
                const petSize = (pet.size || "Medium").toLowerCase();
                const wantsSmall = /\b(small|tiny|little|mini|compact)\b/i.test(uiExtra);
                const wantsLarge = /\b(large|big|huge|giant|tall)\b/i.test(uiExtra);

                if (wantsSmall && petSize === "small") { score += 5; }
                if (wantsLarge && petSize === "large") { score += 5; }


                if (uiTimeAway === "High" && (pet.activity_level === "High" || pet.activity_level === "Active")) { score -= 15; }
                if (uiTimeAway === "High" && pet.temperament === "Calm") { score += 5; }

                score = Math.min(99, Math.max(0, Math.round(score)));
                const style = getMatchStyle(score);
                const reasons = [];

                reasons.push(petSpeciesLabel(determinePetSpecies(pet)));
                if (adopter.children === "Yes") {
                    if (/friendly|gentle|calm|sweet/i.test(pet.temperament || pet.characteristics || pet.description || "")) { reasons.push("Good temperament for a family"); }
                }

                const petActNorm = String(pet.activity_level || "").toLowerCase();
                const petActMapped = /low|calm|quiet/.test(petActNorm) ? "Low" : /high|active|energetic/.test(petActNorm) ? "High" : "Medium";
                if (adopter.activity === petActMapped) { reasons.push("Activity level matches your preference"); }

                if (adopter.temperament.toLowerCase() === (pet.temperament || "").toLowerCase()) { reasons.push("Temperament matches your preference"); }
                if (adopter.living_space === "Apartment" && petSize === "small") { reasons.push("Small size can suit apartment living"); }
                if (uiTimeAway === "High" && pet.temperament === "Calm") { reasons.push("Calm nature suits your schedule"); }

                matches.push({
                    ...pet, match_score: score, match_label: style.label, match_color: style.color,
                    match_reasons: reasons.slice(0, 4), ai_prediction: aiResult.prediction, ai_confidence: aiResult.compatibility_score
                });
            } catch (petError) { console.error("AI error for pet:", pet.name, petError); }
        }


        const elapsed = Date.now() - thinkStart;
        if (elapsed < 3500) await sleep(3500 - elapsed);
        await finishThinking();

        matches.sort((a, b) => b.match_score - a.match_score);
        results.innerHTML = ""; results.style.display = "grid";
        const topPets = matches.filter(pet => pet.match_score >= 50).slice(0, 6);

        if (topPets.length === 0) {
            results.innerHTML = `
                <div style="grid-column:1/-1; text-align:center; padding:50px; background:rgba(255,255,255,0.05); border:1px dashed rgba(255,255,255,0.2); border-radius:var(--radius-lg);">
                    <i class="fas fa-paw" style="font-size:50px; color:var(--text-muted); margin-bottom:20px;"></i>
                    <h3 style="color: white;">No strong matches found</h3>
                    <p style="color:var(--text-light);">Try changing your preferences or selecting 'Any'.</p>
                </div>
            `;
        } else {
            topPets.forEach(function(pet) {
                const reasonsHTML = (pet.match_reasons || []).map(reason => `
                    <div style="font-size:0.8rem; font-weight:700; color:var(--text-muted); margin-top:6px; display:flex; align-items:center; gap:6px;">
                        <i class="fas fa-check-circle" style="color:var(--success);"></i> ${escapeHTML(reason)}
                    </div>
                `).join("");

                const card = document.createElement("div");
                card.className = "pet-card";
                card.style.border = "2px solid " + pet.match_color;

                card.innerHTML = `
                    <span class="match-score" style="border:1px solid ${pet.match_color}; color:${pet.match_color};">${pet.match_score}% Match</span>
                    <span class="match-badge" style="background:${pet.match_color};">${escapeHTML(pet.match_label)}</span>
                    <div class="pet-card-img-wrap">
                        <img src="${escapeHTML(pet.display_image)}" class="pet-card-img" alt="${escapeHTML(pet.name)}"
                             onerror="this.onerror=null;this.src='uploads/default.jpg';">
                    </div>

                    <div class="pet-card-content">
                        <h3 class="pet-card-title">${escapeHTML(pet.name)}</h3>
                        <div class="pet-tags" style="margin-bottom: 15px;">
                            <span class="pet-tag"><i class="fas fa-paw"></i> ${escapeHTML(pet.breed)}</span>
                            <span class="pet-tag"><i class="fas fa-ruler"></i> ${escapeHTML(pet.size || "Medium")}</span>
                        </div>

                        <div style="background:var(--bg-main); border-radius:var(--radius-md); padding:15px; margin-bottom:20px; border: 1px solid var(--border-color);">
                            <div style="font-size:0.75rem; font-weight:800; text-transform:uppercase; color:var(--text-light); margin-bottom: 8px;">Why this pet matches</div>
                            ${reasonsHTML}
                        </div>
                        <div style="display:flex; gap:10px; margin-top: auto;">
                            <button class="btn view-apply-btn" style="background:${pet.match_color}; color:white; flex:2;">View Full Profile</button>
                            <button class="btn btn-outline sponsor-ai-btn" style="flex:1;" data-name="${escapeHTML(pet.name)}" title="Sponsor this pet"><i class="fas fa-hand-holding-heart" style="color:var(--danger);"></i></button>
                        </div>
                    </div>
                `;

                card.querySelector(".view-apply-btn").addEventListener("click", function() {
                    openSFModal(
                        pet.id, pet.name, pet.breed, pet.age,
                        pet.safe_gender || pet.gender || "Unknown",
                        pet.size || "Medium", pet.temperament || "Friendly",
                        pet.activity_level || "Moderate", pet.safe_traits || pet.description || "",
                        pet.display_image
                    );
                });

                card.querySelector(".sponsor-ai-btn").addEventListener("click", function(e) {
                    openSponsorModal(e.currentTarget.getAttribute("data-name"));
                });

                results.appendChild(card);
            });
        }

        status.style.display = "flex";
        status.style.background = "rgba(16, 185, 129, 0.1)";
        status.style.borderColor = "#10B981";
        status.style.color = "#34D399";
        status.innerHTML = `<i class="fas fa-check-circle"></i> AI analysis completed. ${topPets.length} recommended pet(s) found.`;
        setTimeout(function() { results.scrollIntoView({ behavior: "smooth", block: "start" }); }, 100);

    } catch (error) {
        stopThinking(false);
        status.style.display = "flex";
        console.error("Pet AI Error:", error);
        status.style.background = "rgba(239, 68, 68, 0.1)";
        status.style.borderColor = "#EF4444";
        status.style.color = "#FCA5A5";
        status.innerHTML = `<i class="fas fa-exclamation-triangle"></i> AI server is unavailable.`;
        alert("Unable to reach the Railway AI service. Please try again later.");
    } finally {
        stopThinking(false);
        btn.disabled = false; btn.style.opacity = "1";
        btn.innerHTML = '<i class="fas fa-magic"></i> Find My Perfect Match via AI';
    }
});

function petSpeciesLabel(species) {
    if (species === "dog") { return "🐾 Dog compatibility analyzed"; }
    if (species === "cat") { return "🐱 Cat compatibility analyzed"; }
    return "🐾 Pet compatibility analyzed";
}


document.addEventListener("DOMContentLoaded", function () {
    const favoriteButtons = document.querySelectorAll(".favorite-btn");
    favoriteButtons.forEach(function (button) {
        button.addEventListener("click", function () {
            button.style.transform = "scale(0.9)";
            setTimeout(function () { button.style.transform = ""; }, 150);
        });
    });
});
</script>

<div id="lostPetModal" class="lost-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="lostModalTitle" onclick="if(event.target===this)closeLostPet()">
    <div class="lost-modal-panel">
        <button type="button" class="lost-modal-close" onclick="closeLostPet()" aria-label="Close"><i class="fas fa-times"></i></button>
        <img id="lostModalImage" class="lost-modal-image" alt="Missing pet photo">
        <div class="lost-modal-body">
            <span class="lost-alert-status"><i class="fas fa-exclamation-circle"></i> MISSING PET ALERT</span>
            <h3 id="lostModalTitle"></h3>
            <div class="lost-modal-info"><i class="fas fa-map-marker-alt"></i><span id="lostModalLocation"></span></div>
            <div class="lost-modal-info"><i class="far fa-clock"></i><span id="lostModalDate"></span></div>
            <p id="lostModalDescription"></p>
            <div id="lostModalContact" class="lost-modal-info"></div>
            <div class="lost-modal-buttons">
                <button type="button" class="lost-action-primary" onclick="reportLostSighting()"><i class="fas fa-map-pin"></i> Report a Sighting</button>
                <button type="button" class="lost-action-secondary" onclick="shareLostPet()"><i class="fas fa-share-alt"></i> Share Alert</button>
            </div>
        </div>
    </div>
</div>
<script>
let selectedLostPet = null;
function showLostPet(button){
    try { selectedLostPet = JSON.parse(button.getAttribute('data-lost-pet')); } catch(e) { return; }
    const pet = selectedLostPet;
    document.getElementById('lostModalTitle').textContent = pet.name || 'Missing Pet';
    document.getElementById('lostModalLocation').textContent = pet.location || 'Location not provided';
    document.getElementById('lostModalDate').textContent = pet.reported ? 'Reported ' + pet.reported : 'Report date unavailable';
    document.getElementById('lostModalDescription').textContent = pet.description || 'No description provided';
    const contact = document.getElementById('lostModalContact');
    contact.textContent = pet.contact ? 'Contact: ' + pet.contact : 'Contact details not provided';
    const img = document.getElementById('lostModalImage');
    img.style.display = pet.image ? 'block' : 'none';
    if(pet.image){img.src=pet.image;img.onerror=()=>{img.style.display='none';};}
    document.getElementById('lostPetModal').classList.add('open');
    document.body.style.overflow='hidden';
}
function closeLostPet(){document.getElementById('lostPetModal').classList.remove('open');document.body.style.overflow='';}
function reportLostSighting(button){
    if(button){try{selectedLostPet=JSON.parse(button.getAttribute('data-lost-pet'));}catch(e){return;}}
    if(!selectedLostPet)return;
    closeLostPet();
    const input=document.querySelector('#community-post-form input[name="post_content"]');
    if(!input){alert('Community posting is currently unavailable.');return;}
    input.value='SIGHTING REPORT: I may have seen '+selectedLostPet.name+' (missing from '+selectedLostPet.location+'). Details: ';
    document.getElementById('community_feed').scrollIntoView({behavior:'smooth',block:'start'});
    setTimeout(()=>{input.focus();input.setSelectionRange(input.value.length,input.value.length);},450);
    alert('Add where and when you saw the pet, then press Share Post to publish your sighting to the Community Board.');
}
async function shareLostPet(){
    if(!selectedLostPet)return;
    const message='Missing pet: '+selectedLostPet.name+'\nLast seen: '+selectedLostPet.location+'\n'+selectedLostPet.description+'\n'+window.location.origin+window.location.pathname+'#lost_found';
    try{
        if(navigator.share){await navigator.share({title:'Missing pet: '+selectedLostPet.name,text:message});}
        else if(navigator.clipboard){await navigator.clipboard.writeText(message);alert('Missing pet details copied. You can now share them.');}
        else{window.prompt('Copy this missing pet alert:',message);}
    }catch(e){if(e.name!=='AbortError')window.prompt('Copy this missing pet alert:',message);}
}
document.addEventListener('keydown',function(e){if(e.key==='Escape')closeLostPet();});
</script>

<div id="dashboardToast" class="dashboard-toast" role="status" aria-live="polite"></div>
<button type="button" id="dashboardToTop" class="dashboard-to-top" aria-label="Back to top" title="Back to top"><i class="fas fa-arrow-up"></i></button>
<script>
(function(){
    const grid=document.getElementById('dashboardPetGrid');
    const search=document.getElementById('dashboardPetSearch');
    const species=document.getElementById('dashboardPetSpecies');
    const size=document.getElementById('dashboardPetSize');
    const count=document.getElementById('dashboardPetCount');
    const empty=document.getElementById('dashboardPetEmpty');
    const reset=document.getElementById('dashboardResetFilters');
    const cards=grid?Array.from(grid.querySelectorAll('.pet-card')):[];
    function filterPets(){
        const query=(search?.value||'').trim().toLowerCase();
        const sp=species?.value||'';
        const sz=size?.value||'';
        let visible=0;
        cards.forEach(card=>{
            const matches=(!query||(card.dataset.petSearch||'').includes(query))&&(!sp||(card.dataset.petSpecies||'')===sp)&&(!sz||(card.dataset.petSize||'')===sz);
            card.hidden=!matches;
            if(matches)visible++;
        });
        if(count)count.textContent=visible+' of '+cards.length+' pets';
        if(empty)empty.hidden=visible!==0||cards.length===0;
    }
    [search,species,size].forEach(control=>{if(control)control.addEventListener(control===search?'input':'change',filterPets);});
    if(reset)reset.addEventListener('click',()=>{search.value='';species.value='';size.value='';filterPets();search.focus();});
    filterPets();
    const toTop=document.getElementById('dashboardToTop');
    function updateScroll(){if(toTop)toTop.classList.toggle('show',window.scrollY>450);}
    window.addEventListener('scroll',updateScroll,{passive:true});updateScroll();
    if(toTop)toTop.addEventListener('click',()=>window.scrollTo({top:0,behavior:'smooth'}));
    const links=Array.from(document.querySelectorAll('.nav-links a[href^="#"]'));
    const sections=links.map(a=>document.getElementById(a.getAttribute('href').slice(1))).filter(Boolean);
    if('IntersectionObserver' in window&&sections.length){
        const observer=new IntersectionObserver(entries=>{
            const active=entries.filter(e=>e.isIntersecting).sort((a,b)=>b.intersectionRatio-a.intersectionRatio)[0];
            if(!active)return;
            links.forEach(a=>{const current=a.getAttribute('href')==='#'+active.target.id;a.classList.toggle('is-current',current);if(current)a.setAttribute('aria-current','location');else a.removeAttribute('aria-current');});
        },{rootMargin:'-18% 0px -62% 0px',threshold:[0,.1,.3]});
        sections.forEach(section=>observer.observe(section));
    }
    document.querySelectorAll('img').forEach(img=>{if(!img.hasAttribute('loading')&&!img.closest('.hero'))img.loading='lazy';});
})();
</script>

<script>
(function(){
  function jumpToTarget(hash, smooth) {
    if (!hash || hash === '#') return;
    const target = document.getElementById(decodeURIComponent(hash.slice(1)));
    if (!target) return;
    const header = document.querySelector('.header');
    const offset = (header ? header.getBoundingClientRect().height : 0) + 14;
    const top = Math.max(0, window.scrollY + target.getBoundingClientRect().top - offset);
    window.scrollTo({top: top, behavior: smooth ? 'smooth' : 'instant'});
  }
  document.querySelectorAll('a[href^="#"]').forEach(function(link){
    link.addEventListener('click', function(event){
      const hash = link.getAttribute('href');
      if (!hash || hash === '#' || !document.getElementById(hash.slice(1))) return;
      event.preventDefault();
      history.pushState(null, '', hash);
      jumpToTarget(hash, true);
    });
  });
  window.addEventListener('hashchange', function(){ jumpToTarget(location.hash, true); });
  window.addEventListener('load', function(){ if(location.hash) setTimeout(function(){jumpToTarget(location.hash, false);}, 80); });
})();
</script>
<script>
(function(){
 const shelters=<?php echo $shelterClientJson ?: '[]'; ?>;
 const list=document.getElementById('shelterFinderList');if(!list)return;
 const search=document.getElementById('shelterSearch'),filter=document.getElementById('shelterFilter'),status=document.getElementById('shelterLocationStatus');
 let userPosition=null, map=null,markers=[],selectedPin=null,smartMode='stray';
 const esc=s=>String(s??'').replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
 const modeInfo=document.getElementById('smartMapModeInfo');
 const pinNavigation=document.getElementById('rescuePinNavigation');
 function chooseMode(mode){smartMode=['shelter','stray','lost'].includes(mode)?mode:'shelter';modeInfo.textContent=smartMode==='shelter'?'Showing admin-approved shelters.':smartMode==='stray'?'Click the map to mark where the animal needs rescue.': 'Click the map to mark where your pet was last seen.';if(map)setTimeout(()=>map.invalidateSize(),250);}
 window.closeRescueMap=function(){};
 window.openSmartMap=function(mode){chooseMode(mode);document.getElementById('report_stray').scrollIntoView({behavior:'smooth',block:'start'});if(map)setTimeout(()=>map.invalidateSize(),350);};
 async function reverseAddress(lat,lng){const url='https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&lat='+encodeURIComponent(lat)+'&lon='+encodeURIComponent(lng);try{const response=await fetch(url,{headers:{'Accept':'application/json'}});if(!response.ok)throw new Error('Address lookup failed');const data=await response.json();return data.display_name||lat.toFixed(6)+', '+lng.toFixed(6);}catch(e){return lat.toFixed(6)+', '+lng.toFixed(6)+' (address unavailable — please edit)';}}
 window.smartMapSetLocation=async function(mode,lat,lng,focus){chooseMode(mode);if(!Number.isFinite(lat)||!Number.isFinite(lng)||Math.abs(lat)>90||Math.abs(lng)>180)throw new Error('Invalid coordinates');if(map){if(routeControl){map.removeControl(routeControl);routeControl=null;}if(selectedPin)map.removeLayer(selectedPin);selectedPin=L.marker([lat,lng],{draggable:true}).addTo(map).bindPopup('Rescue location — tap for directions').openPopup();selectedPin.on('click',()=>showRescueDirections());selectedPin.on('dragend',e=>{const p=e.target.getLatLng();window.smartMapSetLocation(smartMode,p.lat,p.lng,false);});if(focus)map.setView([lat,lng],16);}const addr=await reverseAddress(lat,lng);if(mode==='stray'){document.getElementById('lat').value=lat;document.getElementById('lon').value=lng;document.getElementById('detected-address').value=addr;}else if(mode==='lost'){document.getElementById('lost-lat').value=lat;document.getElementById('lost-lon').value=lng;document.getElementById('lost-last-seen').value=addr;}modeInfo.textContent='Rescue location: '+addr; if(mode==='stray')showRescueDirections();return addr;};

 let routeControl=null;
 function showRescueDirections(){
   if(!selectedPin||!pinNavigation)return;
   const pos=selectedPin.getLatLng();
   const eligible=shelters.filter(s=>valid(s)&&Number(s.rescue_available)===1);
   const rad2=n=>n*Math.PI/180;
   const distance=s=>{const a=rad2(Number(s.latitude)-pos.lat),b=rad2(Number(s.longitude)-pos.lng),q=Math.sin(a/2)**2+Math.cos(rad2(pos.lat))*Math.cos(rad2(Number(s.latitude)))*Math.sin(b/2)**2;return 6371*2*Math.atan2(Math.sqrt(q),Math.sqrt(1-q));};
   eligible.sort((a,b)=>distance(a)-distance(b));
   const destination=pos.lat.toFixed(7)+','+pos.lng.toFixed(7);
   pinNavigation.hidden=false;
   pinNavigation.replaceChildren();
   const title=document.createElement('strong');title.textContent='Directions to rescue location';pinNavigation.appendChild(title);
   if(!eligible.length){const note=document.createElement('p');note.textContent='No verified rescue-ready shelter with coordinates is available. You can still open the rescue location in Google Maps.';pinNavigation.appendChild(note);}
   else{
     const shelter=eligible[0];const note=document.createElement('p');note.textContent='Closest verified rescue-ready shelter: '+shelter.shelter_name+' ('+distance(shelter).toFixed(1)+' km straight-line distance). Road distance may differ.';pinNavigation.appendChild(note);
     const route=document.createElement('button');route.type='button';route.className='btn btn-primary';route.textContent='Show road route on map';route.addEventListener('click',()=>routeToShelter(shelter));pinNavigation.appendChild(route);
     routeToShelter(shelter);
   }
   const link=document.createElement('a');link.className='btn btn-outline';link.style.marginLeft='8px';link.style.marginTop='6px';link.target='_blank';link.rel='noopener noreferrer';
   link.href='https://www.google.com/maps/dir/?api=1&destination='+encodeURIComponent(destination)+(eligible.length?'&origin='+encodeURIComponent(eligible[0].latitude+','+eligible[0].longitude):'');
   link.textContent='Open turn-by-turn directions';pinNavigation.appendChild(link);
 }
 function routeToShelter(s){const output=document.getElementById('rescueRouteStatus');if(!selectedPin){output.textContent='First pin the animal location on the map.';return;}if(!map||typeof L.Routing==='undefined'){output.textContent='Routing service unavailable. Use Directions to open external navigation.';return;}if(!valid(s)){output.textContent='This shelter has no verified map coordinates.';return;}if(routeControl){map.removeControl(routeControl);routeControl=null;}output.textContent='Calculating a road route from '+s.shelter_name+' to the animal...';try{routeControl=L.Routing.control({waypoints:[L.latLng(Number(s.latitude),Number(s.longitude)),selectedPin.getLatLng()],routeWhileDragging:false,addWaypoints:false,draggableWaypoints:false,showAlternatives:false,fitSelectedRoutes:true,createMarker:()=>null,lineOptions:{styles:[{color:'#f59e0b',opacity:.9,weight:6}]}}).addTo(map);routeControl.on('routesfound',e=>{const r=e.routes?.[0];output.textContent=r?'Road route: '+(r.summary.totalDistance/1000).toFixed(1)+' km, estimated '+Math.round(r.summary.totalTime/60)+' min (traffic not included). Verify road conditions.':'No road route returned.';});routeControl.on('routingerror',()=>{output.textContent='Could not calculate a route. Use the shelter Directions link as an alternative.';});}catch(e){output.textContent='Routing unavailable. Use Directions instead.';}}
 const valid=s=>s.latitude!==null&&s.longitude!==null&&s.latitude!==''&&s.longitude!==''&&Number.isFinite(Number(s.latitude))&&Number.isFinite(Number(s.longitude))&&Math.abs(Number(s.latitude))<=90&&Math.abs(Number(s.longitude))<=180;
 const rad=n=>n*Math.PI/180;
 const km=s=>{if(!userPosition||!valid(s))return null;const a=rad(Number(s.latitude)-userPosition.lat),b=rad(Number(s.longitude)-userPosition.lng),q=Math.sin(a/2)**2+Math.cos(rad(userPosition.lat))*Math.cos(rad(Number(s.latitude)))*Math.sin(b/2)**2;return 6371*2*Math.atan2(Math.sqrt(q),Math.sqrt(1-q));};
 function hoursStatus(s){let h={};try{h=JSON.parse(s.opening_hours||'{}')||{};}catch(e){}if(!Object.keys(h).length)return {open:false,label:'Office hours not provided',today:'Schedule unavailable',week:[]};const parts=new Intl.DateTimeFormat('en-US',{timeZone:'Asia/Manila',weekday:'long',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).formatToParts(new Date());const get=t=>parts.find(p=>p.type===t)?.value||'';const day=get('weekday'),now=get('hour')+':'+get('minute'),d=h[day];const open=Boolean(d?.open&&d.from&&d.to&&now>=d.from&&now<d.to);const week=['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'].map(k=>k+': '+(h[k]?.open?h[k].from+' – '+h[k].to:'Closed'));return {open,label:open?'Open now':'Closed now',today:d?.open?d.from+' – '+d.to:'Closed today',week};}
 function score(s){const d=km(s);return (d===null?0:Math.max(0,100-d*2))+(Number(s.rescue_available)?20:0)+(Number(s.available_slots)>0?10:0)+Number(s.average_rating||0)*5;}
 if(typeof L!=='undefined'){
  map=L.map('shelterFinderMap').setView([12.8797,121.774],6);
  const terrainLayer=L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',{attribution:'Map data &copy; OpenStreetMap contributors | Map style &copy; OpenTopoMap (CC-BY-SA)',subdomains:'abc',maxNativeZoom:17,maxZoom:19});
  const streetLayer=L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'&copy; OpenStreetMap contributors',maxZoom:19});
  streetLayer.addTo(map);
  L.control.layers({'Terrain':terrainLayer,'Street':streetLayer},null,{position:'topright',collapsed:true}).addTo(map);
  map.on('click',e=>{window.smartMapSetLocation(smartMode==='lost'?'lost':'stray',e.latlng.lat,e.latlng.lng,false);});
 }else{document.getElementById('shelterFinderMap').textContent='Map could not load. The shelter directory is still available.';}
 let journeyRouteControl=null;
 let journeyLocationMarker=null;
 let journeyWatchId=null;
 let journeyDestination=null;
 let journeyLastRouteAt=0;
 let journeyLastRouteOrigin=null;
 let journeyInstructions=[];
 let journeyActiveStep=-1;
 let journeyRouteGeometry=[];
 let journeyVoiceEnabled=false;
 let journeyTravelMode='car';
 let journeyLastAnnouncement='';
 let journeyPreviewMap=null;
 let journeyPreviewMarker=null;
 let journeyPreviewRouteLayer=null;
 let journeyPreviewDirectionMarker=null;
 let journeyPreviewStartMarker=null;
 const journeyCanSpeak=('speechSynthesis' in window)&&('SpeechSynthesisUtterance' in window);
 function journeySpeak(message){
   if(!journeyVoiceEnabled||!journeyCanSpeak||!message)return;
   try{window.speechSynthesis.cancel();const utterance=new SpeechSynthesisUtterance(message);utterance.lang='en-PH';utterance.rate=.92;utterance.pitch=1;window.speechSynthesis.speak(utterance);}catch(e){}
 }
 function journeyTurnText(step){return String(step?.text||'Continue on the road');}
 function journeyShowCorner(step){
   if(!step||!step.waypoint||!map)return;
   const panel=document.getElementById('journeyCornerPreview');if(!panel)return;
   panel.hidden=false;
   if(!journeyPreviewMap){
     journeyPreviewMap=L.map(panel,{zoomControl:true,scrollWheelZoom:false,attributionControl:true});
     L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'&copy; OpenStreetMap contributors'}).addTo(journeyPreviewMap);
   }
   if(journeyPreviewRouteLayer)journeyPreviewMap.removeLayer(journeyPreviewRouteLayer);
   if(journeyPreviewMarker)journeyPreviewMap.removeLayer(journeyPreviewMarker);
   if(journeyPreviewDirectionMarker)journeyPreviewMap.removeLayer(journeyPreviewDirectionMarker);
   if(journeyPreviewStartMarker)journeyPreviewMap.removeLayer(journeyPreviewStartMarker);
   journeyPreviewRouteLayer=null;journeyPreviewMarker=null;journeyPreviewDirectionMarker=null;journeyPreviewStartMarker=null;
   const pt=[step.waypoint.lat,step.waypoint.lng];
   const route=journeyRouteGeometry;
   if(route.length>=2){
     // Use the actual road geometry, not a straight line across buildings.
     let turnIndex=Number.isInteger(step.index)?Math.max(0,Math.min(route.length-1,step.index)):-1;
     if(turnIndex<0){
       let nearest=Infinity;
       route.forEach((p,i)=>{const d=metersBetween(p,step.waypoint);if(d<nearest){nearest=d;turnIndex=i;}});
     }
     let first=turnIndex,last=turnIndex,covered=0;
     while(first>0&&covered<145){
       covered+=metersBetween(route[first],route[first-1]);first--;
     }
     covered=0;
     while(last<route.length-1&&covered<190){
       covered+=metersBetween(route[last],route[last+1]);last++;
     }
     if(last-first<2){first=Math.max(0,turnIndex-2);last=Math.min(route.length-1,turnIndex+2);}
     const segment=route.slice(first,last+1).map(p=>[p.lat,p.lng]);
     const group=L.layerGroup().addTo(journeyPreviewMap);
     L.polyline(segment,{color:'#fff',weight:12,opacity:.95,lineCap:'round',lineJoin:'round'}).addTo(group);
     L.polyline(segment,{color:'#2563eb',weight:7,opacity:1,lineCap:'round',lineJoin:'round'}).addTo(group);
     journeyPreviewRouteLayer=group;
     journeyPreviewStartMarker=L.circleMarker(segment[0],{radius:7,color:'#fff',weight:3,fillColor:'#16a34a',fillOpacity:1})
       .bindTooltip('Approach from here').addTo(journeyPreviewMap);
     const nextPoint=route[Math.min(route.length-1,turnIndex+Math.max(1,Math.min(4,last-turnIndex)))];
     const from=route[turnIndex];
     if(nextPoint&&metersBetween(from,nextPoint)>1){
       const angle=Math.atan2(nextPoint.lng-from.lng,nextPoint.lat-from.lat)*180/Math.PI;
       const arrow=L.divIcon({className:'journey-route-arrow-icon',html:'<span style="display:flex;align-items:center;justify-content:center;width:34px;height:34px;border:3px solid white;border-radius:50%;background:#2563eb;color:white;font-weight:900;font-size:23px;transform:rotate('+angle+'deg);box-shadow:0 2px 9px #0007">↑</span>',iconSize:[34,34],iconAnchor:[17,17]});
       journeyPreviewDirectionMarker=L.marker([nextPoint.lat,nextPoint.lng],{icon:arrow,interactive:false}).addTo(journeyPreviewMap);
     }
     journeyPreviewMarker=L.circleMarker(pt,{radius:8,color:'#fff',weight:3,fillColor:'#f59e0b',fillOpacity:1})
       .bindTooltip('Turn here: '+journeyTurnText(step)).addTo(journeyPreviewMap);
     const bounds=L.latLngBounds(segment);
     setTimeout(()=>{
       if(!journeyPreviewMap)return;
       journeyPreviewMap.invalidateSize();
       journeyPreviewMap.fitBounds(bounds,{padding:[38,38],maxZoom:18});
     },120);
   }else{
     journeyPreviewMarker=L.circleMarker(pt,{radius:9,color:'#fff',weight:3,fillColor:'#f59e0b',fillOpacity:1}).addTo(journeyPreviewMap);
     journeyPreviewMap.setView(pt,17);
     setTimeout(()=>journeyPreviewMap&&journeyPreviewMap.invalidateSize(),120);
   }
 }
 function journeyUpdateGuidance(){
   if(!userPosition||!journeyInstructions.length||!map)return;
   let nearestIndex=0,nearestDist=Infinity;
   journeyRouteGeometry.forEach((point,i)=>{const d=metersBetween(userPosition,point);if(d<nearestDist){nearestDist=d;nearestIndex=i;}});
   const upcoming=journeyInstructions.map((step,i)=>({...step,stepNumber:i})).find(step=>Number.isInteger(step.index)&&step.index>=nearestIndex+1)
      ||journeyInstructions[journeyInstructions.length-1];
   if(!upcoming)return;
   const stepNumber=upcoming.stepNumber??journeyInstructions.length-1;
   const point=upcoming.waypoint;
   const distance=point?metersBetween(userPosition,point):null;
   const instruction=journeyTurnText(upcoming);
   const nextEl=document.getElementById('journeyNextTurn');
   if(nextEl)nextEl.textContent=(distance!==null?(distance>=1000?(distance/1000).toFixed(1)+' km':Math.round(distance)+' m')+' to next instruction · ':'')+instruction;
   if(stepNumber!==journeyActiveStep){
     journeyActiveStep=stepNumber;
     document.querySelectorAll('#journeySteps li').forEach((el,i)=>el.classList.toggle('journey-current-step',i===stepNumber));
     journeyShowCorner(upcoming);
     journeyLastAnnouncement='';
   }
   if(journeyWatchId===null||distance===null)return;
   let phase=null;
   if(distance<=35)phase='now';else if(distance<=110)phase='100';else if(distance<=330)phase='300';
   if(phase){
     const key=stepNumber+':'+phase;
     if(journeyLastAnnouncement!==key){
       journeyLastAnnouncement=key;
       const prefix=phase==='now'?'Now, ':phase==='100'?'In about 100 meters, ':'In about 300 meters, ';
       journeySpeak(prefix+instruction);
     }
   }
 }

 function journeyMakeModeSelector(){
   const field=document.createElement('fieldset');field.className='journey-mode-selector';
   const legend=document.createElement('legend');legend.textContent='How will you travel?';field.appendChild(legend);
   [['car','🚗 Car'],['motorcycle','🏍️ Motorcycle'],['walk','🚶 Walk'],['train','🚆 Train / Transit']].forEach(([mode,label])=>{
     const button=document.createElement('button');button.type='button';button.className='journey-mode-btn';
     button.textContent=label;button.setAttribute('aria-pressed',String(journeyTravelMode===mode));
     button.addEventListener('click',()=>{
       if(mode==='train'){
         const msg=document.getElementById('journeyModeNotice');
         if(msg)msg.textContent='Train/transit routing needs a public-transit timetable and routing provider. It is not available inside PetRescue yet; no train route will be invented.';
         return;
       }
       if(mode===journeyTravelMode)return;
       journeyTravelMode=mode;
       if(journeyDestination)journeyBuildRoute(journeyDestination,true);
     });field.appendChild(button);
   });
   const note=document.createElement('p');note.id='journeyModeNotice';note.className='shelter-hint';
   note.textContent='Motorcycle uses the car road network as an approximation. Walking requires a separate pedestrian routing service.';
   field.appendChild(note);return field;
 }
 const journeyPanel=document.getElementById('shelterJourneyStatus');
 const journeyMapEl=document.getElementById('shelterFinderMap');
 const metersBetween=(a,b)=>map&&map.distance(L.latLng(a.lat,a.lng),L.latLng(b.lat,b.lng));
 function journeyShowMessage(message){
   journeyPanel.replaceChildren();
   const p=document.createElement('p');p.textContent=message;journeyPanel.appendChild(p);
 }
 function journeyStopTracking(){
   if(journeyWatchId!==null){navigator.geolocation.clearWatch(journeyWatchId);journeyWatchId=null;}
   const button=document.getElementById('journeyTrackingButton');
   if(button){button.textContent='Start live location';button.setAttribute('aria-pressed','false');}
 }
 function journeySetPosition(position){
   userPosition={lat:position.coords.latitude,lng:position.coords.longitude};
   if(map){
     if(!journeyLocationMarker){
       journeyLocationMarker=L.circleMarker([userPosition.lat,userPosition.lng],{radius:8,color:'#2563eb',weight:3,fillColor:'#60a5fa',fillOpacity:1}).addTo(map).bindPopup('Your current location');
     }else journeyLocationMarker.setLatLng([userPosition.lat,userPosition.lng]);
   }
   if(journeyDestination){
     const end={lat:Number(journeyDestination.latitude),lng:Number(journeyDestination.longitude)};
     const remaining=metersBetween(userPosition,end);
     const remainingEl=document.getElementById('journeyRemaining');
     if(remainingEl)remainingEl.textContent=remaining<100?'You are near your destination':(remaining/1000).toFixed(1)+' km straight-line remaining (road distance may differ)';
     if(journeyInstructions.length)journeyUpdateGuidance();
     const now=Date.now();
     if(journeyWatchId!==null&&now-journeyLastRouteAt>30000&&(!journeyLastRouteOrigin||metersBetween(userPosition,journeyLastRouteOrigin)>80)){
       journeyLastRouteAt=now;
       journeyBuildRoute(journeyDestination,false);
     }
   }
 }
 function journeyStartTracking(){
   if(!navigator.geolocation){journeyShowMessage('Your browser does not support GPS location.');return;}
   if(journeyWatchId!==null){journeyStopTracking();return;}
   journeyWatchId=navigator.geolocation.watchPosition(journeySetPosition,err=>{
     journeyStopTracking();
     const msg=err.code===1?'Location permission was denied. Enable location access in your browser.':'Could not update your GPS position. Try again in an open area.';
     const alert=document.getElementById('journeyTrackingMessage');
     if(alert)alert.textContent=msg;
   },{enableHighAccuracy:true,maximumAge:5000,timeout:15000});
   const button=document.getElementById('journeyTrackingButton');
   if(button){button.textContent='Stop live location';button.setAttribute('aria-pressed','true');}
 }
 function journeyRenderRoute(s,route){
   journeyRouteGeometry=(route.coordinates||[]).map(p=>({lat:p.lat,lng:p.lng}));
   journeyInstructions=(route.instructions||[]).map(step=>({...step,waypoint:route.coordinates?.[step.index]||null}));
   journeyLastAnnouncement='';
   journeyActiveStep=-1;
   journeyPanel.replaceChildren();
   const title=document.createElement('h4');title.textContent='Directions to '+s.shelter_name;journeyPanel.appendChild(title);
   const summary=document.createElement('p');
   summary.className='journey-route-summary';
   const modeNames={car:'Car',motorcycle:'Motorcycle',walk:'Walking'};
   summary.textContent=(route.summary.totalDistance/1000).toFixed(1)+' km · '+(journeyTravelMode==='motorcycle'?'Car-road estimate only; motorcycle restrictions and travel time may differ':('about '+Math.max(1,Math.round(route.summary.totalTime/60))+' min '+(journeyTravelMode==='walk'?'walking':'driving')+' estimate (no live traffic)'));
   const modeNote=document.createElement('p');modeNote.className='shelter-hint';
   modeNote.textContent='Travel mode: '+(modeNames[journeyTravelMode]||'Car')+'. Change mode below to calculate a different route.';
   journeyPanel.appendChild(modeNote);
   journeyPanel.appendChild(journeyMakeModeSelector());
   journeyPanel.appendChild(summary);
   const nextTurn=document.createElement('div');nextTurn.id='journeyNextTurn';nextTurn.className='journey-next-turn';
   nextTurn.setAttribute('role','status');nextTurn.textContent='Finding your next turn...';journeyPanel.appendChild(nextTurn);
   const previewTitle=document.createElement('h5');previewTitle.textContent='Upcoming intersection — street map preview';journeyPanel.appendChild(previewTitle);
   const preview=document.createElement('div');preview.id='journeyCornerPreview';preview.className='journey-corner-preview';preview.hidden=true;journeyPanel.appendChild(preview);
   if(journeyPreviewMap){journeyPreviewMap.remove();journeyPreviewMap=null;journeyPreviewMarker=null;journeyPreviewRouteLayer=null;journeyPreviewDirectionMarker=null;journeyPreviewStartMarker=null;}
   const photoNote=document.createElement('p');photoNote.className='shelter-hint';photoNote.textContent='Follow the blue road line. Green = approach, orange = turn here, arrow = direction after the turn. This is a street map, not a photograph.';journeyPanel.appendChild(photoNote);
   const remaining=document.createElement('p');remaining.id='journeyRemaining';remaining.textContent='Follow the blue route on the map.';journeyPanel.appendChild(remaining);
   const buttons=document.createElement('div');buttons.className='journey-buttons';
   const tracking=document.createElement('button');tracking.type='button';tracking.id='journeyTrackingButton';tracking.className='btn btn-primary';
   tracking.textContent=journeyWatchId!==null?'Stop live location':'Start live location';
   tracking.setAttribute('aria-pressed',journeyWatchId!==null?'true':'false');
   tracking.addEventListener('click',journeyStartTracking);buttons.appendChild(tracking);
   const center=document.createElement('button');center.type='button';center.className='btn btn-outline';center.textContent='Center my location';
   center.addEventListener('click',()=>{if(userPosition&&map)map.setView([userPosition.lat,userPosition.lng],Math.max(15,map.getZoom()));});
   buttons.appendChild(center);
   const stop=document.createElement('button');stop.type='button';stop.className='btn btn-outline';stop.textContent='End route';
   stop.addEventListener('click',()=>{
     journeyStopTracking();journeyDestination=null;journeyInstructions=[];journeyRouteGeometry=[];
     if(journeyCanSpeak)window.speechSynthesis.cancel();
     if(journeyPreviewMap){journeyPreviewMap.remove();journeyPreviewMap=null;journeyPreviewMarker=null;journeyPreviewRouteLayer=null;journeyPreviewDirectionMarker=null;journeyPreviewStartMarker=null;}
     if(journeyRouteControl){map.removeControl(journeyRouteControl);journeyRouteControl=null;}
     journeyShowMessage('Navigation ended. Select Navigate Here on a shelter to start again.');
   });buttons.appendChild(stop);
   const voice=document.createElement('button');voice.type='button';voice.className='btn btn-outline';voice.id='journeyVoiceButton';
   voice.textContent=journeyCanSpeak?(journeyVoiceEnabled?'Voice: On':'Voice: Off'):'Voice not supported';voice.disabled=!journeyCanSpeak;
   voice.addEventListener('click',()=>{journeyVoiceEnabled=!journeyVoiceEnabled;voice.textContent=journeyVoiceEnabled?'Voice: On':'Voice: Off';
     if(journeyVoiceEnabled)journeySpeak('Voice guidance enabled. Start live location to hear upcoming turns.');
     else if(journeyCanSpeak)window.speechSynthesis.cancel();});
   buttons.appendChild(voice);
   journeyPanel.appendChild(buttons);
   const trackingMessage=document.createElement('p');trackingMessage.id='journeyTrackingMessage';trackingMessage.className='shelter-hint';
   trackingMessage.textContent='Start live location and turn Voice On to hear turn alerts. Keep this page open, allow GPS access and enable sound. Voice and GPS depend on your browser.';
   journeyPanel.appendChild(trackingMessage);
   const heading=document.createElement('h5');heading.textContent='Step-by-step directions';journeyPanel.appendChild(heading);
   const steps=document.createElement('ol');steps.id='journeySteps';steps.className='journey-steps';
   if(!journeyInstructions.length){
     const li=document.createElement('li');li.textContent='Route is shown on the map, but detailed road instructions are unavailable.';steps.appendChild(li);
   }else{
     journeyInstructions.forEach(step=>{
       const li=document.createElement('li');
       const road=step.road?' onto '+step.road:'';
       const distance=Number.isFinite(step.distance)?' · '+(step.distance>=1000?(step.distance/1000).toFixed(1)+' km':Math.round(step.distance)+' m'):'';
       li.textContent=(step.text||'Continue')+(!step.text?.includes(step.road||'')?road:'')+distance;
       li.addEventListener('click',()=>journeyShowCorner(step));
       li.style.cursor='pointer';li.title='Preview this intersection';
       steps.appendChild(li);
     });
   }
   journeyPanel.appendChild(steps);
   journeySetPosition({coords:{latitude:userPosition.lat,longitude:userPosition.lng}});
   if(journeyInstructions.length)journeyShowCorner(journeyInstructions[0]);
 }
 function journeyBuildRoute(s,focus=true){
   if(!map||typeof L.Routing==='undefined'){journeyShowMessage('Road routing service is temporarily unavailable. Please try again later.');return;}
   if(!userPosition)return;
   if(journeyRouteControl){map.removeControl(journeyRouteControl);journeyRouteControl=null;}
   if(routeControl){map.removeControl(routeControl);routeControl=null;}
   journeyLastRouteOrigin={...userPosition};
   journeyLastRouteAt=Date.now();
   if(focus)journeyShowMessage('Calculating '+journeyTravelMode+' route inside PetRescue to '+s.shelter_name+'...');
   try{
     const routingService=journeyTravelMode==='walk'
       ?L.Routing.osrmv1({serviceUrl:'https://routing.openstreetmap.de/routed-foot/route/v1',profile:'foot'})
       :L.Routing.osrmv1({serviceUrl:'https://router.project-osrm.org/route/v1',profile:'driving'});
     const control=L.Routing.control({
       router:routingService,
       waypoints:[L.latLng(userPosition.lat,userPosition.lng),L.latLng(Number(s.latitude),Number(s.longitude))],
       routeWhileDragging:false,addWaypoints:false,draggableWaypoints:false,
       showAlternatives:false,fitSelectedRoutes:focus,
       createMarker:()=>null,
       lineOptions:{styles:[{color:'#2563eb',opacity:.95,weight:6}]}
     }).addTo(map);
     journeyRouteControl=control;
     control.on('routesfound',e=>{
       if(journeyRouteControl!==control)return;
       const r=e.routes&&e.routes[0];
       if(r)journeyRenderRoute(s,r);
       else journeyShowMessage('No road route was returned for this shelter.');
     });
     control.on('routingerror',()=>{
       if(journeyRouteControl===control){journeyShowMessage('This '+journeyTravelMode+' route is unavailable right now. Try another travel mode or shelter.');journeyPanel.appendChild(journeyMakeModeSelector());}
     });
     if(focus){
       journeyMapEl.scrollIntoView({behavior:'smooth',block:'center'});
       setTimeout(()=>map.invalidateSize(),350);
     }
   }catch(e){journeyShowMessage('Could not display a route. Please try again.');}
 }
 let selectedShelterMarker=null;
 let selectedShelterHalo=null;
 function focusVerifiedShelter(s,scroll=true){
   if(!map||!valid(s)){
     const statusEl=document.getElementById('shelterLocationStatus');
     if(statusEl)statusEl.textContent='This shelter has no valid map coordinates.';
     return false;
   }
   const destination=L.latLng(Number(s.latitude),Number(s.longitude));
   if(selectedShelterHalo){map.removeLayer(selectedShelterHalo);selectedShelterHalo=null;}
   selectedShelterHalo=L.circleMarker(destination,{
     radius:19,color:'#f59e0b',weight:4,fillColor:'#f59e0b',fillOpacity:.16,interactive:false
   }).addTo(map);
   const marker=markers.find(m=>m.getLatLng().distanceTo(destination)<2);
   if(marker){selectedShelterMarker=marker;marker.openPopup();}
   if(userPosition){
     const bounds=L.latLngBounds([userPosition.lat,userPosition.lng],destination);
     map.fitBounds(bounds.pad(.32),{padding:[45,45],maxZoom:16,animate:true});
   }else map.flyTo(destination,16,{duration:.7});
   if(scroll){
     const target=document.getElementById('shelterFinderMap');
     target.scrollIntoView({behavior:'smooth',block:'center'});
     setTimeout(()=>{map.invalidateSize();if(userPosition){map.fitBounds(L.latLngBounds([userPosition.lat,userPosition.lng],destination).pad(.32),{padding:[30,30],maxZoom:16});}else map.setView(destination,16);if(marker)marker.openPopup();},450);
   }
   return true;
 }
 function navigateToShelter(s){
   focusVerifiedShelter(s,true);
   if(!valid(s)){
     journeyShowMessage('This shelter has no verified GPS coordinates, so in-app navigation is unavailable.');
     journeyPanel.scrollIntoView({behavior:'smooth',block:'center'});return;
   }
   if(!userPosition){
     journeyShowMessage('Tap Find Near Me first and allow location access, then select Navigate Here.');
     document.getElementById('locateShelterBtn').scrollIntoView({behavior:'smooth',block:'center'});return;
   }
   journeyStopTracking();
   journeyDestination=s;
   journeyPanel.replaceChildren();
   const title=document.createElement('h4');title.textContent='Directions to '+s.shelter_name;journeyPanel.appendChild(title);
   const intro=document.createElement('p');intro.textContent='Choose how you will travel. Your route will appear here on the PetRescue map.';journeyPanel.appendChild(intro);
   journeyPanel.appendChild(journeyMakeModeSelector());
   const go=document.createElement('button');go.type='button';go.className='btn btn-primary';go.textContent='Show route in PetRescue';
   go.addEventListener('click',()=>journeyBuildRoute(s,true));journeyPanel.appendChild(go);
   // The selected shelter is already highlighted on the shared map.
 }
 function render(){const q=search.value.toLowerCase().trim(),f=filter.value;const rows=shelters.filter(s=>(!q||[s.shelter_name,s.address,s.city,s.province,s.animal_types,s.description].join(' ').toLowerCase().includes(q))&&(f!=='rescue'||Number(s.rescue_available)===1)&&(f!=='slots'||Number(s.available_slots)>0)&&(f!=='open'||hoursStatus(s).open)).sort((a,b)=>userPosition?score(b)-score(a):a.shelter_name.localeCompare(b.shelter_name));
  if(map){markers.forEach(m=>map.removeLayer(m));markers=[];}
  list.innerHTML=rows.length?'':'<div class="shelter-finder-card">No verified shelters match your search. Ask the admin to add and approve shelters.</div>';
  rows.forEach((s,i)=>{
   const d=km(s), rating=s.average_rating===null?'No reviews yet':Number(s.average_rating).toFixed(1)+' / 5 ('+Number(s.rating_count)+' reviews)';
   const location=[s.address,s.city,s.province].filter(Boolean).join(', ');
   const h=hoursStatus(s);
   const rescue=Number(s.rescue_available)===1;
   const slots=Number(s.available_slots);
   const capacity=Number(s.capacity);
   const services=String(s.description||'').split(/\s*,\s*/).map(v=>v.trim()).filter(Boolean);
   const card=document.createElement('article');card.className='shelter-finder-card';
   card.innerHTML=`
    <div class="shelter-card-top">
      <div class="shelter-card-symbol" aria-hidden="true"><i class="fas fa-house-medical-circle-check"></i></div>
      <div class="shelter-card-identity"><span class="shelter-verified-label"><i class="fas fa-circle-check"></i> VERIFIED SHELTER</span><h3>${esc(s.shelter_name)}</h3></div>
    </div>
    <div class="shelter-card-quick">
      <span class="shelter-quick-pill ${h.open?'shelter-open':'shelter-closed'}">${esc(h.label)}</span>
      <span class="shelter-quick-pill ${rescue&&slots>0?'shelter-ready':'shelter-full'}">${rescue&&slots>0?'Rescue slots: '+slots:rescue?'No available slots':'Rescue unavailable'}</span>
      ${d!==null?'<span class="shelter-quick-pill shelter-distance"><i class="fas fa-location-arrow"></i> '+d.toFixed(1)+' km away</span>':''}
    </div>
    <p class="shelter-card-address"><i class="fas fa-location-dot"></i><span>${esc(location||'Address unavailable')}</span></p>
    <div class="shelter-card-primary-actions">
      <button type="button" class="shelter-navigate-main" data-navigate="${Number(s.id)}"><i class="fas fa-diamond-turn-right"></i> Navigate Here</button>
      <button type="button" class="shelter-detail-toggle" aria-expanded="false" aria-controls="shelter-detail-${Number(s.id)}" data-detail-toggle="${Number(s.id)}"><i class="fas fa-circle-info"></i> View Details <i class="fas fa-chevron-down shelter-detail-chevron"></i></button>
    </div>
    <div class="shelter-card-extra" id="shelter-detail-${Number(s.id)}" hidden>
      <div class="shelter-extra-grid">
        <div><span class="shelter-extra-label">Today's hours</span><strong>${esc(h.today)}</strong></div>
        <div><span class="shelter-extra-label">Rating</span><strong>⭐ ${esc(rating)}</strong></div>
        <div><span class="shelter-extra-label">Animal types</span><strong>${esc(s.animal_types||'Not specified')}</strong></div>
        <div><span class="shelter-extra-label">Rescue capacity</span><strong>${slots} / ${capacity} available slots</strong></div>
      </div>
      <details class="shelter-week-details"><summary>Weekly opening hours</summary><div>${h.week.map(v=>'<p>'+esc(v)+'</p>').join('')}</div></details>
      ${services.length?'<div class="shelter-extra-services"><span class="shelter-extra-label">Services offered</span><div class="shelter-service-tags">'+services.map(service=>'<span class="shelter-service-tag"><i class="fas fa-circle-check"></i> '+esc(service)+'</span>').join('')+'</div></div>':''}
      ${s.contact_number||s.contact_email?'<div class="shelter-extra-contact"><span class="shelter-extra-label">Contact</span>'+(s.contact_number?'<a href="tel:'+esc(String(s.contact_number).replace(/[^+0-9]/g,''))+'">'+esc(s.contact_number)+'</a>':'')+(s.contact_email?'<a href="mailto:'+esc(s.contact_email)+'">'+esc(s.contact_email)+'</a>':'')+'</div>':''}
      <div class="shelter-card-actions"><button type="button" data-rate="${Number(s.id)}">Rate / Review</button>${valid(s)?'<button type="button" data-show="'+Number(s.id)+'">Show on Map</button><button type="button" data-route="'+Number(s.id)+'">Route to Rescue</button>':''}</div>
    </div>`;
   list.appendChild(card);
   if(map&&valid(s)){const m=L.marker([Number(s.latitude),Number(s.longitude)]).addTo(map).bindPopup('<strong>'+esc(s.shelter_name)+'</strong><div>'+esc(s.city+', '+s.province)+'</div>');markers.push(m);card.querySelector('[data-show]')?.addEventListener('click',()=>focusVerifiedShelter(s,true));}
   const identity=card.querySelector('.shelter-card-identity');
   if(identity&&valid(s)){identity.setAttribute('role','button');identity.setAttribute('tabindex','0');identity.setAttribute('aria-label','Show '+s.shelter_name+' on the map');identity.addEventListener('click',()=>focusVerifiedShelter(s,true));identity.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();focusVerifiedShelter(s,true);}});}
   card.querySelector('[data-detail-toggle]')?.addEventListener('click',()=>{
     const detail=card.querySelector('.shelter-card-extra');const button=card.querySelector('[data-detail-toggle]');
     detail.hidden=!detail.hidden;button.setAttribute('aria-expanded',String(!detail.hidden));
     button.innerHTML=detail.hidden?'<i class="fas fa-circle-info"></i> View Details <i class="fas fa-chevron-down shelter-detail-chevron"></i>':'<i class="fas fa-chevron-up"></i> Hide Details';
   });
   card.querySelector('[data-route]')?.addEventListener('click',()=>routeToShelter(s));
   card.querySelector('[data-navigate]')?.addEventListener('click',()=>navigateToShelter(s));
   card.querySelector('[data-rate]').addEventListener('click',()=>{document.getElementById('reviewShelterId').value=s.id;document.getElementById('shelterReviewTitle').textContent='Rate '+s.shelter_name;document.getElementById('shelterReviewPanel').hidden=false;document.getElementById('shelterReviewPanel').scrollIntoView({behavior:'smooth',block:'center'});});
  });
  if(map&&journeyDestination&&valid(journeyDestination)){const destination=L.latLng(Number(journeyDestination.latitude),Number(journeyDestination.longitude));const active=markers.find(m=>m.getLatLng().distanceTo(destination)<2);if(active)selectedShelterMarker=active;}
 }
 search.addEventListener('input',render);filter.addEventListener('change',render);
 document.getElementById('locateShelterBtn').addEventListener('click',()=>{if(!navigator.geolocation){status.textContent='Location is not supported by this browser.';return;}status.textContent='Requesting your location...';navigator.geolocation.getCurrentPosition(p=>{userPosition={lat:p.coords.latitude,lng:p.coords.longitude};status.textContent='Nearby shelters are now ranked by location, rescue availability, available slots and ratings.';journeySetPosition(p);if(map){map.setView([userPosition.lat,userPosition.lng],10);map.invalidateSize();}render();if(journeyDestination)focusVerifiedShelter(journeyDestination,false);},()=>{status.textContent='Location access was denied or unavailable. You can still search all verified shelters.';},{enableHighAccuracy:false,timeout:12000,maximumAge:300000});});
 document.getElementById('detected-address')?.addEventListener('input',()=>{document.getElementById('lat').value='';document.getElementById('lon').value='';});
 document.getElementById('lost-last-seen')?.addEventListener('input',()=>{document.getElementById('lost-lat').value='';document.getElementById('lost-lon').value='';});
 render();setInterval(render,60000);setTimeout(()=>map&&map.invalidateSize(),300);
})();
</script>
<script>
function closeNotificationPanel(){
    const menu=document.getElementById('notificationMenu');
    const panel=document.getElementById('notificationPanel');
    const trigger=document.getElementById('notificationTrigger');
    if(!menu||!panel||!trigger)return;
    panel.hidden=true;
    menu.classList.remove('open');
    trigger.setAttribute('aria-expanded','false');
}
function toggleNotificationPanel(event){
    if(event)event.stopPropagation();
    const panel=document.getElementById('notificationPanel');
    const trigger=document.getElementById('notificationTrigger');
    if(!panel||!trigger)return;
    const opening=panel.hidden;
    panel.hidden=!opening;
    trigger.setAttribute('aria-expanded',opening?'true':'false');
}
function openNotificationPanel(){
    const panel=document.getElementById('notificationPanel');
    const trigger=document.getElementById('notificationTrigger');
    if(!panel||!trigger)return;
    panel.hidden=false;
    trigger.setAttribute('aria-expanded','true');
    trigger.focus();
}
document.addEventListener('click',function(event){
    const menu=document.getElementById('notificationMenu');
    if(menu&&!menu.contains(event.target))closeNotificationPanel();
});
document.addEventListener('keydown',function(event){if(event.key==='Escape')closeNotificationPanel();});
</script>
</body> 
</html>
