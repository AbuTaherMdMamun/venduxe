<?php
// ── Bootstrap ─────────────────────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) { session_start(); }

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../controllers/AuthController.php';

require_role('staff');

require_once __DIR__ . '/../models/OrderModel.php';

$orderModel = new OrderModel($conn);

// ── POST Handler ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['_action'] ?? '';

    switch ($action) {
        case 'update_status':
            $orderId  = filter_input(INPUT_POST, 'order_id',   FILTER_VALIDATE_INT);
            $status   = filter_input(INPUT_POST, 'new_status', FILTER_SANITIZE_SPECIAL_CHARS);
            $allowed  = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

            if (!$orderId || !in_array($status, $allowed, true)) {
                AuthController::setFlash('error', 'Invalid order ID or status value.');
                header('Location: ' . $_SERVER['PHP_SELF']);
                exit;
            }

            $updated = $orderModel->updateStatus($orderId, $status);

            if ($updated) {
                AuthController::setFlash('success', 'Order #' . $orderId . ' status updated to ' . ucfirst($status) . '.');
            } else {
                AuthController::setFlash('error', 'Failed to update order status. Please try again.');
            }

            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
    }
}

// ── Data ──────────────────────────────────────────────────────────────────────
$flash            = AuthController::getFlash();
$orders           = $orderModel->getAllOrders();
$countAll         = $orderModel->countAll();
$countPending     = $orderModel->countByStatus('pending');
$countProcessing  = $orderModel->countByStatus('processing');
$countShipped     = $orderModel->countByStatus('shipped');

$pageTitle = 'Orders — Venduxe Staff';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/venduxe/assets/css/main.css">
</head>
<body>

<!-- ── Sticky Nav ──────────────────────────────────────────────────────────── -->
<header class="nav-container">
    <div class="nav-inner">
        <a href="<?= BASE_URL ?>/venduxe/" class="nav-logo">Venduxe</a>
        <nav class="nav-links">
            <a href="<?= BASE_URL ?>/venduxe/staff/dashboard.php">Staff Panel</a>
            <a href="<?= BASE_URL ?>/venduxe/logout.php" class="btn-ghost btn--sm">Sign Out</a>
        </nav>
    </div>
</header>

<!-- ── Dashboard Layout ───────────────────────────────────────────────────── -->
<div class="dashboard-layout">

    <!-- Sidebar -->
    <aside class="dashboard-sidebar">
        <p class="sidebar-heading">Staff Panel</p>

        <nav class="sidebar-nav">
            <a href="<?= BASE_URL ?>/venduxe/staff/dashboard.php" class="is-active">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                    <path d="M8.354 1.146a.5.5 0 0 0-.708 0l-6 6A.5.5 0 0 0 1.5 7.5v7a.5.5 0 0 0 .5.5h4.5v-4h3v4H11a.5.5 0 0 0 .5-.5v-7a.5.5 0 0 0-.146-.354L8.354 1.146z"/>
                </svg>
                Dashboard
            </a>
        </nav>

        <div class="sidebar-user">
            <div class="sidebar-user__name"><?= htmlspecialchars($_SESSION['user_name'] ?? 'Staff Member') ?></div>
            <div class="sidebar-user__role">Staff</div>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="dashboard-main">

        <!-- Header -->
        <div class="dashboard-header">
            <h1 class="dashboard-title">Order Management</h1>
        </div>

        <!-- Flash Message -->
        <?php if ($flash): ?>
            <div class="alert alert--<?= htmlspecialchars($flash['type']) ?>" role="alert">
                <?= htmlspecialchars($flash['message']) ?>
            </div>
        <?php endif; ?>

        <!-- Stat Cards -->
        <div class="stat-grid">
            <div class="stat-card">
                <div class="stat-card__label">Total Orders</div>
                <div class="stat-card__value"><?= number_format($countAll) ?></div>
                <div class="stat-card__delta">All time</div>
            </div>
            <div class="stat-card">
                <div class="stat-card__label">Pending</div>
                <div class="stat-card__value"><?= number_format($countPending) ?></div>
                <div class="stat-card__delta">Awaiting action</div>
            </div>
            <div class="stat-card">
                <div class="stat-card__label">Processing</div>
                <div class="stat-card__value"><?= number_format($countProcessing) ?></div>
                <div class="stat-card__delta">In progress</div>
            </div>
            <div class="stat-card">
                <div class="stat-card__label">Shipped</div>
                <div class="stat-card__value"><?= number_format($countShipped) ?></div>
                <div class="stat-card__delta">On the way</div>
            </div>
        </div>

        <!-- Orders Table -->
        <div class="table-wrap">
            <?php if (empty($orders)): ?>
                <div class="empty-state">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                        <path d="M0 1.5A.5.5 0 0 1 .5 1H2a.5.5 0 0 1 .485.379L2.89 3H14.5a.5.5 0 0 1 .491.592l-1.5 8A.5.5 0 0 1 13 12H4a.5.5 0 0 1-.491-.408L2.01 3.607 1.61 2H.5a.5.5 0 0 1-.5-.5zM5 12a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm7 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/>
                    </svg>
                    <p>No orders yet.</p>
                    <p>Orders placed by customers will appear here.</p>
                </div>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Email</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th class="table-actions">Update Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $order): ?>
                        <tr>
                            <td><strong>#<?= htmlspecialchars($order['id']) ?></strong></td>
                            <td><?= htmlspecialchars($order['customer_name'] ?? '—') ?></td>
                            <td><?= htmlspecialchars($order['customer_email'] ?? '—') ?></td>
                            <td>$<?= number_format((float)($order['total'] ?? 0), 2) ?></td>
                            <td>
                                <span class="badge badge--<?= htmlspecialchars($order['status']) ?>">
                                    <?= ucfirst(htmlspecialchars($order['status'])) ?>
                                </span>
                            </td>
                            <td>
                                <?php
                                    $date = $order['created_at'] ?? null;
                                    echo $date
                                        ? htmlspecialchars(date('M j, Y', strtotime($date)))
                                        : '—';
                                ?>
                            </td>
                            <td class="table-actions">
                                <form method="POST" style="display:flex;gap:var(--sp-2);align-items:center;">
                                    <input type="hidden" name="_action"  value="update_status">
                                    <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                                    <select name="new_status" class="form-control" style="padding:var(--sp-2) var(--sp-3);font-size:var(--fs-xs);min-width:130px;">
                                        <?php foreach (['pending','processing','shipped','delivered','cancelled'] as $s): ?>
                                        <option value="<?= $s ?>" <?= $order['status'] === $s ? 'selected' : '' ?>>
                                            <?= ucfirst($s) ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn-primary btn--sm">Update</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div><!-- /.table-wrap -->

    </main><!-- /.dashboard-main -->

</div><!-- /.dashboard-layout -->

</body>
</html>
