<?php
session_start();
if (!isset($_SESSION['email'])) {
    header("Location: index.php");
    exit();
}

// Handle POST requests (insert, archive, restore, delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mysqli = new mysqli("localhost", "root", "", "student_list");
    if ($mysqli->connect_error) {
        die("DB connect error: " . $mysqli->connect_error);
    }

    // Create logs table if not exists
    $mysqli->query("CREATE TABLE IF NOT EXISTS logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        action VARCHAR(50) NOT NULL,
        details TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Create notifications table if not exists
    $mysqli->query("CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        type VARCHAR(50) NOT NULL,
        message TEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        is_read TINYINT(1) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // --- NEW: update record via AJAX or form ---
    if (isset($_POST['updateRecord'])) {
        $id = (int)($_POST['id'] ?? 0);
        $date = $_POST['date'] ?? null;
        $name = $_POST['name'] ?? '';
        $section = $_POST['section'] ?? '';
        $violation_type = $_POST['violation_type'] ?? '';
        $offense = $_POST['offense'] ?? '';
        $remarks = $_POST['remarks'] ?? '';
        $action_taken = $_POST['action_taken'] ?? '';

        // Fetch current values so we can describe changed fields
        $currentStmt = $mysqli->prepare("SELECT date, name, section, violation_type, offense, remarks, action_taken FROM students WHERE id = ?");
        $currentStmt->bind_param("i", $id);
        $currentStmt->execute();
        $currentResult = $currentStmt->get_result();
        $currentRow = $currentResult ? $currentResult->fetch_assoc() : null;
        $currentStmt->close();

        $changes = [];
        if ($currentRow) {
            if ($currentRow['date'] !== $date) {
                $changes[] = "Date: '{$currentRow['date']}' → '{$date}'";
            }
            if ($currentRow['name'] !== $name) {
                $changes[] = "Name: '{$currentRow['name']}' → '{$name}'";
            }
            if ($currentRow['section'] !== $section) {
                $changes[] = "Section: '{$currentRow['section']}' → '{$section}'";
            }
            if ($currentRow['violation_type'] !== $violation_type) {
                $changes[] = "Violation type: '{$currentRow['violation_type']}' → '{$violation_type}'";
            }
            if ($currentRow['offense'] !== $offense) {
                $changes[] = "Offense: '{$currentRow['offense']}' → '{$offense}'";
            }
            if ($currentRow['remarks'] !== $remarks) {
                $changes[] = "Remarks: '{$currentRow['remarks']}' → '{$remarks}'";
            }
            if ($currentRow['action_taken'] !== $action_taken) {
                $changes[] = "Action taken: '{$currentRow['action_taken']}' → '{$action_taken}'";
            }
        }

        $stmt = $mysqli->prepare("UPDATE students SET date = ?, name = ?, section = ?, violation_type = ?, offense = ?, remarks = ?, action_taken = ? WHERE id = ?");
        $stmt->bind_param("sssssssi", $date, $name, $section, $violation_type, $offense, $remarks, $action_taken, $id);
        if (!$stmt->execute()) {
            echo json_encode(['success' => false, 'error' => $stmt->error]);
        } else {
            $logStmt = $mysqli->prepare("INSERT INTO logs (action, details) VALUES ('edit', ?)");
            $logDetails = "Edited student ID: $id";
            if (!empty($changes)) {
                $logDetails .= "; " . implode('; ', $changes);
            }
            $logStmt->bind_param("s", $logDetails);
            $logStmt->execute();
            $logStmt->close();

            $notifStmt = $mysqli->prepare("INSERT INTO notifications (type, message) VALUES (?, ?)");
            $notifMessage = "Student ID $id updated: " . (empty($changes) ? 'no visible data changes' : implode('; ', $changes));
            $notifType = 'student_edit';
            $notifStmt->bind_param("ss", $notifType, $notifMessage);
            $notifStmt->execute();
            $notifStmt->close();

            echo json_encode(['success' => true]);
        }
        $stmt->close();
        $mysqli->close();
        exit();
    }

    // Add new record
    if (isset($_POST['addRecord'])) {
        $date = $_POST['date'] ?? null;
        $name = $_POST['name'] ?? '';
        $section = $_POST['section'] ?? '';
        $violation_type = $_POST['violation_type'] ?? '';
        $offense = $_POST['offense'] ?? '';
        $remarks = $_POST['remarks'] ?? '';
        $action_taken = $_POST['action_taken'] ?? '';

        // Calculate next ID
        $result = $mysqli->query("SELECT COALESCE(MAX(id), 0) + 1 as new_id FROM students");
        $newId = $result->fetch_assoc()['new_id'];
        $result->free();

        $stmt = $mysqli->prepare("INSERT INTO students (id, date, name, section, violation_type, offense, remarks, action_taken, archived) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)");
        $stmt->bind_param("isssssss", $newId, $date, $name, $section, $violation_type, $offense, $remarks, $action_taken);
        if (!$stmt->execute()) {
            error_log('Student insert failed: ' . $stmt->error);
            die("Insert failed: " . $stmt->error);
        }
        $stmt->close();

        // Log the add action
        $logStmt = $mysqli->prepare("INSERT INTO logs (action, details) VALUES ('add', ?)");
        $logDetails = "Added student: $name (ID: $newId)";
        $logStmt->bind_param("s", $logDetails);
        $logStmt->execute();
        $logStmt->close();

        // ensure notifications table exists, then insert notification
        $mysqli->query(
            "CREATE TABLE IF NOT EXISTS notifications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                type VARCHAR(50) NOT NULL,
                message TEXT NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                is_read TINYINT(1) NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        $check = $mysqli->query("SHOW TABLES LIKE 'notifications'");
        if ($check && $check->num_rows > 0) {
            $notifStmt = $mysqli->prepare("INSERT INTO notifications (type, message) VALUES (?, ?)");
            if ($notifStmt) {
                $message = "New student added: " . $name . " (ID: " . (int)$newId . ")";
                $type = "new_student";
                $notifStmt->bind_param("ss", $type, $message);
                if (!$notifStmt->execute()) {
                    error_log('Notification insert failed: ' . $notifStmt->error);
                }
                $notifStmt->close();
            } else {
                error_log('Prepare notification failed: ' . $mysqli->error);
            }
        }
        if ($check) $check->free();

        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }

    // Archive a record
    if (isset($_POST['archive_id'])) {
        $archiveId = (int) $_POST['archive_id'];
        $stmt = $mysqli->prepare("UPDATE students SET archived = 1 WHERE id = ?");
        $stmt->bind_param("i", $archiveId);
        $stmt->execute();
        $logStmt = $mysqli->prepare("INSERT INTO logs (action, details) VALUES ('archive', ?)");
        $logDetails = "Archived student ID: $archiveId";
        $logStmt->bind_param("s", $logDetails);
        $logStmt->execute();
        $logStmt->close();
        $stmt->close();
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }

    // Restore from archive
    if (isset($_POST['restore_id'])) {
        $restoreId = (int) $_POST['restore_id'];
        $stmt = $mysqli->prepare("UPDATE students SET archived = 0 WHERE id = ?");
        $stmt->bind_param("i", $restoreId);
        $stmt->execute();
        $logStmt = $mysqli->prepare("INSERT INTO logs (action, details) VALUES ('restore', ?)");
        $logDetails = "Restored student ID: $restoreId";
        $logStmt->bind_param("s", $logDetails);
        $logStmt->execute();
        $logStmt->close();
        $stmt->close();
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }

    // Permanently delete from archive
    if (isset($_POST['delete_id'])) {
        $deleteId = (int) $_POST['delete_id'];
        $stmt = $mysqli->prepare("DELETE FROM students WHERE id = ?");
        $stmt->bind_param("i", $deleteId);
        $stmt->execute();
        $stmt->close();

        // Renumber IDs to be sequential
        $mysqli->query("SET @new_id = 0");
        $mysqli->query("UPDATE students SET id = (@new_id := @new_id + 1) ORDER BY id");

        // Reset auto-increment
        $result = $mysqli->query("SELECT MAX(id) FROM students");
        if ($result) {
            $maxId = $result->fetch_row()[0] ?? 0;
            $mysqli->query("ALTER TABLE students AUTO_INCREMENT = " . ($maxId + 1));
            $result->free();
        }

        // Log the delete action
        $logStmt = $mysqli->prepare("INSERT INTO logs (action, details) VALUES ('delete', ?)");
        $logDetails = "Permanently deleted student ID: $deleteId";
        $logStmt->bind_param("s", $logDetails);
        $logStmt->execute();
        $logStmt->close();

        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }

    $mysqli->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Student Record</title>

<style>
body {
  font-family: Arial, sans-serif;
  margin: 0;
  background: #0052B2;
}
.container {
  display: flex;
  height: 100vh;
}
.sidebar {
  background: #2176bf;
  width: 250px;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding-top: 30px;
  position: relative;
}
.avatar {
  width: 100px; height: 100px;
  background: #fff;
  border-radius: 50%;
  margin-bottom: 12px;
  display: flex; align-items: center; justify-content: center;
}
.avatar span {
  font-size: 54px;
  color: #2176bf;
}
.sidebar h3, .name h1, .name h2 {
  color: #fff;
  text-align: center;
  margin: 0;
}
.sidebar hr {
  width: 70%;
  border: 1px solid #1661a1;
  margin: 10px 0 20px 0;
}
.sidebar button, .sidebar .logout {
  width: 90%; margin: 10px 0; padding: 14px 0;
  border-radius: 10px; border: none;
  font-size: 1.1em; font-weight: bold;
  cursor: pointer; transition: background 0.5s;
}
.sidebar button.selected, .sidebar button:hover {
  background: #fff; color: #2176bf;
}
.sidebar button {
  background: #0859b7; color: #fff;
}
.sidebar .logout {
  position: absolute; bottom: 20px; left: 50%;
  transform: translateX(-50%);
  background: #0859b7; color: #fff;
  display: flex; align-items: center; justify-content: center;
}
.sidebar .logout span {
  margin-right: 8px;
}
.main {
  flex: 1;
  background: #fff;
  border-left: 1px solid #1661a1;
  display: flex;
  flex-direction: column;
  overflow-y: auto;
}
.header {
  display: flex; align-items: center;
  background: #0052B2;
  padding: 18px 20px 10px 12px;
}
.header .tab {
  background: #fff; color: #2176bf;
  padding: 12px 28px; border-radius: 9px 9px 0 0;
  margin-right: 20px; font-weight: bold;
}
.header .search-bar {
  flex: .6; margin-left: auto; margin-right: 0px;
}
.header .filters {
  margin-left: 20px;
}
.header select {
  padding: 8px 12px; font-size: 1em;
  border-radius: 8px; border: none; outline: none;
  background: #f7f7f7;
}
.header input[type="text"] {
  width: 90%; padding: 8px 16px; font-size: 1em;
  border-radius: 8px; border: none; outline: none;
  background: #f7f7f7;
}
.header .notify {
  font-size: 1.6em; color: #fff; position: relative; cursor: pointer;
}

/* Notification dropdown tweaks */
#notifyDropdown .notif-item { padding:10px 8px; border-bottom:1px solid #f2f2f2; font-size:0.95rem; color:#333; }
#notifyDropdown .notif-item time { display:block; font-size:0.8rem; color:#999; margin-top:6px; }

/* Table and forms */
.table-section {
  flex: 1;
  overflow-y: auto;
}
table {
  width: 100%; border-collapse: collapse;
  background: #fff;
}
th, td {
  border: 1px solid #c9c9c9;
  padding: 7px 8px; text-align: center;
}
.editable-cell {
  cursor: pointer;
}
.editable-cell:hover {
  background: rgba(2, 100, 200, 0.06);
}
th {
  background: #1276b6;
  color: #fff;
}
td input, td select {
  width: 98%; padding: 2px 5px;
  border: none; background: none;
  outline: none; text-align: center;
}
.delete-btn, .restore-btn {
  border: none; border-radius: 6px;
  padding: 6px 11px; cursor: pointer;
  font-weight: bold;
}
.delete-btn {
  background: #f4282f; color: #fff;
  padding:6px 10px;
}
.restore-btn {
  background: #16d05f; color: #fff;
}

/* Sections */
#addRecordSection {
  flex: 1;
  display: block;
}
#archiveSection, #reportSection, #printSection, #historySection {
  flex: 1;
  display: none;
}

/* History table styling */
#historySection .table-section {
  padding: 20px;
}
#historySection table {
  min-width: 780px;
}
#historySection tbody tr:nth-child(even) {
  background: #f8fbff;
}
#historySection td.details,
#historySection th.details {
  text-align: left;
  max-width: 420px;
  white-space: normal;
  word-break: break-word;
}

