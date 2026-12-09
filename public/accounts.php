<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

use DkCvms\Database;

$error = null;

/* Redirect after a successful POST, so a refresh cannot silently
   re-toggle an account. The entry form already works this way. */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo    = Database::connection();
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'add') {
            $code  = trim((string) ($_POST['code'] ?? ''));
            $title = trim((string) ($_POST['title'] ?? ''));
            if ($code === '' || $title === '') {
                throw new RuntimeException('Both code and title are required.');
            }
            $pdo->prepare('INSERT INTO accounts (code, title) VALUES (:c, :t)')
                ->execute(['c' => $code, 't' => $title]);
            header('Location: accounts.php?msg=added');
            exit;
        }

        if ($action === 'rename') {
            /* Safe to allow: voucher_lines carries account_title_snapshot,
               so a past voucher still reprints with the title it was
               signed under. Correcting a typo cannot rewrite history. */
            $title = trim((string) ($_POST['title'] ?? ''));
            if ($title === '') {
                throw new RuntimeException('An account title cannot be empty.');
            }
            $stmt = $pdo->prepare('UPDATE accounts SET title = :t WHERE id = :id');
            $stmt->execute(['t' => $title, 'id' => (int) ($_POST['id'] ?? 0)]);
            if ($stmt->rowCount() === 0) {
                throw new RuntimeException('That account no longer exists.');
            }
            header('Location: accounts.php?msg=renamed');
            exit;
        }

        if ($action === 'toggle') {
            /* Accounts are retired, never deleted. Past vouchers keep their
               snapshotted title, and the account leaves the dropdown. */
            $stmt = $pdo->prepare('UPDATE accounts SET is_active = 1 - is_active WHERE id = :id');
            $stmt->execute(['id' => (int) ($_POST['id'] ?? 0)]);
            if ($stmt->rowCount() === 0) {
                throw new RuntimeException('That account no longer exists.');
            }
            header('Location: accounts.php?msg=status');
            exit;
        }
    } catch (PDOException $e) {
        /* The raw constraint text used to reach the screen. */
        $error = str_contains($e->getMessage(), 'UNIQUE')
            ? sprintf('Account code "%s" is already in use.', trim((string) ($_POST['code'] ?? '')))
            : 'That account could not be saved.';
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$message = match ((string) ($_GET['msg'] ?? '')) {
    'added'    => 'Account added.',
    'renamed'  => 'Account title updated. Vouchers already printed keep their original title.',
    'status'   => 'Account status updated.',
    default    => null,
};

$accounts = Database::all('SELECT * FROM accounts ORDER BY code');

layout_head('Chart of Accounts', 'accounts.php');
?>

<h1>Chart of Accounts</h1>
<p class="subtitle">
    Accounts are retired, never deleted &mdash; past vouchers must keep showing
    the title they were printed with.
</p>

<?php if ($error !== null): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($message !== null): ?><div class="alert ok" role="status"><?= e($message) ?></div><?php endif; ?>

<div class="card">
    <form method="post" class="grid cols-4" style="align-items:end">
        <input type="hidden" name="action" value="add">
        <div>
            <label for="code">Code</label>
            <input type="text" id="code" name="code" required
                   value="<?= e($_POST['code'] ?? '') ?>">
        </div>
        <div style="grid-column: span 2">
            <label for="title">Account title</label>
            <input type="text" id="title" name="title" required
                   value="<?= e($_POST['title'] ?? '') ?>">
        </div>
        <div><button type="submit" class="btn" style="height:38px">Add account</button></div>
    </form>
</div>

<div class="card" style="padding:0; overflow:hidden">
    <table class="data">
        <thead>
            <tr><th style="width:110px">Code</th><th>Title</th>
                <th style="width:100px">Status</th><th style="width:120px"></th></tr>
        </thead>
        <tbody>
            <?php foreach ($accounts as $a): ?>
            <tr>
                <td><?= e($a['code']) ?></td>
                <td>
                    <form method="post" class="inline-rename">
                        <input type="hidden" name="action" value="rename">
                        <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                        <input type="text" name="title" value="<?= e($a['title']) ?>"
                               aria-label="Title of account <?= e($a['code']) ?>">
                        <button type="submit" class="btn secondary small">Save</button>
                    </form>
                </td>
                <td>
                    <span class="badge"<?= $a['is_active'] ? ' style="background:#ecfdf3;color:#067647"' : '' ?>>
                        <?= $a['is_active'] ? 'Active' : 'Retired' ?>
                    </span>
                </td>
                <td style="text-align:right">
                    <form method="post" style="display:inline">
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                        <button type="submit" class="btn secondary small">
                            <?= $a['is_active'] ? 'Retire' : 'Restore' ?>
                        </button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php layout_foot(); ?>
