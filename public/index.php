<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use SchoolFeeReceipt\Services\AmountInWords;
use SchoolFeeReceipt\Services\Money;
use SchoolFeeReceipt\Services\ReceiptNumber;
use SchoolFeeReceipt\Services\UpiPayload;
use SchoolFeeReceipt\Services\Validation;
use SchoolFeeReceipt\Services\WhatsAppLink;

if (!is_installed()) {
    header('Location: ../install/index.php');
    exit;
}

start_secure_session();
$route = (string) ($_GET['r'] ?? 'dashboard');
$pdo = db();
$settings = school_settings($pdo);

function rupees_input(?int $paise): string
{
    if ($paise === null) {
        return '';
    }
    return intdiv($paise, 100) . '.' . str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
}

function layout_start(string $title, array $settings, string $route): void
{
    $flash = take_flash();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — <?= e($settings['school_name']) ?></title>
<link rel="stylesheet" href="assets/app.css">
</head>
<body>
<header class="topbar no-print">
  <a class="brand" href="index.php"><?= e($settings['school_name']) ?> · Fee Receipts</a>
  <nav>
    <a href="index.php?r=dashboard"<?= $route === 'dashboard' ? ' class="active"' : '' ?>>Dashboard</a>
    <a href="index.php?r=receipt_new"<?= $route === 'receipt_new' ? ' class="active"' : '' ?>>New Receipt</a>
    <a href="index.php?r=receipts"<?= $route === 'receipts' ? ' class="active"' : '' ?>>Receipts</a>
    <a href="index.php?r=students"<?= str_starts_with($route, 'student') ? ' class="active"' : '' ?>>Students</a>
    <a href="index.php?r=fee_heads"<?= str_starts_with($route, 'fee_head') ? ' class="active"' : '' ?>>Fee Heads</a>
    <a href="index.php?r=day_summary"<?= $route === 'day_summary' ? ' class="active"' : '' ?>>Day Summary</a>
    <a href="index.php?r=settings"<?= $route === 'settings' ? ' class="active"' : '' ?>>Settings</a>
    <form method="post" action="index.php?r=logout" class="inline"><?= csrf_field() ?><button type="submit" class="linkbtn">Logout</button></form>
  </nav>
</header>
<main class="container">
<?php if ($flash !== null): ?>
<div class="notice <?= e($flash['type']) ?> no-print"><?= e($flash['message']) ?></div>
<?php endif; ?>
<?php
}

function layout_end(): void
{
    ?>
<footer class="footer no-print">
  Receipt book only — no payment confirmation, no WhatsApp automation, not an ERP.
  Built by <a href="https://noorinfotech.co.in">Noor Infotech</a>, makers of
  <a href="https://wigitalcampus.com">Wigital Campus</a>.
</footer>
</main>
<script src="assets/vendor/qrcode-generator.js"></script>
<script src="assets/app.js"></script>
</body>
</html>
<?php
}

/* ---------------- Login / logout ---------------- */

if ($route === 'logout') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $_SESSION = [];
        session_destroy();
    }
    header('Location: index.php?r=login');
    exit;
}

if ($route === 'login') {
    if (current_admin_id() !== null) {
        redirect('dashboard');
    }
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $attempts = (int) ($_SESSION['login_attempts'] ?? 0);
        $lockedUntil = (int) ($_SESSION['login_locked_until'] ?? 0);
        if (time() < $lockedUntil) {
            $error = 'Too many failed attempts. Wait a few minutes and try again.';
        } else {
            $stmt = $pdo->prepare('SELECT id, password_hash FROM admins WHERE username = ?');
            $stmt->execute([trim((string) ($_POST['username'] ?? ''))]);
            $admin = $stmt->fetch();
            if ($admin && password_verify((string) ($_POST['password'] ?? ''), $admin['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int) $admin['id'];
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);
                redirect('dashboard');
            }
            $_SESSION['login_attempts'] = $attempts + 1;
            if ($attempts + 1 >= 5) {
                $_SESSION['login_locked_until'] = time() + 300;
                $_SESSION['login_attempts'] = 0;
            }
            $error = 'Invalid username or password.';
        }
    }
    ?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login — <?= e($settings['school_name']) ?></title>
<link rel="stylesheet" href="assets/app.css"></head>
<body><main class="container narrow">
<h1><?= e($settings['school_name']) ?></h1>
<p class="muted">Fee receipt book — admin login</p>
<?php if ($error !== null): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="card">
<?= csrf_field() ?>
<label>Username <input name="username" required autocomplete="username"></label>
<label>Password <input name="password" type="password" required autocomplete="current-password"></label>
<button class="btn primary" type="submit">Log in</button>
</form>
<footer class="footer">Built by Noor Infotech, makers of Wigital Campus.</footer>
</main></body></html>
<?php
    exit;
}

require_login();

/* ---------------- Dashboard ---------------- */

