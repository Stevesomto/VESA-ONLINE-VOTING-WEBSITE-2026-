<?php
require __DIR__ . '/includes/bootstrap.php';

$admin = require_permission('setup');
$locked = election_locked();

if (isset($_GET['template'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="vesa_roll_template.csv"');
    echo "Full Name,Matric No\r\n";
    echo "OKAFOR CHIDERA GRACE,2024/123456\r\n";
    echo "EZE JOHN EMEKA,2023/654321\r\n";
    exit;
}

/** True for a cell that is a department or programme name, so an old 3-column file still imports correctly. */
function looks_like_department(string $value): bool
{
    $v = ' ' . strtolower(preg_replace('/[^a-z]+/i', ' ', $value)) . ' ';
    foreach (['education', ' edu ', 'agric', 'business', 'computer', 'robotic', 'home econ', 'hospitality', 'industrial', 'technical', 'department'] as $word) {
        if (str_contains($v, $word)) {
            return true;
        }
    }
    return false;
}

/** Picks the CSV delimiter Excel used (comma, semicolon or tab) from the first line. */
function detect_delimiter(string $path): string
{
    $first = (string) fgets(fopen($path, 'r'));
    $counts = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
    arsort($counts);
    return (string) array_key_first($counts);
}

/** Finds the name column in a header row like "S/N, Full Name, Reg No". */
function header_columns(array $cells): array
{
    foreach ($cells as $i => $cell) {
        if (str_contains(strtolower((string) $cell), 'name')) {
            return ['name' => $i];
        }
    }
    return [];
}

/**
 * Finds the name and matric number in a row regardless of column order.
 * The header's name column wins when the file has a header row; other columns
 * (S/N, department, email) are ignored. Returns null when the row has no valid matric number.
 */
function parse_student_row(array $cells, array $columns = []): ?array
{
    if (isset($columns['name'], $cells[$columns['name']])) {
        $named = trim(preg_replace('/\s+/', ' ', (string) $cells[$columns['name']]));
        unset($cells[$columns['name']]);
        $row = parse_student_row($cells);
        return $row === null ? null : ['matric' => $row['matric'], 'name' => $named];
    }

    $matric = null;
    $text = [];
    foreach ($cells as $cell) {
        $cell = trim(preg_replace('/\s+/', ' ', (string) $cell));
        if ($cell === '') {
            continue;
        }
        $asMatric = normalize_matric($cell);
        if ($matric === null && valid_matric($asMatric)) {
            $matric = $asMatric;
        } elseif (!str_contains($cell, '@') && !looks_like_department($cell) && preg_match('/[a-z]/i', $cell)) {
            $text[] = $cell;
        }
    }
    return $matric === null ? null : ['matric' => $matric, 'name' => $text[0] ?? ''];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_permission('setup');
    $action = post('action');

    if ($locked) {
        flash('error', 'The roll is locked from the FREEZE phase onwards.');
        redirect('admin_students.php');
    }

    if ($action === 'import') {
        $file = $_FILES['student_file'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] === 0) {
            flash('error', 'Choose a CSV file to upload.');
            redirect('admin_students.php');
        }
        if ($file['size'] > 5 * 1024 * 1024) {
            flash('error', 'The CSV file must be smaller than 5 MB.');
            redirect('admin_students.php');
        }

        // Read straight from PHP's temporary upload file; it is never moved or kept.
        $delimiter = detect_delimiter($file['tmp_name']);
        $handle = fopen($file['tmp_name'], 'r');
        $upsert = db()->prepare(
            'INSERT INTO roll (matric_no, full_name, created_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE full_name = VALUES(full_name)'
        );
        $added = $updated = $skipped = $duplicates = 0;
        $problems = [];
        $seen = [];
        $line = 0;
        $columns = [];

        db()->beginTransaction();
        try {
        while (($row = fgetcsv($handle, 4000, $delimiter)) !== false) {
            $line++;
            if ($line === 1 && isset($row[0])) {
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]);
            }
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            if (!$columns && $line <= 5 && !parse_student_row($row)) {
                $columns = header_columns($row);
            }
            $student = parse_student_row($row, $columns);
            if ($student === null || $student['name'] === '') {
                // Title and header rows have no matric number; only report real data rows.
                if ($student !== null || ($line > 3 && preg_match('/\d/', implode('', $row)))) {
                    $skipped++;
                    if (count($problems) < 8) {
                        $problems[] = "line $line: " . ($student === null ? 'no valid matric/reg number' : 'missing name');
                    }
                }
                continue;
            }
            if (isset($seen[$student['matric']])) {
                $duplicates++;
                if (count($problems) < 8) {
                    $problems[] = "line $line: duplicate of line {$seen[$student['matric']]} ({$student['matric']}), skipped";
                }
                continue;
            }
            $seen[$student['matric']] = $line;
            $upsert->execute([$student['matric'], $student['name'], now_sql()]);
            $upsert->rowCount() === 1 ? $added++ : ($upsert->rowCount() === 2 ? $updated++ : null);
        }
        db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            fclose($handle);
            error_log('Roll import failed: ' . $e->getMessage());
            flash('error', 'The import failed and nothing was saved: ' . $e->getMessage());
            redirect('admin_students.php');
        }
        fclose($handle);

        audit(admin_actor($admin), 'roll_imported', "$added added, $updated updated, $skipped invalid, $duplicates duplicates");
        $summary = $added . ($added === 1 ? ' student' : ' students') . " added, $updated updated";
        if ($skipped) {
            $summary .= ", $skipped invalid rows skipped";
        }
        if ($duplicates) {
            $summary .= ", $duplicates duplicate rows skipped";
        }
        flash($skipped || $duplicates ? 'info' : 'success', $summary . ($problems ? '. ' . implode('; ', $problems) : '') . '.');
        redirect('admin_students.php');
    }

    if ($action === 'add') {
        $matric = normalize_matric(post('matric'));
        $name = preg_replace('/\s+/', ' ', post('name'));
        if (!valid_matric($matric) || $name === '') {
            flash('error', 'Enter a valid matric number and the full name.');
        } else {
            db()->prepare('INSERT INTO roll (matric_no, full_name, created_at) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE full_name = VALUES(full_name)')
                ->execute([$matric, $name, now_sql()]);
            audit(admin_actor($admin), 'roll_entry_saved', $matric);
            flash('success', "$matric saved to the roll.");
        }
        redirect('admin_students.php');
    }

    if ($action === 'delete') {
        $matric = post('matric');
        $stmt = db()->prepare('SELECT COUNT(*) FROM voters WHERE matric_no = ?');
        $stmt->execute([$matric]);
        if ((int) $stmt->fetchColumn() > 0) {
            flash('error', 'This student has already registered, so the roll entry cannot be removed.');
        } else {
            db()->prepare('DELETE FROM roll WHERE matric_no = ? AND claimed_at IS NULL')->execute([$matric]);
            audit(admin_actor($admin), 'roll_entry_removed', $matric);
            flash('success', "$matric removed from the roll.");
        }
        redirect('admin_students.php');
    }

    if ($action === 'clear') {
        if (!admin_password_ok($admin, (string) ($_POST['confirm_password'] ?? ''))) {
            flash('error', 'Wrong password. The roll was not cleared.');
        } elseif ((int) db()->query('SELECT COUNT(*) FROM voters')->fetchColumn() > 0) {
            flash('error', 'Students have already registered, so the roll cannot be cleared.');
        } else {
            db()->exec('DELETE FROM roll');
            audit(admin_actor($admin), 'roll_cleared');
            flash('success', 'The roll has been cleared.');
        }
        redirect('admin_students.php');
    }
}