/* Modal */
.modal-bg {
  position: fixed; top: 0; left: 0;
  width: 100vw; height: 100vh;
  display: none; align-items: center; justify-content: center;
  background: rgba(0,0,0,0.10); z-index: 1000;
}
.modal-bg.show {
  display: flex;
}
.modal-card {
  background: #fff; border-radius: 12px;
  box-shadow: 0 2px 18px rgba(0,0,0,0.11);
  padding: 38px; min-width: 335px;
}
.modal-card h2 {
  margin-top:0;
  color: #f4282f;
}
.modal-actions {
  display:flex;
  gap:18px;
  margin-top:10px;
}
.btn-cancel, .btn-logout, .btn-delete {
  border-radius:7px;
  padding:11px 38px;
  font-weight:bold;
  cursor:pointer;
}
.btn-cancel {
  background:#fff;
  border:2px solid #e8e8e8;
  color: #222;
}
.btn-logout, .btn-delete {
  background:#1661a1;
  color:#fff;
  border:none;
}
</style>
</head>

<body>
<div class="container">
  <div class="sidebar">
    <div class="avatar"><span>👤</span></div>
    <div class="name">
      <h1>Welcome!</h1>
      <h2><?= htmlspecialchars($_SESSION['name'] ?? $_SESSION['email'] ?? 'User'); ?></h2>
    </div>
    <hr>
    <button class="selected" onclick="showSection('addRecordSection')">Students</button>
    <button onclick="showSection('reportSection')">Report</button>
    <button onclick="showSection('printSection')">Print PDF</button>
    <button onclick="showSection('archiveSection')">Archive</button>
    <button onclick="showSection('historySection')">History Logs</button>
    <button class="logout" onclick="openLogoutModal()"><span>➜</span> Logout</button>
  </div>

  <div class="main">

    <!-- SHARED NOTIFICATION BELL (outside all sections, always visible) -->
    <div id="notifyBell" class="notifyBtn" tabindex="0" aria-haspopup="true" aria-expanded="false" style="position:fixed;top:20px;right:20px;cursor:pointer;z-index:150;">
      <span style="font-size:24px;">🔔</span>
      <span id="notifyCount" style="background:#ff3b30;color:#fff;font-weight:700;border-radius:12px;padding:2px 7px;font-size:12px;position:absolute;top:-8px;right:-10px;display:none;">0</span>

      <div id="notifyDropdown" style="display:none;position:absolute;right:0;top:40px;width:320px;background:#fff;border:1px solid #e6e6e6;border-radius:8px;box-shadow:0 8px 20px rgba(0,0,0,0.08);z-index:200;padding:8px;">
        <div id="notifyList" style="max-height:320px;overflow:auto;"></div>
        <div style="text-align:center;padding-top:8px;">
          <button id="markAllReadBtn" style="background:#1276b6;color:#fff;border:none;padding:8px 12px;border-radius:6px;cursor:pointer;">Mark all read</button>
        </div>
      </div>
    </div>

    <!-- ADD RECORD SECTION -->
    <div id="addRecordSection">
      <div class="header">
        <div class="tab">Students List</div>
        <div class="filters">
          <select id="courseFilter" onchange="filterTable()">
            <option value="">All Courses</option>
            <option value="BSIT">BSIT</option>
            <option value="BSOM">BSOM</option>
            <option value="BSHM">BSHM</option>
            <option value="BSTM">BSTM</option>
          </select>
        </div>
        <div class="search-bar">
          <input type="text" placeholder="Search" id="searchInput" oninput="filterTable()" />
        </div>
      </div>

      <form method="POST" action="">
        <input type="hidden" name="action" value="create" />
        <div class="table-section">
          <table id="studentsTable">
            <thead>
              <tr>
                <th>ID</th>
                <th>Date</th>
                <th>Name</th>
                <th>Section</th>
                <th>Type of Violation</th>
                <th>Offense</th>
                <th>Remarks</th>
                <th>Action Taken</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td style="font-weight:regular;">#</td>
                <td><input type="date" name="date" required></td>
                <td><input type="text" name="name" placeholder="Name" required></td>
                <td><input type="text" name="section" placeholder="ex. BSIT" required></td>
                <td><input type="text" name="violation_type" placeholder="Type of Violation" required></td>
                <td><input type="text" name="offense" placeholder="ex. 1st Offense" required></td>
                <td><input type="text" name="remarks" placeholder="Remarks" required></td>
                <td><input type="text" name="action_taken" placeholder="Action Taken" required></td>
                <td><button type="submit" name="addRecord" style="background:#16d05f;color:#fff;border:none;padding:6px 10px;border-radius:6px;">Add</button></td>
              </tr>

              <?php
              $mysqli = new mysqli("localhost", "root", "", "student_list");
              if ($mysqli->connect_error) {
                  die("Connection failed: " . $mysqli->connect_error);
              }
              $query = "SELECT * FROM students WHERE archived = 0 ORDER BY id DESC";
              $result = $mysqli->query($query);
              while ($row = $result->fetch_assoc()) {
                  $id = (int)$row['id'];
                  $dDate = htmlspecialchars($row['date'], ENT_QUOTES);
                  $dName = htmlspecialchars($row['name'], ENT_QUOTES);
                  $dSection = htmlspecialchars($row['section'], ENT_QUOTES);
                  $dViolation = htmlspecialchars($row['violation_type'], ENT_QUOTES);
                  $dOffense = htmlspecialchars($row['offense'], ENT_QUOTES);
                  $dRemarks = htmlspecialchars($row['remarks'], ENT_QUOTES);
                  $dAction = htmlspecialchars($row['action_taken'], ENT_QUOTES);
                  
                  echo "<tr data-id='{$id}' data-date='{$dDate}' data-name='{$dName}' data-section='{$dSection}' data-violation_type='{$dViolation}' data-offense='{$dOffense}' data-remarks='{$dRemarks}' data-action_taken='{$dAction}'>";
                  echo "<td>{$id}</td>";
                  echo "<td>" . htmlspecialchars($row['date']) . "</td>";
                  echo "<td class='editable-cell' onclick='onStudentNameClick(this)'>" . htmlspecialchars($row['name']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['section']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['violation_type']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['offense']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['remarks']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['action_taken']) . "</td>";
                  echo "<td style='display:none;'></td>";
                  echo "</tr>";
              }
              $mysqli->close();
              ?>
            </tbody>
          </table>
        </div>
      </form>

    <!-- Hidden archive form (submitted by modal) -->
    <form id="archiveForm" method="POST" style="display:none;">
      <input type="hidden" name="archive_id" id="archive_id_input" value="">
    </form>
    
    <!-- Archive Confirmation Modal -->
    <div class="modal-bg" id="archiveModal">
      <div class="modal-card">
        <h2>Archive Student</h2>
        <p>Are you sure you want to archive this student?</p>
        <div class="modal-actions">
          <button class="btn-cancel" type="button" onclick="closeArchiveModal()">Cancel</button>
          <button class="btn-delete" type="button" onclick="submitArchive()">Archive</button>
        </div>
      </div>
    </div>

    <!-- Edit Modal (place near other modals, e.g., after Archive Confirmation Modal) -->
    <div class="modal-bg" id="editModal">
      <div class="modal-card">
        <h2>Edit Student</h2>
        <form id="editForm">
          <input type="hidden" name="id" id="edit_id" data-original-id="" />
          <div style="display:flex;flex-direction:column;gap:10px;">
            <input type="date" name="date" id="edit_date" required />
            <input type="text" name="name" id="edit_name" placeholder="Name" required />
            <input type="text" name="section" id="edit_section" placeholder="Section" required />
            <input type="text" name="violation_type" id="edit_violation_type" placeholder="Type of Violation" required />
            <input type="text" name="offense" id="edit_offense" placeholder="Offense" required />
            <input type="text" name="remarks" id="edit_remarks" placeholder="Remarks" required />
            <input type="text" name="action_taken" id="edit_action_taken" placeholder="Action Taken" required />
          </div>
          <div class="modal-actions" style="margin-top:18px;">
            <button class="btn-cancel" type="button" onclick="closeEditModal()">Cancel</button>
            <button class="btn-delete" type="button" onclick="submitArchiveFromModal()" style="background:#f4282f;">Archive</button>
            <button class="btn-delete" type="submit">Save</button>
          </div>
        </form>
      </div>
    </div>
    </div>

    <!-- ARCHIVE SECTION -->
    <div id="archiveSection" style="display:none;">
      <div class="header">
        <div class="tab">Archive</div>
        <div class="filters">
          <select id="archiveCourseFilter" onchange="filterArchiveTable()">
            <option value="">All Courses</option>
            <option value="BSIT">BSIT</option>
            <option value="BSOM">BSOM</option>
            <option value="BSHM">BSHM</option>
            <option value="BSTM">BSTM</option>
          </select>
        </div>
        <div class="search-bar">
          <input type="text" placeholder="Search Archive" id="archiveSearchInput" oninput="filterArchiveTable()" />
        </div>
      </div>

      <div class="table-section">
        <table id="archiveTable">
          <thead>
            <tr>
              <th>ID</th>
              <th>Date</th>
              <th>Name</th>
              <th>Section</th>
              <th>Type of Violation</th>
              <th>Offense</th>
              <th>Remarks</th>
              <th>Action Taken</th>
              <th>Options</th>
            </tr>
          </thead>
          <tbody>
            <?php
            $mysqli = new mysqli("localhost", "root", "", "student_list");
            if ($mysqli->connect_error) {
                die("Connection failed: " . $mysqli->connect_error);
            }
            $query = "SELECT * FROM students WHERE archived = 1 ORDER BY id DESC";
            $result = $mysqli->query($query);
            while($row = $result->fetch_assoc()) {
                $id = (int)$row['id'];
                echo "<tr>";
                echo "<td>{$id}</td>";
                echo "<td>" . htmlspecialchars($row['date']) . "</td>";
                echo "<td>" . htmlspecialchars($row['name']) . "</td>";
                echo "<td>" . htmlspecialchars($row['section']) . "</td>";
                echo "<td>" . htmlspecialchars($row['violation_type']) . "</td>";
                echo "<td>" . htmlspecialchars($row['offense']) . "</td>";
                echo "<td>" . htmlspecialchars($row['remarks']) . "</td>";
                echo "<td>" . htmlspecialchars($row['action_taken']) . "</td>";
                echo "<td style='display:flex;gap:8px;justify-content:center;align-items:center;'>";
                echo "<form method='POST' style='margin:0;'><input type='hidden' name='restore_id' value='{$id}'><button type='submit' class='restore-btn'>Restore</button></form>";
                echo "<form method='POST' style='margin:0;' onsubmit='return confirm(\"Permanently delete this record?\");'><input type='hidden' name='delete_id' value='{$id}'><button type='submit' class='delete-btn'>Delete</button></form>";
                echo "</td>";
                echo "</tr>";
            }
            $mysqli->close();
            ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- REPORT SECTION -->
    <div id="reportSection" style="display:none;">
      <div class="header">
        <div class="tab">Report</div>
        <div class="filters">
          <select id="reportCourseFilter" onchange="filterReportTable()">
            <option value="">All Courses</option>
            <option value="BSIT">BSIT</option>
            <option value="BSOM">BSOM</option>
            <option value="BSHM">BSHM</option>
            <option value="BSTM">BSTM</option>
          </select>
        </div>
        <div class="search-bar">
          <input type="text" placeholder="Search" id="reportSearchInput" oninput="filterReportTable()" />
        </div>
      </div>

      <form method="POST" action="">
        <input type="hidden" name="action" value="create" />
        <div class="table-section">
          <table id="reportTable">
            <thead>
              <tr>
                <th>ID</th>
                <th>Date</th>
                <th>Name</th>
                <th>Section</th>
                <th>Type of Violation</th>
                <th>Offense</th>
                <th>Remarks</th>
                <th>Action Taken</th>
              </tr>
            </thead>
            <tbody>
              <?php
              $mysqli = new mysqli("localhost", "root", "", "student_list");
              if ($mysqli->connect_error) {
                  die("Connection failed: " . $mysqli->connect_error);
              }
              $query = "SELECT * FROM students WHERE archived = 0 ORDER BY id DESC";
              $result = $mysqli->query($query);
              while ($row = $result->fetch_assoc()) {
                  $id = (int)$row['id'];
                  echo "<tr>";
                  echo "<td>{$id}</td>";
                  echo "<td>" . htmlspecialchars($row['date']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['name']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['section']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['violation_type']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['offense']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['remarks']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['action_taken']) . "</td>";
                  echo "</tr>";
              }
              $mysqli->close();
              ?>
            </tbody>
          </table>
        </div>
      </form>
    </div>

    <!-- PRINT SECTION -->
    <div id="printSection" style="display:none;">
      <div class="header">
        <div class="tab">Print PDF</div>
        <div class="search-bar"></div>
      </div>

      <img src="Do.png" alt="Admission Slip" style="padding: 25px; max-width:450px; width:80%; margin-bottom:16px; display:block; margin-left:auto; margin-right:auto;">

      <div style="padding: 20px; display:flex; justify-content:center; align-items:center;">
        <button onclick="window.open('DO-Form.pdf', '_blank')" style="padding: 10px 40px; background: #0052B2; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 1.2em; font-weight: bold;">Print</button>
      </div>

    </div>
    </div>

    <!-- HISTORY SECTION -->
    <div id="historySection" style="display:none;">
      <div class="header">
        <div class="tab">History Logs</div>
      </div>

      <div class="table-section">
        <table>
          <thead>
            <tr>
              <th>Action</th>
              <th class="details">Details</th>
              <th>Timestamp</th>
            </tr>
          </thead>
          <tbody>
            <?php
            $mysqli = new mysqli("localhost", "root", "", "student_list");
            if ($mysqli->connect_error) {
                die("Connection failed: " . $mysqli->connect_error);
            }
            $result = $mysqli->query("SELECT action, details, DATE_FORMAT(created_at, '%Y-%m-%d %h:%i:%s %p') AS created_at FROM logs ORDER BY created_at DESC");
            while ($row = $result->fetch_assoc()) {
                echo "<tr>";
                echo "<td>" . htmlspecialchars($row['action']) . "</td>";
                echo "<td class='details'>" . htmlspecialchars($row['details']) . "</td>";
                echo "<td>" . htmlspecialchars($row['created_at']) . "</td>";
                echo "</tr>";
            }
            $mysqli->close();
            ?>
          </tbody>
        </table>
      </div>
    </div>