if ($route === 'dashboard') {
    $today = date('Y-m-d');
    $stmt = $pdo->prepare("SELECT COUNT(*) AS c, COALESCE(SUM(total_paise),0) AS total FROM receipts WHERE receipt_date = ? AND status = 'active'");
    $stmt->execute([$today]);
    $day = $stmt->fetch();
    $counts = [
        'students' => (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn(),
        'receipts' => (int) $pdo->query('SELECT COUNT(*) FROM receipts')->fetchColumn(),
    ];
    $recent = $pdo->query(
        'SELECT r.*, s.name AS student_name FROM receipts r JOIN students s ON s.id = r.student_id ORDER BY r.id DESC LIMIT 10'
    )->fetchAll();
    layout_start('Dashboard', $settings, $route);
    ?>
<h1>Dashboard</h1>
<div class="grid">
  <div class="card stat"><span>Today's collection (active)</span><strong><?= e(Money::formatRupees((int) $day['total'])) ?></strong><small><?= (int) $day['c'] ?> receipt(s)</small></div>
  <div class="card stat"><span>Students</span><strong><?= $counts['students'] ?></strong></div>
  <div class="card stat"><span>Receipts issued</span><strong><?= $counts['receipts'] ?></strong></div>
</div>
<p><a class="btn primary" href="index.php?r=receipt_new">+ Record payment / new receipt</a>
<a class="btn" href="index.php?r=day_summary">Day collection summary</a></p>
<h2>Recent receipts</h2>
<?php if ($recent === []): ?><p class="muted">No receipts yet.</p><?php else: ?>
<table class="table"><thead><tr><th>Receipt</th><th>Date</th><th>Student</th><th>Mode</th><th class="num">Total</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($recent as $r): ?>
<tr><td><?= e($r['receipt_number']) ?></td><td><?= e($r['receipt_date']) ?></td><td><?= e($r['student_name']) ?></td>
<td><?= e(Validation::MODES[$r['mode']] ?? $r['mode']) ?></td><td class="num"><?= e(Money::formatRupees((int) $r['total_paise'])) ?></td>
<td><?= $r['status'] === 'void' ? '<span class="badge void">VOID</span>' : '<span class="badge ok">Active</span>' ?></td>
<td><a href="index.php?r=receipt_view&amp;id=<?= (int) $r['id'] ?>">View / print</a></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php endif; ?>
<?php
    layout_end();
    exit;
}

/* ---------------- Settings ---------------- */

if ($route === 'settings') {
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        try {
            $name = Validation::requiredText((string) ($_POST['school_name'] ?? ''), 'School name');
            $address = Validation::optionalText((string) ($_POST['address'] ?? ''), 'Address');
            $phone = Validation::optionalText((string) ($_POST['phone'] ?? ''), 'Phone', 32);
            $vpaInput = trim((string) ($_POST['upi_vpa'] ?? ''));
            $vpa = $vpaInput === '' ? null : UpiPayload::normaliseVpa($vpaInput);
            $prefix = strtoupper(Validation::requiredText((string) ($_POST['receipt_prefix'] ?? 'SFR'), 'Receipt prefix', 12));
            ReceiptNumber::format($prefix, '26-27', 1); // validates prefix
            $stmt = $pdo->prepare('UPDATE settings SET school_name = ?, address = ?, phone = ?, upi_vpa = ?, receipt_prefix = ? WHERE id = 1');
            $stmt->execute([$name, $address, $phone, $vpa, $prefix]);
            flash('Settings saved.');
            redirect('settings');
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
    }
    layout_start('Settings', $settings, $route);
    ?>
<h1>School profile settings</h1>
<?php if ($error !== null): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="card">
<?= csrf_field() ?>
<label>School name <input name="school_name" required value="<?= e($settings['school_name']) ?>"></label>
<label>Address <textarea name="address" rows="2"><?= e($settings['address']) ?></textarea></label>
<label>Phone <input name="phone" value="<?= e($settings['phone']) ?>"></label>
<label>UPI VPA (for balance QR on receipts; generation only, no payment confirmation)
<input name="upi_vpa" placeholder="schoolfees@okbank" value="<?= e($settings['upi_vpa']) ?>"></label>
<label>Receipt prefix <input name="receipt_prefix" required maxlength="12" value="<?= e($settings['receipt_prefix']) ?>">
<small class="muted">Receipt numbers look like <?= e($settings['receipt_prefix']) ?>/26-27/0001 (financial year April–March).</small></label>
<p class="muted">Logo upload is not included in v0.1.0 (kept out to avoid unsafe file-upload handling on shared hosting).</p>
<button class="btn primary" type="submit">Save settings</button>
</form>
<?php
    layout_end();
    exit;
}

/* ---------------- Students ---------------- */

if ($route === 'students') {
    $q = trim((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $stmt = $pdo->prepare('SELECT * FROM students WHERE name LIKE ? OR class_section LIKE ? OR roll_no LIKE ? ORDER BY name LIMIT 200');
        $like = '%' . $q . '%';
        $stmt->execute([$like, $like, $like]);
    } else {
        $stmt = $pdo->query('SELECT * FROM students ORDER BY name LIMIT 200');
    }
    $students = $stmt->fetchAll();
    layout_start('Students', $settings, $route);
    ?>
<h1>Students</h1>
<p class="muted">Minimal record only: name, class/section, roll/admission no., guardian phone. No admissions or attendance — by design.</p>
<form method="get" class="inline-form">
<input type="hidden" name="r" value="students">
<input name="q" placeholder="Search name, class or roll no." value="<?= e($q) ?>">
<button class="btn" type="submit">Search</button>
<a class="btn primary" href="index.php?r=student_edit">+ Add student</a>
</form>
<table class="table"><thead><tr><th>Name</th><th>Class / Section</th><th>Roll / Admission</th><th>Guardian phone</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($students as $s): ?>
<tr><td><?= e($s['name']) ?></td><td><?= e($s['class_section']) ?></td><td><?= e($s['roll_no']) ?></td><td><?= e($s['guardian_phone']) ?></td>
<td class="actions">
<a href="index.php?r=student_edit&amp;id=<?= (int) $s['id'] ?>">Edit</a>
<a href="index.php?r=receipt_new&amp;student_id=<?= (int) $s['id'] ?>">New receipt</a>
<a href="index.php?r=whatsapp&amp;student_id=<?= (int) $s['id'] ?>">WhatsApp reminder</a>
<form method="post" action="index.php?r=student_delete" class="inline" onsubmit="return confirm('Delete this student? Students with receipts cannot be deleted.')">
<?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><button class="linkbtn danger" type="submit">Delete</button></form>
</td></tr>
<?php endforeach; ?>
<?php if ($students === []): ?><tr><td colspan="5" class="muted">No students found.</td></tr><?php endif; ?>
</tbody></table>
<?php
    layout_end();
    exit;
}

if ($route === 'student_edit') {
    $id = isset($_GET['id']) ? (int) $_GET['id'] : null;
    $student = ['name' => '', 'class_section' => '', 'roll_no' => '', 'guardian_phone' => ''];
    if ($id !== null) {
        $stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
        $stmt->execute([$id]);
        $student = $stmt->fetch() ?: $student;
        if (!isset($student['id'])) {
            flash('Student not found.', 'error');
            redirect('students');
        }
    }
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        try {
            $name = Validation::requiredText((string) ($_POST['name'] ?? ''), 'Student name');
            $class = Validation::optionalText((string) ($_POST['class_section'] ?? ''), 'Class / section', 64);
            $roll = Validation::optionalText((string) ($_POST['roll_no'] ?? ''), 'Roll / admission no.', 64);
            $phone = Validation::optionalText((string) ($_POST['guardian_phone'] ?? ''), 'Guardian phone', 32);
            if ($phone !== null && !WhatsAppLink::isValidIndiaPhone($phone)) {
                throw new InvalidArgumentException('Guardian phone must be a valid 10-digit Indian mobile (starting 6-9), or leave it blank.');
            }
            if ($id !== null) {
                $stmt = $pdo->prepare('UPDATE students SET name = ?, class_section = ?, roll_no = ?, guardian_phone = ? WHERE id = ?');
                $stmt->execute([$name, $class, $roll, $phone, $id]);
                flash('Student updated.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO students (name, class_section, roll_no, guardian_phone) VALUES (?, ?, ?, ?)');
                $stmt->execute([$name, $class, $roll, $phone]);
                flash('Student added.');
            }
            redirect('students');
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
            $student = array_merge($student, [
                'name' => (string) ($_POST['name'] ?? ''), 'class_section' => (string) ($_POST['class_section'] ?? ''),
                'roll_no' => (string) ($_POST['roll_no'] ?? ''), 'guardian_phone' => (string) ($_POST['guardian_phone'] ?? ''),
            ]);
        }
    }
    layout_start($id ? 'Edit student' : 'Add student', $settings, $route);
    ?>
<h1><?= $id ? 'Edit student' : 'Add student' ?></h1>
<?php if ($error !== null): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="card">
<?= csrf_field() ?>
<label>Student name <input name="name" required value="<?= e($student['name']) ?>"></label>
<label>Class / section (free text) <input name="class_section" placeholder="e.g. 5-A" value="<?= e($student['class_section']) ?>"></label>
<label>Roll / admission no. (free text) <input name="roll_no" value="<?= e($student['roll_no']) ?>"></label>
<label>Guardian phone (Indian mobile, for WhatsApp reminder link) <input name="guardian_phone" value="<?= e($student['guardian_phone']) ?>"></label>
<button class="btn primary" type="submit">Save student</button>
<a class="btn" href="index.php?r=students">Cancel</a>
</form>
<?php
    layout_end();
    exit;
}

if ($route === 'student_delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $stmt = $pdo->prepare('DELETE FROM students WHERE id = ?');
        $stmt->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Student deleted.');
    } catch (Throwable) {
        flash('Cannot delete: this student has receipts. Receipts are kept for records.', 'error');
    }
    redirect('students');
}