$q = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['p'] ?? 1));
$per = 50;
$where = $q !== '' ? 'WHERE e.matric_no LIKE ? OR e.full_name LIKE ?' : '';
$params = $q !== '' ? ["%$q%", "%$q%"] : [];
$count = db()->prepare("SELECT COUNT(*) FROM roll e $where");
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $per));
$page = min($page, $pages);
$offset = ($page - 1) * $per;

$list = db()->prepare("SELECT e.*, u.id AS user_id, (SELECT COUNT(*) FROM vote_receipts r WHERE r.voter_id = u.id AND r.election_id = ?) AS has_voted
    FROM roll e LEFT JOIN voters u ON u.matric_no = e.matric_no $where ORDER BY e.full_name LIMIT $per OFFSET $offset");
$list->execute(array_merge([election_id()], $params));
$students = $list->fetchAll();
$super = admin_can($admin, 'setup');

admin_start('Student Roll', 'students');
?>
<?php if ($locked): ?>
    <div class="lock-banner" data-reveal="up"><?= icon('lock') ?><span><strong>The roll is locked</strong> from the FREEZE phase onwards (enforced in the database too).</span></div>
<?php endif; ?>

<div class="grid-2">
    <section class="panel" data-reveal="up">
        <div class="panel-head">
            <div><h2><?= icon('list') ?>Approved VESA List</h2><p><?= number_format($total) ?> student<?= $total === 1 ? '' : 's' ?><?= $q !== '' ? ' matching "' . e($q) . '"' : '' ?>. Only these students can register.</p></div>
            <form method="GET" class="search"><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search matric or name"></form>
        </div>
        <?php if (!$students): ?>
            <div class="empty"><?= icon('upload') ?><p><?= $q !== '' ? 'No students match your search.' : 'No students yet. Import the 2026 class list as a CSV file.' ?></p></div>
        <?php else: ?>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Student</th><th>Status</th><?= $super && !$locked ? '<th></th>' : '' ?></tr></thead>
                <tbody>
                <?php foreach ($students as $st): ?>
                    <tr>
                        <td><strong><?= e($st['full_name']) ?></strong><small class="block muted"><?= e($st['matric_no']) ?></small></td>
                        <td><?= $st['has_voted'] ? '<span class="badge badge--green">Voted</span>' : ($st['user_id'] ? '<span class="badge badge--tie">Registered</span>' : '<span class="badge">Not registered</span>') ?></td>
                        <?php if ($super && !$locked): ?>
                            <td><?php if (!$st['user_id']): ?>
                                <form method="POST" class="inline-form" data-confirm="Remove from list?|<?= e($st['full_name']) ?> will no longer be able to register." data-confirm-ok="Remove" data-danger>
                                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="matric" value="<?= e($st['matric_no']) ?>">
                                    <button class="btn btn-soft-danger btn-sm" type="submit" aria-label="Remove"><?= icon('trash') ?></button>
                                </form>
                            <?php endif; ?></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php if ($pages > 1): ?>
                <nav class="pager">
                    <?php for ($i = 1; $i <= $pages; $i++): ?>
                        <?= $i === $page ? "<span>$i</span>" : '<a href="?p=' . $i . ($q !== '' ? '&q=' . urlencode($q) : '') . '">' . $i . '</a>' ?>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <?php if ($super): ?>
    <div class="stack">
        <section class="panel" data-reveal="right">
            <div class="panel-head"><h2><?= icon('upload') ?>Import Student List (CSV)</h2></div>
            <p class="hint">Your file needs two columns: <b>Full Name</b> (surname first) and <b>Matric/Reg No</b>, in any order, with or without a header row. Other columns such as S/N are ignored. In Excel use <i>File › Save As › CSV</i>. At registration a student must enter their exact matric number plus their <b>surname and at least their first or middle name</b> as written here, which stops people registering for others. Students choose their own department when they register. Uploading again updates existing students instead of duplicating them.</p>
            <form method="POST" enctype="multipart/form-data" class="form-grid" data-loading>
                <?= csrf_field() ?><input type="hidden" name="action" value="import">
                <input type="file" name="student_file" accept=".csv,text/csv" required <?= $locked ? 'disabled' : '' ?>>
                <button type="submit" class="btn btn-primary btn-block" <?= $locked ? 'disabled' : '' ?>><?= icon('upload') ?>Start Import Process</button>
            </form>
            <a class="btn btn-ghost btn-sm btn-block mt" href="admin_students.php?template=1"><?= icon('file') ?>Download CSV template</a>
        </section>

        <section class="panel" data-reveal="right">
            <div class="panel-head"><h2><?= icon('plus') ?>Add One Student</h2></div>
            <form method="POST" class="form-grid" data-loading>
                <?= csrf_field() ?><input type="hidden" name="action" value="add">
                <input name="matric" placeholder="Matric No (e.g. 2024/123456)" required maxlength="20" <?= $locked ? 'disabled' : '' ?>>
                <input name="name" placeholder="Full Name (surname first, as on class list)" required maxlength="150" <?= $locked ? 'disabled' : '' ?>>
                <button type="submit" class="btn btn-ghost btn-block" <?= $locked ? 'disabled' : '' ?>><?= icon('check') ?>Save Student</button>
            </form>
        </section>

        <?php if (!$locked): ?>
        <section class="panel" data-reveal="right">
            <div class="danger-zone">
                <h4>Clear the whole list</h4>
                <p>Only possible before anyone registers. Use this if you uploaded the wrong file.</p>
                <form method="POST" class="form-grid" data-confirm="Clear the eligible list?|Every student on the approved list will be removed." data-confirm-ok="Clear list" data-danger>
                    <?= csrf_field() ?><input type="hidden" name="action" value="clear">
                    <input type="password" name="confirm_password" placeholder="Your admin password" required autocomplete="current-password">
                    <button type="submit" class="btn btn-danger btn-block"><?= icon('trash') ?>Clear List</button>
                </form>
            </div>
        </section>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<?php admin_end(); ?>
