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

    // Add new record
    if (isset($_POST['addRecord'])) {
        $date = $_POST['date'] ?? null;
        $name = $_POST['name'] ?? '';
        $section = $_POST['section'] ?? '';
        $violation_type = $_POST['violation_type'] ?? '';
        $offense = $_POST['offense'] ?? '';
        $remarks = $_POST['remarks'] ?? '';
        $action_taken = $_POST['action_taken'] ?? '';

        $stmt = $mysqli->prepare("INSERT INTO students (date, name, section, violation_type, offense, remarks, action_taken, archived) VALUES (?, ?, ?, ?, ?, ?, ?, 0)");
        $stmt->bind_param("sssssss", $date, $name, $section, $violation_type, $offense, $remarks, $action_taken);
        if (!$stmt->execute()) {
            die("Insert failed: " . $stmt->error);
        }
        $stmt->close();
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }

    // Archive a record
    if (isset($_POST['archive_id'])) {
        $archiveId = (int) $_POST['archive_id'];
        $stmt = $mysqli->prepare("UPDATE students SET archived = 1 WHERE id = ?");
        $stmt->bind_param("i", $archiveId);
        $stmt->execute();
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
  margin-right: 25px; font-weight: bold;
}
.header .search-bar {
  flex: .6; margin-left: auto; margin-right: 45px;
}
.header input[type="text"] {
  width: 100%; padding: 8px 16px; font-size: 1em;
  border-radius: 8px; border: none; outline: none;
  background: #f7f7f7;
}
.header .notify {
  font-size: 1.6em; color: #fff; position: relative; cursor: pointer;
}
.header .notify::after {
  content: ''; position: absolute; top: 2px; right: -3px;
  width: 12px; height: 12px; background: #f4282f;
  border-radius: 50%; border: 2px solid #fff;
}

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
#archiveSection, #reportSection, #printSection {
  flex: 1;
  display: none;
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
    <button class="selected" onclick="showSection('addRecordSection')">Add Record</button>
    <button onclick="showSection('reportSection')">Report</button>
    <button onclick="showSection('printSection')">Print PDF</button>
    <button onclick="showSection('archiveSection')">Archive</button>
    <button class="logout" onclick="openLogoutModal()"><span>➜</span> Logout</button>
  </div>

  <div class="main">

    <!-- ADD RECORD SECTION -->
    <div id="addRecordSection">
      <div class="header">
        <div class="tab">Students List</div>
        <div class="search-bar">
          <input type="text" placeholder="Search" id="searchInput" oninput="searchTable()" />
        </div>
        <span class="notify">🔔</span>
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
                <th>Archive</th>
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
                <td>
                  <button type="submit" name="addRecord" style="background:#16d05f;color:#fff;border:none;padding:6px 10px;border-radius:6px;">Add</button>
                </td>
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
                  echo "<tr>";
                  echo "<td>{$id}</td>";
                  echo "<td>" . htmlspecialchars($row['date']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['name']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['section']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['violation_type']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['offense']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['remarks']) . "</td>";
                  echo "<td>" . htmlspecialchars($row['action_taken']) . "</td>";
                  // show a JS confirmation modal before archiving (no nested forms)
                  echo "<td>";
                  echo "<button type='button' class='delete-btn' onclick='openArchiveModal({$id})'>Archive</button>";
                  echo "</td>";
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
    </div>

    <!-- ARCHIVE SECTION -->
    <div id="archiveSection">
      <div class="header">
        <div class="tab">Archive</div>
        <div class="search-bar">
          <input type="text" placeholder="Search Archive" id="archiveSearchInput" oninput="searchArchiveTable()" />
        </div>
        <span class="notify">🔔</span>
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
              <th>Actions</th>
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
    <div id="reportSection">
      <div class="header">
        <div class="tab">Report</div>
        <div class="search-bar">
          <input type="text" placeholder="Search" id="reportSearchInput" oninput="searchReportTable()" />
        </div>
        <span class="notify">🔔</span>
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
    <div id="printSection">
      <div class="header">
        <div class="tab">Print PDF</div>
        <div class="search-bar">
        </div>
        <span class="notify">🔔</span>
      </div>

      <img src="Do.png" alt="Admission Slip" style="padding: 25px; max-width:450px; width:80%; margin-bottom:16px; display:block; margin-left:auto; margin-right:auto;">

      <div style="padding: 20px; display:flex; justify-content:center; align-items:center;">
        <button onclick="window.open('DO-Form.pdf', '_blank')" style="padding: 10px 40px; background: #0052B2; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 1.2em; font-weight: bold;">Print</button>
      </div>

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

function searchTable() {
    let input = document.getElementById('searchInput').value.toLowerCase();
    let table = document.getElementById('studentsTable');
    let trs = table.getElementsByTagName('tr');

    for (let i = 1; i < trs.length; i++) {
        let show = false;
        for (let j = 1; j < trs[i].cells.length - 1; j++) {
            let txt = trs[i].cells[j].textContent.toLowerCase();
            if (txt.indexOf(input) !== -1) {
                show = true;
                break;
            }
        }
        trs[i].style.display = show ? '' : 'none';
    }
}

function searchArchiveTable() {
    let input = document.getElementById('archiveSearchInput').value.toLowerCase();
    let table = document.getElementById('archiveTable');
    let trs = table.getElementsByTagName('tr');

    for (let i = 1; i < trs.length; i++) {
        let show = false;
        for (let j = 1; j < trs[i].cells.length - 1; j++) {
            let txt = trs[i].cells[j].textContent.toLowerCase();
            if (txt.indexOf(input) !== -1) {
                show = true;
                break;
            }
        }
        trs[i].style.display = show ? '' : 'none';
    }
}

// This allows to search the report table
function searchReportTable() {
    let input = document.getElementById('reportSearchInput').value.toLowerCase();
    let table = document.getElementById('reportTable');
    let trs = table.getElementsByTagName('tr');

    for (let i = 1; i < trs.length; i++) {
        let show = false;
        for (let j = 1; j < trs[i].cells.length; j++) {
            let txt = trs[i].cells[j].textContent.toLowerCase();
            if (txt.indexOf(input) !== -1) {
                show = true;
                break;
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
</script>

</body>
</html>