<!-- LOGOUT MODAL -->
<div class="modal-bg" id="logoutModal">
  <div class="modal-card">
    <h2>Logout</h2>
    <p>Are you sure you want to logout?</p>
    <div class="modal-actions">
      <button class="btn-cancel" onclick="closeLogoutModal()">Cancel</button>
      <a href="logout.php" style="text-decoration:none;"><button class="btn-delete">Logout</button></a>
    </div>
  </div>
</div>

<script>
function showSection(sectionId) {
    // Hide all sections
    document.getElementById('addRecordSection').style.display = 'none';
    document.getElementById('reportSection').style.display = 'none';
    document.getElementById('printSection').style.display = 'none';
    document.getElementById('archiveSection').style.display = 'none';
    document.getElementById('historySection').style.display = 'none';

    // Show selected section
    document.getElementById(sectionId).style.display = 'block';

    // Update button states
    document.querySelectorAll('.sidebar button').forEach(btn => {
        btn.classList.remove('selected');
    });
    
    // Protect for event.target fallback (e.g., from onclick attr)
    if (window.event) {
        window.event.target.classList.add('selected');
    }
}

function filterTable() {
    let input = document.getElementById('searchInput').value.toLowerCase();
    let course = document.getElementById('courseFilter').value.toLowerCase();
    let table = document.getElementById('studentsTable');
    let trs = table.getElementsByTagName('tr');

    for (let i = 1; i < trs.length; i++) {
        let show = true;
        // Check course filter (section is column 3)
        if (course && !trs[i].cells[3].textContent.toLowerCase().includes(course)) {
            show = false;
        }
        // Check search
        if (show && input) {
            show = false;
            for (let j = 1; j < trs[i].cells.length - 1; j++) {
                let txt = trs[i].cells[j].textContent.toLowerCase();
                if (txt.indexOf(input) !== -1) {
                    show = true;
                    break;
                }
            }
        }
        trs[i].style.display = show ? '' : 'none';
    }
}