/* ---------------- Fee heads ---------------- */

if ($route === 'fee_heads') {
    $heads = $pdo->query('SELECT * FROM fee_heads ORDER BY label')->fetchAll();
    layout_start('Fee Heads', $settings, $route);
    ?>
<h1>Fee heads</h1>
<p class="muted">Operator-defined labels with a default amount. No class-wise fee plans or instalment engine — by design.</p>
<p><a class="btn primary" href="index.php?r=fee_head_edit">+ Add fee head</a></p>
<table class="table"><thead><tr><th>Label</th><th class="num">Default amount</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($heads as $h): ?>
<tr><td><?= e($h['label']) ?></td><td class="num"><?= e(Money::formatRupees((int) $h['default_amount_paise'])) ?></td>
<td class="actions"><a href="index.php?r=fee_head_edit&amp;id=<?= (int) $h['id'] ?>">Edit</a>
<form method="post" action="index.php?r=fee_head_delete" class="inline" onsubmit="return confirm('Delete this fee head? Old receipts keep their label.')">
<?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $h['id'] ?>"><button class="linkbtn danger" type="submit">Delete</button></form></td></tr>
<?php endforeach; ?>
<?php if ($heads === []): ?><tr><td colspan="3" class="muted">No fee heads yet.</td></tr><?php endif; ?>
</tbody></table>
<?php
    layout_end();
    exit;
}

