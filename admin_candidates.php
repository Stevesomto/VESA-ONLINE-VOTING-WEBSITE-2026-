<?php
require __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
$locked = election_locked();

/** @return array{0: ?string, 1: ?string} [saved path or null, error or null] */
function save_candidate_photo(?array $file): array
{
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $mime = $file['error'] === UPLOAD_ERR_OK ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) : '';
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 3 * 1024 * 1024) {
        return [null, 'The photo must be an image under 3 MB.'];
    }
    if (!isset($types[$mime]) || @getimagesize($file['tmp_name']) === false) {
        return [null, 'Only JPG, PNG, WEBP or GIF photos are allowed.'];
    }
    $path = 'uploads/' . date('Y') . '_' . bin2hex(random_bytes(8)) . '.' . $types[$mime];
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/' . $path)) {
        return [null, 'Could not save the photo. Check that the uploads folder is writable.'];
    }
    return [$path, null];
}

function delete_candidate_photo(?string $path): void
{
    if ($path && str_starts_with($path, 'uploads/') && is_file(__DIR__ . '/' . $path)) {
        unlink(__DIR__ . '/' . $path);
    }
}

function candidate_input_error(string $name, string $positionId, string $dept): ?string
{
    $positionIds = array_map(fn ($p) => (string) $p['id'], positions());
    return match (true) {
        $name === '' || strlen($name) > 150 => 'Enter the candidate\'s full name.',
        !in_array($positionId, $positionIds, true) => 'Select a valid position.',
        !in_array($dept, DEPARTMENTS, true) => 'Select a valid department.',
        default => null,
    };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_permission('setup');
    if ($locked) {
        flash('error', 'Candidates are locked from the FREEZE phase onwards. Nothing was changed.');
        redirect('admin_candidates.php');
    }

    if (post('action') === 'add') {
        $name = post('name');
        $positionId = post('position_id');
        $dept = post('department');

        $error = candidate_input_error($name, $positionId, $dept);
        $imagePath = null;
        if (!$error) {
            [$imagePath, $error] = save_candidate_photo($_FILES['image'] ?? null);
        }

        if ($error) {
            flash('error', $error);
        } else {
            db()->prepare('INSERT INTO candidates (position_id, name, department, image_path, created_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([(int) $positionId, $name, $dept, $imagePath, now_sql()]);
            audit(admin_actor($admin), 'candidate_added', "$name for position $positionId");
            flash('success', "Candidate $name has been added to the ballot.");
        }
        redirect('admin_candidates.php');
    }

    if (post('action') === 'update') {
        $stmt = db()->prepare('SELECT * FROM candidates WHERE id = ?');
        $stmt->execute([(int) post('id')]);
        $c = $stmt->fetch();
        if (!$c) {
            flash('error', 'That candidate no longer exists.');
            redirect('admin_candidates.php');
        }

        $name = post('name');
        $positionId = post('position_id');
        $dept = post('department');
        $error = candidate_input_error($name, $positionId, $dept);
        $newPhoto = null;
        if (!$error) {
            [$newPhoto, $error] = save_candidate_photo($_FILES['image'] ?? null);
        }
        if ($error) {
            flash('error', $error);
            redirect('admin_candidates.php?edit=' . (int) $c['id']);
        }

        $imagePath = $newPhoto ?? (post('remove_photo') === '1' ? null : $c['image_path']);
        $positionNames = array_column(positions(), 'name', 'id');
        $changes = [];
        if ($name !== $c['name']) {
            $changes[] = "name \"{$c['name']}\" → \"$name\"";
        }
        if ((int) $positionId !== (int) $c['position_id']) {
            $changes[] = 'position ' . ($positionNames[$c['position_id']] ?? $c['position_id']) . ' → ' . ($positionNames[(int) $positionId] ?? $positionId);
        }
        if ($dept !== $c['department']) {
            $changes[] = "department {$c['department']} → $dept";
        }
        if ($imagePath !== $c['image_path']) {
            $changes[] = $newPhoto ? ($c['image_path'] ? 'photo replaced' : 'photo added') : 'photo removed';
        }

        if (!$changes) {
            flash('info', 'No changes were made. The details you saved are the same as before.');
            redirect('admin_candidates.php');
        }

        db()->prepare('UPDATE candidates SET name = ?, position_id = ?, department = ?, image_path = ? WHERE id = ?')
            ->execute([$name, (int) $positionId, $dept, $imagePath, $c['id']]);
        if ($imagePath !== $c['image_path']) {
            delete_candidate_photo($c['image_path']);
        }
        audit(admin_actor($admin), 'candidate_updated', "#{$c['id']} " . implode('; ', $changes));
        flash('success', "$name has been updated.");
        redirect('admin_candidates.php');
    }

    if (post('action') === 'delete') {
        $stmt = db()->prepare('SELECT * FROM candidates WHERE id = ?');
        $stmt->execute([(int) post('id')]);
        if ($c = $stmt->fetch()) {
            db()->prepare('DELETE FROM candidates WHERE id = ?')->execute([$c['id']]);
            delete_candidate_photo($c['image_path']);
            audit(admin_actor($admin), 'candidate_removed', "{$c['name']} (position {$c['position_id']})");
            flash('success', 'Candidate removed.');
        }
        redirect('admin_candidates.php');
    }
}

$structure = ballot_structure();
$total = array_sum(array_map(fn ($p) => count($p['candidates']), $structure));
$canSetup = admin_can($admin, 'setup');

$editing = null;
if ($canSetup && !$locked && isset($_GET['edit'])) {
    $stmt = db()->prepare('SELECT * FROM candidates WHERE id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}
$form = $editing ?? ['id' => 0, 'name' => '', 'position_id' => '', 'department' => '', 'image_path' => null];
$formPhoto = $editing ? candidate_photo($editing) : null;

admin_start('Candidates', 'candidates');
?>
<?php if ($locked): ?>
    <div class="lock-banner" data-reveal="up"><?= icon('lock') ?><span><strong>The ballot is locked.</strong> From the FREEZE phase, candidates and positions cannot change (enforced in the database too).</span></div>
<?php endif; ?>

<div class="grid-2">
    <section class="panel" data-reveal="up">
        <div class="panel-head">
            <div><h2><?= icon('users') ?>Ballot Candidates</h2><p><?= $total ?> candidate<?= $total === 1 ? '' : 's' ?> across <?= count($structure) ?> position<?= count($structure) === 1 ? '' : 's' ?>, in ballot order. Positions with one candidate are voted Yes/No.</p></div>
        </div>
        <?php if (!$structure): ?>
            <div class="empty"><?= icon('users') ?><p>No candidates yet. Add the 2026 contestants using the form.</p></div>
        <?php endif; ?>
        <?php foreach ($structure as $entry): ?>
            <h4 class="group-title"><?= e($entry['position']['name']) ?> <span class="badge"><?= count($entry['candidates']) ?></span><?= is_unopposed($entry) ? ' <span class="badge badge--amber">Unopposed · Yes/No</span>' : '' ?></h4>
            <div class="table-wrap"><table class="table">
                <tbody>
                <?php foreach ($entry['candidates'] as $c): ?>
                    <tr<?= $editing && (int) $editing['id'] === (int) $c['id'] ? ' class="is-editing"' : '' ?>>
                        <td><div class="person"><?= candidate_avatar($c) ?><div><strong><?= e($c['name']) ?></strong><small><?= e($c['department']) ?></small></div></div></td>
                        <?php if ($canSetup && !$locked): ?>
                            <td class="actions-cell">
                                <div class="actions actions--end">
                                    <a class="btn btn-soft-brand btn-sm" href="admin_candidates.php?edit=<?= (int) $c['id'] ?>#candidate-form" title="Edit <?= e($c['name']) ?>" aria-label="Edit <?= e($c['name']) ?>"><?= icon('pencil') ?><span class="btn-label">Edit</span></a>
                                    <form method="POST" class="inline-form" data-confirm="Remove this candidate?|<?= e($c['name']) ?> will be taken off the ballot." data-confirm-ok="Remove" data-danger>
                                        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                        <button class="btn btn-soft-danger btn-sm" type="submit" title="Remove <?= e($c['name']) ?>" aria-label="Remove <?= e($c['name']) ?>"><?= icon('trash') ?><span class="btn-label">Remove</span></button>
                                    </form>
                                </div>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endforeach; ?>
    </section>

    <?php if ($canSetup): ?>
    <section class="panel<?= $editing ? ' panel--editing' : '' ?>" id="candidate-form" data-reveal="right">
        <div class="panel-head">
            <?php if ($editing): ?>
                <div><h2><?= icon('pencil') ?>Edit Candidate</h2><p>Change the details of <?= e($editing['name']) ?>, then save.</p></div>
            <?php else: ?>
                <h2><?= icon('plus') ?>Add New Candidate</h2>
            <?php endif; ?>
        </div>
        <form method="POST" enctype="multipart/form-data" class="form-grid" data-loading>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editing ? 'update' : 'add' ?>">
            <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
            <div class="text-center"><img class="preview-img<?= $formPhoto ? ' is-set' : '' ?>" id="cand-preview" alt="Photo preview"<?= $formPhoto ? ' src="' . e($formPhoto) . '"' : '' ?>></div>
            <div class="field"><label for="c_name">Full Name</label><input id="c_name" name="name" placeholder="Full Name" required maxlength="150" value="<?= e($form['name']) ?>" <?= $locked ? 'disabled' : '' ?>></div>
            <div class="field"><label for="c_pos">Position</label>
                <select id="c_pos" name="position_id" required <?= $locked ? 'disabled' : '' ?>>
                    <option value="" disabled<?= $editing ? '' : ' selected' ?>>Select Position</option>
                    <?php foreach (positions() as $p): ?><option value="<?= (int) $p['id'] ?>"<?= (int) $p['id'] === (int) $form['position_id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label for="c_dept">Department</label>
                <select id="c_dept" name="department" required <?= $locked ? 'disabled' : '' ?>>
                    <option value="" disabled<?= $editing ? '' : ' selected' ?>>Select Department</option>
                    <?php foreach (DEPARTMENTS as $d): ?><option value="<?= e($d) ?>"<?= $d === $form['department'] ? ' selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label for="c_img"><?= $editing ? ($formPhoto ? 'Replace Photo' : 'Add a Photo') : 'Candidate Image' ?></label>
                <input id="c_img" type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" data-preview="#cand-preview" <?= $locked ? 'disabled' : '' ?>>
                <span class="hint"><?= $formPhoto ? 'Leave empty to keep the current photo. ' : '' ?>JPG, PNG, WEBP or GIF, max 3 MB. A square photo looks best. Without a photo, initials are shown.</span>
            </div>
            <?php if ($formPhoto): ?>
                <label class="check-row"><input type="checkbox" name="remove_photo" value="1"><span>Remove the current photo (show initials instead)</span></label>
            <?php endif; ?>
            <?php if ($editing): ?>
                <div class="form-actions">
                    <a class="btn btn-ghost" href="admin_candidates.php"><?= icon('x') ?>Cancel</a>
                    <button type="submit" class="btn btn-primary"><?= icon('check') ?>Save Changes</button>
                </div>
            <?php else: ?>
                <button type="submit" class="btn btn-primary btn-block" <?= $locked ? 'disabled' : '' ?>><?= icon('check') ?>Save Candidate</button>
            <?php endif; ?>
        </form>
    </section>
    <?php endif; ?>
</div>
<?php admin_end(); ?>