function filterArchiveTable() {
    let input = document.getElementById('archiveSearchInput').value.toLowerCase();
    let course = document.getElementById('archiveCourseFilter').value.toLowerCase();
    let table = document.getElementById('archiveTable');
    let trs = table.getElementsByTagName('tr');

    for (let i = 1; i < trs.length; i++) {
        let show = true;
        if (course && !trs[i].cells[3].textContent.toLowerCase().includes(course)) {
            show = false;
        }
        if (show && input) {
            show = false;
            for (let j = 1; j < trs[i].cells.length - 1; j++) {
                let txt = trs[i].cells[j].textContent.toLowerCase();
                if (txt.indexOf(input) !== -1) {
                    show = true;
                    break;
                }
            }
        }
        trs[i].style.display = show ? '' : 'none';
    }
}

function filterReportTable() {
    let input = document.getElementById('reportSearchInput').value.toLowerCase();
    let course = document.getElementById('reportCourseFilter').value.toLowerCase();
    let table = document.getElementById('reportTable');
    let trs = table.getElementsByTagName('tr');

    for (let i = 1; i < trs.length; i++) {
        let show = true;
        if (course && !trs[i].cells[3].textContent.toLowerCase().includes(course)) {
            show = false;
        }
        if (show && input) {
            show = false;
            for (let j = 1; j < trs[i].cells.length; j++) {
                let txt = trs[i].cells[j].textContent.toLowerCase();
                if (txt.indexOf(input) !== -1) {
                    show = true;
                    break;
                }
            }
        }
        trs[i].style.display = show ? '' : 'none';
    }
}