if ($route === 'fee_head_edit') {
    $id = isset($_GET['id']) ? (int) $_GET['id'] : null;
    $head = ['label' => '', 'default_amount_paise' => 0];
    if ($id !== null) {
        $stmt = $pdo->prepare('SELECT * FROM fee_heads WHERE id = ?');
        $stmt->execute([$id]);
        $head = $stmt->fetch() ?: $head;
        if (!isset($head['id'])) {
            flash('Fee head not found.', 'error');
            redirect('fee_heads');
        }
    }
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        try {
            $label = Validation::requiredText((string) ($_POST['label'] ?? ''), 'Fee head label', 120);
            $amount = Money::parseToPaise((string) ($_POST['default_amount'] ?? '0'), true);
            if ($id !== null) {
                $stmt = $pdo->prepare('UPDATE fee_heads SET label = ?, default_amount_paise = ? WHERE id = ?');
                $stmt->execute([$label, $amount, $id]);
                flash('Fee head updated.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO fee_heads (label, default_amount_paise) VALUES (?, ?)');
                $stmt->execute([$label, $amount]);
                flash('Fee head added.');
            }
            redirect('fee_heads');
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
    }
    layout_start($id ? 'Edit fee head' : 'Add fee head', $settings, $route);
    ?>
<h1><?= $id ? 'Edit fee head' : 'Add fee head' ?></h1>
<?php if ($error !== null): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="card">
<?= csrf_field() ?>
<label>Label <input name="label" required placeholder="e.g. Tuition Fee" value="<?= e($head['label']) ?>"></label>
<label>Default amount (₹) <input name="default_amount" inputmode="decimal" value="<?= e(rupees_input((int) $head['default_amount_paise'])) ?>"></label>
<button class="btn primary" type="submit">Save fee head</button>
<a class="btn" href="index.php?r=fee_heads">Cancel</a>
</form>
<?php
    layout_end();
    exit;
}

if ($route === 'fee_head_delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $stmt = $pdo->prepare('DELETE FROM fee_heads WHERE id = ?');
    $stmt->execute([(int) ($_POST['id'] ?? 0)]);
    flash('Fee head deleted. Old receipts keep their printed label.');
    redirect('fee_heads');
}

/* ---------------- New receipt ---------------- */

