<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit-helper.php';

requireRole('admin');


// ========================================
// HELPER FUNCTIONS
// ========================================

function categoryE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function categoryInput($source, $key)
{
    $value = $source[$key] ?? '';

    return is_string($value) ? trim($value) : '';
}


// ========================================
// CSRF TOKEN
// ========================================

if (empty($_SESSION['category_csrf'])) {

    $_SESSION['category_csrf'] =
        bin2hex(random_bytes(32));

}

$csrfToken = $_SESSION['category_csrf'];


// ========================================
// FLASH MESSAGES
// ========================================

$successMessage = $_SESSION['category_success'] ?? '';

$errorMessage = $_SESSION['category_error'] ?? '';

unset(
    $_SESSION['category_success'],
    $_SESSION['category_error']
);


// ========================================
// ADD, EDIT AND DELETE CATEGORY
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        $token = $_POST['csrf_token'] ?? '';

        if (
            !is_string($token) ||
            !hash_equals($csrfToken, $token)
        ) {

            throw new RuntimeException(
                'Invalid request. Please try again.'
            );

        }

        $action = categoryInput($_POST, 'action');

        $categoryId = filter_var(
            $_POST['category_id'] ?? 0,
            FILTER_VALIDATE_INT
        );

        if (!in_array(
            $action,
            ['add', 'edit', 'delete'],
            true
        )) {

            throw new RuntimeException('Invalid action.');

        }

        $pdo->beginTransaction();

        $oldCategory = null;

        if ($action !== 'add') {

            if (!$categoryId || $categoryId < 1) {

                throw new RuntimeException(
                    'Invalid category ID.'
                );

            }

            $stmt = $pdo->prepare("
                SELECT *
                FROM categories
                WHERE category_id = ?
                FOR UPDATE
            ");

            $stmt->execute([$categoryId]);

            $oldCategory = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$oldCategory) {

                throw new RuntimeException(
                    'Category not found.'
                );

            }

        }


        // ========================================
        // ADD AND EDIT CATEGORY
        // ========================================

        if ($action === 'add' || $action === 'edit') {

            $categoryName = categoryInput(
                $_POST,
                'category_name'
            );

            $description = categoryInput(
                $_POST,
                'description'
            );

            $status = categoryInput($_POST, 'status');


            // Validation

            if (
                mb_strlen($categoryName) < 2 ||
                mb_strlen($categoryName) > 100
            ) {

                throw new RuntimeException(
                    'Category name must contain 2 to 100 characters.'
                );

            }

            if (mb_strlen($description) > 1000) {

                throw new RuntimeException(
                    'Description cannot exceed 1000 characters.'
                );

            }

            if (!in_array(
                $status,
                ['active', 'inactive'],
                true
            )) {

                throw new RuntimeException(
                    'Invalid category status.'
                );

            }


            // Duplicate category check

            $stmt = $pdo->prepare("
                SELECT category_id
                FROM categories
                WHERE category_name = ?
                AND category_id != ?
                LIMIT 1
            ");

            $stmt->execute([
                $categoryName,
                $action === 'edit' ? $categoryId : 0
            ]);

            if ($stmt->fetch()) {

                throw new RuntimeException(
                    'This category already exists.'
                );

            }


            // Add category

            if ($action === 'add') {

                $stmt = $pdo->prepare("
                    INSERT INTO categories
                    (
                        category_name,
                        description,
                        status
                    )
                    VALUES (?, ?, ?)
                ");

                $stmt->execute([
                    $categoryName,
                    $description,
                    $status
                ]);

                $newCategoryId = (int) $pdo->lastInsertId();

                $auditSaved = createAuditLog(
                    $pdo,
                    'Add Category',
                    'Category ID: ' . $newCategoryId .
                    ' | Category Name: ' . $categoryName .
                    ' | Status: ' . $status
                );

                if (!$auditSaved) {

                    throw new RuntimeException(
                        'Unable to record category activity.'
                    );

                }

                $message = 'Category added successfully.';

            }


            // Edit category

            else {

                $stmt = $pdo->prepare("
                    UPDATE categories
                    SET
                        category_name = ?,
                        description = ?,
                        status = ?
                    WHERE category_id = ?
                ");

                $stmt->execute([
                    $categoryName,
                    $description,
                    $status,
                    $categoryId
                ]);

                if ($stmt->rowCount() > 0) {

                    $auditSaved = createAuditLog(
                        $pdo,
                        'Edit Category',
                        'Category ID: ' . $categoryId .
                        ' | Old Name: ' .
                            $oldCategory['category_name'] .
                        ' | New Name: ' . $categoryName .
                        ' | Old Status: ' .
                            $oldCategory['status'] .
                        ' | New Status: ' . $status
                    );

                    if (!$auditSaved) {

                        throw new RuntimeException(
                            'Unable to record category activity.'
                        );

                    }

                    $message = 'Category updated successfully.';

                } else {

                    $message = 'No changes were made.';

                }

            }

        }


        // ========================================
        // DELETE CATEGORY
        // ========================================

        else {

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM complaints
                WHERE category_id = ?
            ");

            $stmt->execute([$categoryId]);

            $complaintCount = (int) $stmt->fetchColumn();

            if ($complaintCount > 0) {

                throw new RuntimeException(
                    'Cannot delete this category because complaints are linked to it. Set its status to inactive instead.'
                );

            }

            $stmt = $pdo->prepare("
                DELETE FROM categories
                WHERE category_id = ?
            ");

            $stmt->execute([$categoryId]);

            $auditSaved = createAuditLog(
                $pdo,
                'Delete Category',
                'Category ID: ' . $categoryId .
                ' | Category Name: ' .
                    $oldCategory['category_name']
            );

            if (!$auditSaved) {

                throw new RuntimeException(
                    'Unable to record category deletion.'
                );

            }

            $message = 'Category deleted successfully.';

        }

        $pdo->commit();

        $_SESSION['category_success'] = $message;

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();

        }

        error_log($e->getMessage());

        $_SESSION['category_error'] =
            'Unable to complete the category request.';

    } catch (RuntimeException $e) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();

        }

        $_SESSION['category_error'] = $e->getMessage();

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();

        }

        error_log($e->getMessage());

        $_SESSION['category_error'] =
            'Something went wrong. Please try again.';

    }

    header(
        'Location: ' . BASE_URL .
        'admin/manage_categories.php'
    );

    exit;

}