function openLogoutModal() {
    document.getElementById('logoutModal').classList.add('show');
}

function closeLogoutModal() {
    document.getElementById('logoutModal').classList.remove('show');
}

// Archive modal functions
function openArchiveModal(studentId) {
  document.getElementById('archive_id_input').value = studentId;
  document.getElementById('archiveModal').classList.add('show');
}
function closeArchiveModal() {
  document.getElementById('archiveModal').classList.remove('show');
  document.getElementById('archive_id_input').value = '';
}
function submitArchive() {
  // optional: disable button or show spinner here
  document.getElementById('archiveForm').submit();
}

// Open edit modal and populate values from button dataset
function openEditModal(btn) {
  const d = btn.dataset;
  document.getElementById('edit_id').value = d.id || '';
  document.getElementById('edit_id').dataset.originalId = d.id || '';
  document.getElementById('edit_date').value = d.date || '';
  document.getElementById('edit_name').value = d.name || '';
  document.getElementById('edit_section').value = d.section || '';
  document.getElementById('edit_violation_type').value = d.violation_type || '';
  document.getElementById('edit_offense').value = d.offense || '';
  document.getElementById('edit_remarks').value = d.remarks || '';
  document.getElementById('edit_action_taken').value = d.action_taken || '';
  document.getElementById('editModal').classList.add('show');
}