if ($route === 'receipt_new') {
    $students = $pdo->query('SELECT * FROM students ORDER BY name')->fetchAll();
    $heads = $pdo->query('SELECT * FROM fee_heads ORDER BY label')->fetchAll();
    $error = null;
    $old = ['student_id' => (string) ($_GET['student_id'] ?? ''), 'receipt_date' => date('Y-m-d'), 'mode' => 'cash',
        'discount' => '', 'balance_note' => '', 'balance_amount' => '', 'received_by' => ''];
    $oldLines = [['label' => '', 'amount' => '']];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $old = array_merge($old, array_intersect_key($_POST, $old));
        try {
            $studentId = (int) ($_POST['student_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT id FROM students WHERE id = ?');
            $stmt->execute([$studentId]);
            if (!$stmt->fetch()) {
                throw new InvalidArgumentException('Select a student.');
            }
            $date = Validation::date((string) ($_POST['receipt_date'] ?? ''), 'Receipt date');
            $mode = Validation::mode((string) ($_POST['mode'] ?? ''));
            $labels = (array) ($_POST['line_label'] ?? []);
            $amounts = (array) ($_POST['line_amount'] ?? []);
            $lines = [];
            $oldLines = [];
            foreach ($labels as $i => $label) {
                $label = trim((string) $label);
                $amountRaw = trim((string) ($amounts[$i] ?? ''));
                $oldLines[] = ['label' => $label, 'amount' => $amountRaw];
                if ($label === '' && $amountRaw === '') {
                    continue;
                }
                $label = Validation::requiredText($label, 'Fee head label', 120);
                $lines[] = ['label' => $label, 'paise' => Money::parseToPaise($amountRaw)];
            }
            if ($lines === []) {
                throw new InvalidArgumentException('Add at least one fee line.');
            }
            $subtotal = array_sum(array_column($lines, 'paise'));
            $discount = trim((string) ($_POST['discount'] ?? '')) === '' ? 0 : Money::parseToPaise((string) $_POST['discount'], true);
            $total = Validation::checkTotals($subtotal, $discount);
            $balanceNote = Validation::optionalText((string) ($_POST['balance_note'] ?? ''), 'Balance note');
            $balanceAmount = Money::parseOptionalToPaise((string) ($_POST['balance_amount'] ?? ''));
            $receivedBy = Validation::optionalText((string) ($_POST['received_by'] ?? ''), 'Received by', 120);
            $fy = ReceiptNumber::fyLabel($date);

            $pdo->beginTransaction();
            try {
                // Lock the settings row to serialise sequence allocation.
                $pdo->query('SELECT id FROM settings WHERE id = 1 FOR UPDATE')->fetch();
                $stmt = $pdo->prepare('SELECT COALESCE(MAX(sequence_no), 0) FROM receipts WHERE fy_label = ?');
                $stmt->execute([$fy]);
                $sequence = (int) $stmt->fetchColumn() + 1;
                $number = ReceiptNumber::format((string) $settings['receipt_prefix'], $fy, $sequence);
                $stmt = $pdo->prepare(
                    'INSERT INTO receipts (receipt_number, fy_label, sequence_no, student_id, receipt_date, mode,
                     subtotal_paise, discount_paise, total_paise, balance_note, balance_amount_paise, received_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$number, $fy, $sequence, $studentId, $date->format('Y-m-d'), $mode,
                    $subtotal, $discount, $total, $balanceNote, $balanceAmount, $receivedBy]);
                $receiptId = (int) $pdo->lastInsertId();
                $stmt = $pdo->prepare('INSERT INTO receipt_lines (receipt_id, fee_head_label, amount_paise) VALUES (?, ?, ?)');
                foreach ($lines as $line) {
                    $stmt->execute([$receiptId, $line['label'], $line['paise']]);
                }
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            flash('Receipt ' . $number . ' created.');
            redirect('receipt_view', ['id' => $receiptId]);
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
    }
    layout_start('New Receipt', $settings, $route);
    ?>
<h1>Record payment / new receipt</h1>
<?php if ($students === []): ?>
<div class="notice warn">Add a student first: <a href="index.php?r=student_edit">Add student</a>.</div>
<?php endif; ?>
<?php if ($error !== null): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="card" id="receipt-form">
<?= csrf_field() ?>
<label>Student
<select name="student_id" required>
<option value="">— Select student —</option>
<?php foreach ($students as $s): ?>
<option value="<?= (int) $s['id'] ?>"<?= (string) $s['id'] === (string) $old['student_id'] ? ' selected' : '' ?>>
<?= e($s['name']) ?><?= $s['class_section'] ? ' (' . e($s['class_section']) . ')' : '' ?><?= $s['roll_no'] ? ' · ' . e($s['roll_no']) : '' ?></option>
<?php endforeach; ?>
</select></label>
<div class="grid2">
<label>Receipt date <input type="date" name="receipt_date" required value="<?= e($old['receipt_date']) ?>"></label>
<label>Payment mode (label only — no payment verification)
<select name="mode">
<?php foreach (Validation::MODES as $value => $label): ?>
<option value="<?= e($value) ?>"<?= $old['mode'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
</select></label>
</div>

<h2>Fee lines</h2>
<div id="fee-lines">
<?php foreach ($oldLines as $line): ?>
<div class="fee-line">
  <input name="line_label[]" placeholder="Fee head (e.g. Tuition Fee)" list="fee-head-list" value="<?= e($line['label']) ?>">
  <input name="line_amount[]" placeholder="Amount ₹" inputmode="decimal" class="line-amount" value="<?= e($line['amount']) ?>">
  <button type="button" class="btn small remove-line">Remove</button>
</div>
<?php endforeach; ?>
</div>
<datalist id="fee-head-list">
<?php foreach ($heads as $h): ?><option value="<?= e($h['label']) ?>" data-amount="<?= e(rupees_input((int) $h['default_amount_paise'])) ?>"></option><?php endforeach; ?>
</datalist>
<p><button type="button" class="btn small" id="add-line">+ Add fee line</button></p>
<?php if ($heads !== []): ?>
<p class="muted">Quick add:
<?php foreach ($heads as $h): ?>
<button type="button" class="btn small quick-add" data-label="<?= e($h['label']) ?>" data-amount="<?= e(rupees_input((int) $h['default_amount_paise'])) ?>"><?= e($h['label']) ?> <?= e(Money::formatRupees((int) $h['default_amount_paise'])) ?></button>
<?php endforeach; ?></p>
<?php endif; ?>

<div class="grid2">
<label>Discount (₹, optional) <input name="discount" id="discount" inputmode="decimal" value="<?= e($old['discount']) ?>"></label>
<label>Received by <input name="received_by" value="<?= e($old['received_by']) ?>"></label>
</div>
<p class="total-preview">Total: <strong id="total-preview">₹0.00</strong></p>

<h2>Balance (operator note only)</h2>
<p class="muted">This app does not keep a dues ledger. Write the balance note yourself;
if you enter a balance amount and a UPI VPA is set in Settings, a UPI QR for that
amount is printed on the receipt. QR generation does not confirm payment.</p>
<label>Balance note <input name="balance_note" placeholder="e.g. Balance for Term 1 to be paid by 30 June" value="<?= e($old['balance_note']) ?>"></label>
<label>Balance amount for UPI QR (₹, optional) <input name="balance_amount" inputmode="decimal" value="<?= e($old['balance_amount']) ?>"></label>

<button class="btn primary" type="submit">Create receipt</button>
</form>
<?php
    layout_end();
    exit;
}

/* ---------------- Receipt list / search ---------------- */

function receipt_filters(): array
{
    return [
        'q' => trim((string) ($_GET['q'] ?? '')),
        'from' => trim((string) ($_GET['from'] ?? '')),
        'to' => trim((string) ($_GET['to'] ?? '')),
    ];
}

function receipt_query(PDO $pdo, array $filters, ?int $limit = 200): array
{
    $where = [];
    $params = [];
    if ($filters['q'] !== '') {
        $where[] = '(s.name LIKE ? OR r.receipt_number LIKE ?)';
        $params[] = '%' . $filters['q'] . '%';
        $params[] = '%' . $filters['q'] . '%';
    }
    if ($filters['from'] !== '') {
        Validation::date($filters['from'], 'From date');
        $where[] = 'r.receipt_date >= ?';
        $params[] = $filters['from'];
    }
    if ($filters['to'] !== '') {
        Validation::date($filters['to'], 'To date');
        $where[] = 'r.receipt_date <= ?';
        $params[] = $filters['to'];
    }
    $sql = 'SELECT r.*, s.name AS student_name, s.class_section, s.roll_no FROM receipts r
            JOIN students s ON s.id = r.student_id'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY r.receipt_date DESC, r.id DESC'
        . ($limit !== null ? ' LIMIT ' . (int) $limit : '');
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

if ($route === 'receipts') {
    $filters = receipt_filters();
    $error = null;
    $receipts = [];
    try {
        $receipts = receipt_query($pdo, $filters);
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
    layout_start('Receipts', $settings, $route);
    ?>
<h1>Receipts</h1>
<?php if ($error !== null): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
<form method="get" class="inline-form">
<input type="hidden" name="r" value="receipts">
<input name="q" placeholder="Student name or receipt no." value="<?= e($filters['q']) ?>">
<label>From <input type="date" name="from" value="<?= e($filters['from']) ?>"></label>
<label>To <input type="date" name="to" value="<?= e($filters['to']) ?>"></label>
<button class="btn" type="submit">Search</button>
<a class="btn" href="index.php?r=export_csv&amp;q=<?= e(urlencode($filters['q'])) ?>&amp;from=<?= e(urlencode($filters['from'])) ?>&amp;to=<?= e(urlencode($filters['to'])) ?>">Export CSV</a>
</form>
<table class="table"><thead><tr><th>Receipt</th><th>Date</th><th>Student</th><th>Mode</th><th class="num">Total</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($receipts as $r): ?>
<tr><td><?= e($r['receipt_number']) ?></td><td><?= e($r['receipt_date']) ?></td>
<td><?= e($r['student_name']) ?><?= $r['class_section'] ? ' (' . e($r['class_section']) . ')' : '' ?></td>
<td><?= e(Validation::MODES[$r['mode']] ?? $r['mode']) ?></td><td class="num"><?= e(Money::formatRupees((int) $r['total_paise'])) ?></td>
<td><?= $r['status'] === 'void' ? '<span class="badge void">VOID</span>' : '<span class="badge ok">Active</span>' ?></td>
<td><a href="index.php?r=receipt_view&amp;id=<?= (int) $r['id'] ?>">View / reprint</a></td></tr>
<?php endforeach; ?>
<?php if ($receipts === []): ?><tr><td colspan="7" class="muted">No receipts match.</td></tr><?php endif; ?>
</tbody></table>
<?php
    layout_end();
    exit;
}

/* ---------------- Receipt view / print / void ---------------- */

if ($route === 'receipt_view') {
    $id = (int) ($_GET['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT r.*, s.name AS student_name, s.class_section, s.roll_no, s.guardian_phone
        FROM receipts r JOIN students s ON s.id = r.student_id WHERE r.id = ?');
    $stmt->execute([$id]);
    $receipt = $stmt->fetch();
    if (!$receipt) {
        flash('Receipt not found.', 'error');
        redirect('receipts');
    }
    $stmt = $pdo->prepare('SELECT * FROM receipt_lines WHERE receipt_id = ? ORDER BY id');
    $stmt->execute([$id]);
    $lines = $stmt->fetchAll();

    $upiPayload = null;
    if ($receipt['status'] === 'active' && $receipt['balance_amount_paise'] !== null && !empty($settings['upi_vpa'])) {
        try {
            $upiPayload = UpiPayload::build(
                (string) $settings['upi_vpa'],
                (string) $settings['school_name'],
                (int) $receipt['balance_amount_paise'],
                'Balance against receipt ' . $receipt['receipt_number'],
                str_replace('/', '-', (string) $receipt['receipt_number'])
            );
        } catch (Throwable) {
            $upiPayload = null;
        }
    }
    layout_start('Receipt ' . $receipt['receipt_number'], $settings, $route);
    ?>
<div class="no-print actions-bar">
<button class="btn primary" type="button" onclick="window.print()">Print receipt</button>
<a class="btn" href="index.php?r=receipts">Back to receipts</a>
<?php if (!empty($receipt['guardian_phone'])): ?>
<a class="btn" href="index.php?r=whatsapp&amp;student_id=<?= (int) $receipt['student_id'] ?>">WhatsApp reminder</a>
<?php endif; ?>
</div>

<article class="receipt<?= $receipt['status'] === 'void' ? ' is-void' : '' ?>">
<?php if ($receipt['status'] === 'void'): ?><div class="void-watermark">VOID</div><?php endif; ?>
<header class="receipt-head">
  <h1><?= e($settings['school_name']) ?></h1>
  <?php if (!empty($settings['address'])): ?><p><?= e($settings['address']) ?></p><?php endif; ?>
  <?php if (!empty($settings['phone'])): ?><p>Phone: <?= e($settings['phone']) ?></p><?php endif; ?>
  <h2>Fee Receipt</h2>
</header>
<div class="receipt-meta">
  <span>Receipt No.: <strong><?= e($receipt['receipt_number']) ?></strong></span>
  <span>Date: <strong><?= e(date('d-m-Y', strtotime((string) $receipt['receipt_date']))) ?></strong></span>
</div>
<p>Received from <strong><?= e($receipt['student_name']) ?></strong>
<?php if ($receipt['class_section']): ?> · Class: <?= e($receipt['class_section']) ?><?php endif; ?>
<?php if ($receipt['roll_no']): ?> · Roll/Admission: <?= e($receipt['roll_no']) ?><?php endif; ?></p>

<table class="table receipt-table">
<thead><tr><th>#</th><th>Fee head</th><th class="num">Amount</th></tr></thead>
<tbody>
<?php foreach ($lines as $i => $line): ?>
<tr><td><?= $i + 1 ?></td><td><?= e($line['fee_head_label']) ?></td><td class="num"><?= e(Money::formatRupees((int) $line['amount_paise'])) ?></td></tr>
<?php endforeach; ?>
<tr><td></td><td>Subtotal</td><td class="num"><?= e(Money::formatRupees((int) $receipt['subtotal_paise'])) ?></td></tr>
<?php if ((int) $receipt['discount_paise'] > 0): ?>
<tr><td></td><td>Discount</td><td class="num">−<?= e(Money::formatRupees((int) $receipt['discount_paise'])) ?></td></tr>
<?php endif; ?>
<tr class="grand"><td></td><td>Total received</td><td class="num"><?= e(Money::formatRupees((int) $receipt['total_paise'])) ?></td></tr>
</tbody></table>

<p>Amount in words: <strong><?= e(AmountInWords::fromPaise((int) $receipt['total_paise'])) ?></strong></p>
<p>Payment mode: <strong><?= e(Validation::MODES[$receipt['mode']] ?? $receipt['mode']) ?></strong>
<?php if (!empty($receipt['received_by'])): ?> · Received by: <?= e($receipt['received_by']) ?><?php endif; ?></p>

<?php if (!empty($receipt['balance_note']) || $receipt['balance_amount_paise'] !== null): ?>
<div class="balance-box">
  <?php if (!empty($receipt['balance_note'])): ?><p>Balance note: <?= e($receipt['balance_note']) ?></p><?php endif; ?>
  <?php if ($receipt['balance_amount_paise'] !== null): ?>
  <p>Balance amount: <strong><?= e(Money::formatRupees((int) $receipt['balance_amount_paise'])) ?></strong></p>
  <?php endif; ?>
  <?php if ($upiPayload !== null): ?>
  <div class="qr-box">
    <div class="qr-code" data-upi-payload="<?= e($upiPayload) ?>" role="img" aria-label="UPI QR code for the balance amount"></div>
    <p class="muted">Scan to pay the balance via UPI to <?= e($settings['upi_vpa']) ?>.
    QR generation only — this receipt does not confirm that any payment was made.</p>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($receipt['status'] === 'void'): ?>
<p class="void-note">VOID<?php if (!empty($receipt['void_reason'])): ?> — <?= e($receipt['void_reason']) ?><?php endif; ?></p>
<?php endif; ?>

<div class="signature"><span>Authorised signature</span></div>
<p class="muted small">Computer-generated receipt. Amounts are as entered by the operator.</p>
</article>

<?php if ($receipt['status'] === 'active'): ?>
<form method="post" action="index.php?r=receipt_void" class="card no-print"
      onsubmit="return confirm('Void this receipt? It stays in records, marked VOID. This cannot be undone.')">
<?= csrf_field() ?>
<input type="hidden" name="id" value="<?= (int) $receipt['id'] ?>">
<h2>Void this receipt</h2>
<p class="muted">Voided receipts are kept, marked VOID, and excluded from the day summary. There is no delete.</p>
<label>Reason <input name="void_reason" required placeholder="e.g. Wrong amount entered"></label>
<button class="btn danger" type="submit">Void receipt</button>
</form>
<?php endif; ?>
<?php
    layout_end();
    exit;
}

if ($route === 'receipt_void' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    try {
        $reason = Validation::requiredText((string) ($_POST['void_reason'] ?? ''), 'Void reason');
        $stmt = $pdo->prepare("UPDATE receipts SET status = 'void', void_reason = ?, voided_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'active'");
        $stmt->execute([$reason, $id]);
        flash($stmt->rowCount() > 0 ? 'Receipt voided. It remains in records, marked VOID.' : 'Receipt was already void.', $stmt->rowCount() > 0 ? 'success' : 'error');
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'error');
    }
    redirect('receipt_view', ['id' => $id]);
}

/* ---------------- Day collection summary ---------------- */

if ($route === 'day_summary') {
    $date = trim((string) ($_GET['date'] ?? date('Y-m-d')));
    $error = null;
    $rows = [];
    try {
        Validation::date($date, 'Date');
        $stmt = $pdo->prepare(
            "SELECT mode, COUNT(*) AS c, COALESCE(SUM(total_paise),0) AS total FROM receipts
             WHERE receipt_date = ? AND status = 'active' GROUP BY mode ORDER BY mode"
        );
        $stmt->execute([$date]);
        $rows = $stmt->fetchAll();
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
    $grand = array_sum(array_map(static fn (array $r): int => (int) $r['total'], $rows));
    $grandCount = array_sum(array_map(static fn (array $r): int => (int) $r['c'], $rows));
    layout_start('Day Summary', $settings, $route);
    ?>
<h1>Day collection summary</h1>
<?php if ($error !== null): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
<form method="get" class="inline-form">
<input type="hidden" name="r" value="day_summary">
<label>Date <input type="date" name="date" value="<?= e($date) ?>"></label>
<button class="btn" type="submit">Show</button>
</form>
<p class="muted">Active receipts only — void receipts are excluded. This is a simple day total, not accounting.</p>
<table class="table"><thead><tr><th>Mode</th><th class="num">Receipts</th><th class="num">Total</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><td><?= e(Validation::MODES[$r['mode']] ?? $r['mode']) ?></td><td class="num"><?= (int) $r['c'] ?></td><td class="num"><?= e(Money::formatRupees((int) $r['total'])) ?></td></tr>
<?php endforeach; ?>
<?php if ($rows === []): ?><tr><td colspan="3" class="muted">No active receipts on this date.</td></tr><?php endif; ?>
<tr class="grand"><td>Total</td><td class="num"><?= $grandCount ?></td><td class="num"><?= e(Money::formatRupees($grand)) ?></td></tr>
</tbody></table>
<?php
    layout_end();
    exit;
}

/* ---------------- CSV export ---------------- */

if ($route === 'export_csv') {
    $filters = receipt_filters();
    try {
        $receipts = receipt_query($pdo, $filters, null);
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'error');
        redirect('receipts');
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fee-receipts.csv"');
    $out = fopen('php://output', 'w');
    $safe = static function (?string $value): string {
        $value = (string) $value;
        // Neutralise spreadsheet formula injection.
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    };
    fputcsv($out, ['Receipt Number', 'Date', 'Student', 'Class/Section', 'Roll/Admission', 'Mode',
        'Subtotal (Rs)', 'Discount (Rs)', 'Total (Rs)', 'Balance Note', 'Balance Amount (Rs)', 'Received By', 'Status', 'Void Reason']);
    foreach ($receipts as $r) {
        fputcsv($out, [
            $safe($r['receipt_number']), $r['receipt_date'], $safe($r['student_name']), $safe($r['class_section']),
            $safe($r['roll_no']), Validation::MODES[$r['mode']] ?? $r['mode'],
            rupees_input((int) $r['subtotal_paise']), rupees_input((int) $r['discount_paise']),
            rupees_input((int) $r['total_paise']), $safe($r['balance_note']),
            $r['balance_amount_paise'] === null ? '' : rupees_input((int) $r['balance_amount_paise']),
            $safe($r['received_by']), $r['status'], $safe($r['void_reason']),
        ]);
    }
    fclose($out);
    exit;
}

/* ---------------- WhatsApp reminder (operator taps the link) ---------------- */

if ($route === 'whatsapp') {
    $studentId = (int) ($_GET['student_id'] ?? $_POST['student_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();
    if (!$student) {
        flash('Student not found.', 'error');
        redirect('students');
    }
    $error = null;
    $link = null;
    $dueInput = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $dueInput = trim((string) ($_POST['due_amount'] ?? ''));
        try {
            if (empty($student['guardian_phone'])) {
                throw new InvalidArgumentException('This student has no guardian phone. Add one first.');
            }
            $duePaise = Money::parseToPaise($dueInput);
            $message = 'Namaste, this is ' . $settings['school_name'] . '. Fee balance of '
                . Money::formatRupees($duePaise) . ' is due for ' . $student['name']
                . ($student['class_section'] ? ' (' . $student['class_section'] . ')' : '')
                . '. Please pay at the school office'
                . (!empty($settings['upi_vpa']) ? ' or via UPI to ' . $settings['upi_vpa'] : '')
                . '. Thank you.';
            $link = WhatsAppLink::build((string) $student['guardian_phone'], $message);
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
    }
    layout_start('WhatsApp Reminder', $settings, $route);
    ?>
<h1>WhatsApp reminder</h1>
<p>Student: <strong><?= e($student['name']) ?></strong>
<?php if ($student['class_section']): ?> (<?= e($student['class_section']) ?>)<?php endif; ?>
· Guardian phone: <?= e($student['guardian_phone'] ?: 'not set') ?></p>
<p class="muted">Enter the due amount yourself — this app keeps no dues ledger.
You get a <code>wa.me</code> link to tap and send manually. No automation, no bulk sending.</p>
<?php if ($error !== null): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="card">
<?= csrf_field() ?>
<input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>">
<label>Due amount (₹) <input name="due_amount" inputmode="decimal" required value="<?= e($dueInput) ?>"></label>
<button class="btn primary" type="submit">Create WhatsApp link</button>
</form>
<?php if ($link !== null): ?>
<div class="notice success">
<a class="btn primary" href="<?= e($link) ?>" target="_blank" rel="noopener">Open WhatsApp and send reminder</a>
<p class="muted small"><?= e($link) ?></p>
</div>
<?php endif; ?>
<?php
    layout_end();
    exit;
}

http_response_code(404);
layout_start('Not found', $settings, $route);
echo '<h1>Page not found</h1><p><a href="index.php">Go to dashboard</a></p>';
layout_end();