// ========================================
// SEARCH AND FILTER
// ========================================

$search = categoryInput($_GET, 'search');

$statusFilter = categoryInput($_GET, 'status');

if (!in_array(
    $statusFilter,
    ['', 'active', 'inactive'],
    true
)) {

    $statusFilter = '';

}


// ========================================
// DEFAULT VALUES
// ========================================

$categories = [];

$editCategory = null;

$totalCategories = 0;

$activeCategories = 0;

$inactiveCategories = 0;

$pageError = '';


// ========================================
// LOAD CATEGORY DATA
// ========================================

try {

    $stmt = $pdo->query("
        SELECT

            COUNT(*) AS total,

            COALESCE(
                SUM(status = 'active'), 0
            ) AS active_count,

            COALESCE(
                SUM(status = 'inactive'), 0
            ) AS inactive_count

        FROM categories
    ");

    $stats = $stmt->fetch(PDO::FETCH_ASSOC);

    $totalCategories = (int) $stats['total'];

    $activeCategories = (int) $stats['active_count'];

    $inactiveCategories = (int) $stats['inactive_count'];


    // Load categories

    $sql = "
        SELECT

            cat.*,

            (
                SELECT COUNT(*)
                FROM complaints c
                WHERE c.category_id = cat.category_id
            ) AS complaint_count

        FROM categories cat

        WHERE 1 = 1
    ";

    $params = [];

    if ($search !== '') {

        $sql .= "
            AND (
                cat.category_name LIKE ?
                OR cat.description LIKE ?
            )
        ";

        $params[] = '%' . $search . '%';

        $params[] = '%' . $search . '%';

    }

    if ($statusFilter !== '') {

        $sql .= " AND cat.status = ? ";

        $params[] = $statusFilter;

    }

    $sql .= " ORDER BY cat.category_id DESC ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);


    // Load category for editing

    if (isset($_GET['edit'])) {

        $editId = filter_var(
            $_GET['edit'],
            FILTER_VALIDATE_INT
        );

        if ($editId && $editId > 0) {

            $stmt = $pdo->prepare("
                SELECT *
                FROM categories
                WHERE category_id = ?
                LIMIT 1
            ");

            $stmt->execute([$editId]);

            $editCategory = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$editCategory) {

                $errorMessage = 'Category not found.';

            }

        } else {

            $errorMessage = 'Invalid category ID.';

        }

    }

} catch (PDOException $e) {

    error_log($e->getMessage());

    $pageError = 'Unable to load categories.';

}


// ========================================
// STATISTIC CARDS
// ========================================

$statCards = [

    [
        'title' => 'Total Categories',
        'value' => $totalCategories,
        'icon' => 'fa-layer-group',
        'color' => 'blue',
        'description' => 'All complaint categories'
    ],

    [
        'title' => 'Active Categories',
        'value' => $activeCategories,
        'icon' => 'fa-circle-check',
        'color' => 'green',
        'description' => 'Available for reporting'
    ],

    [
        'title' => 'Inactive Categories',
        'value' => $inactiveCategories,
        'icon' => 'fa-circle-pause',
        'color' => 'orange',
        'description' => 'Currently unavailable'
    ]

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Categories | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/manage-categories.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<div class="admin-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="dashboard-content cg-page">


            <!-- PAGE HEADER -->

            <div class="admin-page-header">

                <div>

                    <div class="cg-breadcrumb">

                        <a href="<?= BASE_URL ?>admin/dashboard.php">
                            Dashboard
                        </a>

                        <i class="fa-solid fa-chevron-right"></i>

                        <span>Manage Categories</span>

                    </div>

                    <h1>Manage Categories</h1>

                    <p>
                        Organize and manage city complaint categories.
                    </p>

                </div>

                <div class="admin-page-actions">

                    <a href="<?= BASE_URL ?>admin/manage_categories.php#categoryForm"
                       class="admin-btn admin-btn-primary">

                        <i class="fa-solid fa-plus"></i>

                        Add Category

                    </a>

                </div>

            </div>


            <!-- SUCCESS MESSAGE -->

            <?php if ($successMessage): ?>

                <div class="cg-alert success">

                    <i class="fa-solid fa-circle-check"></i>

                    <span><?= categoryE($successMessage) ?></span>

                </div>

            <?php endif; ?>


            <!-- ERROR MESSAGE -->

            <?php if ($errorMessage || $pageError): ?>

                <div class="cg-alert error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <span>

                        <?= categoryE($errorMessage) ?>

                        <?= categoryE($pageError) ?>

                    </span>

                </div>

            <?php endif; ?>


            <!-- STATISTIC CARDS -->

            <div class="cg-stats">

                <?php foreach ($statCards as $card): ?>

                    <div class="cg-stat-card">

                        <div class="cg-stat-icon <?= categoryE($card['color']) ?>">

                            <i class="fa-solid <?= categoryE($card['icon']) ?>"></i>

                        </div>

                        <div class="cg-stat-info">

                            <p><?= categoryE($card['title']) ?></p>

                            <h2>

                                <?= $pageError
                                    ? '—'
                                    : number_format($card['value']) ?>

                            </h2>

                            <small>

                                <?= categoryE($card['description']) ?>

                            </small>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>


            <!-- ADD / EDIT CATEGORY FORM -->

            <div class="cg-panel" id="categoryForm">

                <div class="cg-panel-heading">

                    <div class="cg-heading-icon">

                        <i class="fa-solid <?= $editCategory
                            ? 'fa-pen-to-square'
                            : 'fa-plus-circle' ?>"></i>

                    </div>

                    <div>

                        <h2>

                            <?= $editCategory
                                ? 'Edit Category'
                                : 'Add New Category' ?>

                        </h2>

                        <p>

                            <?= $editCategory
                                ? 'Update existing category information.'
                                : 'Create a new category for citizen complaints.' ?>

                        </p>

                    </div>

                </div>


                <?php if ($editCategory): ?>

                    <div class="cg-edit-notice">

                        <i class="fa-solid fa-circle-info"></i>

                        Editing:

                        <strong>

                            <?= categoryE($editCategory['category_name']) ?>

                        </strong>

                    </div>

                <?php endif; ?>


                <form method="POST"
                      action="<?= BASE_URL ?>admin/manage_categories.php">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= categoryE($csrfToken) ?>">

                    <input type="hidden"
                           name="action"
                           value="<?= $editCategory ? 'edit' : 'add' ?>">

                    <input type="hidden"
                           name="category_id"
                           value="<?= (int) ($editCategory['category_id'] ?? 0) ?>">


                    <div class="cg-form-grid">


                        <!-- CATEGORY NAME -->

                        <div class="cg-form-group">

                            <label for="category_name">

                                Category Name

                                <span class="cg-required">*</span>

                            </label>

                            <input
                                type="text"
                                id="category_name"
                                name="category_name"
                                placeholder="e.g. Road & Infrastructure"
                                minlength="2"
                                maxlength="100"
                                required
                                value="<?= categoryE(
                                    $editCategory['category_name'] ?? ''
                                ) ?>"
                            >

                            <small>

                                Enter a unique and meaningful category name.

                            </small>

                        </div>


                        <!-- STATUS -->

                        <div class="cg-form-group">

                            <label for="category_status">

                                Category Status

                            </label>

                            <select name="status"
                                    id="category_status">

                                <option value="active"
                                    <?= ($editCategory['status'] ?? 'active')
                                        === 'active' ? 'selected' : '' ?>>

                                    Active

                                </option>

                                <option value="inactive"
                                    <?= ($editCategory['status'] ?? '')
                                        === 'inactive' ? 'selected' : '' ?>>

                                    Inactive

                                </option>

                            </select>

                            <small>

                                Active categories are available to citizens.

                            </small>

                        </div>


                        <!-- DESCRIPTION -->

                        <div class="cg-form-group cg-full-width">

                            <label for="description">

                                Description

                            </label>

                            <textarea
                                id="description"
                                name="description"
                                rows="4"
                                maxlength="1000"
                                placeholder="Describe the type of complaints included in this category..."
                            ><?= categoryE(
                                $editCategory['description'] ?? ''
                            ) ?></textarea>

                            <div class="cg-description-help">

                                <small>Optional category description.</small>

                                <small id="categoryCounter">

                                    0 / 1000

                                </small>

                            </div>

                        </div>

                    </div>


                    <!-- FORM ACTIONS -->

                    <div class="cg-form-actions">

                        <?php if ($editCategory): ?>

                            <a href="<?= BASE_URL ?>admin/manage_categories.php"
                               class="admin-btn admin-btn-outline">

                                <i class="fa-solid fa-xmark"></i>

                                Cancel Editing

                            </a>

                        <?php endif; ?>

                        <button type="submit"
                                class="admin-btn admin-btn-primary"
                                <?= $pageError ? 'disabled' : '' ?>>

                            <i class="fa-solid <?= $editCategory
                                ? 'fa-floppy-disk'
                                : 'fa-plus' ?>"></i>

                            <?= $editCategory
                                ? 'Update Category'
                                : 'Add Category' ?>

                        </button>

                    </div>

                </form>

            </div>


            <!-- CATEGORIES LIST -->

            <div class="cg-panel cg-list-panel">

                <div class="cg-panel-heading">

                    <div class="cg-heading-icon">

                        <i class="fa-solid fa-list"></i>

                    </div>

                    <div>

                        <h2>Complaint Categories</h2>

                        <p>View and manage existing complaint categories.</p>

                    </div>

                    <span class="cg-record-count">

                        <?= $pageError
                            ? '—'
                            : count($categories) ?>

                        Categories

                    </span>

                </div>


                <!-- SEARCH AND FILTER -->

                <form method="GET"
                      action="<?= BASE_URL ?>admin/manage_categories.php"
                      class="cg-filter-grid">

                    <div class="cg-search-input">

                        <i class="fa-solid fa-magnifying-glass"></i>

                        <input
                            type="search"
                            name="search"
                            aria-label="Search categories"
                            placeholder="Search categories..."
                            value="<?= categoryE($search) ?>"
                        >

                    </div>

                    <select name="status"
                            aria-label="Filter category status">

                        <option value="">All Statuses</option>

                        <option value="active"
                            <?= $statusFilter === 'active'
                                ? 'selected' : '' ?>>

                            Active

                        </option>

                        <option value="inactive"
                            <?= $statusFilter === 'inactive'
                                ? 'selected' : '' ?>>

                            Inactive

                        </option>

                    </select>

                    <div class="cg-filter-actions">

                        <button type="submit"
                                class="admin-btn admin-btn-primary">

                            <i class="fa-solid fa-filter"></i>

                            Filter

                        </button>

                        <a href="<?= BASE_URL ?>admin/manage_categories.php"
                           class="admin-btn admin-btn-outline">

                            <i class="fa-solid fa-rotate-left"></i>

                            Reset

                        </a>

                    </div>

                </form>


                <!-- CATEGORY TABLE -->

                <?php if ($pageError): ?>

                    <div class="cg-empty-state">

                        <i class="fa-solid fa-circle-exclamation"></i>

                        <h3>Unable to Load Categories</h3>

                        <p>Please refresh the page and try again.</p>

                    </div>

                <?php elseif (empty($categories)): ?>

                    <div class="cg-empty-state">

                        <i class="fa-solid fa-folder-open"></i>

                        <h3>No Categories Found</h3>

                        <p>Add a new category or change your filters.</p>

                        <a href="<?= BASE_URL ?>admin/manage_categories.php"
                           class="admin-btn admin-btn-outline">

                            Clear Filters

                        </a>

                    </div>

                <?php else: ?>

                    <div class="cg-table-wrapper">

                        <table class="admin-table cg-table">

                            <thead>

                                <tr>

                                    <th>Category</th>

                                    <th>Description</th>

                                    <th>Complaints</th>

                                    <th>Status</th>

                                    <th>Created On</th>

                                    <th>Actions</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($categories as $category): ?>

                                    <?php

                                    $complaintCount =
                                        (int) $category['complaint_count'];

                                    $isActive =
                                        $category['status'] === 'active';

                                    $created = strtotime(
                                        $category['created_at'] ?? ''
                                    );

                                    ?>

                                    <tr>

                                        <!-- CATEGORY INFORMATION -->

                                        <td data-label="Category">

                                            <div class="cg-category-info">

                                                <div class="cg-category-icon">

                                                    <i class="fa-solid fa-layer-group"></i>

                                                </div>

                                                <div>

                                                    <strong>

                                                        <?= categoryE(
                                                            $category['category_name']
                                                        ) ?>

                                                    </strong>

                                                    <small>

                                                        CAT-<?= str_pad(
                                                            (string) $category['category_id'],
                                                            3,
                                                            '0',
                                                            STR_PAD_LEFT
                                                        ) ?>

                                                    </small>

                                                </div>

                                            </div>

                                        </td>


                                        <!-- DESCRIPTION -->

                                        <td data-label="Description">

                                            <p class="cg-description">

                                                <?= categoryE(
                                                    $category['description']
                                                    ?: 'No description available.'
                                                ) ?>

                                            </p>

                                        </td>


                                        <!-- COMPLAINT COUNT -->

                                        <td data-label="Complaints">

                                            <span class="cg-complaint-count">

                                                <i class="fa-solid fa-clipboard-list"></i>

                                                <?= number_format($complaintCount) ?>

                                            </span>

                                        </td>


                                        <!-- STATUS -->

                                        <td data-label="Status">

                                            <span class="cg-status <?= $isActive
                                                ? 'active'
                                                : 'inactive' ?>">

                                                <span class="cg-status-dot"></span>

                                                <?= $isActive
                                                    ? 'Active'
                                                    : 'Inactive' ?>

                                            </span>

                                        </td>


                                        <!-- CREATED DATE -->

                                        <td data-label="Created On">

                                            <span class="cg-date">

                                                <i class="fa-regular fa-calendar"></i>

                                                <?= $created !== false
                                                    ? date('d M Y', $created)
                                                    : 'Not available' ?>

                                            </span>

                                        </td>


                                        <!-- ACTIONS -->

                                        <td data-label="Actions">

                                            <div class="cg-actions">

                                                <a href="<?= BASE_URL ?>admin/manage_categories.php?edit=<?= (int) $category['category_id'] ?>#categoryForm"
                                                   class="cg-action-btn edit-btn">

                                                    <i class="fa-solid fa-pen-to-square"></i>

                                                    Edit

                                                </a>

                                                <?php if ($complaintCount === 0): ?>

                                                    <form method="POST"
                                                          action="<?= BASE_URL ?>admin/manage_categories.php"
                                                          data-admin-confirm="Are you sure you want to delete this category?">

                                                        <input type="hidden"
                                                               name="csrf_token"
                                                               value="<?= categoryE($csrfToken) ?>">

                                                        <input type="hidden"
                                                               name="action"
                                                               value="delete">

                                                        <input type="hidden"
                                                               name="category_id"
                                                               value="<?= (int) $category['category_id'] ?>">

                                                        <button type="submit"
                                                                class="cg-action-btn delete-btn">

                                                            <i class="fa-solid fa-trash"></i>

                                                            Delete

                                                        </button>

                                                    </form>

                                                <?php else: ?>

                                                    <button type="button"
                                                            class="cg-action-btn locked-btn"
                                                            title="Cannot delete a category with linked complaints"
                                                            disabled>

                                                        <i class="fa-solid fa-lock"></i>

                                                        In Use

                                                    </button>

                                                <?php endif; ?>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                    <div class="cg-table-footer">

                        Showing <?= count($categories) ?> of
                        <?= $totalCategories ?> categories

                    </div>

                <?php endif; ?>

            </div>


            <!-- INFORMATION CARD -->

            <div class="cg-information-card">

                <div class="cg-information-icon">

                    <i class="fa-solid fa-shield-halved"></i>

                </div>

                <div>

                    <h3>Category Management Guidelines</h3>

                    <p>

                        Categories help organize citizen complaints.
                        Inactive categories are unavailable for new
                        complaint reporting. Categories with existing
                        complaints cannot be deleted to preserve
                        complaint history.

                    </p>

                </div>

            </div>

        </section>


        <footer class="admin-footer">

            &copy; <?= date('Y') ?> SmartCity Connect.
            All Rights Reserved.

        </footer>

    </main>

</div>


<script>

document.addEventListener("DOMContentLoaded", function () {

    const description = document.getElementById("description");

    const counter = document.getElementById("categoryCounter");

    if (description && counter) {

        function updateCounter() {

            counter.textContent =
                description.value.length + " / 1000";

        }

        description.addEventListener("input", updateCounter);

        updateCounter();

    }

});

</script>

</body>
</html>