function submitArchiveFromModal() {
  const id = document.getElementById('edit_id').dataset.originalId;
  if (confirm('Are you sure you want to archive this student?')) {
    document.getElementById('archive_id_input').value = id;
    document.getElementById('archiveForm').submit();
  }
}

function onStudentNameClick(cell) {
  const tr = cell.closest('tr');
  if (!tr) return;
  const btn = document.createElement('button');
  btn.dataset.id = tr.dataset.id;
  btn.dataset.date = tr.dataset.date;
  btn.dataset.name = tr.dataset.name;
  btn.dataset.section = tr.dataset.section;
  btn.dataset.violation_type = tr.dataset.violation_type;
  btn.dataset.offense = tr.dataset.offense;
  btn.dataset.remarks = tr.dataset.remarks;
  btn.dataset.action_taken = tr.dataset.action_taken;
  openEditModal(btn);
}

function closeEditModal() {
  document.getElementById('editModal').classList.remove('show');
}

// submit edit form via AJAX; update table row in-place on success
document.getElementById('editForm').addEventListener('submit', async function(e) {
  e.preventDefault();
  const id = document.getElementById('edit_id').value;
  const payload = new URLSearchParams();
  payload.append('updateRecord', '1');
  payload.append('id', id);
  payload.append('date', document.getElementById('edit_date').value);
  payload.append('name', document.getElementById('edit_name').value);
  payload.append('section', document.getElementById('edit_section').value);
  payload.append('violation_type', document.getElementById('edit_violation_type').value);
  payload.append('offense', document.getElementById('edit_offense').value);
  payload.append('remarks', document.getElementById('edit_remarks').value);
  payload.append('action_taken', document.getElementById('edit_action_taken').value);

  try {
    const res = await fetch(location.pathname, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: payload.toString()
    });
    const data = await res.json();
    if (data && data.success) {
      // update the row in the table
      const tr = document.querySelector(`tr[data-id='${id}']`);
      if (tr) {
        tr.cells[1].textContent = document.getElementById('edit_date').value;
        tr.cells[2].textContent = document.getElementById('edit_name').value;
        tr.cells[3].textContent = document.getElementById('edit_section').value;
        tr.cells[4].textContent = document.getElementById('edit_violation_type').value;
        tr.cells[5].textContent = document.getElementById('edit_offense').value;
        tr.cells[6].textContent = document.getElementById('edit_remarks').value;
        tr.cells[7].textContent = document.getElementById('edit_action_taken').value;
        // update data-* attributes on the row so future edits use updated values
        tr.dataset.date = document.getElementById('edit_date').value;
        tr.dataset.name = document.getElementById('edit_name').value;
        tr.dataset.section = document.getElementById('edit_section').value;
        tr.dataset.violation_type = document.getElementById('edit_violation_type').value;
        tr.dataset.offense = document.getElementById('edit_offense').value;
        tr.dataset.remarks = document.getElementById('edit_remarks').value;
        tr.dataset.action_taken = document.getElementById('edit_action_taken').value;
      }
      closeEditModal();
    } else {
      alert('Update failed: ' + (data.error || 'unknown error'));
    }
  } catch (err) {
    console.error(err);
    alert('Update request failed.');
  }
});

