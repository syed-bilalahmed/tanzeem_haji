<?php
include 'config.php';
include 'auth_session.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    die('Access Denied.');
}

header('Content-Type: text/html; charset=utf-8');

if (empty($_SESSION['dq_patch_token'])) {
    $_SESSION['dq_patch_token'] = bin2hex(random_bytes(32));
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function countRows(PDO $pdo, $sql) {
    return (int)$pdo->query($sql)->fetchColumn();
}

echo '<h3>Data Quality Patch</h3>';

try {
    $expenseMismatch = countRows($pdo, "SELECT COUNT(*) FROM expenses WHERE amount <> (COALESCE(dargah_fund, 0) + COALESCE(qabristan_fund, 0) + COALESCE(masjid_fund, 0) + COALESCE(urs_fund, 0))");
    $incomeMismatch = countRows($pdo, "SELECT COUNT(*) FROM incomes WHERE amount <> (COALESCE(dargah_fund, 0) + COALESCE(qabristan_fund, 0) + COALESCE(masjid_fund, 0) + COALESCE(urs_fund, 0))");
    $emptyDeathDates = countRows($pdo, "SELECT COUNT(*) FROM funeral_records WHERE death_date IS NOT NULL AND TRIM(death_date) = ''");
    $dirtySalaryText = countRows($pdo, "SELECT COUNT(*) FROM salary_employees WHERE name <> TRIM(name) OR designation <> TRIM(designation) OR COALESCE(phone, '') <> TRIM(COALESCE(phone, ''))");

    $col = $pdo->query("SHOW COLUMNS FROM funeral_records LIKE 'death_date'")->fetch(PDO::FETCH_ASSOC);
    $deathDateNeedsTypeChange = ($col && stripos($col['Type'], 'date') === false);

    $fkExists = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'shajra_nodes' AND CONSTRAINT_NAME = 'shajra_nodes_ibfk_1' AND CONSTRAINT_TYPE = 'FOREIGN KEY'")->fetchColumn() > 0;
    $expenseCheckExists = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND CONSTRAINT_NAME = 'chk_expenses_amount_nonneg' AND CONSTRAINT_TYPE = 'CHECK'")->fetchColumn() > 0;
    $incomeCheckExists = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'incomes' AND CONSTRAINT_NAME = 'chk_incomes_amount_nonneg' AND CONSTRAINT_TYPE = 'CHECK'")->fetchColumn() > 0;

    echo '<div style="padding:12px;border:1px solid #ddd;border-radius:8px;margin-bottom:12px;">';
    echo '<strong>Preview (no changes yet):</strong><br>';
    echo 'Expense amount mismatches: ' . h($expenseMismatch) . '<br>';
    echo 'Income amount mismatches: ' . h($incomeMismatch) . '<br>';
    echo 'Empty funeral death dates: ' . h($emptyDeathDates) . '<br>';
    echo 'Salary rows with extra spaces: ' . h($dirtySalaryText) . '<br>';
    echo 'funeral_records.death_date type change needed: ' . ($deathDateNeedsTypeChange ? 'Yes' : 'No') . '<br>';
    echo 'shajra_nodes FK present: ' . ($fkExists ? 'Yes' : 'No') . '<br>';
    echo 'expenses amount CHECK present: ' . ($expenseCheckExists ? 'Yes' : 'No') . '<br>';
    echo 'incomes amount CHECK present: ' . ($incomeCheckExists ? 'Yes' : 'No');
    echo '</div>';

    $isExecute = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['execute_patch']) && $_POST['execute_patch'] === '1');

    if (!$isExecute) {
        echo '<form method="post">';
        echo '<input type="hidden" name="execute_patch" value="1">';
        echo '<input type="hidden" name="token" value="' . h($_SESSION['dq_patch_token']) . '">';
        echo '<button type="submit" style="padding:8px 14px;cursor:pointer;">Run Patch Now</button>';
        echo '</form>';
        echo '<p style="margin-top:10px;color:#555;">This patch only runs after explicit confirmation.</p>';
        exit;
    }

    if (!hash_equals($_SESSION['dq_patch_token'], (string)($_POST['token'] ?? ''))) {
        throw new RuntimeException('Invalid patch token. Refresh the page and try again.');
    }

    // DML can be transactional.
    $pdo->beginTransaction();

    $affected = $pdo->exec("UPDATE expenses SET amount = (COALESCE(dargah_fund, 0) + COALESCE(qabristan_fund, 0) + COALESCE(masjid_fund, 0) + COALESCE(urs_fund, 0)) WHERE amount <> (COALESCE(dargah_fund, 0) + COALESCE(qabristan_fund, 0) + COALESCE(masjid_fund, 0) + COALESCE(urs_fund, 0))");
    echo 'Updated expense amount mismatches: ' . (int)$affected . '<br>';

    $affected = $pdo->exec("UPDATE incomes SET amount = (COALESCE(dargah_fund, 0) + COALESCE(qabristan_fund, 0) + COALESCE(masjid_fund, 0) + COALESCE(urs_fund, 0)) WHERE amount <> (COALESCE(dargah_fund, 0) + COALESCE(qabristan_fund, 0) + COALESCE(masjid_fund, 0) + COALESCE(urs_fund, 0))");
    echo 'Updated income amount mismatches: ' . (int)$affected . '<br>';

    $affected = $pdo->exec("UPDATE funeral_records SET death_date = NULL WHERE death_date IS NOT NULL AND TRIM(death_date) = ''");
    echo 'Normalized empty funeral death dates to NULL: ' . (int)$affected . '<br>';

    $affected = $pdo->exec("UPDATE salary_employees SET name = TRIM(name), designation = TRIM(designation), phone = TRIM(COALESCE(phone, '')) WHERE name <> TRIM(name) OR designation <> TRIM(designation) OR COALESCE(phone, '') <> TRIM(COALESCE(phone, ''))");
    echo 'Trimmed salary employee fields: ' . (int)$affected . '<br>';

    if ($pdo->inTransaction()) {
        $pdo->commit();
    }

    // DDL statements cause implicit commit in MariaDB, so run them outside transaction.
    if ($deathDateNeedsTypeChange) {
        $pdo->exec("ALTER TABLE funeral_records MODIFY death_date DATE NULL");
        echo 'Changed funeral_records.death_date to DATE.<br>';
    } else {
        echo 'funeral_records.death_date already DATE, skipped.<br>';
    }

    if (!$fkExists) {
        $pdo->exec("ALTER TABLE shajra_nodes ADD CONSTRAINT shajra_nodes_ibfk_1 FOREIGN KEY (parent_id) REFERENCES shajra_nodes(id) ON DELETE SET NULL");
        echo 'Added FK shajra_nodes_ibfk_1 on shajra_nodes.parent_id.<br>';
    } else {
        echo 'FK shajra_nodes_ibfk_1 already exists, skipped.<br>';
    }

    if (!$expenseCheckExists) {
        $pdo->exec("ALTER TABLE expenses ADD CONSTRAINT chk_expenses_amount_nonneg CHECK (amount >= 0)");
        echo 'Added CHECK chk_expenses_amount_nonneg.<br>';
    } else {
        echo 'CHECK chk_expenses_amount_nonneg already exists, skipped.<br>';
    }

    if (!$incomeCheckExists) {
        $pdo->exec("ALTER TABLE incomes ADD CONSTRAINT chk_incomes_amount_nonneg CHECK (amount >= 0)");
        echo 'Added CHECK chk_incomes_amount_nonneg.<br>';
    } else {
        echo 'CHECK chk_incomes_amount_nonneg already exists, skipped.<br>';
    }

    unset($_SESSION['dq_patch_token']);
    echo '<br><strong>Data quality patch completed successfully.</strong>';
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo '<strong>Patch failed:</strong> ' . h($e->getMessage());
}
?>