async function fetchNotifications() {
  try {
    const res = await fetch('notification.php?action=list&t=' + Date.now(), { cache: 'no-store' });
    if (!res.ok) return;
    const data = await res.json();
    const countEl = document.getElementById('notifyCount');
    const listEl = document.getElementById('notifyList');

    if (data.unread_count && data.unread_count > 0) {
      countEl.style.display = 'inline-block';
      countEl.textContent = data.unread_count;
    } else {
      countEl.style.display = 'none';
    }

    listEl.innerHTML = '';
    if (data.notifications && data.notifications.length) {
      data.notifications.forEach(n => {
        const item = document.createElement('div');
        item.className = 'notif-item';
        item.setAttribute('data-id', n.id);
        item.style.cursor = 'pointer';
        item.innerHTML = '<div style="font-weight:600;">' + (n.message) + '</div><time>' + n.created_at + '</time>';
        item.addEventListener('click', async (e) => {
          e.stopPropagation();
          const id = item.getAttribute('data-id');
          try {
            await fetch('notification.php', {
              method: 'POST',
              headers: {'Content-Type': 'application/x-www-form-urlencoded'},
              body: 'action=mark_read&id=' + encodeURIComponent(id)
            });
          } catch (err) { console.error(err); }
          item.remove();
          fetchNotifications();
        });
        listEl.appendChild(item);
      });
    } else {
      listEl.innerHTML = '<div style="padding:12px;text-align:center;color:#666;">No notifications</div>';
    }
  } catch (err) { console.error('fetchNotifications error', err); }
}

document.addEventListener('DOMContentLoaded', () => {
  const bell = document.getElementById('notifyBell');
  const dropdown = document.getElementById('notifyDropdown');
  const markAllBtn = document.getElementById('markAllReadBtn');

  // initial fetch and polling
  fetchNotifications();
  setInterval(fetchNotifications, 5000);

  // toggle dropdown
  bell.addEventListener('click', (e) => {
    e.stopPropagation();
    const open = dropdown.style.display === 'block';
    dropdown.style.display = open ? 'none' : 'block';
    bell.setAttribute('aria-expanded', String(!open));
  });

  // mark all read button
  markAllBtn.addEventListener('click', async () => {
    try {
      await fetch('notification.php', { method: 'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: 'action=mark_all_read' });
    } catch (err) { console.error(err); }
    fetchNotifications();
    dropdown.style.display = 'none';
  });

  // close dropdown when clicking outside
  document.addEventListener('click', (e) => {
    if (!bell.contains(e.target) && !dropdown.contains(e.target)) {
      dropdown.style.display = 'none';
      bell.setAttribute('aria-expanded','false');
    }
  });
});
</script>

</body>
</html>
